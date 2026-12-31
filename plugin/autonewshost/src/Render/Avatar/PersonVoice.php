<?php
/**
 * The voice of the avatar service of each person, and who speaks for them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Stored in class Config: `voices` has the voice, `voice_settings` has speed, pitch, emotion and
 * `prefer`, which earlier versions used to choose the service. Only what differs from DEFAULTS is
 * stored there.
 *
 * The order of a clip keeps what it was planned with, so a change never mixes two voices in an
 * episode that has begun.
 */
final class PersonVoice {

	public const DEFAULTS = array(
		'speed'   => 1.0,
		'pitch'   => 0,
		'emotion' => 'neutral',
		'prefer'  => false,
	);

	public const SERVER  = 'server';
	public const SERVICE = 'service';
	public const NOBODY  = 'nobody';

	/**
	 * Voice and settings of a person.
	 *
	 * @param int $id Staff id.
	 * @return array{voice:string,speed:float,pitch:int,emotion:string,prefer:bool} `voice` is empty if none is chosen.
	 */
	public static function of( int $id ): array {
		$config = Config::all();
		$stored = is_array( $config['voice_settings'] ) ? $config['voice_settings'][ $id ] ?? array() : array();
		$stored = array_filter( is_array( $stored ) ? $stored : array(), 'is_scalar' ) + self::DEFAULTS;
		return array(
			'voice'   => (string) ( $config['voices'][ $id ] ?? '' ),
			'speed'   => (float) $stored['speed'],
			'pitch'   => (int) $stored['pitch'],
			'emotion' => (string) $stored['emotion'],
			'prefer'  => (bool) $stored['prefer'],
		);
	}

	/**
	 * Checks new values and stores them. The caller checks the nonce.
	 *
	 * @param Actor               $actor Who acts; needs the right to manage settings, as the switch causes costs.
	 * @param int                 $id    Staff id of a presenter.
	 * @param array<string,mixed> $input voice (empty for none), speed, pitch, emotion, prefer; what is missing stays.
	 * @return true|\WP_Error
	 */
	public static function save( Actor $actor, int $id, array $input ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null );
		if ( $denied ) {
			return $denied;
		}
		if ( Roles::PRESENTER !== Repository::member( $id )?->role ) {
			return NewsroomGuard::invalid( array( __( 'This presenter does not exist.', 'autonewshost' ) ) );
		}
		$driver = Config::driver();
		$voice  = isset( $input['voice'] ) ? NewsroomGuard::text( $input['voice'] ) : self::of( $id )['voice'];
		if ( ! $driver instanceof SoundDriver || ( isset( $input['voice'] ) && '' !== $voice && ! isset( $driver->speech()['voices'][ $voice ] ) ) ) {
			return NewsroomGuard::invalid( array( __( 'The avatar service does not have this voice.', 'autonewshost' ) ) );
		}
		$settings = self::read( $driver, $id, $input );
		if ( null === $settings ) {
			return NewsroomGuard::invalid( array( self::refusal( $driver ) ) );
		}
		$config = Config::all();
		Config::save_use(
			$config['enabled'],
			$config['driver'],
			$config['max_day_usd'],
			$config['usd_per_minute'],
			array(
				'voices'         => array_filter( array( $id => $voice ) + $config['voices'] ),
				'voice_settings' => array_filter( array( $id => $settings ) + $config['voice_settings'] ),
			)
		);
		NewsroomGuard::log( $actor, 'avatar_service', 0, 'updated' );
		return true;
	}

	/**
	 * Checks settings from outside.
	 *
	 * @param SoundDriver         $driver Service.
	 * @param int                 $id     Staff id.
	 * @param array<string,mixed> $input  speed, pitch, emotion, prefer; what is missing stays.
	 * @return array<string,mixed>|null What differs from DEFAULTS, for `voice_settings`; null if a value is not allowed.
	 */
	public static function read( SoundDriver $driver, int $id, array $input ): ?array {
		$values = array_intersect_key( self::of( $id ), self::DEFAULTS );
		if ( isset( $input['prefer'] ) ) {
			$values['prefer'] = ! empty( $input['prefer'] );
		}
		$given = array_intersect_key( $input, array_flip( array( 'speed', 'pitch', 'emotion' ) ) );
		if ( $given ) {
			if ( ! $driver instanceof Expressive ) {
				return null;
			}
			$given = array_map( static fn( mixed $value ): string => trim( NewsroomGuard::text( $value ) ), $given );
			if ( isset( $given['speed'] ) ) {
				$speed          = str_replace( ',', '.', $given['speed'] );
				$given['speed'] = is_numeric( $speed ) ? (float) $speed : null;
			}
			if ( isset( $given['pitch'] ) ) {
				$pitch          = filter_var( $given['pitch'], FILTER_VALIDATE_INT );
				$given['pitch'] = false === $pitch ? null : $pitch;
			}
			if ( self::allowed( $driver, $given ) !== $given ) {
				return null;
			}
			if ( isset( $given['speed'] ) ) {
				$given['speed'] = round( $given['speed'], 2 );
			}
			$values = array_merge( $values, $given );
		}
		return self::changes( $values );
	}

	/**
	 * Text for a value that is not allowed.
	 *
	 * @param SoundDriver $driver Service.
	 */
	public static function refusal( SoundDriver $driver ): string {
		if ( ! $driver instanceof Expressive ) {
			return __( 'This avatar service has no speed, pitch or mood to set.', 'autonewshost' );
		}
		$limits = $driver->voice_limits();
		/* translators: 1: lowest speed, 2: highest speed, 3: lowest pitch, 4: highest pitch. */
		return sprintf( __( 'A setting of a voice is not usable. The speed is between %1$s and %2$s, the pitch a whole number from %3$d to %4$d, and the mood one from the list.', 'autonewshost' ), number_format_i18n( $limits['speed'][0], 1 ), number_format_i18n( $limits['speed'][1], 1 ), $limits['pitch'][0], $limits['pitch'][1] );
	}

	/**
	 * Settings for the order of a sound: only what differs from the voice as it is and what this
	 * service takes. Empty for everybody whose voice was never changed.
	 *
	 * @param int         $id     Staff id.
	 * @param SoundDriver $driver Service.
	 * @return array{speed?:float,pitch?:int,emotion?:string}
	 */
	public static function for_order( int $id, SoundDriver $driver ): array {
		$values = array_diff_key( self::changes( self::of( $id ) ), array( 'prefer' => 0 ) );
		// ElevenLabs takes neither speed nor pitch nor mood.
		if ( str_starts_with( self::of( $id )['voice'], FalDriver::ELEVEN_PREFIX ) ) {
			return array();
		}
		return $driver instanceof Expressive ? self::allowed( $driver, $values ) : array();
	}

	/**
	 * Whether this server can speak at all.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public static function server_speaks( Host $host, Process $process ): bool {
		return '' === Clip::local_speech( $host, $process )->unavailable_reason();
	}

	/**
	 * Whether this server speaks for a person: if it can, and the service cannot, because it is
	 * not set up (Voiceover::ready()) or has no voice for them. This is the only place that
	 * decides it; a clip keeps the answer as `local`. The stored `prefer` of earlier versions
	 * has no effect any more: a set up service always comes first, and this server stands in.
	 *
	 * @param int  $id     Staff id, 0 if unknown.
	 * @param bool $server Result of server_speaks().
	 */
	public static function here( int $id, bool $server ): bool {
		return $server && ! ( Voiceover::ready() && '' !== Voiceover::voice_of( $id ) );
	}

	/**
	 * Who speaks for a person in videos of the service.
	 *
	 * @param int         $id     Staff id.
	 * @param SoundDriver $driver Service.
	 * @param bool        $server Result of server_speaks().
	 * @return string SERVER, SERVICE, or NOBODY if voice or price is missing.
	 */
	public static function speaker( int $id, SoundDriver $driver, bool $server ): string {
		if ( self::here( $id, $server ) ) {
			return self::SERVER;
		}
		return isset( $driver->speech()['voices'][ self::of( $id )['voice'] ] ) && (float) Config::all()['usd_per_1000'] > 0 ? self::SERVICE : self::NOBODY;
	}

	/**
	 * What differs from DEFAULTS, in their order, so that equal settings look the same.
	 *
	 * @param array<string,mixed> $values Values.
	 * @return array<string,mixed>
	 */
	private static function changes( array $values ): array {
		$found = array();
		foreach ( self::DEFAULTS as $name => $value ) {
			if ( isset( $values[ $name ] ) && $values[ $name ] !== $value ) {
				$found[ $name ] = $values[ $name ];
			}
		}
		return $found;
	}

	/**
	 * The values a service takes.
	 *
	 * @param Expressive          $driver Service.
	 * @param array<string,mixed> $values speed, pitch, emotion.
	 * @return array<string,mixed>
	 */
	private static function allowed( Expressive $driver, array $values ): array {
		$limits = $driver->voice_limits();
		return array_filter(
			$values,
			static fn( mixed $value, string $name ): bool => 'emotion' === $name
				? in_array( $value, $limits['emotions'], true )
				: null !== $value && $value >= $limits[ $name ][0] && $value <= $limits[ $name ][1],
			ARRAY_FILTER_USE_BOTH
		);
	}
}
