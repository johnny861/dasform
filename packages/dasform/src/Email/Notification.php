<?php
/**
 * Notification settings.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Email;

use DasForm\Forms\Form;

/**
 * One email a form sends, as saved on the form block.
 */
final class Notification {

	/**
	 * Creates a notification.
	 *
	 * @param string       $id               Unique ID within the form.
	 * @param string       $name             Name shown in the logs.
	 * @param bool         $enabled          Whether to send it.
	 * @param string       $to               Recipients separated by commas. Accepts merge tags.
	 * @param string       $reply_to         Reply address. Accepts merge tags.
	 * @param string       $from_name        Sender name, or '' for the site's default.
	 * @param string       $from_email       Sender address, or '' for the site's default.
	 * @param string       $subject          Subject. Accepts merge tags.
	 * @param int          $template_id      Email template, or 0 to use the message.
	 * @param string       $message          Message. Accepts merge tags.
	 * @param bool         $include_personal Whether {all_fields} includes fields marked as personal data.
	 * @param array<mixed> $conditions       When to send it.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly bool $enabled,
		public readonly string $to,
		public readonly string $reply_to,
		public readonly string $from_name,
		public readonly string $from_email,
		public readonly string $subject,
		public readonly int $template_id,
		public readonly string $message,
		public readonly bool $include_personal,
		public readonly array $conditions,
	) {}

	/**
	 * Reads a form's notifications.
	 *
	 * @param Form $form Form.
	 * @return array<string, self> Notifications keyed by ID.
	 */
	public static function for_form( Form $form ): array {
		$settings      = $form->settings()['notifications'] ?? array();
		$notifications = array();

		foreach ( is_array( $settings ) ? $settings : array() as $index => $data ) {
			if ( ! is_array( $data ) ) {
				continue;
			}

			$text = static fn ( string $key ): string => is_string( $data[ $key ] ?? null ) ? trim( $data[ $key ] ) : '';
			$id   = '' !== $text( 'id' ) ? $text( 'id' ) : 'notification-' . $index;

			$notifications[ $id ] = new self(
				id: $id,
				name: '' !== $text( 'name' ) ? $text( 'name' ) : $id,
				enabled: ! empty( $data['enabled'] ),
				to: $text( 'to' ),
				reply_to: $text( 'replyTo' ),
				from_name: $text( 'fromName' ),
				from_email: $text( 'fromEmail' ),
				subject: $text( 'subject' ),
				template_id: is_numeric( $data['templateId'] ?? null ) ? (int) $data['templateId'] : 0,
				message: '' !== $text( 'message' ) ? $text( 'message' ) : '{all_fields}',
				include_personal: ! empty( $data['includePersonal'] ),
				conditions: is_array( $data['conditions'] ?? null ) ? $data['conditions'] : array(),
			);
		}

		return $notifications;
	}
}
