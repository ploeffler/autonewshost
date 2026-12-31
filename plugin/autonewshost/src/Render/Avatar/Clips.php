<?php
/**
 * The clips of an episode for the newsroom workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Render\Core\Module as Render;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Render\Sandbox\Editor;

defined( 'ABSPATH' ) || exit;

/**
 * Shows how far each clip is, and lets somebody order one again after they have seen its price.
 * The order itself is left to the next run, so there is only one place that pays.
 * Callers check the right and the nonce.
 */
final class Clips {

	public const AREA = 'clips';

	public const STALE  = 'anh_approval_stale';
	public const CLOSED = 'anh_approval_blocked';

	public const NONE     = 'none';     // No clips were made for this episode.
	public const WORKING  = 'working';
	public const WAITING  = 'waiting';  // Too many clips have failed; they need a click.
	public const FINISHED = 'finished';
	public const REMAKING = 'remaking'; // It is finished, and a clip is made again.
	public const STOPPED  = 'stopped';  // The avatar service does not make this episode.

	/**
	 * Adds the area. It has no entry in the navigation; the page of an episode links to it.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		$areas               = (array) $areas;
		$areas[ self::AREA ] = array(
			'title'      => __( 'Clips of an episode', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'nav'        => false,
		);
		return $areas;
	}

	/**
	 * All clips of an episode.
	 *
	 * @param int $episode_id Episode.
	 * @return array{state:string,message:string,until:int,paid:float,clips:array<int,array<string,mixed>>} Prices
	 *         in US dollars; until: how long a clip of a finished episode can be made again, 0 if none can.
	 */
	public static function of( int $episode_id ): array {
		$state = Production::read( $episode_id );
		$list  = $state['pieces'] ?? array();
		$phase = self::phase( $episode_id, $state );
		$make  = in_array( $phase, array( self::NONE, self::STOPPED ), true ) ? null : self::production( $state );
		$asked = Production::clicks( $episode_id );
		$clips = array();
		foreach ( $list as $i => $piece ) {
			$text    = implode( ' ', $piece['clip']['sentences'] );
			$still   = (string) ( $piece['still'] ?? '' );
			$clips[] = array(
				'id'      => $i + 1,
				'block'   => $piece['block'] + 1,
				'type'    => $piece['type'],
				'text'    => mb_strlen( $text ) > 120 ? mb_substr( $text, 0, 119 ) . '…' : $text,
				'person'  => $piece['name'],
				'state'   => isset( $asked[ $i ] ) ? 'asked' : self::step( $piece ),
				'seconds' => round( $piece['length'] > 0 ? $piece['length'] : Pieces::estimate( $piece['clip'] ), 1 ),
				'exact'   => $piece['length'] > 0,
				'paid'    => $piece['paid'] / 1000000,
				'error'   => '' === $piece['error'] && ! empty( $piece['clip']['left_out'] )
					? __( 'A picture of the digital figure was left out: it is missing, has an unusable shape, could not be sent, or the consent is missing.', 'autonewshost' )
					: $piece['error'],
				'round'   => $piece['round'],
				'price'   => $make && ! isset( $asked[ $i ] ) && self::may_ask( $state, $piece ) ? self::shown( $make, $state, $i ) : null,
				'still'   => $still,
				'check'   => self::check( $piece ),
				'frames'  => count( $piece['frames'] ?? array() ),
			);
		}
		return array(
			'state'   => $phase,
			'message' => self::STOPPED === $phase ? (string) ( $state['refused'] ?? '' ) : self::message( $state, $phase ),
			'until'   => self::STOPPED === $phase ? 0 : (int) ( $state['until'] ?? 0 ),
			'paid'    => array_sum( array_column( $list, 'paid' ) ) / 1000000,
			'clips'   => $clips,
		);
	}

	/**
	 * Pictures of a clip, as it came from the service.
	 *
	 * @param int $episode_id Episode.
	 * @param int $number     Id of the clip, from 1.
	 * @return string[] Data addresses (JPEG), as the folder is not public.
	 */
	public static function frames( int $episode_id, int $number ): array {
		$state = Production::read( $episode_id );
		$found = array();
		foreach ( $state['pieces'][ $number - 1 ]['frames'] ?? array() as $name ) {
			$path = Folder::root() . '/' . $state['folder'] . '/' . basename( $name );
			if ( is_file( $path ) ) {
				$found[] = 'data:image/jpeg;base64,' . base64_encode( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.AlternativeFunctions -- own file, a picture inside JSON.
			}
		}
		return $found;
	}

	/**
	 * Asks for a clip again.
	 *
	 * @param int   $episode_id Episode.
	 * @param int   $number     Id of the clip, from 1.
	 * @param int   $round      Field round that was shown.
	 * @param float $price      Price that was shown, in US dollars.
	 * @return true|\WP_Error
	 */
	public static function again( int $episode_id, int $number, int $round, float $price ) {
		$state = Production::read( $episode_id );
		$piece = $state['pieces'][ $number - 1 ] ?? null;
		$phase = self::phase( $episode_id, $state );
		$make  = in_array( $phase, array( self::NONE, self::STOPPED ), true ) ? null : self::production( $state );
		if ( $piece && ! empty( $state['finished'] ) && ( empty( $state['until'] ) || $state['until'] <= time() ) ) {
			return new \WP_Error( self::CLOSED, __( 'This clip cannot be made again: the episode is finished and its files are not kept any longer.', 'autonewshost' ) );
		}
		if ( ! $piece || ! $make ) {
			return new \WP_Error( self::CLOSED, __( 'This clip cannot be made again: the episode is not in work at the avatar service.', 'autonewshost' ) );
		}
		$now = self::shown( $make, $state, $number - 1 );
		if ( ! self::may_ask( $state, $piece ) || $round !== $piece['round'] || isset( Production::clicks( $episode_id )[ $number - 1 ] ) || null === $now || abs( $now - $price ) > 0.000001 ) {
			return new \WP_Error( self::STALE, __( 'The clip or its price has changed. Please look at it again.', 'autonewshost' ) );
		}
		// The sandbox has its own limit; only the price at the avatar service counts here.
		$micro = (int) round( (float) self::price( $make, $number - 1 ) * 1000000 );
		try {
			Limits::check( $micro, (int) $state['show_id'] );
		} catch ( \RuntimeException $error ) {
			/* translators: %s: reason. */
			return new \WP_Error( self::CLOSED, sprintf( __( 'Nothing was ordered. %s', 'autonewshost' ), html_entity_decode( $error->getMessage(), ENT_QUOTES ) ) );
		}
		Production::ask_again( $episode_id, $number - 1, $round, $micro );
		self::hurry( (int) $state['job_id'] );
		return true;
	}

	/**
	 * Where an episode stands.
	 *
	 * @param int                 $episode_id Episode.
	 * @param array<string,mixed> $state      State.
	 */
	private static function phase( int $episode_id, array $state ): string {
		if ( ! isset( $state['refused'] ) ) {
			return self::NONE;
		}
		if ( '' !== $state['refused'] ) {
			return self::STOPPED;
		}
		if ( ! empty( $state['finished'] ) ) {
			if ( empty( $state['until'] ) ) {
				return self::FINISHED;
			}
			if ( ! Queue::media( $episode_id ) ) {
				return self::STOPPED; // Not approved any more.
			}
			return Production::clicks( $episode_id ) || in_array( Pieces::OPEN, array_column( $state['pieces'], 'state' ), true ) ? self::REMAKING : self::FINISHED;
		}
		$render = State::read( $episode_id );
		if ( (int) ( $render['job_id'] ?? 0 ) !== (int) $state['job_id'] || ! in_array( $render['status'] ?? '', array( State::QUEUED, State::RUNNING ), true ) ) {
			return self::STOPPED;
		}
		foreach ( $state['pieces'] as $piece ) {
			if ( in_array( self::step( $piece ), array( Pieces::FAILED, 'rejected' ), true ) ) {
				return self::WAITING;
			}
		}
		return self::WORKING;
	}

	/**
	 * Whether a clip can be asked for again. Once the episode is finished only a substitute
	 * can be exchanged, and only for some time.
	 *
	 * @param array<string,mixed> $state State.
	 * @param array<string,mixed> $piece Piece.
	 */
	private static function may_ask( array $state, array $piece ): bool {
		return Pieces::OPEN !== $piece['state'] && ( empty( $state['finished'] ) || ( ( $state['until'] ?? 0 ) > time() && ! empty( $piece['still'] ) ) );
	}

	/**
	 * Result of the check of a clip.
	 *
	 * @param array<string,mixed> $piece Piece.
	 * @return array<int,array{feature:string,result:string,value:float|null,limit:float}>|null Null if there was none.
	 */
	private static function check( array $piece ): ?array {
		if ( empty( $piece['verdict'] ) ) {
			return null;
		}
		return array_map( static fn( string $name, array $entry ): array => array( 'feature' => $name ) + $entry, array_keys( $piece['verdict'] ), $piece['verdict'] );
	}

	/**
	 * Why nothing goes on at the moment, such as a limit; empty while there is work.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $phase Result of phase().
	 */
	private static function message( array $state, string $phase ): string {
		if ( ! empty( $state['message'] ) ) {
			return (string) $state['message'];
		}
		$job = self::WORKING === $phase ? Jobs::get( (int) $state['job_id'] ) : null;
		return $job && Jobs::QUEUED === $job['status'] && $job['available_at'] > time() + MINUTE_IN_SECONDS ? (string) $job['error'] : '';
	}

	/**
	 * State of a clip in one word.
	 *
	 * @param array<string,mixed> $piece Piece.
	 */
	private static function step( array $piece ): string {
		if ( Pieces::OPEN !== $piece['state'] ) {
			if ( ! empty( $piece['still'] ) ) {
				return 'replaced';
			}
			return Pieces::DONE === $piece['state'] && Quality::failed( $piece['verdict'] ?? array() ) ? 'rejected' : $piece['state'];
		}
		$steps = array(
			Clip::ASKING   => 'speaking',
			Clip::SPEAKING => 'speaking',
			Clip::SPOKEN   => 'spoken',
			Clip::SENDING  => 'filming',
			Clip::FILMING  => 'filming',
		);
		return $steps[ $piece['clip']['step'] ] ?? Pieces::OPEN;
	}

	/**
	 * The price a person sees: after the episode is finished, a new clip also needs a new cut,
	 * which without FFmpeg here is a run of the sandbox.
	 *
	 * @param Production          $make  Episode.
	 * @param array<string,mixed> $state State.
	 * @param int                 $i     Clip.
	 */
	private static function shown( Production $make, array $state, int $i ): ?float {
		$price  = self::price( $make, $i );
		$driver = null === $price || empty( $state['finished'] ) ? null : Editor::driver( new Host() );
		return $driver ? $price + Editor::ceiling( $driver ) / 1000000 : $price;
	}

	/**
	 * Price of another try in US dollars, null if it is not known.
	 *
	 * @param Production $make Episode.
	 * @param int        $i    Clip.
	 */
	private static function price( Production $make, int $i ): ?float {
		try {
			return $make->price( $i ) / 1000000;
		} catch ( RenderException $error ) {
			return null;
		}
	}

	/**
	 * The episode with the service it was ordered at, null if that is not in use any more.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private static function production( array $state ): ?Production {
		$driver = Config::driver();
		return '' === Config::missing() && $driver instanceof SoundDriver && $driver->id() === $state['driver']
			? new Production( $state, $driver, Config::key(), new Host(), new Process() )
			: null;
	}

	/**
	 * Makes a waiting job due now.
	 *
	 * @param int $job_id Job.
	 */
	private static function hurry( int $job_id ): void {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET available_at = %d WHERE id = %d AND status = %s AND available_at > %d", time(), $job_id, Jobs::QUEUED, time() ) );
		Render::schedule();
	}
}
