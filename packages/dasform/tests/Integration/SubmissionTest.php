<?php
/**
 * Submission tests.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Tests\Integration;

use DasForm\Admin\CsvExporter;
use DasForm\Database\Schema;
use DasForm\Forms\Form;
use DasForm\Forms\FormRepository;
use DasForm\Privacy\PersonalData;
use DasForm\Submissions\Retention;
use DasForm\Submissions\SpamGuard;
use DasForm\Submissions\Submission;
use DasForm\Submissions\SubmissionQuery;
use DasForm\Submissions\SubmissionRepository;
use DasForm\Submissions\SubmissionValue;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers submitting, listing, exporting and deleting.
 */
final class SubmissionTest extends IntegrationTestCase {

	/**
	 * Returns a form's submissions.
	 *
	 * @param Form   $form   Form.
	 * @param string $status Status, or ''.
	 * @return list<Submission>
	 */
	private function stored( Form $form, string $status = '' ): array {
		return ( new SubmissionRepository() )->query( new SubmissionQuery( form_id: $form->id, status: $status ) );
	}

	/**
	 * Saves a submission directly.
	 *
	 * @param Form                  $form   Form.
	 * @param array<string, string> $values Values.
	 * @param int                   $age    Age in days.
	 * @param string                $status Status.
	 */
	private function insert( Form $form, array $values, int $age = 0, string $status = Submission::UNREAD ): int {
		$rows = array();
		foreach ( $values as $name => $value ) {
			$field         = $form->fields[ $name ];
			$rows[ $name ] = new SubmissionValue( $name, $field->label, $field->type, $field->personal, $value );
		}

		return ( new SubmissionRepository() )->insert(
			new Submission( 0, $form->id, $status, '', gmdate( 'Y-m-d H:i:s', time() - $age * DAY_IN_SECONDS ), $rows )
		);
	}

	/**
	 * A visitor's submission is cleaned and stored, and unknown keys are dropped.
	 */
	public function test_submit_stores_clean_values(): void {
		$form = $this->form(
			$this->field( 'text', 'name', array( 'required' => true ) )
			. $this->field( 'textarea', 'message' )
			. $this->field( 'checkbox', 'topics', array( 'options' => array( array( 'label' => 'A', 'value' => 'a' ), array( 'label' => 'B', 'value' => 'b' ) ) ) ) // phpcs:ignore WordPress.Arrays
			. $this->field( 'address', 'home' )
			. $this->field( 'hidden', 'tag', array( 'defaultValue' => 'contact' ) )
		);

		$this->login( '' );
		$response = $this->submit(
			$form,
			array(
				'name'    => " O'Brien \\ <script>alert(1)</script>",
				'message' => "One\nTwo",
				'topics'  => array( 'a', 'b', 'a' ),
				'home'    => array(
					'line1' => '1 Main St',
					'city'  => 'Town',
					'evil'  => 'x',
				),
				'tag'     => 'forged',
				'unknown' => 'x',
			)
		);

		self::assertSame( 201, $response->get_status() );
		$values = $this->stored( $form )[0]->values;
		self::assertSame( array( 'name', 'message', 'topics', 'home', 'tag' ), array_keys( $values ) );
		self::assertSame( "O'Brien \\", $values['name']->value );
		self::assertSame( "One\nTwo", $values['message']->value );
		self::assertSame( array( 'a', 'b' ), $values['topics']->value );
		self::assertSame( '1 Main St, Town', $values['home']->text() );
		self::assertSame( 'contact', $values['tag']->value );
	}

	/**
	 * Invalid values.
	 *
	 * @return array<string, array{string, array<string, mixed>, mixed}>
	 */
	public static function invalid_values(): array {
		$options = array( 'options' => array( array( 'label' => 'A', 'value' => 'a' ) ) ); // phpcs:ignore WordPress.Arrays

		return array(
			'required text'     => array( 'text', array( 'required' => true ), '  ' ),
			'required checkbox' => array( 'checkbox', array( 'required' => true ) + $options, array() ),
			'part of address'   => array( 'address', array( 'required' => true ), array( 'line1' => 'x' ) ),
			'long text'         => array( 'text', array( 'maxLength' => 3 ), 'abcd' ),
			'short text'        => array( 'text', array( 'minLength' => 3 ), 'ab' ),
			'email'             => array( 'email', array(), 'nope' ),
			'phone'             => array( 'phone', array(), 'call me' ),
			'email preset'      => array( 'text', array( 'validation' => array( 'type' => 'email' ) ), 'nope' ),
			'phone preset'      => array( 'phone', array( 'validation' => array( 'type' => 'phone_us' ) ), '555-0123' ),
			'custom pattern'    => array( 'text', array( 'validation' => array( 'type' => 'custom', 'pattern' => '\\d{5}' ) ), '1234' ), // phpcs:ignore WordPress.Arrays
			'type and pattern'  => array( 'email', array( 'validation' => array( 'type' => 'custom', 'pattern' => '.+' ) ), 'nope' ), // phpcs:ignore WordPress.Arrays
			'number'            => array( 'number', array(), '1e999' ),
			'number too small'  => array( 'number', array( 'min' => 0 ), '-1' ),
			'number too large'  => array( 'number', array( 'max' => 5 ), '6' ),
			'select'            => array( 'select', $options, 'b' ),
			'radio'             => array( 'radio', $options, 'b' ),
			'checkbox'          => array( 'checkbox', $options, array( 'a', 'b' ) ),
			'impossible date'   => array( 'date', array(), '2026-02-30' ),
			'early date'        => array( 'date', array( 'min' => '2026-01-01' ), '2025-12-31' ),
			'time'              => array( 'time', array(), '25:00' ),
			'array for text'    => array( 'text', array( 'required' => true ), array( 'x' ) ),
		);
	}

	/**
	 * Invalid values are refused with a message for the field.
	 *
	 * @param string               $type       Field type ID.
	 * @param array<string, mixed> $attributes Attributes.
	 * @param mixed                $value      Submitted value.
	 */
	#[DataProvider( 'invalid_values' )]
	public function test_invalid_values( string $type, array $attributes, mixed $value ): void {
		$form     = $this->form( $this->field( $type, 'field', $attributes ) );
		$response = $this->submit( $form, array( 'field' => $value ) );

		self::assertSame( 422, $response->get_status() );
		self::assertNotEmpty( ( (array) $response->get_data()['data']['errors'] )['field'] );
		self::assertSame( array(), $this->stored( $form ) );
	}

	/**
	 * A rule accepts matching and empty answers, and shows its own message for others.
	 */
	public function test_validation_rule(): void {
		$rule = array(
			'type'    => 'custom',
			'pattern' => '[A-Z]{2}\\d{4}',
			'message' => 'Use a code such as AB1234.',
		);
		$form = $this->form( $this->field( 'text', 'code', array( 'validation' => $rule ) ) );

		self::assertSame( 201, $this->submit( $form, array( 'code' => 'AB1234' ) )->get_status() );
		self::assertSame( 201, $this->submit( $form, array( 'code' => '' ) )->get_status() );

		$errors = (array) $this->submit( $form, array( 'code' => 'nope' ) )->get_data()['data']['errors'];
		self::assertSame( 'Use a code such as AB1234.', $errors['code'] );
	}

	/**
	 * Optional fields can be left empty.
	 */
	public function test_optional_fields(): void {
		$form = $this->form( $this->field( 'email', 'email' ) . $this->field( 'date', 'date' ) . $this->field( 'address', 'home' ) );
		self::assertSame( 201, $this->submit( $form, array() )->get_status() );
	}

	/**
	 * Drafts and missing forms cannot be submitted.
	 */
	public function test_unpublished_form(): void {
		$form = $this->form( $this->field( 'text', 'name' ), array(), 'draft' );
		self::assertSame( 404, $this->submit( $form, array() )->get_status() );
	}

	/**
	 * Without storage, hooks still get the values but the database does not.
	 */
	public function test_send_without_storing(): void {
		global $wpdb;

		$form  = $this->form( $this->field( 'text', 'name' ), array( 'storeSubmissions' => false ) );
		$heard = null;
		add_action(
			'dasform_submission_created',
			static function ( Submission $submission ) use ( &$heard ): void {
				$heard = $submission;
			}
		);

		self::assertSame( 201, $this->submit( $form, array( 'name' => 'Unstored value' ) )->get_status() );
		self::assertInstanceOf( Submission::class, $heard );
		self::assertSame( 0, $heard->id );
		self::assertSame( 'Unstored value', $heard->values['name']->value );
		self::assertSame( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE field_value = %s', Schema::table( Schema::SUBMISSION_META ), 'Unstored value' ) ) );
	}

	/**
	 * Too many attempts and oversized requests are refused.
	 */
	public function test_limits(): void {
		$form = $this->form( $this->field( 'text', 'name' ) );

		$_SERVER['CONTENT_LENGTH'] = '300000';
		self::assertSame( 413, $this->submit( $form, array() )->get_status() );
		unset( $_SERVER['CONTENT_LENGTH'] );

		add_filter( 'dasform_rate_limit', static fn (): int => 2 );
		self::assertSame( 201, $this->submit( $form, array() )->get_status() );
		self::assertSame( 201, $this->submit( $form, array() )->get_status() );
		self::assertSame( 429, $this->submit( $form, array() )->get_status() );
	}

	/**
	 * The admin routes list, search, update and delete.
	 */
	public function test_admin_routes(): void {
		$form = $this->form( $this->field( 'text', 'name' ) );
		$ids  = array( $this->insert( $form, array( 'name' => 'Ada 100%' ) ), $this->insert( $form, array( 'name' => 'Grace' ) ) );

		$list = $this->rest( 'GET', '/dasform/v1/submissions', array( 'form_id' => $form->id, 'per_page' => 1 ) ); // phpcs:ignore WordPress.Arrays
		self::assertSame( '2', $list->get_headers()['X-WP-Total'] );
		self::assertSame( $ids[1], $list->get_data()[0]['id'] );

		$search = $this->rest( 'GET', '/dasform/v1/submissions', array( 'search' => '0%' ) );
		self::assertSame( array( $ids[0] ), array_column( $search->get_data(), 'id' ) );

		$route = '/dasform/v1/submissions/' . $ids[0];
		self::assertSame( 'spam', $this->rest( 'PUT', $route, array( 'status' => 'spam' ) )->get_data()['status'] );
		self::assertSame( 400, $this->rest( 'PUT', $route, array( 'status' => 'bogus' ) )->get_status() );
		self::assertCount( 1, $this->stored( $form ) );

		self::assertSame( 200, $this->rest( 'DELETE', $route )->get_status() );
		self::assertSame( 404, $this->rest( 'GET', $route )->get_status() );
	}

	/**
	 * Submissions need a capability.
	 */
	public function test_admin_routes_are_protected(): void {
		$form  = $this->form( $this->field( 'text', 'name' ) );
		$route = '/dasform/v1/submissions/' . $this->insert( $form, array( 'name' => 'Ada' ) );

		foreach ( array( '', 'editor' ) as $role ) {
			$this->login( $role );
			self::assertContains( $this->rest( 'GET', '/dasform/v1/submissions' )->get_status(), array( 401, 403 ) );
			self::assertContains( $this->rest( 'GET', $route )->get_status(), array( 401, 403 ) );
			self::assertContains( $this->rest( 'PUT', $route, array( 'status' => 'read' ) )->get_status(), array( 401, 403 ) );
			self::assertContains( $this->rest( 'DELETE', $route )->get_status(), array( 401, 403 ) );
		}

		wp_get_current_user()->add_cap( 'dasform_view_submissions' );
		self::assertSame( 200, $this->rest( 'GET', $route )->get_status() );
		self::assertSame( 403, $this->rest( 'DELETE', $route )->get_status() );
	}

	/**
	 * The cleanup removes only what has expired.
	 */
	public function test_retention(): void {
		$keep   = $this->form( $this->field( 'text', 'name' ) );
		$expire = $this->form( $this->field( 'text', 'name' ), array( 'retentionDays' => 30 ) );

		$this->insert( $keep, array( 'name' => 'old' ), 400 );
		$this->insert( $keep, array( 'name' => 'old spam' ), 31, Submission::SPAM );
		$this->insert( $keep, array( 'name' => 'new spam' ), 29, Submission::SPAM );
		$this->insert( $expire, array( 'name' => 'old' ), 31 );
		$this->insert( $expire, array( 'name' => 'new' ), 29 );

		self::assertSame( 2, ( new Retention( new FormRepository(), new SubmissionRepository() ) )->purge() );
		self::assertCount( 1, $this->stored( $keep ) );
		self::assertCount( 1, $this->stored( $keep, Submission::SPAM ) );
		self::assertSame( 'new', $this->stored( $expire )[0]->values['name']->value );
	}

	/**
	 * Submissions survive trashing the form and go when it is deleted.
	 */
	public function test_deleting_a_form(): void {
		$form = $this->form( $this->field( 'text', 'name' ) );
		$this->insert( $form, array( 'name' => 'Ada' ) );

		wp_trash_post( $form->id );
		self::assertCount( 1, $this->stored( $form ) );

		wp_delete_post( $form->id, true );
		self::assertCount( 0, $this->stored( $form ) );
	}

	/**
	 * The CSV leaves out personal data by default and cannot run formulas.
	 */
	public function test_csv(): void {
		$form = $this->form( $this->field( 'text', 'note' ) . $this->field( 'text', 'secret', array( 'isPersonal' => true ) ) );
		$this->insert(
			$form,
			array(
				'note'   => '=HYPERLINK("x")',
				'secret' => 'hush',
			)
		);
		$exporter = new CsvExporter( new FormRepository(), new SubmissionRepository() );

		$csv = array();
		foreach ( array( false, true ) as $personal ) {
			$stream = fopen( 'php://memory', 'w+' );
			self::assertIsResource( $stream );
			$exporter->write( $stream, $form->id, $personal );
			rewind( $stream );
			$csv[] = (string) stream_get_contents( $stream );
		}

		self::assertStringContainsString( "\"'=HYPERLINK(\"\"x\"\")\"", $csv[0] );
		self::assertStringNotContainsString( 'Secret', $csv[0] );
		self::assertStringNotContainsString( 'hush', $csv[0] );
		self::assertStringContainsString( 'hush', $csv[1] );
	}

	/**
	 * The privacy tools find a person by email address.
	 */
	public function test_privacy_tools(): void {
		$form = $this->form( $this->field( 'email', 'email' ) );
		$this->insert( $form, array( 'email' => 'ada@privacy.test' ) );
		$this->insert( $form, array( 'email' => 'grace@privacy.test' ) );
		$privacy = new PersonalData( new SubmissionRepository() );

		self::assertNotFalse( has_filter( 'wp_privacy_personal_data_exporters' ) );
		self::assertCount( 1, $privacy->export( 'ada@privacy.test' )['data'] );
		self::assertTrue( $privacy->erase( 'ada@privacy.test' )['items_removed'] );
		self::assertCount( 0, $privacy->export( 'ada@privacy.test' )['data'] );
		self::assertCount( 1, $this->stored( $form ) );
	}

	/**
	 * Hidden fields are neither required nor stored, and calculations come from the server.
	 */
	public function test_conditions_and_calculations(): void {
		$form = $this->form(
			$this->field( 'number', 'qty' )
			. $this->field( 'calculation', 'total', array( 'formula' => '{qty} * 2.5' ) )
			. $this->field(
				'text',
				'reason',
				array(
					'required'   => true,
					'conditions' => array(
						'action' => 'show',
						'match'  => 'all',
						'rules'  => array(
							array(
								'field'    => 'total',
								'operator' => 'gt',
								'value'    => '10',
							),
						),
					),
				)
			)
		);

		$low = array(
			'qty'    => '2',
			'total'  => '999',
			'reason' => 'sneaky',
		);
		self::assertSame( 201, $this->submit( $form, $low )->get_status() );
		$values = $this->stored( $form )[0]->values;
		self::assertSame( '5.00', $values['total']->value );
		self::assertArrayNotHasKey( 'reason', $values );

		$high = $this->submit( $form, array( 'qty' => '5' ) );
		self::assertSame( 422, $high->get_status() );
		self::assertSame( array( 'reason' ), array_keys( (array) $high->get_data()['data']['errors'] ) );
	}

	/**
	 * Spam is stored as spam, looks accepted, and does not reach other plugins.
	 */
	public function test_honeypot(): void {
		$form = $this->form( $this->field( 'text', 'name' ) );
		$ran  = did_action( 'dasform_submission_created' );

		self::assertSame( 201, $this->submit( $form, array( 'name' => 'Bot' ), array( SpamGuard::HONEYPOT => 'x' ) )->get_status() );
		self::assertCount( 0, $this->stored( $form ) );
		self::assertCount( 1, $this->stored( $form, Submission::SPAM ) );
		self::assertSame( $ran, did_action( 'dasform_submission_created' ) );
	}

	/**
	 * A missing, forged, borrowed or too recent token is refused with a message.
	 */
	public function test_time_trap(): void {
		$form  = $this->form( $this->field( 'text', 'name' ) );
		$other = $this->form( $this->field( 'text', 'name' ) );

		$bad = array( '', ( time() - 60 ) . '.forged', SpamGuard::token( $other->id, time() - 60 ), SpamGuard::token( $form->id ) );
		foreach ( $bad as $token ) {
			self::assertSame( 422, $this->submit( $form, array(), array( SpamGuard::TOKEN => $token ) )->get_status() );
		}

		// Every hash must work, including those that look like an exponent, such as 5e12.
		add_filter( 'dasform_rate_limit', '__return_zero' );
		for ( $age = 60; $age < 260; $age++ ) {
			self::assertFalse( ( new SpamGuard() )->check( $form, array( SpamGuard::TOKEN => SpamGuard::token( $form->id, time() - $age ) ) ) );
		}
	}

	/**
	 * CAPTCHA providers can refuse a submission or mark it as spam.
	 */
	public function test_spam_check_filter(): void {
		$form = $this->form( $this->field( 'text', 'name' ) );

		add_filter( 'dasform_spam_check', static fn ( bool|string $result, Form $checked, array $extra ): bool|string => $extra['captcha'] ?? 'Solve the puzzle.', 10, 3 );
		$refused = $this->submit( $form, array() );
		self::assertSame( 422, $refused->get_status() );
		self::assertSame( 'Solve the puzzle.', $refused->get_data()['message'] );

		$this->submit( $form, array(), array( 'captcha' => true ) );
		self::assertCount( 1, $this->stored( $form, Submission::SPAM ) );
	}
}
