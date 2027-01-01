<?php
/**
 * Outcome of a submission.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Submissions;

/**
 * What to tell the visitor.
 */
final class SubmissionResult {

	/**
	 * Creates a result.
	 *
	 * @param int                   $status  HTTP status code.
	 * @param string                $message Message about the whole form.
	 * @param array<string, string> $errors  Messages keyed by field name.
	 */
	private function __construct(
		public readonly int $status,
		public readonly string $message = '',
		public readonly array $errors = array(),
	) {}

	/**
	 * The submission was accepted.
	 */
	public static function accepted(): self {
		return new self( 201 );
	}

	/**
	 * The submission was refused.
	 *
	 * @param int                   $status  HTTP status code.
	 * @param string                $message Message about the whole form.
	 * @param array<string, string> $errors  Messages keyed by field name.
	 */
	public static function refused( int $status, string $message, array $errors = array() ): self {
		return new self( $status, $message, $errors );
	}

	/**
	 * Whether the submission was accepted.
	 */
	public function ok(): bool {
		return 201 === $this->status;
	}
}
