<?php
/**
 * REST access to forms and email templates.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Rest;

use DasForm\Capabilities;
use WP_Error;
use WP_Post;
use WP_REST_Posts_Controller;
use WP_REST_Request;

/**
 * Core lets anyone read published posts of a type shown in REST, even when the type is not public.
 * Form content holds notification addresses, so reading it needs a capability here.
 */
final class ContentController extends WP_REST_Posts_Controller {

	/**
	 * Checks access to the collection.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		return $this->can_read() ? parent::get_items_permissions_check( $request ) : $this->forbidden();
	}

	/**
	 * Checks access to one item.
	 *
	 * @param WP_REST_Request<array<string, mixed>> $request Request.
	 * @return bool|WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		return $this->can_read() ? parent::get_item_permissions_check( $request ) : $this->forbidden();
	}

	/**
	 * Checks whether a post can be read.
	 *
	 * @param WP_Post $post Post.
	 */
	public function check_read_permission( $post ): bool {
		return $this->can_read() && parent::check_read_permission( $post );
	}

	/**
	 * Whether the current user may read forms and templates.
	 */
	private function can_read(): bool {
		return current_user_can( Capabilities::MANAGE_FORMS );
	}

	/**
	 * Returns the error for a user without access.
	 */
	private function forbidden(): WP_Error {
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to view this.', 'dasform' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
