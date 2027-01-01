<?php
/**
 * Schema and access tests.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Tests\Integration;

use DasForm\Capabilities;
use DasForm\Database\Schema;
use DasForm\Submissions\Retention;

/**
 * Covers tables, capabilities and access to form content.
 */
final class SchemaTest extends IntegrationTestCase {

	/**
	 * The tables exist, and running the migration again changes nothing.
	 */
	public function test_migration_is_complete_and_repeatable(): void {
		global $wpdb;

		$before = array();
		foreach ( Schema::TABLES as $table ) {
			$before[ $table ] = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', Schema::table( $table ) ), ARRAY_N )[1] ?? '';
			self::assertStringContainsString( 'PRIMARY KEY', $before[ $table ] );
		}

		Schema::migrate();
		self::assertSame( '', $wpdb->last_error );

		foreach ( Schema::TABLES as $table ) {
			$after = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', Schema::table( $table ) ), ARRAY_N )[1] ?? '';
			self::assertSame( preg_replace( '/AUTO_INCREMENT=\d+ /', '', $before[ $table ] ), preg_replace( '/AUTO_INCREMENT=\d+ /', '', $after ) );
		}
	}

	/**
	 * Administrators get the capabilities and editors do not.
	 */
	public function test_capabilities(): void {
		foreach ( Capabilities::ALL as $capability ) {
			self::assertTrue( current_user_can( $capability ) );
		}

		$this->login( 'editor' );
		foreach ( Capabilities::ALL as $capability ) {
			self::assertFalse( current_user_can( $capability ) );
		}
	}

	/**
	 * Published forms hold notification addresses, so only form managers can read them.
	 */
	public function test_form_content_is_private(): void {
		$form = $this->form( $this->field( 'text', 'name' ), array( 'notifications' => array( array( 'to' => 'secret@example.com' ) ) ) );

		self::assertSame( 200, $this->rest( 'GET', '/wp/v2/dasform-forms/' . $form->id )->get_status() );
		self::assertSame( 200, $this->rest( 'GET', '/wp/v2/dasform-forms' )->get_status() );

		foreach ( array( '', 'editor' ) as $role ) {
			$this->login( $role );
			self::assertContains( $this->rest( 'GET', '/wp/v2/dasform-forms/' . $form->id )->get_status(), array( 401, 403 ) );
			self::assertContains( $this->rest( 'GET', '/wp/v2/dasform-forms' )->get_status(), array( 401, 403 ) );
			self::assertContains( $this->rest( 'GET', "/wp/v2/dasform-forms/{$form->id}/revisions" )->get_status(), array( 401, 403 ) );
		}
	}

	/**
	 * Authors can choose a form to embed without seeing its content.
	 */
	public function test_form_list_for_embedding(): void {
		$form = $this->form( $this->field( 'text', 'name' ) );
		$this->form( '', array(), 'draft' );

		$this->login( 'author' );
		$list = $this->rest( 'GET', '/dasform/v1/forms' );

		self::assertContains(
			array(
				'id'    => $form->id,
				'title' => 'Test form',
			),
			$list->get_data()
		);
		self::assertNotContains( 'draft', array_map( 'get_post_status', array_column( $list->get_data(), 'id' ) ) );

		$this->login( '' );
		self::assertSame( 401, $this->rest( 'GET', '/dasform/v1/forms' )->get_status() );
	}

	/**
	 * The daily job is scheduled.
	 */
	public function test_cleanup_is_scheduled(): void {
		self::assertIsInt( wp_next_scheduled( Retention::HOOK ) );
	}
}
