<?php
/**
 * Which AI service gets what the writing help sends.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Writing;

use Autonewshost\Ai\FactcheckerAi;
use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\NewsdeskAi;
use Autonewshost\Ai\Provider;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Api\Ai;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Names services only, never the connections of the administrators, their models or keys.
 */
final class Service {

	/**
	 * State of the AI access.
	 *
	 * @return array{ready:bool,services:string[],problem:string} Services in the order they are
	 *                                                            asked; empty if unknown.
	 */
	public static function state(): array {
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
		foreach ( Ai::connections() as $c ) {
			$code = Gate::check( $c );
			if ( null === $code ) {
				$services[] = (string) $providers[ $c->driver ]::label();
			} elseif ( '' === $problem ) {
				$problem = Gate::reason_text( $code, $c );
			}
		}
		return self::result( array() !== $services, array_values( array_unique( $services ) ), $services ? '' : $problem );
	}

	/**
	 * The AI access, or why it cannot be used now.
	 *
	 * @return Gateway|\WP_Error
	 */
	public static function gateway() {
		$gateway = Provider::get();
		$state   = self::state();
		if ( ! $gateway || ! $state['ready'] ) {
			return self::error( '' !== $state['problem'] ? $state['problem'] : __( 'No AI connection is set up. An administrator does that in the backend under Connections.', 'autonewshost' ) );
		}
		return $gateway;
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
	 * @return array{ready:bool,services:string[],problem:string}
	 */
	private static function result( bool $ready, array $services = array(), string $problem = '' ): array {
		return array(
			'ready'    => $ready,
			'services' => $services,
			'problem'  => $problem,
		);
	}
}
