<?php
/**
 * Database schema.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Database;

use DasForm\Capabilities;

/**
 * Creates, upgrades and removes the custom tables.
 */
final class Schema {

	public const VERSION        = 1;
	public const VERSION_OPTION = 'dasform_db_version';

	public const SUBMISSIONS     = 'dasform_submissions';
	public const SUBMISSION_META = 'dasform_submission_meta';
	public const EMAIL_LOGS      = 'dasform_email_logs';
	public const FEEDS           = 'dasform_feeds';

	public const TABLES = array( self::SUBMISSIONS, self::SUBMISSION_META, self::EMAIL_LOGS, self::FEEDS );

	/**
	 * Returns a table name with the current site's prefix.
	 *
	 * @param string $table One of the table constants.
	 */
	public static function table( string $table ): string {
		global $wpdb;

		return $wpdb->prefix . $table;
	}

	/**
	 * Migrates when the stored version is behind. Covers updates and new multisite sites.
	 */
	public static function maybe_migrate(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) < self::VERSION ) {
			self::migrate();
		}
	}

	/**
	 * Creates or updates the tables and grants capabilities.
	 */
	public static function migrate(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate     = $wpdb->get_charset_collate();
		$submissions = self::table( self::SUBMISSIONS );
		$meta        = self::table( self::SUBMISSION_META );
		$logs        = self::table( self::EMAIL_LOGS );
		$feeds       = self::table( self::FEEDS );

		// dbDelta needs two spaces after PRIMARY KEY and one definition per line.
		dbDelta(
			array(
				"CREATE TABLE $submissions (
					id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
					form_id bigint(20) unsigned NOT NULL,
					status varchar(20) NOT NULL DEFAULT 'unread',
					source_url text NOT NULL,
					created_at datetime NOT NULL,
					PRIMARY KEY  (id),
					KEY form_status_created (form_id,status,created_at),
					KEY status_created (status,created_at)
				) $collate;",
				"CREATE TABLE $meta (
					id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
					submission_id bigint(20) unsigned NOT NULL,
					field_name varchar(64) NOT NULL,
					field_label varchar(255) NOT NULL DEFAULT '',
					field_type varchar(32) NOT NULL,
					is_personal tinyint(1) NOT NULL DEFAULT 0,
					field_value longtext NOT NULL,
					PRIMARY KEY  (id),
					KEY submission_id (submission_id),
					KEY type_value (field_type,field_value(100))
				) $collate;",
				"CREATE TABLE $logs (
					id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
					form_id bigint(20) unsigned NOT NULL,
					submission_id bigint(20) unsigned NOT NULL DEFAULT 0,
					notification varchar(191) NOT NULL DEFAULT '',
					recipient varchar(191) NOT NULL DEFAULT '',
					status varchar(20) NOT NULL,
					attempt smallint(5) unsigned NOT NULL DEFAULT 1,
					error text NOT NULL,
					created_at datetime NOT NULL,
					PRIMARY KEY  (id),
					KEY submission_id (submission_id),
					KEY form_created (form_id,created_at),
					KEY created_at (created_at)
				) $collate;",
				"CREATE TABLE $feeds (
					id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
					form_id bigint(20) unsigned NOT NULL,
					provider varchar(64) NOT NULL,
					name varchar(191) NOT NULL DEFAULT '',
					is_active tinyint(1) NOT NULL DEFAULT 1,
					settings longtext NOT NULL,
					created_at datetime NOT NULL,
					updated_at datetime NOT NULL,
					PRIMARY KEY  (id),
					KEY form_active (form_id,is_active)
				) $collate;",
			)
		);

		Capabilities::grant();
		update_option( self::VERSION_OPTION, self::VERSION, true );
	}

	/**
	 * Drops every table. Only used by uninstall.
	 */
	public static function drop(): void {
		global $wpdb;

		foreach ( self::TABLES as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $table ) ) );
		}

		delete_option( self::VERSION_OPTION );
	}
}
