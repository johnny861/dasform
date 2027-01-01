<?php
/**
 * Email sending.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Email;

use DasForm\Forms\Form;
use DasForm\Submissions\Submission;
use PHPMailer\PHPMailer\PHPMailer;
use WP_Error;

/**
 * Builds a notification and sends it with wp_mail().
 */
final class Mailer {

	/**
	 * Creates the mailer.
	 *
	 * @param EmailRenderer $renderer Renderer.
	 * @param EmailLog      $log      Delivery log.
	 */
	public function __construct(
		private readonly EmailRenderer $renderer,
		private readonly EmailLog $log,
	) {}

	/**
	 * Sends a notification and logs the result.
	 *
	 * @param Notification $notification Notification.
	 * @param Submission   $submission   Submission.
	 * @param Form         $form         Form.
	 * @param int          $attempt      Attempt number.
	 * @return bool False when another attempt could succeed.
	 */
	public function send( Notification $notification, Submission $submission, Form $form, int $attempt = 1 ): bool {
		$tags       = new MergeTags( $submission, $form->title, $notification->include_personal );
		$recipients = array();

		// Split before replacing tags, so that one answer cannot add several recipients.
		foreach ( explode( ',', $notification->to ) as $recipient ) {
			$recipients[] = trim( $tags->text( $recipient ) );
		}

		$recipients = array_values( array_unique( array_filter( $recipients, static fn ( string $address ): bool => false !== is_email( $address ) ) ) );

		if ( array() === $recipients ) {
			$this->log->add( $form->id, $submission->id, $notification->name, array(), $attempt, __( 'There is no valid recipient.', 'dasform' ) );
			return true;
		}

		$subject = $this->line( $tags->text( $notification->subject ) );
		$subject = '' !== $subject ? $subject : $this->line( $form->title );
		$error   = $this->deliver( $recipients, $subject, $this->renderer->render( $notification->template_id, $notification->message, $subject, $tags ), $this->headers( $notification, $tags ) );

		$this->log->add( $form->id, $submission->id, $notification->name, $recipients, $attempt, $error );

		return '' === $error;
	}

	/**
	 * Sends an HTML email with a plain text version.
	 *
	 * @param list<string> $to      Recipients.
	 * @param string       $subject Subject.
	 * @param string       $html    HTML document.
	 * @param list<string> $headers More headers.
	 * @return string Error, or '' when the email was sent.
	 */
	public function deliver( array $to, string $subject, string $html, array $headers = array() ): string {
		$error    = '';
		$on_error = static function ( WP_Error $failure ) use ( &$error ): void {
			$error = $failure->get_error_message();
		};
		$add_text = static function ( PHPMailer $phpmailer ) use ( $html ): void {
			$phpmailer->AltBody = EmailRenderer::plain_text( $html ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- PHPMailer property.
		};

		add_action( 'wp_mail_failed', $on_error );
		add_action( 'phpmailer_init', $add_text );

		try {
			$sent = wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8', ...$headers ) );
		} catch ( \Throwable $exception ) {
			$sent  = false;
			$error = $exception->getMessage();
		} finally {
			remove_action( 'wp_mail_failed', $on_error );
			remove_action( 'phpmailer_init', $add_text );
		}

		if ( $sent ) {
			return '';
		}

		return '' !== $error ? $error : __( 'The email could not be sent.', 'dasform' );
	}

	/**
	 * Builds the sender and reply headers. Invalid addresses are left out.
	 *
	 * @param Notification $notification Notification.
	 * @param MergeTags    $tags         Merge tags.
	 * @return list<string>
	 */
	private function headers( Notification $notification, MergeTags $tags ): array {
		$headers    = array();
		$reply_to   = trim( $tags->text( $notification->reply_to ) );
		$from_email = $this->line( $notification->from_email );

		if ( false !== is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		// The sender takes no merge tags: mail servers reject addresses from domains they do not serve.
		if ( false !== is_email( $from_email ) ) {
			$name      = str_replace( array( '"', '<', '>' ), '', $this->line( $notification->from_name ) );
			$headers[] = 'From: ' . ( '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . ' <' . $from_email . '>';
		}

		return $headers;
	}

	/**
	 * Puts text on one line, so that it cannot add headers.
	 *
	 * @param string $text Text.
	 */
	private function line( string $text ): string {
		return trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text ) );
	}
}
