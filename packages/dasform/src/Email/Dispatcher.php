<?php
/**
 * Notification dispatch.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Email;

use DasForm\Forms\Form;
use DasForm\Forms\FormRepository;
use DasForm\Logic\Conditions;
use DasForm\Queue;
use DasForm\Submissions\Submission;
use DasForm\Submissions\SubmissionRepository;

/**
 * Queues a form's notifications and retries the ones that fail.
 */
final class Dispatcher {

	public const HOOK = 'dasform_send_notification';

	/**
	 * Seconds to wait before the second and third attempts.
	 */
	private const RETRY_DELAYS = array( 5 * MINUTE_IN_SECONDS, HOUR_IN_SECONDS );

	/**
	 * Creates the dispatcher.
	 *
	 * @param FormRepository       $forms       Forms.
	 * @param SubmissionRepository $submissions Submissions.
	 * @param Mailer               $mailer      Mailer.
	 * @param Queue                $queue       Queue.
	 */
	public function __construct(
		private readonly FormRepository $forms,
		private readonly SubmissionRepository $submissions,
		private readonly Mailer $mailer,
		private readonly Queue $queue,
	) {}

	/**
	 * Adds the hooks.
	 */
	public function register(): void {
		add_action( 'dasform_submission_created', array( $this, 'dispatch' ), 10, 2 );
		add_action( self::HOOK, array( $this, 'run' ), 10, 3 );
	}

	/**
	 * Queues the notifications of a new submission. One that is not stored is sent now, because
	 * a job could not load it later.
	 *
	 * @param Submission $submission Submission.
	 * @param Form       $form       Form.
	 */
	public function dispatch( Submission $submission, Form $form ): void {
		// Fields that were hidden are missing from the submission, and count as empty.
		$values = array_fill_keys( array_keys( $form->fields ), '' );
		foreach ( $submission->values as $name => $value ) {
			$values[ $name ] = $value->value;
		}

		foreach ( Notification::for_form( $form ) as $notification ) {
			if ( ! $notification->enabled || ! Conditions::visible( $notification->conditions, $values ) ) {
				continue;
			}

			if ( 0 === $submission->id ) {
				$this->mailer->send( $notification, $submission, $form );
			} else {
				$this->queue->push( self::HOOK, array( $submission->id, $notification->id, 1 ) );
			}
		}
	}

	/**
	 * Sends a queued notification. Does nothing when the submission, form or notification is gone.
	 *
	 * @param int    $submission_id   Submission ID.
	 * @param string $notification_id Notification ID.
	 * @param int    $attempt         Attempt number.
	 */
	public function run( int $submission_id, string $notification_id, int $attempt = 1 ): void {
		$submission   = $this->submissions->find( $submission_id );
		$form         = null === $submission ? null : $this->forms->find( $submission->form_id );
		$notification = null === $form ? null : ( Notification::for_form( $form )[ $notification_id ] ?? null );

		if ( null === $submission || null === $form || null === $notification ) {
			return;
		}

		$delay = self::RETRY_DELAYS[ $attempt - 1 ] ?? null;

		if ( ! $this->mailer->send( $notification, $submission, $form, $attempt ) && null !== $delay ) {
			$this->queue->push( self::HOOK, array( $submission_id, $notification_id, $attempt + 1 ), $delay );
		}
	}
}
