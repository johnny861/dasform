<?php
/**
 * Submission filters.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Submissions;

/**
 * Filters and paging for listing submissions.
 */
final class SubmissionQuery {

	/**
	 * Creates a query.
	 *
	 * @param int    $form_id  Form ID, or 0 for all.
	 * @param string $status   Status, or '' for everything except spam and trash.
	 * @param string $search   Text to find in the values.
	 * @param int    $page     Page number, from 1.
	 * @param int    $per_page Page size.
	 * @param bool   $ascending Oldest first.
	 * @param int    $after_id Only rows with a higher ID. Used to walk through everything in batches.
	 */
	public function __construct(
		public readonly int $form_id = 0,
		public readonly string $status = '',
		public readonly string $search = '',
		public readonly int $page = 1,
		public readonly int $per_page = 20,
		public readonly bool $ascending = false,
		public readonly int $after_id = 0,
	) {}
}
