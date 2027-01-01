<?php
/**
 * Post types.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm;

use DasForm\Rest\ContentController;

/**
 * Registers the form and email template post types.
 */
final class PostTypes {

	public const FORM  = 'dasform_form';
	public const EMAIL = 'dasform_email';

	/**
	 * Registers both post types. Hooked to `init`.
	 */
	public static function register(): void {
		register_post_type(
			self::FORM,
			array(
				'labels'       => array(
					'name'               => __( 'Forms', 'dasform' ),
					'singular_name'      => __( 'Form', 'dasform' ),
					'menu_name'          => __( 'DasForm', 'dasform' ),
					'all_items'          => __( 'Forms', 'dasform' ),
					'add_new_item'       => __( 'Add form', 'dasform' ),
					'edit_item'          => __( 'Edit form', 'dasform' ),
					'search_items'       => __( 'Search forms', 'dasform' ),
					'not_found'          => __( 'No forms found.', 'dasform' ),
					'not_found_in_trash' => __( 'No forms found in Trash.', 'dasform' ),
				),
				'menu_icon'    => 'dashicons-feedback',
				'show_in_menu' => true,
				'rest_base'    => 'dasform-forms',
				'template'     => self::form_template(),
			) + self::shared_args()
		);

		register_post_type(
			self::EMAIL,
			array(
				'labels'       => array(
					'name'               => __( 'Email templates', 'dasform' ),
					'singular_name'      => __( 'Email template', 'dasform' ),
					'all_items'          => __( 'Email templates', 'dasform' ),
					'add_new_item'       => __( 'Add email template', 'dasform' ),
					'edit_item'          => __( 'Edit email template', 'dasform' ),
					'search_items'       => __( 'Search email templates', 'dasform' ),
					'not_found'          => __( 'No email templates found.', 'dasform' ),
					'not_found_in_trash' => __( 'No email templates found in Trash.', 'dasform' ),
				),
				'show_in_menu' => 'edit.php?post_type=' . self::FORM,
				'rest_base'    => 'dasform-emails',
				'template'     => self::email_template(),
			) + self::shared_args()
		);
	}

	/**
	 * Returns the arguments both post types share.
	 *
	 * @return array<string, mixed>
	 */
	private static function shared_args(): array {
		$capability = Capabilities::MANAGE_FORMS;

		return array(
			'public'                => false,
			'show_ui'               => true,
			'show_in_rest'          => true,
			'rest_controller_class' => ContentController::class,
			'supports'              => array( 'title', 'editor', 'revisions' ),
			'template_lock'         => 'all',
			'map_meta_cap'          => true,
			'capabilities'          => array(
				'edit_posts'             => $capability,
				'edit_others_posts'      => $capability,
				'edit_private_posts'     => $capability,
				'edit_published_posts'   => $capability,
				'publish_posts'          => $capability,
				'read_private_posts'     => $capability,
				'delete_posts'           => $capability,
				'delete_others_posts'    => $capability,
				'delete_private_posts'   => $capability,
				'delete_published_posts' => $capability,
				'create_posts'           => $capability,
			),
		);
	}

	/**
	 * Returns the starting content of a new email template.
	 *
	 * @return array<int, mixed>
	 */
	private static function email_template(): array {
		return array(
			array(
				'dasform/email',
				array(),
				array(
					array( 'core/heading', array( 'content' => '{form_title}' ) ),
					array( 'dasform/email-all-fields' ),
					array( 'core/paragraph', array( 'content' => __( 'Sent from {site_name} on {submission_date}.', 'dasform' ) ) ),
				),
			),
		);
	}

	/**
	 * Returns the starting content of a new form.
	 *
	 * @return array<int, mixed>
	 */
	private static function form_template(): array {
		return array(
			array(
				'dasform/form',
				array(
					'notifications' => array(
						array(
							'id'      => 'admin',
							'name'    => __( 'Admin notification', 'dasform' ),
							'enabled' => true,
							'to'      => '{admin_email}',
							'replyTo' => '{field:email}',
							'subject' => __( 'New submission: {form_title}', 'dasform' ),
							'message' => '{all_fields}',
						),
					),
				),
				array(
					array(
						'dasform/field-text',
						array(
							'name'     => 'name',
							'label'    => __( 'Name', 'dasform' ),
							'required' => true,
						),
					),
					array(
						'dasform/field-email',
						array(
							'name'     => 'email',
							'label'    => __( 'Email', 'dasform' ),
							'required' => true,
						),
					),
					array(
						'dasform/field-textarea',
						array(
							'name'     => 'message',
							'label'    => __( 'Message', 'dasform' ),
							'required' => true,
						),
					),
				),
			),
		);
	}
}
