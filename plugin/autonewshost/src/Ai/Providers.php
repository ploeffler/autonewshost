<?php
/**
 * Facts about the AI providers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Reads data/ki-anbieter.json, the one place for costs, free models, terms and addresses of the AI providers.
 * The page docs/ki-anbieter.md is made from the same file (bin/ki-anbieter.py). Never goes online.
 *
 * Every fact has: value (for the plugin), text (German, for the page), source, checked (Y-m-d) and status.
 *
 * - coverage:     list of "texts", "videos"
 * - minimum:      { usd: number|null }, the smallest top-up; null = not known
 * - free:         { kind: none|tier|models|unknown, models: string[] }
 * - model:        { id, input_usd, output_usd }, the preselected model and its price per million tokens
 * - subscription: { included: bool, plans: { name, usd }[] }, credit per month that a subscription includes
 * - eu:           { rule: none|paid_only|eu_routing_extra|unknown }
 * - key_url, credit_url, base_url: https address
 */
final class Providers {

	public const SCHEMA      = 1;
	public const IDS         = array( 'openhands', 'anthropic', 'openai', 'gemini', 'openrouter' );
	public const FACTS       = array( 'coverage', 'minimum', 'free', 'model', 'subscription', 'eu', 'key_url', 'credit_url', 'base_url' );
	public const CONFIRMED   = 'bestaetigt';
	public const UNCONFIRMED = 'nicht bestaetigt';

	/**
	 * The file, decoded and checked.
	 *
	 * @var array<string,array<string,mixed>>|null
	 */
	private static ?array $all = null;

	/**
	 * Every provider that is valid in the file, in the order of the file.
	 *
	 * @return array<string,array{id:string,name:string,facts:array<string,array{value:mixed,text:string,source:string,checked:string,status:string}>}> By id.
	 */
	public static function all(): array {
		if ( null === self::$all ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.
			$json      = is_readable( self::file() ) ? (string) file_get_contents( self::file() ) : '';
			self::$all = self::parse( json_decode( $json, true ) );
		}
		return self::$all;
	}

	/**
	 * One provider.
	 *
	 * @param string $id One of IDS.
	 * @return array{id:string,name:string,facts:array<string,array{value:mixed,text:string,source:string,checked:string,status:string}>}|null Null if unknown or invalid.
	 */
	public static function get( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * Path of the file.
	 */
	public static function file(): string {
		return ANH_DIR . 'data/ki-anbieter.json';
	}

	/**
	 * The valid providers of decoded data; everything else is left out.
	 *
	 * @param mixed $data Decoded file.
	 * @return array<string,array<string,mixed>> By id.
	 */
	public static function parse( $data ): array {
		$all = array();
		if ( ! is_array( $data ) || self::SCHEMA !== ( $data['schema'] ?? null ) || ! is_array( $data['providers'] ?? null ) ) {
			return $all;
		}
		foreach ( $data['providers'] as $provider ) {
			if ( ! self::errors( $provider ) && ! isset( $all[ $provider['id'] ] ) ) {
				$all[ $provider['id'] ] = $provider;
			}
		}
		return $all;
	}

	/**
	 * Errors of one provider.
	 *
	 * @param mixed $provider Provider from the file.
	 * @return string[] Empty when valid.
	 */
	public static function errors( $provider ): array {
		if ( ! is_array( $provider ) || ! in_array( $provider['id'] ?? null, self::IDS, true ) ) {
			return array( 'unknown provider' );
		}
		$errors = array();
		if ( ! self::is_text( $provider['name'] ?? null ) ) {
			$errors[] = 'name';
		}
		$facts = is_array( $provider['facts'] ?? null ) ? $provider['facts'] : array();
		foreach ( array_diff( array_keys( $facts ), self::FACTS ) as $key ) {
			$errors[] = $key . ': unknown fact';
		}
		foreach ( self::FACTS as $key ) {
			$fact = $facts[ $key ] ?? null;
			if ( ! is_array( $fact ) || ! array_key_exists( 'value', $fact ) ) {
				$errors[] = $key . ': missing';
				continue;
			}
			if ( ! self::is_value( $key, $fact['value'] ) ) {
				$errors[] = $key . ': value';
			}
			if ( ! self::is_text( $fact['text'] ?? null ) ) {
				$errors[] = $key . ': text';
			}
			if ( ! self::is_address( $fact['source'] ?? null ) ) {
				$errors[] = $key . ': source';
			}
			if ( ! self::is_date( $fact['checked'] ?? null ) ) {
				$errors[] = $key . ': checked';
			}
			if ( ! in_array( $fact['status'] ?? null, array( self::CONFIRMED, self::UNCONFIRMED ), true ) ) {
				$errors[] = $key . ': status';
			}
		}
		return $errors;
	}

	/**
	 * Whether the value of a fact has the right form.
	 *
	 * @param string $key   One of FACTS.
	 * @param mixed  $value Value.
	 */
	private static function is_value( string $key, $value ): bool {
		if ( str_ends_with( $key, '_url' ) ) {
			return self::is_address( $value );
		}
		if ( ! is_array( $value ) ) {
			return false;
		}
		switch ( $key ) {
			case 'coverage':
				return array() !== $value && array_is_list( $value ) && ! array_filter( $value, static fn( $part ): bool => ! in_array( $part, array( 'texts', 'videos' ), true ) );
			case 'minimum':
				return array_key_exists( 'usd', $value ) && ( null === $value['usd'] || self::is_amount( $value['usd'] ) );
			case 'free':
				return in_array( $value['kind'] ?? null, array( 'none', 'tier', 'models', 'unknown' ), true )
					&& is_array( $value['models'] ?? null )
					&& array_is_list( $value['models'] )
					&& ! array_filter( $value['models'], static fn( $id ): bool => ! self::is_model( $id ) )
					&& ( 'models' !== $value['kind'] || array() !== $value['models'] );
			case 'model':
				return self::is_model( $value['id'] ?? null ) && self::is_amount( $value['input_usd'] ?? null ) && self::is_amount( $value['output_usd'] ?? null );
			case 'subscription':
				if ( ! is_bool( $value['included'] ?? null ) || ! is_array( $value['plans'] ?? null ) || ! array_is_list( $value['plans'] ) || ( array() !== $value['plans'] ) !== $value['included'] ) {
					return false;
				}
				foreach ( $value['plans'] as $plan ) {
					if ( ! is_array( $plan ) || ! self::is_text( $plan['name'] ?? null ) || ! self::is_amount( $plan['usd'] ?? null ) ) {
						return false;
					}
				}
				return true;
			case 'eu':
				return in_array( $value['rule'] ?? null, array( 'none', 'paid_only', 'eu_routing_extra', 'unknown' ), true );
		}
		return false;
	}

	/**
	 * Whether this is text without markup.
	 *
	 * @param mixed $text Text.
	 */
	private static function is_text( $text ): bool {
		return is_string( $text ) && '' !== trim( $text ) && ! preg_match( '/[<>\x00-\x1f]/', $text );
	}

	/**
	 * Whether this is the id of a model.
	 *
	 * @param mixed $id Id.
	 */
	private static function is_model( $id ): bool {
		return is_string( $id ) && 1 === preg_match( '~\A[a-z0-9][a-z0-9._:/-]*\z~i', $id );
	}

	/**
	 * Whether this is an amount of money.
	 *
	 * @param mixed $amount Amount.
	 */
	private static function is_amount( $amount ): bool {
		return ( is_int( $amount ) || is_float( $amount ) ) && $amount >= 0;
	}

	/**
	 * Whether this is a day as Y-m-d.
	 *
	 * @param mixed $day Day.
	 */
	private static function is_date( $day ): bool {
		return is_string( $day )
			&& 1 === preg_match( '/\A(\d{4})-(\d\d)-(\d\d)\z/', $day, $part )
			&& checkdate( (int) $part[2], (int) $part[3], (int) $part[1] );
	}

	/**
	 * Whether this is an https address with a host name, without user, port or characters that end an attribute.
	 *
	 * @param mixed $url Address.
	 */
	private static function is_address( $url ): bool {
		return is_string( $url ) && 1 === preg_match( '~\Ahttps://(?:[a-z0-9-]+\.)+[a-z]{2,}(?:/[a-z0-9._\~/?=&#%+-]*)?\z~', strtolower( $url ) );
	}
}
