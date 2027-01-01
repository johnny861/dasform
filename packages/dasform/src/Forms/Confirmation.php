<?php
/**
 * Form confirmation.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Forms;

/**
 * What happens after a form is sent: a message, or a move to another page.
 */
final class Confirmation {

	/**
	 * Creates a confirmation.
	 *
	 * @param string $message  Safe HTML.
	 * @param string $redirect URL, or '' to show the message.
	 */
	private function __construct(
		public readonly string $message,
		public readonly string $redirect,
	) {}

	/**
	 * Reads a form's confirmation. An unusable page or URL falls back to the message.
	 *
	 * @param Form $form Form.
	 */
	public static function for_form( Form $form ): self {
		$settings = $form->settings()['confirmation'] ?? array();
		$settings = is_array( $settings ) ? $settings : array();
		$message  = is_string( $settings['message'] ?? null ) ? trim( $settings['message'] ) : '';
		$redirect = match ( $settings['type'] ?? 'message' ) {
			'redirect' => esc_url_raw( is_string( $settings['url'] ?? null ) ? $settings['url'] : '', array( 'http', 'https' ) ),
			'page'     => 'publish' === get_post_status( (int) ( $settings['pageId'] ?? 0 ) ) ? (string) get_permalink( (int) $settings['pageId'] ) : '',
			default    => '',
		};

		return new self(
			wpautop( wp_kses_post( '' !== $message ? $message : __( 'Thank you. Your submission has been received.', 'dasform' ) ) ),
			$redirect
		);
	}
}
