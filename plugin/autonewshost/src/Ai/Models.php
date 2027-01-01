<?php
/**
 * The models the switched-on connections offer.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

use Autonewshost\Newsdesk\AI\Base;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Pricing;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the list of models of every switched-on AI connection and keeps it for a day. Only
 * reads: no model is called. A connection that does not answer says why; the last good list
 * stays with its date, and the others are listed all the same.
 *
 * A newsroom is shown its own writing connection; the writing connection of another newsroom
 * belongs to that one and to nobody else, so it is never listed for it.
 */
final class Models {

	/**
	 * Prefix of the option that keeps one list; the connection id follows.
	 */
	public const OPTION = 'anh_writing_models_';

	/**
	 * How long a list stays good, in seconds.
	 */
	public const TTL = 86400;

	/**
	 * Lists read in this request, by connection id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static array $cache = array();

	/**
	 * Forgets the lists of this request; tests and a new fetch need it.
	 */
	public static function forget(): void {
		self::$cache = array();
	}

	/**
	 * Connections a newsroom may choose a model from: those for all newsrooms and its own writing
	 * connection. The writing connection of another newsroom never counts.
	 *
	 * @param int $newsroom Newsroom, 0 for none.
	 * @return Connection[]
	 */
	public static function selectable( int $newsroom = 0 ): array {
		$providers = Registry::providers();
		$list      = array();
		foreach ( Repository::all() as $c ) {
			if ( ! isset( $providers[ $c->driver ] ) ) {
				continue;
			}
			if ( ! Services::only_writes( $c ) || ( $newsroom > 0 && in_array( $newsroom, $c->newsrooms ?? array(), true ) ) ) {
				$list[] = $c;
			}
		}
		return $list;
	}

	/**
	 * Connections whose models are shown: those of a newsroom, switched on.
	 *
	 * @param int $newsroom Newsroom, 0 for none.
	 * @return Connection[]
	 */
	public static function connections( int $newsroom = 0 ): array {
		return array_values( array_filter( self::selectable( $newsroom ), static fn( Connection $c ): bool => $c->enabled ) );
	}

	/**
	 * The lists, grouped by connection, in the order of the page "Connections".
	 *
	 * @param bool $refresh  Whether every list is fetched again instead of read from the day's cache.
	 * @param int  $newsroom Newsroom whose own writing connection is listed too, 0 for none.
	 * @return array<int,array<string,mixed>> Each: id, label, driver, ok, error, checked, last_good, models.
	 */
	public static function all( bool $refresh = false, int $newsroom = 0 ): array {
		$groups = array();
		foreach ( self::connections( $newsroom ) as $c ) {
			$groups[] = array(
				'id'        => $c->id,
				'label'     => '' === $c->label ? $c->driver : $c->label,
				'driver'    => $c->driver,
				'has_limit' => $c->has_limit(),
			) + self::of( $c->id, $refresh );
		}
		return $groups;
	}

	/**
	 * One list.
	 *
	 * @param string $connection_id Connection id.
	 * @param bool   $refresh       Whether it is fetched again.
	 * @param int    $newsroom      Newsroom whose own writing connection it may be, 0 for none.
	 * @return array<string,mixed> driver, ok, error, checked, last_good, models.
	 */
	public static function of( string $connection_id, bool $refresh = false, int $newsroom = 0 ): array {
		if ( ! $refresh && isset( self::$cache[ $connection_id ] ) ) {
			return self::$cache[ $connection_id ];
		}
		$stored = self::stored( $connection_id );
		if ( ! $refresh && $stored && time() - (int) $stored['checked'] < self::TTL ) {
			$list = self::of_stored( $stored );
		} else {
			$list = null;
			foreach ( self::selectable( $newsroom ) as $c ) {
				if ( $c->id === $connection_id ) {
					$list = self::fetch( $c, $stored );
					break;
				}
			}
			$list = $list ?? self::failed( $stored, __( 'This connection is switched off or gone.', 'autonewshost' ) );
		}
		self::$cache[ $connection_id ] = $list;
		return $list;
	}

	/**
	 * Whether a model is in the list of a connection. Without a list everything counts as known:
	 * a connection that does not answer must not keep an episode from being written.
	 *
	 * @param string $connection_id Connection id.
	 * @param string $model         Model id.
	 * @param int    $newsroom      Newsroom whose own writing connection it may be, 0 for none.
	 */
	public static function knows( string $connection_id, string $model, int $newsroom = 0 ): bool {
		$list = self::of( $connection_id, false, $newsroom );
		if ( ! $list['ok'] || ! $list['models'] ) {
			return true;
		}
		foreach ( $list['models'] as $entry ) {
			if ( $entry['id'] === $model ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fetches one list. A failure keeps the last good one.
	 *
	 * @param Connection              $connection Connection.
	 * @param array<string,mixed>|null $stored    What was kept before, null if nothing.
	 * @return array<string,mixed>
	 */
	private static function fetch( Connection $connection, ?array $stored ): array {
		$providers = Registry::providers();
		$class     = $providers[ $connection->driver ] ?? null;
		if ( ! $class ) {
			return self::failed( $stored, __( 'The service of this connection is not available any more.', 'autonewshost' ) );
		}
		$provider = new $class( $connection );
		$answer   = $provider instanceof Base ? $provider->catalog() : array(
			'models' => array(),
			'error'  => __( 'This connection cannot list its models.', 'autonewshost' ),
		);
		$models   = self::clean( $answer['models'] ?? array() );
		if ( '' !== (string) ( $answer['error'] ?? '' ) || ! $models ) {
			return self::failed( $stored, (string) ( $answer['error'] ?? __( 'This connection did not answer with a list of models.', 'autonewshost' ) ) );
		}
		$list = array(
			'driver'    => $connection->driver,
			'ok'        => true,
			'error'     => '',
			'checked'   => time(),
			'last_good' => time(),
			'models'    => $models,
		);
		update_option(
			self::OPTION . $connection->id,
			array(
				'checked' => $list['checked'],
				'models'  => $models,
			),
			false
		);
		return $list;
	}

	/**
	 * A list that could not be read, with the last good one if there is one.
	 *
	 * @param array<string,mixed>|null $stored What was kept before.
	 * @param string                   $error  Why it could not be read.
	 * @return array<string,mixed>
	 */
	private static function failed( ?array $stored, string $error ): array {
		return array(
			'driver'    => '',
			'ok'        => false,
			'error'     => $error,
			'checked'   => 0,
			'last_good' => (int) ( $stored['checked'] ?? 0 ),
			'models'    => $stored ? self::clean( $stored['models'] ?? array() ) : array(),
		);
	}

	/**
	 * A kept list.
	 *
	 * @param array<string,mixed> $stored What was kept.
	 * @return array<string,mixed>
	 */
	private static function of_stored( array $stored ): array {
		return array(
			'driver'    => '',
			'ok'        => true,
			'error'     => '',
			'checked'   => (int) ( $stored['checked'] ?? 0 ),
			'last_good' => (int) ( $stored['checked'] ?? 0 ),
			'models'    => self::clean( $stored['models'] ?? array() ),
		);
	}

	/**
	 * What was kept for a connection.
	 *
	 * @param string $connection_id Connection id.
	 * @return array<string,mixed>|null
	 */
	private static function stored( string $connection_id ): ?array {
		$data = get_option( self::OPTION . $connection_id, null );
		return is_array( $data ) && is_array( $data['models'] ?? null ) ? $data : null;
	}

	/**
	 * The list as the card shows it: id, name, price when known, whether it can retire, and
	 * whether it is fit for texts, as far as the provider says.
	 *
	 * @param mixed $models Models as a provider returned them.
	 * @return array<int,array<string,mixed>>
	 */
	private static function clean( $models ): array {
		$clean = array();
		foreach ( is_array( $models ) ? $models : array() as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$id = Writing::model_id( $entry['id'] ?? null );
			if ( '' === $id || isset( $clean[ $id ] ) ) {
				continue;
			}
			$price        = $entry['price'] ?? null;
			$known        = is_array( $price ) && 2 === count( $price ) && is_numeric( $price[0] ) && is_numeric( $price[1] );
			$clean[ $id ] = array(
				'id'         => $id,
				'name'       => is_string( $entry['name'] ?? null ) && '' !== trim( $entry['name'] ) ? sanitize_text_field( $entry['name'] ) : $id,
				'price'      => $known ? array( (float) $price[0], (float) $price[1] ) : Pricing::price( $id ),
				'retires_at' => is_string( $entry['retires_at'] ?? null ) && preg_match( '/\A\d{4}-\d\d-\d\d\z/', $entry['retires_at'] ) ? $entry['retires_at'] : '',
				'suitable'   => is_bool( $entry['suitable'] ?? null ) ? $entry['suitable'] : null,
			);
		}
		return array_values( $clean );
	}
}
