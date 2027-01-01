<?php
/**
 * Public REST routes.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Rest;

use DasForm\Forms\Confirmation;
use DasForm\Forms\FormRepository;
use DasForm\Submissions\SubmissionHandler;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Accepts submissions, and lists forms for the embed block.
 */
final class SubmitController {

	/**
	 * Creates the controller.
	 *
	 * @param FormRepository    $forms   Forms.
	 * @param SubmissionHandler $handler Submission handler.
	 */
	public function __construct(
		private readonly FormRepository $forms,
		private readonly SubmissionHandler $handler,
	) {}

	/**
	 * Registers the routes. Hooked to `rest_api_init`.
	 */
	public function register(): void {
		register_rest_route(
			'dasform/v1',
			'/forms',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'forms' ),
				'permission_callback' => static fn (): bool => current_user_can( 'edit_posts' ),
			)
		);

		register_rest_route(
			'dasform/v1',
			'/forms/(?P<id>\d+)/submissions',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit' ),
				// Anonymous visitors submit forms. The handler applies the size limit, rate limit and validation.
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'         => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'dasform'    => array(
						'type'    => 'object',
						'default' => array(),
					),
					'source_url' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Lists published forms by ID and title.
	 */
	public function forms(): WP_REST_Response {
		$published = array_filter( $this->forms->all(), static fn ( WP_Post $post ): bool => 'publish' === $post->post_status );

		return new WP_REST_Response(
			array_map(
				static fn ( WP_Post $post ): array => array(
					'id'    => $post->ID,
					'title' => $post->post_title,
				),
				array_values( $published )
			)
		);
	}

	/**
	 * Accepts a submission.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function submit( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$form = $this->forms->find_published( (int) $request['id'] );

		if ( null === $form ) {
			return new WP_Error( 'dasform_not_found', __( 'This form is not available.', 'dasform' ), array( 'status' => 404 ) );
		}

		$result = $this->handler->handle( $form, (array) $request['dasform'], (array) $request->get_params() );

		if ( ! $result->ok() ) {
			return new WP_Error(
				'dasform_refused',
				$result->message,
				array(
					'status' => $result->status,
					'errors' => (object) $result->errors,
				)
			);
		}

		$confirmation = Confirmation::for_form( $form );

		return new WP_REST_Response(
			array(
				'message'  => $confirmation->message,
				'redirect' => $confirmation->redirect,
			),
			201
		);
	}
}
