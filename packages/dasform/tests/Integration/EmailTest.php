<?php
/**
 * Email tests.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Tests\Integration;

use DasForm\Email\CssInliner;
use DasForm\Email\Dispatcher;
use DasForm\Email\EmailLog;
use DasForm\Email\EmailRenderer;
use DasForm\Email\MergeTags;
use DasForm\Forms\Form;
use DasForm\PostTypes;
use DasForm\Submissions\Submission;
use DasForm\Submissions\SubmissionQuery;
use DasForm\Submissions\SubmissionRepository;
use DasForm\Submissions\SubmissionValue;

/**
 * Covers templates, merge tags, sending, retries and logs.
 */
final class EmailTest extends IntegrationTestCase {

	/**
	 * Mail server used in this test.
	 *
	 * @var FakeMailer
	 */
	private FakeMailer $mailer;

	/**
	 * Replaces the mailer, and hides jobs that browser tests left on the site.
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mailer = new FakeMailer( true );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride -- wp_mail() uses this object.
		$GLOBALS['phpmailer'] = $this->mailer;

		as_unschedule_all_actions( Dispatcher::HOOK );

		// The site address in wp-env, wordpress@localhost, is not valid for PHPMailer.
		add_filter( 'wp_mail_from', static fn ( string $from ): string => str_ends_with( $from, '@localhost' ) ? 'site@example.org' : $from );
	}

	/**
	 * Lets wp_mail() create its own mailer again.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['phpmailer'] );
		parent::tearDown();
	}

	/**
	 * Returns a form with one notification.
	 *
	 * @param array<string, mixed> $notification Notification settings.
	 * @param array<string, mixed> $settings     Form settings.
	 */
	private function form_with( array $notification, array $settings = array() ): Form {
		$notification += array(
			'id'      => 'n1',
			'name'    => 'Notice',
			'enabled' => true,
			'to'      => 'owner@example.org',
			'subject' => 'Hello {field:name}',
		);

		return $this->form(
			$this->field( 'text', 'name' ) . $this->field( 'email', 'email' ) . $this->field( 'text', 'secret', array( 'isPersonal' => true ) ),
			$settings + array( 'notifications' => array( $notification ) )
		);
	}

	/**
	 * Submits a form and runs the queued emails.
	 *
	 * @param Form                 $form   Form.
	 * @param array<string, mixed> $values Values.
	 */
	private function submit_and_send( Form $form, array $values ): void {
		self::assertSame( 201, $this->submit( $form, $values )->get_status() );
		$this->run_queue();
	}

	/**
	 * Runs queued emails, including retries that are due later.
	 *
	 * @return int Number of jobs run.
	 */
	private function run_queue(): int {
		$jobs = as_get_scheduled_actions(
			array(
				'hook'     => Dispatcher::HOOK,
				'status'   => 'pending',
				'per_page' => -1,
			)
		);

		foreach ( $jobs as $job ) {
			as_unschedule_action( Dispatcher::HOOK, $job->get_args(), 'dasform' );
			do_action_ref_array( 'dasform_send_notification', $job->get_args() );
		}

		return count( $jobs );
	}

	/**
	 * Returns merge tags for sample values.
	 *
	 * @param array<string, string> $values Values.
	 */
	private function tags( array $values ): MergeTags {
		$rows = array();
		foreach ( $values as $name => $value ) {
			$rows[ $name ] = new SubmissionValue( $name, ucfirst( $name ), 'text', false, $value );
		}

		return new MergeTags( new Submission( 7, 1, Submission::UNREAD, '', '2026-01-02 03:04:05', $rows ), 'My form' );
	}

	/**
	 * A notification is queued, then sent as HTML with a text version, and logged with a masked address.
	 */
	public function test_notification(): void {
		$form = $this->form_with(
			array(
				'replyTo'   => '{field:email}',
				'fromName'  => 'Shop "X"',
				'fromEmail' => 'shop@example.org',
			)
		);

		self::assertSame( 201, $this->submit( $form, array( 'name' => 'Ada <b>', 'email' => 'ada@example.com', 'secret' => 'hush' ) )->get_status() ); // phpcs:ignore WordPress.Arrays
		self::assertCount( 0, $this->mailer->outbox );
		$this->run_queue();

		self::assertCount( 1, $this->mailer->outbox );
		$mail = $this->mailer->outbox[0];
		// phpcs:disable WordPress.NamingConventions.ValidVariableName -- PHPMailer properties.
		self::assertStringContainsString( '<!DOCTYPE html>', $mail->Body );
		self::assertSame( 'shop@example.org', $mail->From );
		self::assertSame( 'Shop X', $mail->FromName );
		self::assertStringContainsString( 'ada@example.com', $mail->Body );
		self::assertStringNotContainsString( 'hush', $mail->Body );
		self::assertStringContainsString( 'Email: ada@example.com', $mail->AltBody );
		// phpcs:enable
		self::assertSame( array( 'ada@example.com' ), array_column( $mail->getReplyToAddresses(), 0 ) );

		$id  = ( new SubmissionRepository() )->query( new SubmissionQuery( form_id: $form->id ) )[0]->id;
		$log = ( new EmailLog() )->query( $id );
		self::assertCount( 1, $log );
		self::assertSame( 'sent', $log[0]['status'] );
		self::assertSame( 'o***@example.org', $log[0]['recipient'] );
	}

	/**
	 * A visitor cannot add headers or recipients.
	 */
	public function test_injection(): void {
		$form = $this->form_with( array( 'to' => '{field:name}, owner@example.org' ) );
		$this->submit_and_send( $form, array( 'name' => "a@example.com,b@example.com\r\nBcc: c@example.com" ) );

		self::assertSame( array( 'owner@example.org' ), array_keys( $this->mailer->outbox[0]->getAllRecipientAddresses() ) );
		self::assertStringNotContainsString( "\n", $this->mailer->outbox[0]->Subject ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	}

	/**
	 * Failed emails are tried three times in all.
	 */
	public function test_retries(): void {
		$this->mailer->refuse = true;
		$form                 = $this->form_with( array() );
		$this->submit( $form, array( 'name' => 'Ada' ) );

		$runs = 0;
		while ( $this->run_queue() > 0 && $runs < 10 ) {
			++$runs;
		}

		self::assertSame( 3, $runs );
		$log = ( new EmailLog() )->query( 0, EmailLog::FAILED, 3 );
		self::assertSame( array( '3', '2', '1' ), array_column( $log, 'attempt' ) );
		self::assertSame( 'The server refused o***@example.org.', $log[0]['error'] );
	}

	/**
	 * Without a valid recipient the problem is logged once and not retried.
	 */
	public function test_no_recipient(): void {
		$form = $this->form_with( array( 'to' => '{field:email}' ) );
		$this->submit_and_send( $form, array( 'name' => 'Ada' ) );

		self::assertCount( 0, $this->mailer->outbox );
		self::assertSame( 0, $this->run_queue() );
		self::assertSame( 'failed', ( new EmailLog() )->query( 0, '', 1 )[0]['status'] );
	}

	/**
	 * Disabled notifications and unmet conditions send nothing.
	 */
	public function test_when_to_send(): void {
		$this->submit_and_send( $this->form_with( array( 'enabled' => false ) ), array() );
		self::assertCount( 0, $this->mailer->outbox );

		$rule = array( 'field' => 'name', 'operator' => 'is', 'value' => 'Ada' ); // phpcs:ignore WordPress.Arrays
		$form = $this->form_with( array( 'conditions' => array( 'rules' => array( $rule ) ) ) );
		$this->submit_and_send( $form, array( 'name' => 'Grace' ) );
		self::assertCount( 0, $this->mailer->outbox );
		$this->submit_and_send( $form, array( 'name' => 'Ada' ) );
		self::assertCount( 1, $this->mailer->outbox );
	}

	/**
	 * A form that stores nothing sends during the request and leaves no job behind.
	 */
	public function test_send_without_storing(): void {
		$form = $this->form_with( array(), array( 'storeSubmissions' => false ) );
		self::assertSame( 201, $this->submit( $form, array( 'name' => 'Ada' ) )->get_status() );

		self::assertCount( 1, $this->mailer->outbox );
		self::assertStringContainsString( 'Ada', $this->mailer->outbox[0]->Body ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		self::assertSame( 0, $this->run_queue() );
	}

	/**
	 * Personal data is added to {all_fields} only on request.
	 */
	public function test_personal_data(): void {
		$this->submit_and_send( $this->form_with( array( 'includePersonal' => true ) ), array( 'secret' => 'hush' ) );
		self::assertStringContainsString( 'hush', $this->mailer->outbox[0]->Body ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	}

	/**
	 * Answers are escaped, scanned once, and cannot produce unsafe links.
	 */
	public function test_merge_tags(): void {
		$tags = $this->tags(
			array(
				'name' => '<script>{field:site}',
				'site' => 'javascript:alert(1)',
				'path' => '"><img>{field:name}',
			)
		);

		self::assertSame( '<p>&lt;script&gt;{field:site}</p>', $tags->html( '<p>{field:name}</p>' ) );
		self::assertSame( '<script>{field:site} My form {unknown}', $tags->text( '{field:name} {form_title} {unknown}' ) );
		self::assertStringNotContainsString( 'javascript', $tags->html( '<a href="{field:site}">x</a>' ) );
		$link = $tags->html( '<a href="https://example.com/?q={field:path}">x</a>' );
		self::assertStringNotContainsString( '<img', $link );
		self::assertStringNotContainsString( 'script', $link );
		self::assertStringStartsWith( '<table', $tags->html( '<p class="x">{all_fields}</p>' ) );
	}

	/**
	 * Rules are inlined by specificity, and the element's own styles win.
	 */
	public function test_css_inliner(): void {
		$result = CssInliner::inline(
			'<p class="a b" style="margin:0">x</p><b>y</b>',
			'p.a { color: green } /* note */ .a, i { color: blue; } p { color: red } @media (max-width: 1px) { .a { color: pink } } p > b { top: 0 }'
		);

		self::assertSame( '<p class="a b" style="color: red;color: blue;color: green;margin:0">x</p><b>y</b>', $result['html'] );
		self::assertStringContainsString( '@media (max-width: 1px) { .a { color: pink } }', $result['css'] );
		self::assertStringContainsString( 'p > b{top: 0}', $result['css'] );
	}

	/**
	 * Every email block renders, nested blocks included, and other blocks are left out.
	 */
	public function test_template_blocks(): void {
		$content = '<!-- wp:dasform/email {"width":500,"backgroundColor":"red;}"} -->'
			. '<!-- wp:dasform/email-section {"backgroundColor":"#123456"} --><!-- wp:heading --><h2 class="wp-block-heading">Hi {field:name}</h2><!-- /wp:heading --><!-- /wp:dasform/email-section -->'
			. '<!-- wp:dasform/email-columns --><!-- wp:dasform/email-column {"width":30} --><!-- wp:paragraph --><p>Left</p><!-- /wp:paragraph --><!-- /wp:dasform/email-column -->'
			. '<!-- wp:dasform/email-column --><!-- wp:dasform/email-button {"label":"Open","url":"https://example.com/{submission_id}"} /--><!-- /wp:dasform/email-column --><!-- /wp:dasform/email-columns -->'
			. '<!-- wp:dasform/email-divider /--><!-- wp:dasform/email-spacer {"height":40} /--><!-- wp:dasform/email-all-fields /-->'
			. '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"dasform/merge-tag","args":{"tag":"form_title"}}}}} --><p>fallback</p><!-- /wp:paragraph -->'
			. '<!-- wp:html --><script>bad()</script><!-- /wp:html --><!-- /wp:dasform/email -->';
		$html    = ( new EmailRenderer() )->render_content( $content, 'Title', $this->tags( array( 'name' => 'Ada' ) ) );

		self::assertStringContainsString( 'background-color:#123456', $html );
		self::assertMatchesRegularExpression( '/<h2[^>]*style="[^"]*font-size: 24px[^"]*"[^>]*>Hi Ada<\/h2>/', $html );
		self::assertStringContainsString( 'width="30%"', $html );
		self::assertStringContainsString( 'href="https://example.com/7"', $html );
		self::assertStringContainsString( 'height:40px', $html );
		self::assertStringContainsString( '>My form</p>', $html );
		self::assertStringContainsString( 'dasform-fields', $html );
		self::assertStringContainsString( '#f4f4f5', $html );
		self::assertStringNotContainsString( 'red;}', $html );
		self::assertStringNotContainsString( 'bad()', $html );
		self::assertStringNotContainsString( 'fallback', $html );

		$text = EmailRenderer::plain_text( $html );
		self::assertStringContainsString( 'Open (https://example.com/7)', $text );
		self::assertStringContainsString( 'Name: Ada', $text );
		self::assertStringNotContainsString( '@media', $text );
	}

	/**
	 * A form uses its published template, and its message when the template is gone.
	 */
	public function test_template_choice(): void {
		$template = wp_insert_post(
			array(
				'post_type'    => PostTypes::EMAIL,
				'post_title'   => 'Template',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:dasform/email --><!-- wp:paragraph --><p>From template</p><!-- /wp:paragraph --><!-- /wp:dasform/email -->',
			)
		);
		$form     = $this->form_with(
			array(
				'templateId' => $template,
				'message'    => 'From message',
			)
		);

		$this->submit_and_send( $form, array() );
		wp_trash_post( $template );
		$this->submit_and_send( $form, array() );

		// phpcs:disable WordPress.NamingConventions.ValidVariableName -- PHPMailer properties.
		self::assertStringContainsString( 'From template', $this->mailer->outbox[0]->AltBody );
		self::assertStringContainsString( 'From message', $this->mailer->outbox[1]->AltBody );
		// phpcs:enable
	}

	/**
	 * Only form managers can preview and test, and tests go to themselves.
	 */
	public function test_editor_routes(): void {
		$data    = array( 'content' => '<!-- wp:dasform/email --><!-- wp:paragraph --><p>{field:name} {field:other}</p><!-- /wp:paragraph --><!-- /wp:dasform/email -->' );
		$preview = $this->rest( 'POST', '/dasform/v1/emails/preview', $data );
		self::assertStringContainsString( 'Ada Lovelace [other]', $preview->get_data()['html'] );

		wp_get_current_user()->user_email = 'me@example.org';
		self::assertSame( 200, $this->rest( 'POST', '/dasform/v1/emails/test', $data )->get_status() );
		self::assertSame( array( 'me@example.org' ), array_keys( $this->mailer->outbox[0]->getAllRecipientAddresses() ) );

		foreach ( array( '', 'editor' ) as $role ) {
			$this->login( $role );
			self::assertContains( $this->rest( 'POST', '/dasform/v1/emails/preview', $data )->get_status(), array( 401, 403 ) );
			self::assertContains( $this->rest( 'POST', '/dasform/v1/emails/test', $data )->get_status(), array( 401, 403 ) );
		}
		self::assertCount( 1, $this->mailer->outbox );
	}
}
