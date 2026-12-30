<?php
/**
 * Keeps one kind of post current at fal.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Fal\RelayError;
use Autonewshost\Newsdesk\Connections\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * Called by the queue, one post at a time.
 */
interface Handler {

	/**
	 * Brings one post up to date. Done twice, it must not send anything twice.
	 *
	 * @param int        $id Post.
	 * @param Connection $c  Connection.
	 * @throws RelayError If fal did not do it; the queue tries again if that can help.
	 */
	public static function process( int $id, Connection $c ): void;

	/**
	 * Notes that it did not work.
	 *
	 * @param int        $id     Post.
	 * @param Connection $c      Connection.
	 * @param string     $reason Text for people.
	 * @param int        $again  When it is tried again, 0 for not by itself.
	 */
	public static function failed( int $id, Connection $c, string $reason, int $again ): void;

	/**
	 * What is known about a post.
	 *
	 * @param int        $id Post.
	 * @param Connection $c  Connection.
	 * @return string One of the states of Shelf, empty if it was never looked at.
	 */
	public static function state( int $id, Connection $c ): string;
}
