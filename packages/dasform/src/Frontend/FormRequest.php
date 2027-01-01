<?php
/**
 * Plain HTML submissions.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Frontend;

use DasForm\Forms\Confirmation;
use DasForm\Forms\FormRepository;
use DasForm\Submissions\SubmissionHandler;
use DasForm\Submissions\SubmissionResult;

/**
 * Handles forms sent without JavaScript. They post to the page they are on.
 */
final class FormRequest {

	public const FIELD = 'dasform_form';
	public const SENT  = 'dasform_sent';

	/**
	 * Form that was refused, if any.
	 *
	 * @var int
	 */
	private int $form_id = 0;

	/**
	 * Why it was refused.
	 *
	 * @var SubmissionResult|null
	 */
	private ?SubmissionResult $result = null;

	/**
	 * What the visitor entered.
	 *
	 * @var array<string, string|array<string>>
	 */
	private array $input = array();

	/**
	 * Creates the service.
	 *
	 * @param FormRepository    $forms   Forms.
	 * @param SubmissionHandler $handler Submission handler.
	 */
	public function __construct(
		private readonly FormRepository $forms,
		private readonly SubmissionHandler $handler,
	) {}

	/**
	 * Processes a posted form. Hooked to `template_redirect`.
	 */
	public function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Public form. The handler checks for spam and cleans the values.
		$form = isset( $_POST[ self::FIELD ] ) ? $this->forms->find_published( absint( $_POST[ self::FIELD ] ) ) : null;

		if ( null === $form ) {
			return;
		}

		$input = isset( $_POST['dasform'] ) ? (array) wp_unslash( $_POST['dasform'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$extra = wp_unslash( $_POST );
		// phpcs:enable

		$path                = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$origin              = wp_parse_url( home_url() );
		$extra['source_url'] = ( $origin['scheme'] ?? 'http' ) . '://' . ( $origin['host'] ?? '' ) . ( isset( $origin['port'] ) ? ':' . $origin['port'] : '' ) . $path;
		$result              = $this->handler->handle( $form, $input, $extra );

		if ( $result->ok() ) {
			$redirect = Confirmation::for_form( $form )->redirect;

			if ( '' !== $redirect ) {
				// phpcs:ignore WordPress.Security.SafeRedirect -- The form's owner chose this address.
				wp_redirect( $redirect, 303 );
			} else {
				wp_safe_redirect( add_query_arg( self::SENT, $form->id, $path ) . '#dasform-' . $form->id, 303 );
			}

			exit;
		}

		$this->form_id = $form->id;
		$this->result  = $result;
		$this->input   = $this->handler->sanitize( $form, $input );
		status_header( $result->status );
		nocache_headers();
	}

	/**
	 * Whether the page follows a successful submission.
	 *
	 * @param int $form_id Form ID.
	 */
	public function was_sent( int $form_id ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses which message to show.
		return isset( $_GET[ self::SENT ] ) && absint( $_GET[ self::SENT ] ) === $form_id && null === $this->result;
	}

	/**
	 * Returns why a form was refused.
	 *
	 * @param int $form_id Form ID.
	 */
	public function result( int $form_id ): ?SubmissionResult {
		return $form_id === $this->form_id ? $this->result : null;
	}

	/**
	 * Returns what the visitor entered.
	 *
	 * @param int $form_id Form ID.
	 * @return array<string, string|array<string>>|null
	 */
	public function input( int $form_id ): ?array {
		return $form_id === $this->form_id ? $this->input : null;
	}
}
