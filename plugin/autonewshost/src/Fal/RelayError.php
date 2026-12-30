<?php
/**
 * An error of the way into the fal library.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

defined( 'ABSPATH' ) || exit;

/**
 * The message is meant for people and holds no secret.
 */
final class RelayError extends \RuntimeException {

	/**
	 * Creates the error.
	 *
	 * @param string $message Text for people.
	 * @param int    $status  HTTP status of fal, 0 if there is none.
	 * @param bool   $unclear Whether fal may have carried out the request nevertheless.
	 */
	public function __construct( string $message, public readonly int $status = 0, public readonly bool $unclear = false ) {
		parent::__construct( $message );
	}
}
