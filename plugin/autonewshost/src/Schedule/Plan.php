<?php
/**
 * The data of one schedule and the times it produces.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Schedule;

defined( 'ABSPATH' ) || exit;

/**
 * Pure logic: no database, no WordPress settings.
 */
final class Plan {

	public const MIN_INTERVAL = 5;

	/**
	 * Value of every field of a new schedule.
	 *
	 * `times` are fixed times "HH:MM". `interval` (minutes, 0 = off) adds slots between `from`
	 * and `to`. Weekdays are 1 (Monday) to 7, empty means every day. `exceptions` are dates
	 * "Y-m-d" without any slot.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'title'      => '',
			'enabled'    => true,
			'times'      => array(),
			'interval'   => 0,
			'from'       => '00:00',
			'to'         => '23:59',
			'weekdays'   => array(),
			'exceptions' => array(),
		);
	}

	/**
	 * Brings input into the shape of defaults(). Unknown keys are dropped; wrong values stay,
	 * so that validate() can report them.
	 *
	 * @param array<string,mixed> $input Raw fields.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $input ): array {
		$data = array_merge( self::defaults(), array_intersect_key( $input, self::defaults() ) );
		foreach ( array( 'title', 'from', 'to' ) as $key ) {
			$data[ $key ] = self::text( $data[ $key ] );
		}
		$data['enabled']  = filter_var( $data['enabled'], FILTER_VALIDATE_BOOLEAN );
		$data['interval'] = max( 0, (int) $data['interval'] );
		foreach ( array( 'times', 'exceptions' ) as $key ) {
			$values = array_filter( array_map( array( self::class, 'text' ), (array) $data[ $key ] ), static fn( string $v ): bool => '' !== $v );
			$values = array_values( array_unique( $values ) );
			sort( $values );
			$data[ $key ] = $values;
		}
		$days = array_values( array_unique( array_map( 'intval', (array) $data['weekdays'] ) ) );
		sort( $days );
		$data['weekdays'] = $days;
		return $data;
	}

	/**
	 * Errors of a sanitised schedule.
	 *
	 * @param array<string,mixed> $data Result of sanitize().
	 * @return string[] Empty when the schedule is valid.
	 */
	public static function validate( array $data ): array {
		$errors = array();
		if ( '' === $data['title'] ) {
			$errors[] = __( 'The schedule needs a title.', 'autonewshost' );
		}
		foreach ( array_merge( $data['times'], array( $data['from'], $data['to'] ) ) as $time ) {
			if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
				$errors[] = __( 'Times must be given as HH:MM.', 'autonewshost' );
				break;
			}
		}
		if ( $data['interval'] && ( $data['interval'] < self::MIN_INTERVAL || $data['interval'] > 1440 ) ) {
			/* translators: %d: shortest interval in minutes. */
			$errors[] = sprintf( __( 'The interval must be between %d and 1440 minutes.', 'autonewshost' ), self::MIN_INTERVAL );
		}
		if ( $data['interval'] && $data['from'] > $data['to'] ) {
			$errors[] = __( 'The interval must end after it starts.', 'autonewshost' );
		}
		if ( array_diff( $data['weekdays'], range( 1, 7 ) ) ) {
			$errors[] = __( 'Weekdays are numbers from 1 to 7.', 'autonewshost' );
		}
		foreach ( $data['exceptions'] as $date ) {
			$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
			if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
				$errors[] = __( 'Exceptions must be dates as YYYY-MM-DD.', 'autonewshost' );
				break;
			}
		}
		return $errors;
	}

	/**
	 * Planned times within a range, both ends included, ascending.
	 *
	 * Days and times are local to the time zone. A fixed time skipped by the switch to
	 * summer time moves one hour later; a time that occurs twice counts once. Interval
	 * slots step in real time, so the doubled hour in autumn is covered.
	 *
	 * @param array<string,mixed> $data Valid schedule.
	 * @param \DateTimeZone       $zone Time zone of the site.
	 * @param int                 $from Unix time.
	 * @param int                 $to   Unix time.
	 * @return int[] Unix times.
	 */
	public static function slots( array $data, \DateTimeZone $zone, int $from, int $to ): array {
		if ( ! $data['enabled'] || $from > $to ) {
			return array();
		}
		$slots = array();
		$day   = ( new \DateTimeImmutable( '@' . $from ) )->setTimezone( $zone )->setTime( 12, 0 );
		$end   = ( new \DateTimeImmutable( '@' . $to ) )->setTimezone( $zone )->setTime( 12, 0 );
		for ( ; $day <= $end; $day = $day->modify( '+1 day' ) ) {
			if ( in_array( $day->format( 'Y-m-d' ), $data['exceptions'], true )
				|| ( $data['weekdays'] && ! in_array( (int) $day->format( 'N' ), $data['weekdays'], true ) ) ) {
				continue;
			}
			foreach ( $data['times'] as $time ) {
				$slots[] = self::at( $day, $time );
			}
			if ( $data['interval'] ) {
				$start = self::at( $day, $data['from'] );
				$stop  = self::at( $day, $data['to'] );
				if ( $start <= $stop ) {
					$slots = array_merge( $slots, range( $start, $stop, $data['interval'] * 60 ) );
				}
			}
		}
		$slots = array_unique( array_filter( $slots, static fn( int $slot ): bool => $slot >= $from && $slot <= $to ) );
		sort( $slots );
		return $slots;
	}

	/**
	 * Unix time of a local time on a day.
	 *
	 * @param \DateTimeImmutable $day  Day in the target zone.
	 * @param string             $time "HH:MM".
	 */
	private static function at( \DateTimeImmutable $day, string $time ): int {
		list( $hour, $minute ) = array_map( 'intval', explode( ':', $time ) );
		return $day->setTime( $hour, $minute )->getTimestamp();
	}

	/**
	 * A scalar as trimmed string, anything else as empty string.
	 *
	 * @param mixed $value Value.
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
