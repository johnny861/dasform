<?php
/**
 * Fake mailer.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Tests\Integration;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Prepares emails like PHPMailer, then keeps them instead of sending them.
 */
final class FakeMailer extends PHPMailer {

	/**
	 * Emails accepted so far.
	 *
	 * @var list<PHPMailer>
	 */
	public array $outbox = array();

	/**
	 * Whether to refuse emails.
	 *
	 * @var bool
	 */
	public bool $refuse = false;

	/**
	 * Keeps or refuses the prepared email.
	 *
	 * @throws Exception When emails are refused.
	 */
	public function postSend(): bool { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- PHPMailer method.
		if ( $this->refuse ) {
			throw new Exception( 'The server refused owner@example.org.' );
		}

		$copy           = clone $this;
		$copy->outbox   = array();
		$this->outbox[] = $copy;

		return true;
	}
}
