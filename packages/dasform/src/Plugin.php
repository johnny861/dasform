<?php
/**
 * Plugin entry point.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm;

use DasForm\Admin\CsvExporter;
use DasForm\Admin\EmailLogPage;
use DasForm\Admin\SubmissionsPage;
use DasForm\Cli\Commands;
use DasForm\Database\Schema;
use DasForm\Email\Dispatcher;
use DasForm\Email\EmailLog;
use DasForm\Email\EmailRenderer;
use DasForm\Email\Mailer;
use DasForm\Forms\FormRepository;
use DasForm\Frontend\FormRenderer;
use DasForm\Frontend\FormRequest;
use DasForm\Privacy\PersonalData;
use DasForm\Rest\EmailController;
use DasForm\Rest\SubmissionsController;
use DasForm\Rest\SubmitController;
use DasForm\Submissions\RateLimiter;
use DasForm\Submissions\Retention;
use DasForm\Submissions\SpamGuard;
use DasForm\Submissions\SubmissionHandler;
use DasForm\Submissions\SubmissionRepository;
use WP_CLI;
use WP_Post;

/**
 * Creates the services and connects them to WordPress.
 */
final class Plugin {

	public const VERSION = '0.1.0';

	/**
	 * Starts DasForm. Hooked to `plugins_loaded`.
	 */
	public static function boot(): void {
		Schema::maybe_migrate();

		$forms       = new FormRepository();
		$submissions = new SubmissionRepository();
		$handler     = new SubmissionHandler( $submissions, new RateLimiter(), new SpamGuard() );
		$retention   = new Retention( $forms, $submissions );
		$exporter    = new CsvExporter( $forms, $submissions );
		$request     = new FormRequest( $forms, $handler );
		$blocks      = new Blocks( new FormRenderer( $forms, $request ) );

		$email_log = new EmailLog();
		$emails    = new EmailRenderer();
		$mailer    = new Mailer( $emails, $email_log );
		$log_page  = new EmailLogPage( $email_log );

		( new Dispatcher( $forms, $submissions, $mailer, new Queue() ) )->register();

		add_action( 'init', array( PostTypes::class, 'register' ) );
		add_action( 'init', array( $blocks, 'register' ) );
		add_action( 'init', array( Retention::class, 'schedule' ) );
		add_action( 'template_redirect', array( $request, 'handle' ), 1 );
		add_action(
			Retention::HOOK,
			static function () use ( $retention ): void {
				$retention->purge();
			}
		);
		add_action( 'rest_api_init', array( new SubmitController( $forms, $handler ), 'register' ) );
		add_action( 'rest_api_init', array( new SubmissionsController( $submissions ), 'register' ) );
		add_action( 'admin_menu', array( new SubmissionsPage( $forms, $submissions ), 'register' ) );
		add_action( 'rest_api_init', array( new EmailController( $emails, $mailer ), 'register' ) );
		add_action( 'admin_menu', array( $log_page, 'register' ) );
		add_action( 'dasform_submission_detail', array( $log_page, 'render_for_submission' ) );
		add_action( 'admin_post_' . CsvExporter::ACTION, array( $exporter, 'send' ) );
		add_action(
			'deleted_post',
			static function ( int $post_id, WP_Post $post ) use ( $submissions ): void {
				if ( PostTypes::FORM === $post->post_type ) {
					$submissions->delete_form_data( $post_id );
				}
			},
			10,
			2
		);

		( new PersonalData( $submissions ) )->register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'dasform', new Commands( $retention ) );
		}

		/**
		 * Fires once DasForm is loaded. Companion plugins start here.
		 *
		 * @since 0.1.0
		 *
		 * @param string $version DasForm version.
		 */
		do_action( 'dasform_loaded', self::VERSION );
	}

	/**
	 * Stops the daily job. Runs on deactivation.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Retention::HOOK );
	}
}
