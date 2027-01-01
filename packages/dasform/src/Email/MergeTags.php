<?php
/**
 * Merge tags.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Email;

use DasForm\Submissions\Submission;
use DasForm\Submissions\SubmissionValue;

/**
 * Replaces tags such as {field:email} with values from a submission.
 *
 * Each text is scanned once, so a tag typed by a visitor is never replaced.
 */
final class MergeTags {

	/**
	 * General tags. Field tags have the form {field:name}.
	 */
	public const TAGS = array( 'all_fields', 'form_title', 'site_name', 'site_url', 'admin_email', 'submission_id', 'submission_date', 'source_url' );

	/**
	 * Creates the service.
	 *
	 * @param Submission $submission       Submission.
	 * @param string     $form_title       Form title.
	 * @param bool       $include_personal Whether {all_fields} includes fields marked as personal data.
	 * @param bool       $preview          Whether to show the names of missing fields, for template previews.
	 */
	public function __construct(
		private readonly Submission $submission,
		private readonly string $form_title,
		private readonly bool $include_personal = false,
		private readonly bool $preview = false,
	) {}

	/**
	 * Replaces tags in plain text.
	 *
	 * @param string $text Text.
	 */
	public function text( string $text ): string {
		return $this->replace(
			$text,
			fn ( string $tag ): string => 'all_fields' === $tag
				? implode( "\n", array_map( static fn ( SubmissionValue $value ): string => $value->label . ': ' . $value->text(), $this->listed_values() ) )
				: $this->value( $tag )
		);
	}

	/**
	 * Replaces tags in HTML. Values are escaped, and tags in links can only produce safe addresses.
	 *
	 * @param string $html HTML.
	 */
	public function html( string $html ): string {
		$tags = new \WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag() ) {
			foreach ( array( 'href', 'src' ) as $attribute ) {
				$url = $tags->get_attribute( $attribute );

				if ( is_string( $url ) && str_contains( $url, '{' ) ) {
					$tags->set_attribute( $attribute, $this->url( $url ) );
				}
			}
		}

		// A table inside a paragraph is not valid HTML.
		$html = (string) preg_replace( '/<p\b[^>]*>\s*\{all_fields\}\s*<\/p>/', '{all_fields}', $tags->get_updated_html() );

		return $this->replace(
			$html,
			fn ( string $tag ): string => 'all_fields' === $tag ? $this->table() : nl2br( esc_html( $this->value( $tag ) ), false )
		);
	}

	/**
	 * Replaces tags in a URL and removes unsafe protocols and braces.
	 *
	 * @param string $url URL.
	 */
	public function url( string $url ): string {
		return esc_url_raw( trim( $this->text( $url ) ), array( 'http', 'https', 'mailto', 'tel' ) );
	}

	/**
	 * Replaces every known tag. Other text in braces is left alone.
	 *
	 * @param string                   $text   Text.
	 * @param callable(string): string $lookup Returns the replacement of a tag.
	 */
	private function replace( string $text, callable $lookup ): string {
		return (string) preg_replace_callback(
			'/\{(field:[a-z0-9_]+|' . implode( '|', self::TAGS ) . ')\}/',
			static fn ( array $matches ): string => $lookup( $matches[1] ),
			$text
		);
	}

	/**
	 * Returns the plain text of a tag.
	 *
	 * @param string $tag Tag without braces.
	 */
	private function value( string $tag ): string {
		if ( str_starts_with( $tag, 'field:' ) ) {
			$name  = substr( $tag, strlen( 'field:' ) );
			$value = $this->submission->values[ $name ] ?? null;

			return null !== $value ? $value->text() : ( $this->preview ? '[' . $name . ']' : '' );
		}

		return match ( $tag ) {
			'form_title'      => $this->form_title,
			'site_name'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_url'        => home_url( '/' ),
			'admin_email'     => (string) get_option( 'admin_email' ),
			'submission_id'   => $this->submission->id > 0 ? (string) $this->submission->id : '',
			'submission_date' => $this->submission->local_date(),
			'source_url'      => $this->submission->source_url,
			default           => '',
		};
	}

	/**
	 * Returns the values {all_fields} shows.
	 *
	 * @return list<SubmissionValue>
	 */
	private function listed_values(): array {
		return array_values(
			array_filter(
				$this->submission->values,
				fn ( SubmissionValue $value ): bool => '' !== $value->text() && ( $this->include_personal || ! $value->personal )
			)
		);
	}

	/**
	 * Returns the {all_fields} table.
	 */
	private function table(): string {
		$rows = '';

		foreach ( $this->listed_values() as $value ) {
			$rows .= '<tr><th class="dasform-label" align="left" valign="top">' . esc_html( $value->label ) . '</th>'
				. '<td class="dasform-value" align="left" valign="top">' . nl2br( esc_html( $value->text() ), false ) . '</td></tr>';
		}

		return '' === $rows ? '' : '<table class="dasform-fields" width="100%" cellpadding="0" cellspacing="0" border="0">' . $rows . '</table>';
	}
}
