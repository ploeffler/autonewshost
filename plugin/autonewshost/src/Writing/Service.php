<?php
/**
 * Which AI service gets what the writing help sends.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Writing;

use Autonewshost\Ai\FactcheckerAi;
use Autonewshost\Ai\ForNewsroom;
use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\NewsdeskAi;
use Autonewshost\Ai\Provider;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Api\Ai;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Names services only, never the shared connections of the administrators, models, addresses or
 * keys. Of a connection of its own a newsroom sees the name and the state.
 */
final class Service {

	/**
	 * State of the AI access of a newsroom.
	 *
	 * @param int $newsroom_id Newsroom, 0 for none.
	 * @return array{ready:bool,services:string[],problem:string,own:array{name:string,failed:bool}|null}
	 *         `services`: in the order they are asked, empty if unknown; `own`: the connection of the
	 *         newsroom, and whether its last check failed.
	 */
	public static function state( int $newsroom_id = 0 ): array {
		$gateway = Provider::get();
		if ( $gateway instanceof FactcheckerAi ) {
			return self::result( true, array( 'Cross-Source Fact Check' ) );
		}
		if ( ! $gateway instanceof NewsdeskAi ) {
			return self::result( null !== $gateway );
		}
		$providers = Registry::providers();
		$services  = array();
		$problem   = '';
		foreach ( Ai::connections( $newsroom_id ) as $c ) {
			$code = isset( $providers[ $c->driver ] ) ? Gate::check( $c ) : 'inactive';
			if ( null === $code ) {
				$services[] = (string) $providers[ $c->driver ]::label();
			} elseif ( '' === $problem ) {
				$problem = Gate::reason_text( $code, $c );
			}
		}
		return self::result( array() !== $services, array_values( array_unique( $services ) ), $services ? '' : $problem, self::own( $newsroom_id ) );
	}

	/**
	 * Name and state of the connection a newsroom has of its own.
	 *
	 * @param int $newsroom_id Newsroom.
	 * @return array{name:string,failed:bool}|null
	 */
	private static function own( int $newsroom_id ): ?array {
		$c = Registry::writer( $newsroom_id );
		return $c ? array(
			'name'   => $c->label,
			'failed' => Status::ERROR === StatusStore::get( $c->id )?->state,
		) : null;
	}

	/**
	 * The AI access of a newsroom, or why it cannot be used now.
	 *
	 * @param int $newsroom_id Newsroom, 0 for none.
	 * @return Gateway|\WP_Error
	 */
	public static function gateway( int $newsroom_id = 0 ) {
		$gateway = Provider::get();
		$state   = self::state( $newsroom_id );
		if ( ! $gateway || ! $state['ready'] ) {
			return self::error( '' !== $state['problem'] ? $state['problem'] : __( 'No AI connection is set up. An administrator does that in the backend under Connections.', 'autonewshost' ) );
		}
		return $newsroom_id ? new ForNewsroom( $gateway, $newsroom_id ) : $gateway;
	}

	/**
	 * Error for a call that did not work. The reason of the gateway may name connections, so it is left out.
	 */
	public static function failed(): \WP_Error {
		return self::error( __( 'The AI service cannot answer now. Its limit may be reached. Try again later.', 'autonewshost' ) );
	}

	/**
	 * Error that is no mistake of the person.
	 *
	 * @param string $message Text for the person.
	 */
	public static function error( string $message ): \WP_Error {
		return new \WP_Error( Controller::UNAVAILABLE, $message );
	}

	/**
	 * The result of state().
	 *
	 * @param bool     $ready    Whether a call can be made.
	 * @param string[] $services Names.
	 * @param string   $problem  Why not.
	 * @param array{name:string,failed:bool}|null $own Connection of the newsroom.
	 * @return array{ready:bool,services:string[],problem:string,own:array{name:string,failed:bool}|null}
	 */
	private static function result( bool $ready, array $services = array(), string $problem = '', ?array $own = null ): array {
		return array(
			'ready'    => $ready,
			'services' => $services,
			'problem'  => $problem,
			'own'      => $own,
		);
	}
}
