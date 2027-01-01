<?php
/**
 * Integration test base class.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Tests\Integration;

use DasForm\Forms\Form;
use DasForm\Forms\FormRepository;
use DasForm\PostTypes;
use DasForm\Submissions\SpamGuard;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Runs every test in a database transaction that is rolled back.
 */
abstract class IntegrationTestCase extends TestCase {

	/**
	 * Hooks before the test.
	 *
	 * @var array<string, \WP_Hook>
	 */
	private array $hooks = array();

	/**
	 * Starts the transaction.
	 */
	protected function setUp(): void {
		global $wpdb, $wp_filter;

		$this->hooks = array_map( static fn ( \WP_Hook $hook ): \WP_Hook => clone $hook, $wp_filter );
		wp_cache_flush();
		$wpdb->query( 'START TRANSACTION' );
		$this->login( 'administrator' );
	}

	/**
	 * Rolls back the database, hooks and cache.
	 */
	protected function tearDown(): void {
		global $wpdb, $wp_filter;

		$wpdb->query( 'ROLLBACK' );
		$wp_filter = $this->hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the hooks.
		wp_cache_flush();
		wp_set_current_user( 0 );
	}

	/**
	 * Logs in as a new user, or logs out.
	 *
	 * @param string $role Role, or '' for a visitor.
	 */
	protected function login( string $role ): void {
		$id = '' === $role ? 0 : wp_insert_user(
			array(
				'user_login' => 'test_' . wp_generate_password( 12, false ),
				'user_pass'  => 'password',
				'role'       => $role,
			)
		);

		self::assertIsInt( $id );
		wp_set_current_user( $id );
	}

	/**
	 * Creates a form.
	 *
	 * @param string               $inner    Inner block markup.
	 * @param array<string, mixed> $settings Root block attributes.
	 * @param string               $status   Post status.
	 */
	protected function form( string $inner, array $settings = array(), string $status = 'publish' ): Form {
		$json = array() === $settings ? '' : serialize_block_attributes( $settings ) . ' ';
		$id   = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => PostTypes::FORM,
					'post_title'   => 'Test form',
					'post_status'  => $status,
					'post_content' => "<!-- wp:dasform/form $json-->$inner<!-- /wp:dasform/form -->",
				)
			)
		);
		$form = ( new FormRepository() )->find( $id );

		self::assertNotNull( $form );

		return $form;
	}

	/**
	 * Returns field block markup.
	 *
	 * @param string               $type       Field type ID.
	 * @param string               $name       Field name.
	 * @param array<string, mixed> $attributes More attributes.
	 */
	protected function field( string $type, string $name, array $attributes = array() ): string {
		$attributes += array(
			'name'  => $name,
			'label' => ucfirst( $name ),
		);

		return "<!-- wp:dasform/field-$type " . serialize_block_attributes( $attributes ) . ' /-->';
	}

	/**
	 * Sends a REST request.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Parameters.
	 */
	protected function rest( string $method, string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );

		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}

		return rest_do_request( $request );
	}

	/**
	 * Submits a form as a visitor.
	 *
	 * @param Form                 $form   Form.
	 * @param array<string, mixed> $values Values.
	 * @param array<string, mixed> $extra  Other parameters.
	 */
	protected function submit( Form $form, array $values, array $extra = array() ): WP_REST_Response {
		return $this->rest( 'POST', "/dasform/v1/forms/{$form->id}/submissions", $extra + array( 'dasform' => $values, SpamGuard::TOKEN => SpamGuard::token( $form->id, time() - 60 ) ) ); // phpcs:ignore WordPress.Arrays
	}
}
