<?php
/**
 * Background jobs.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm;

/**
 * Runs hooks in the background with Action Scheduler, or WP-Cron where it is not bundled.
 */
final class Queue {

	private const GROUP = 'dasform';

	/**
	 * Hook on which Action Scheduler runs its queue.
	 */
	private const RUN_QUEUE = 'action_scheduler_run_queue';

	/**
	 * Schedules a hook.
	 *
	 * @param string           $hook  Hook.
	 * @param list<int|string> $args  Arguments. Pass IDs only: arguments stay in the database after the job.
	 * @param int              $delay Seconds to wait.
	 */
	public function push( string $hook, array $args, int $delay = 0 ): void {
		if ( function_exists( 'as_schedule_single_action' ) && did_action( 'action_scheduler_init' ) ) {
			as_schedule_single_action( time() + $delay, $hook, $args, self::GROUP );

			// Action Scheduler starts within a minute, but only if someone visits. Ask WP-Cron to start it now.
			if ( 0 === $delay && false === wp_next_scheduled( self::RUN_QUEUE, array( 'DasForm' ) ) ) {
				wp_schedule_single_event( time(), self::RUN_QUEUE, array( 'DasForm' ) );
			}
		} else {
			wp_schedule_single_event( time() + $delay, $hook, $args );
		}

		if ( 0 === $delay && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) && ! has_action( 'shutdown', array( self::class, 'start' ) ) ) {
			add_action( 'shutdown', array( self::class, 'start' ) );
		}
	}

	/**
	 * Starts WP-Cron without waiting for the next visit. Hooked to `shutdown`.
	 */
	public static function start(): void {
		spawn_cron();
	}
}
