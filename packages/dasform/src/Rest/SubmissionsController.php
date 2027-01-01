<?php
/**
 * Admin REST routes for submissions.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Rest;

use DasForm\Capabilities;
use DasForm\Submissions\Submission;
use DasForm\Submissions\SubmissionQuery;
use DasForm\Submissions\SubmissionRepository;
use DasForm\Submissions\SubmissionValue;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Lists, reads, updates and deletes submissions.
 */
final class SubmissionsController {

	/**
	 * Creates the controller.
	 *
	 * @param SubmissionRepository $submissions Submissions.
	 */
	public function __construct( private readonly SubmissionRepository $submissions ) {}

	/**
	 * Registers the routes. Hooked to `rest_api_init`.
	 */
	public function register(): void {
		$view   = static fn (): bool => current_user_can( Capabilities::VIEW_SUBMISSIONS );
		$manage = static fn (): bool => current_user_can( Capabilities::MANAGE_SUBMISSIONS );
		$id     = array(
			'id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);

		register_rest_route(
			'dasform/v1',
			'/submissions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $view,
				'args'                => array(
					'form_id'  => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'status'   => array(
						'type'    => 'string',
						'default' => '',
						'enum'    => array( '', ...Submission::STATUSES ),
					),
					'search'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'default' => 20,
						'minimum' => 1,
						'maximum' => 100,
					),
				),
			)
		);

		register_rest_route(
			'dasform/v1',
			'/submissions/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => $view,
					'args'                => $id,
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => $manage,
					'args'                => $id + array(
						'status' => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => Submission::STATUSES,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => $manage,
					'args'                => $id,
				),
			)
		);
	}

	/**
	 * Lists submissions.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function index( WP_REST_Request $request ): WP_REST_Response {
		$query = new SubmissionQuery(
			form_id: (int) $request['form_id'],
			status: (string) $request['status'],
			search: (string) $request['search'],
			page: (int) $request['page'],
			per_page: (int) $request['per_page'],
		);
		$total = $this->submissions->count( $query );

		$response = new WP_REST_Response( array_map( array( $this, 'prepare' ), $this->submissions->query( $query ) ) );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) ceil( $total / $query->per_page ) );

		return $response;
	}

	/**
	 * Reads one submission.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$submission = $this->submissions->find( (int) $request['id'] );

		return null === $submission ? $this->not_found() : new WP_REST_Response( $this->prepare( $submission ) );
	}

	/**
	 * Changes a submission's status.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$this->submissions->set_status( array( (int) $request['id'] ), (string) $request['status'] );

		return $this->show( $request );
	}

	/**
	 * Deletes a submission permanently.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 */
	public function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['id'];

		if ( null === $this->submissions->find( $id ) ) {
			return $this->not_found();
		}

		$this->submissions->delete( array( $id ) );

		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * Shapes a submission for output.
	 *
	 * @param Submission $submission Submission.
	 * @return array<string, mixed>
	 */
	private function prepare( Submission $submission ): array {
		return array(
			'id'         => $submission->id,
			'form_id'    => $submission->form_id,
			'status'     => $submission->status,
			'source_url' => $submission->source_url,
			'created_at' => mysql_to_rfc3339( $submission->created_at ) . 'Z',
			'values'     => array_values(
				array_map(
					static fn ( SubmissionValue $value ): array => array(
						'name'     => $value->name,
						'label'    => $value->label,
						'type'     => $value->type,
						'personal' => $value->personal,
						'value'    => $value->value,
					),
					$submission->values
				)
			),
		);
	}

	/**
	 * Returns the error for a missing submission.
	 */
	private function not_found(): WP_Error {
		return new WP_Error( 'dasform_not_found', __( 'Submission not found.', 'dasform' ), array( 'status' => 404 ) );
	}
}
