<?php
/**
 * Loads the running wp-env site for integration tests.
 *
 * @package DasForm
 */

declare( strict_types=1 );

require_once dirname( __DIR__, 4 ) . '/vendor/autoload.php';

if ( ! getenv( 'DASFORM_TEST_SITE' ) ) {
	throw new RuntimeException( 'Run integration tests with npm run test:integration, against a disposable site.' );
}

$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';

require_once '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-includes/PHPMailer/PHPMailer.php';
require_once ABSPATH . 'wp-includes/PHPMailer/Exception.php';
