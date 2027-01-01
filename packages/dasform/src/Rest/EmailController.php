<?php
/**
 * REST routes for the email editor.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Rest;

use DasForm\Capabilities;
use DasForm\Email\EmailRenderer;
use DasForm\Email\Mailer;
use DasForm\Email\MergeTags;
use DasForm\Submissions\Submission;
use DasForm\Submissions\SubmissionValue;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Previews unsaved templates with sample answers, and sends them as a test.
 */
final class EmailController {

	/**
	 * Creates the controller.
	 *
	 * @param EmailRenderer $renderer Renderer.
	 * @param Mailer        $mailer   Mailer.
	 */
	public function __construct(
		private readonly EmailRenderer $renderer,
		private readonly Mailer $mailer,
	) {}

	/**
	 * Registers the routes. Hooked to `rest_api_init`.
	 */
	public function register(): void {
		foreach ( array( 'preview', 'test' ) as $action ) {
			register_rest_route(
				'dasform/v1',
				'/emails/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $action ),
					'permission_callback' => static fn (): bool => current_user_can( Capabilities::MANAGE_FORMS ),
					'args'                => array(
						'content' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				)
			);
		}
	}

	/**
	 * Renders a template.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function preview( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array( 'html' => $this->render( (string) $request['content'] ) ) );
	}

	/**
	 * Sends a template to the current user, and to nobody else.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function test( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$to    = wp_get_current_user()->user_email;
		$error = $this->mailer->deliver( array( $to ), __( 'DasForm test email', 'dasform' ), $this->render( (string) $request['content'] ) );

		return '' === $error
			? new WP_REST_Response( array( 'to' => $to ) )
			: new WP_Error( 'dasform_not_sent', $error, array( 'status' => 500 ) );
	}

	/**
	 * Renders a template with sample answers.
	 *
	 * @param string $content Block markup.
	 */
	private function render( string $content ): string {
		$answers = array(
			'name'    => array( __( 'Name', 'dasform' ), 'text', 'Ada Lovelace' ),
			'email'   => array( __( 'Email', 'dasform' ), 'email', 'ada@example.com' ),
			'message' => array( __( 'Message', 'dasform' ), 'textarea', __( 'This is a sample answer.', 'dasform' ) ),
		);
		$values  = array();

		foreach ( $answers as $name => list( $label, $type, $value ) ) {
			$values[ $name ] = new SubmissionValue( $name, $label, $type, false, $value );
		}

		$submission = new Submission( 1, 0, Submission::UNREAD, home_url( '/' ), gmdate( 'Y-m-d H:i:s' ), $values );

		return $this->renderer->render_content( $content, __( 'Preview', 'dasform' ), new MergeTags( $submission, __( 'Sample form', 'dasform' ), true, true ) );
	}
}
