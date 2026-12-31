<?php
/**
 * Whether an AI connection writes texts in place of the one in use.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections;

use Autonewshost\Newsdesk\AI\OpenHands;

defined( 'ABSPATH' ) || exit;

/**
 * Stored as the setting `fallback` ("1" or "0"). Without it, every provider but OpenHands
 * stands in: its agent can take very long and nobody sees why a text is late.
 */
final class StandIn {

	public const SETTING = 'fallback';

	/**
	 * Whether a connection may be asked when the one in use cannot answer.
	 *
	 * @param Connection $c AI connection.
	 */
	public static function allows( Connection $c ): bool {
		return '1' === $c->get( self::SETTING, OpenHands::id() === $c->driver ? '0' : '1' );
	}

	/**
	 * Whether it was never decided, so that the default of this provider counts.
	 *
	 * @param Connection $c AI connection.
	 */
	public static function undecided( Connection $c ): bool {
		return '' === $c->get( self::SETTING );
	}
}
