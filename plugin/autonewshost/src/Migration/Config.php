<?php
/**
 * Reads the configuration of the former Python version.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Migration;

use Autonewshost\Show\Importer;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a decoded `config.json` into the newsroom, presenters, shows and schedules it
 * describes. Writes nothing. Only the settings listed in used() are read; everything
 * else is named, never with its value, so that no key or password leaves the file.
 */
final class Config {

	/**
	 * Hours between two editions that the Python version accepted.
	 */
	private const INTERVALS = array( 1, 2, 3, 4, 6, 8, 12, 24 );

	private const WEEKDAYS = array(
		'daily'    => array(),
		'weekdays' => array( 1, 2, 3, 4, 5 ),
		'weekends' => array( 6, 7 ),
	);

	/**
	 * What the configuration contains.
	 *
	 * @param array<string,mixed> $config Decoded configuration.
	 * @return array{newsroom:array<string,mixed>,presenters:array<string,array{name:string,voice:string}>,shows:array<string,array<string,mixed>>,notes:string[],not_imported:string[]}
	 *         Shows by old id, each with `data` (for Template::save()), `presenters` (keys of
	 *         `presenters`) and `schedule` (plan without title, or null).
	 */
	public static function read( array $config ): array {
		$notes   = array();
		$title   = self::line( $config['title'] ?? '' );
		$title   = '' !== $title ? $title : __( 'Imported newsroom', 'autonewshost' );
		$hosts   = self::objects( $config['hosts'] ?? null );
		$entries = self::entries( $config, $notes );

		$presenters = array();
		foreach ( $hosts as $id => $host ) {
			$presenter = self::presenter( $host );
			if ( $presenter ) {
				$presenters[ (string) $id ] = $presenter;
			} else {
				/* translators: %s: id of a host. */
				$notes[] = sprintf( __( 'Host "%s" has no name and was skipped.', 'autonewshost' ), self::key( (string) $id ) );
			}
		}
		if ( ! $hosts ) {
			$presenter = self::presenter( self::objects( $config )['presenter_settings'] ?? array() );
			if ( $presenter ) {
				$presenters[''] = $presenter;
			}
		}

		// The show importer of the templates only gets what it can take over.
		$common = array_intersect_key( $config, array_flip( array( 'title', 'language', 'max_items', 'target_duration_seconds', 'category_filter', 'source_policy', 'telegram' ) ) );
		$common = array( 'title' => $title ) + self::clean( $common );
		$clean  = array();
		foreach ( $entries as $id => $entry ) {
			$clean[] = array( 'id' => $id ) + self::clean( array_intersect_key( $entry, $common + array_flip( array( 'language', 'max_items', 'target_duration_seconds', 'category_filter', 'source_policy', 'telegram' ) ) ) );
		}
		$imported = $clean ? Importer::from_config( array( 'shows' => $clean ) + $common, 1 ) : array(
			'shows' => array(),
			'notes' => array(),
		);
		$notes    = array_merge( $notes, $imported['notes'] );

		$shows  = array();
		$titles = array();
		foreach ( $imported['shows'] as $id => $data ) {
			$id    = (string) $id;
			$entry = $entries[ $id ];
			if ( '' === $data['title'] ) {
				$data['title'] = $id;
			}
			// Shows are recognised by their title, so two of them must not share one.
			if ( isset( $titles[ $data['title'] ] ) ) {
				$data['title'] .= ' (' . $id . ')';
			}
			$titles[ $data['title'] ] = true;

			$chosen = array();
			foreach ( array( 'host_id', 'co_host_id' ) as $field ) {
				$host = self::line( $entry[ $field ] ?? '' );
				if ( '' === $host ) {
					continue;
				}
				if ( isset( $presenters[ $host ] ) ) {
					$chosen[] = $host;
				} else {
					/* translators: 1: show id, 2: id of a host. */
					$notes[] = sprintf( __( '%1$s: the host "%2$s" is not defined.', 'autonewshost' ), $id, self::key( $host ) );
				}
			}
			$shows[ $id ] = array(
				'data'       => $data,
				'presenters' => array_values( array_unique( $chosen ) ),
				'schedule'   => self::schedule( $id, $config, $entry, $notes ),
			);
		}

		$settings = self::objects( $config )['presenter_settings'] ?? array();
		$scenes   = is_array( $settings['scenes'] ?? null ) ? $settings['scenes'] : array();
		$language = strtolower( substr( self::line( $config['language'] ?? '' ), 0, 2 ) );

		return array(
			'newsroom'     => array(
				'name'     => $title,
				'language' => preg_match( '/^[a-z]{2}$/', $language ) ? $language : substr( (string) get_locale(), 0, 2 ),
				'style'    => array(
					'station_name' => $title,
					'greeting'     => str_replace( '{title}', $title, self::line( $scenes['intro_text'] ?? '' ) ),
					'sign_off'     => str_replace( '{title}', $title, self::line( $scenes['outro_text'] ?? '' ) ),
				),
			),
			'presenters'   => $presenters,
			'shows'        => $shows,
			'notes'        => array_values( array_unique( $notes ) ),
			'not_imported' => self::not_imported( $config, (bool) $hosts ),
		);
	}

	/**
	 * Names of all settings of the file that are not read.
	 *
	 * @param array<string,mixed> $config    Decoded configuration.
	 * @param bool                $has_hosts Whether the file has a list of hosts.
	 * @return string[] Paths such as "media" or "shows.main.studio_id".
	 */
	public static function not_imported( array $config, bool $has_hosts ): array {
		$paths = array();
		self::walk( $config, self::used( $has_hosts ), '', $paths );
		return array_values( array_unique( $paths ) );
	}

	/**
	 * The settings read() uses. `true` takes the whole value, an array lists the used parts,
	 * `*` stands for every entry of a list.
	 *
	 * @param bool $has_hosts Whether the file has a list of hosts.
	 * @return array<string,mixed>
	 */
	private static function used( bool $has_hosts ): array {
		$schedule = array_fill_keys( array( 'enabled', 'interval_hours', 'start_hour_local', 'days' ), true );
		$show     = array(
			'title'                   => true,
			'language'                => true,
			'max_items'               => true,
			'target_duration_seconds' => true,
			'category_filter'         => true,
			'source_policy'           => array(
				'blocked_domains'   => true,
				'excluded_keywords' => true,
			),
			'telegram'                => array( 'enabled' => true ),
			'automation'              => $schedule,
		);
		$settings = array(
			'scenes' => array(
				'intro_text' => true,
				'outro_text' => true,
			),
		);
		if ( ! $has_hosts ) {
			$settings += array(
				'name'        => true,
				'voice_model' => true,
			);
		}
		return $show + array(
			'presenter_settings' => $settings,
			'hosts'              => array(
				'*' => array(
					'name'        => true,
					'voice_model' => true,
				),
			),
			'shows'              => array(
				'*' => $show + array(
					'id'         => true,
					'schedule'   => $schedule,
					'host_id'    => true,
					'co_host_id' => true,
				),
			),
		);
	}

	/**
	 * Collects the paths that the specification does not name.
	 *
	 * @param array<mixed>        $data   Part of the configuration.
	 * @param array<string,mixed> $spec   Matching part of used().
	 * @param string              $prefix Path so far.
	 * @param string[]            $paths  Result, extended.
	 */
	private static function walk( array $data, array $spec, string $prefix, array &$paths ): void {
		foreach ( $data as $key => $value ) {
			$name = is_array( $value ) && isset( $value['id'] ) && is_int( $key ) ? self::key( self::line( $value['id'] ) ) : self::key( (string) $key );
			$part = $spec[ $key ] ?? $spec['*'] ?? null;
			if ( null === $part ) {
				$paths[] = $prefix . $name;
			} elseif ( is_array( $part ) && is_array( $value ) ) {
				self::walk( $value, $part, $prefix . $name . '.', $paths );
			} elseif ( is_array( $part ) ) {
				$paths[] = $prefix . $name;
			}
		}
	}

	/**
	 * Entries of `shows` by id, or one show "main" when there is no such list.
	 *
	 * @param array<string,mixed> $config Decoded configuration.
	 * @param string[]            $notes  Notes, extended.
	 * @return array<string,array<string,mixed>>
	 */
	private static function entries( array $config, array &$notes ): array {
		if ( ! isset( $config['shows'] ) || ! is_array( $config['shows'] ) ) {
			return array( 'main' => array() );
		}
		$entries = array();
		foreach ( array_values( $config['shows'] ) as $index => $entry ) {
			$id = is_array( $entry ) ? sanitize_key( self::line( $entry['id'] ?? '' ) ) : '';
			if ( '' === $id || isset( $entries[ $id ] ) ) {
				/* translators: %d: position in the list. */
				$notes[] = sprintf( __( 'Show number %d has no unique id and was skipped.', 'autonewshost' ), $index + 1 );
				continue;
			}
			$entries[ $id ] = $entry;
		}
		return $entries;
	}

	/**
	 * Schedule of a show: the common `automation` with the show's own on top.
	 *
	 * @param string              $id     Old show id.
	 * @param array<string,mixed> $config Decoded configuration.
	 * @param array<string,mixed> $entry  Entry of the show.
	 * @param string[]            $notes  Notes, extended.
	 * @return array<string,mixed>|null Plan fields; always switched off.
	 */
	private static function schedule( string $id, array $config, array $entry, array &$notes ): ?array {
		$automation = array();
		$found      = false;
		foreach ( array( $config['automation'] ?? null, $entry['automation'] ?? null, $entry['schedule'] ?? null ) as $part ) {
			if ( is_array( $part ) ) {
				$automation = array_merge( $automation, $part );
				$found      = true;
			}
		}
		// Without "enabled" the Python version ran the schedule.
		if ( ! $found || ! filter_var( $automation['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN ) ) {
			return null;
		}
		$interval = $automation['interval_hours'] ?? 1;
		$start    = $automation['start_hour_local'] ?? 0;
		$days     = $automation['days'] ?? 'daily';
		if ( ! in_array( $interval, self::INTERVALS, true ) || ! is_int( $start ) || $start < 0 || $start > 23 || ! is_string( $days ) || ! isset( self::WEEKDAYS[ $days ] ) ) {
			/* translators: %s: show id. */
			$notes[] = sprintf( __( '%s: the schedule has invalid values and was not imported.', 'autonewshost' ), $id );
			return null;
		}
		$times = array();
		for ( $hour = 0; $hour < 24; $hour++ ) {
			if ( 0 === ( $hour - $start ) % $interval ) {
				$times[] = sprintf( '%02d:00', $hour );
			}
		}
		$zone = self::line( $automation['timezone'] ?? 'UTC' );
		if ( wp_timezone_string() !== $zone ) {
			/* translators: 1: show id, 2: old time zone, 3: time zone of the site. */
			$notes[] = sprintf( __( '%1$s: the times were meant for the time zone %2$s, but now apply in the time zone of the site (%3$s).', 'autonewshost' ), $id, $zone, wp_timezone_string() );
		}
		return array(
			'enabled'  => false,
			'times'    => $times,
			'weekdays' => self::WEEKDAYS[ $days ],
		);
	}

	/**
	 * Name and voice of a host, null without a name.
	 *
	 * @param array<string,mixed> $host Host or presenter settings.
	 * @return array{name:string,voice:string}|null
	 */
	private static function presenter( array $host ): ?array {
		$name  = self::line( $host['name'] ?? '' );
		$voice = self::line( $host['voice_model'] ?? '' );
		if ( '' === $name ) {
			return null;
		}
		return array(
			'name'  => $name,
			'voice' => preg_match( '/^[A-Za-z]{2}_[A-Za-z]{2}-[A-Za-z0-9_]+-(x_low|low|medium|high)$/', $voice ) ? $voice : '',
		);
	}

	/**
	 * Drops values whose type the show importer cannot take.
	 *
	 * @param array<string,mixed> $fields Settings of a show.
	 * @return array<string,mixed>
	 */
	private static function clean( array $fields ): array {
		foreach ( $fields as $key => $value ) {
			$wants_array = in_array( $key, array( 'category_filter', 'source_policy', 'telegram' ), true );
			if ( is_array( $value ) !== $wants_array ) {
				unset( $fields[ $key ] );
			}
		}
		return $fields;
	}

	/**
	 * The entries of the configuration that are objects themselves.
	 *
	 * @param mixed $value Object.
	 * @return array<array<mixed>>
	 */
	private static function objects( mixed $value ): array {
		return is_array( $value ) ? array_filter( $value, 'is_array' ) : array();
	}

	/**
	 * A name of the file that is safe to show.
	 *
	 * @param string $key Key or id.
	 */
	private static function key( string $key ): string {
		return preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $key ) ? $key : '?';
	}

	/**
	 * A scalar as one clean line, anything else as empty string.
	 *
	 * @param mixed $value Value.
	 */
	private static function line( mixed $value ): string {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}
}
