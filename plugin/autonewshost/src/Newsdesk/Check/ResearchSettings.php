<?php
/**
 * Counter research of one newsroom: the two switches, its domain lists and its daily limit.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Check;

use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Connections\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * Stored at the newsroom post. Off until somebody switches it on. Callers check the rights.
 */
final class ResearchSettings {

	public const META = 'anh_research';

	/**
	 * Daily price cap of one newsroom in the site currency. 0 means no search.
	 */
	public const DEFAULT_DAILY_COST = '0.50';

	/**
	 * Settings of a newsroom.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array{enabled:bool,drafts:bool,allow:string[],block:string[],daily_cost:string}
	 */
	public static function get( int $newsroom ): array {
		$stored = $newsroom > 0 ? (array) get_post_meta( $newsroom, self::META, true ) : array();
		return array(
			'enabled'    => ! empty( $stored['enabled'] ),
			'drafts'     => ! empty( $stored['drafts'] ),
			'allow'      => Budget::normalize_domains( (array) ( $stored['allow'] ?? array() ) ),
			'block'      => Budget::normalize_domains( (array) ( $stored['block'] ?? array() ) ),
			'daily_cost' => (string) ( $stored['daily_cost'] ?? self::DEFAULT_DAILY_COST ),
		);
	}

	/**
	 * Why counter research cannot be switched on, "" when it can.
	 */
	public static function unavailable(): string {
		return ExternalSearch::available()
			? ''
			: __( 'Counter research needs a connection for the news search and one for article texts.', 'autonewshost' );
	}

	/**
	 * Saves the fields that are given; the others stay.
	 *
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $input    enabled, drafts, allow, block, daily_cost.
	 * @return true|\WP_Error
	 */
	public static function save( int $newsroom, array $input ) {
		$new = self::get( $newsroom );
		foreach ( array( 'enabled', 'drafts' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$value = filter_var( $input[ $key ], FILTER_VALIDATE_BOOLEAN );
				if ( 'enabled' === $key && $value && ! $new['enabled'] && '' !== self::unavailable() ) {
					return new \WP_Error( 'anh_research_unavailable', self::unavailable() );
				}
				$new[ $key ] = $value;
			}
		}
		foreach ( array( 'allow', 'block' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$list        = is_array( $input[ $key ] ) ? $input[ $key ] : (array) preg_split( '/[\s,;]+/', (string) ( is_scalar( $input[ $key ] ) ? $input[ $key ] : '' ) );
				$list        = array_filter( $list, 'is_scalar' );
				$new[ $key ] = array_slice( Budget::normalize_domains( $list ), 0, 200 );
			}
		}
		if ( array_key_exists( 'daily_cost', $input ) ) {
			$cost = str_replace( ',', '.', trim( (string) ( is_scalar( $input['daily_cost'] ) ? $input['daily_cost'] : '' ) ) );
			if ( ! is_numeric( $cost ) || (float) $cost < 0 || (float) $cost > 1000 ) {
				return new \WP_Error( 'anh_research_cost', __( 'The daily limit must be a number from 0 to 1000.', 'autonewshost' ) );
			}
			$new['daily_cost'] = $cost;
		}
		update_post_meta( $newsroom, self::META, $new );
		return true;
	}

	/**
	 * Daily price cap of a newsroom in US dollars.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function daily_cost_usd( int $newsroom ): float {
		$amount = (float) str_replace( ',', '.', self::get( $newsroom )['daily_cost'] );
		return $amount > 0 ? Currency::to_usd( $amount, Currency::code(), Currency::rate() ) : 0.0;
	}
}
