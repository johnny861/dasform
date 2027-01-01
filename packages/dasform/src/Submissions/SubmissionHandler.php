<?php
/**
 * Submission processing.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Submissions;

use DasForm\Fields\Field;
use DasForm\Fields\FieldTypes;
use DasForm\Fields\ValidationRule;
use DasForm\Forms\Form;
use DasForm\Logic\FormState;

/**
 * Validates and saves submissions. REST and the plain HTML form both end up here.
 */
final class SubmissionHandler {

	public const MAX_BYTES = 262144;

	/**
	 * Creates the handler.
	 *
	 * @param SubmissionRepository $submissions Submissions.
	 * @param RateLimiter          $limiter     Rate limiter.
	 * @param SpamGuard            $spam        Spam checks.
	 */
	public function __construct(
		private readonly SubmissionRepository $submissions,
		private readonly RateLimiter $limiter,
		private readonly SpamGuard $spam,
	) {}

	/**
	 * Processes a submission.
	 *
	 * @param Form         $form       Form.
	 * @param array<mixed> $input      Raw, unslashed values keyed by field name.
	 * @param array<mixed> $extra      Other unslashed request parameters: spam check fields and `source_url`.
	 */
	public function handle( Form $form, array $input, array $extra = array() ): SubmissionResult {
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;

		if ( $length > self::MAX_BYTES ) {
			return SubmissionResult::refused( 413, __( 'This submission is too large.', 'dasform' ) );
		}

		if ( ! $this->limiter->allow( $form->id ) ) {
			return SubmissionResult::refused( 429, __( 'Too many attempts. Wait a few minutes and try again.', 'dasform' ) );
		}

		$state = FormState::compute( $form->logic(), $this->sanitize( $form, $input ) );
		$spam  = $this->spam->check( $form, $extra );

		if ( is_string( $spam ) ) {
			return SubmissionResult::refused( 422, $spam );
		}

		$errors = $spam ? array() : $this->validate( $form, $state );

		if ( array() !== $errors ) {
			return SubmissionResult::refused( 422, __( 'Check the highlighted fields and try again.', 'dasform' ), $errors );
		}

		$source_url = $extra['source_url'] ?? '';
		$submission = new Submission(
			0,
			$form->id,
			$spam ? Submission::SPAM : Submission::UNREAD,
			$this->clean_url( is_string( $source_url ) ? $source_url : '' ),
			gmdate( 'Y-m-d H:i:s' ),
			array_map(
				static fn ( Field $field ): SubmissionValue => new SubmissionValue( $field->name, $field->label, $field->type, $field->personal, $state->values[ $field->name ] ),
				array_filter( $form->fields, static fn ( Field $field ): bool => $state->visible[ $field->name ] )
			)
		);

		if ( $form->stores_submissions() ) {
			$id = $this->submissions->insert( $submission );

			if ( 0 === $id ) {
				return SubmissionResult::refused( 500, __( 'Your submission could not be saved. Try again later.', 'dasform' ) );
			}

			$submission = $submission->with_id( $id );
		}

		if ( $spam ) {
			// Say nothing, so that bots learn nothing. The submission waits in the Spam list.
			return SubmissionResult::accepted();
		}

		/**
		 * Fires after a submission is accepted. Its ID is 0 when the form does not store submissions.
		 *
		 * @since 0.1.0
		 *
		 * @param Submission $submission Submission.
		 * @param Form       $form       Form.
		 */
		do_action( 'dasform_submission_created', $submission, $form );

		return SubmissionResult::accepted();
	}

	/**
	 * Cleans the values of every field and drops everything else.
	 *
	 * @param Form         $form  Form.
	 * @param array<mixed> $input Raw values.
	 * @return array<string, string|array<string>>
	 */
	public function sanitize( Form $form, array $input ): array {
		$values = array();

		foreach ( $form->fields as $name => $field ) {
			// A visitor can edit a hidden input, so its value comes from the form unless a parameter may set it.
			$fixed           = 'hidden' === $field->type && '' === $field->prefill;
			$raw             = $fixed ? $field->default_value : ( $input[ $name ] ?? '' );
			$values[ $name ] = FieldTypes::get( $field->type )->sanitize( $raw, $field );
		}

		return $values;
	}

	/**
	 * Validates the visible fields.
	 *
	 * @param Form      $form  Form.
	 * @param FormState $state Form state.
	 * @return array<string, string> Messages keyed by field name.
	 */
	private function validate( Form $form, FormState $state ): array {
		$errors = array();

		foreach ( $form->fields as $name => $field ) {
			if ( ! $state->visible[ $name ] ) {
				continue;
			}

			$type  = FieldTypes::get( $field->type );
			$value = $state->values[ $name ];
			$error = $field->required ? $type->validate_required( $value, $field ) : null;

			if ( null === $error && ! $type->is_empty( $value ) ) {
				$error = $type->validate( $value, $field );
				$rule  = ValidationRule::for_field( $field );

				if ( null === $error && null !== $rule && is_string( $value ) && ! ValidationRule::matches( $rule->pattern, $value ) ) {
					$error = $rule->message;
				}
			}

			if ( null !== $error ) {
				$errors[ $name ] = $error;
			}
		}

		/**
		 * Filters the validation errors of a submission.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, string>               $errors Messages keyed by field name.
		 * @param array<string, string|array<string>> $values Clean values. Hidden fields are empty.
		 * @param Form                                $form   Form.
		 */
		return array_map( 'strval', (array) apply_filters( 'dasform_validate_submission', $errors, $state->values, $form ) );
	}

	/**
	 * Removes the query string, which can hold personal data, and rejects other sites.
	 *
	 * @param string $url URL.
	 */
	private function clean_url( string $url ): string {
		$url = (string) strtok( $url, '?#' );

		return str_starts_with( $url, home_url( '/' ) ) ? mb_substr( esc_url_raw( $url ), 0, 2000 ) : '';
	}
}
