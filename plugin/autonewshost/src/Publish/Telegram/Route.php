<?php
/**
 * Bot and chat for the messages of a show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * The bot of the newsroom, else the one for all newsrooms. A bot that cannot be used is a
 * problem to show, never a reason to send through another one.
 */
final class Route {

	/**
	 * Constructor.
	 *
	 * @param Connection|null $connection Connection that applies, also if it cannot be used now.
	 * @param string          $chat       Chat, empty if there is none.
	 */
	private function __construct(
		public readonly ?Connection $connection,
		public readonly string $chat
	) {}

	/**
	 * For the next message of a show. An attempt that is repeated goes through the connection
	 * of the first one, as long as that still exists and may be used for this newsroom.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param array<string,mixed> $repeat Record of the attempt that is repeated, empty for a first one.
	 */
	public static function of( array $show, array $repeat = array() ): self {
		$newsroom   = (int) $show['newsroom_id'];
		$connection = Config::connection( $newsroom );
		if ( $repeat ) {
			$first = Repository::get( Ledger::connection( $repeat ) );
			if ( $first && ( null === $first->newsrooms || in_array( $newsroom, $first->newsrooms, true ) ) ) {
				$connection = $first;
			}
		}
		return new self( $connection, Config::chat( (int) $show['id'], $newsroom, null === $connection?->newsrooms ) );
	}

	/**
	 * Why nothing can be sent now, null if it can.
	 */
	public function problem(): ?string {
		return self::connection_problem( $this->connection )
			?? ( '' === $this->chat ? __( 'No chat is set for this show', 'autonewshost' ) : null );
	}

	/**
	 * Why a connection cannot be used now, null if it can.
	 *
	 * @param Connection|null $c Connection.
	 */
	public static function connection_problem( ?Connection $c ): ?string {
		if ( ! $c ) {
			return __( 'No Telegram connection applies to this newsroom.', 'autonewshost' );
		}
		if ( ! $c->enabled ) {
			/* translators: %s: name of a connection. */
			return sprintf( __( 'The connection "%s" is switched off.', 'autonewshost' ), $c->label );
		}
		if ( '' === $c->get( 'token' ) ) {
			/* translators: %s: name of a connection. */
			return sprintf( __( 'The connection "%s" has no usable bot token.', 'autonewshost' ), $c->label );
		}
		return null;
	}
}
