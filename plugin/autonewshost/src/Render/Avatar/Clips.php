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
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Roles\Capabilities;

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
	public const WAITING  = 'waiting';  // A failed clip needs a click.
	public const FINISHED = 'finished';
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
	 * @return array{state:string,message:string,paid:float,clips:array<int,array<string,mixed>>} Prices in US dollars.
	 */
	public static function of( int $episode_id ): array {
		$state = Production::read( $episode_id );
		$list  = $state['pieces'] ?? array();
		$phase = self::phase( $episode_id, $state );
		$make  = in_array( $phase, array( self::WORKING, self::WAITING ), true ) ? self::production( $state ) : null;
		$asked = Production::clicks( $episode_id );
		$clips = array();
		foreach ( $list as $i => $piece ) {
			$text    = implode( ' ', $piece['clip']['sentences'] );
			$clips[] = array(
				'id'      => $i + 1,
				'block'   => $piece['block'] + 1,
				'type'    => $piece['type'],
				'text'    => mb_strlen( $text ) > 120 ? mb_substr( $text, 0, 119 ) . '…' : $text,
				'person'  => $piece['name'],
				'state'   => isset( $asked[ $i ] ) ? 'asked' : self::step( $piece ),
				'seconds' => round( $piece['length'] > 0 ? $piece['length'] : Pieces::estimate( $piece['clip']['sentences'] ), 1 ),
				'exact'   => $piece['length'] > 0,
				'paid'    => $piece['paid'] / 1000000,
				'error'   => $piece['error'],
				'round'   => $piece['round'],
				'price'   => $make && Pieces::OPEN !== $piece['state'] && ! isset( $asked[ $i ] ) ? self::price( $make, $i ) : null,
			);
		}
		return array(
			'state'   => $phase,
			'message' => self::STOPPED === $phase ? (string) ( $state['refused'] ?? '' ) : self::message( $state, $phase ),
			'paid'    => array_sum( array_column( $list, 'paid' ) ) / 1000000,
			'clips'   => $clips,
		);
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
		$make  = in_array( $phase, array( self::WORKING, self::WAITING ), true ) ? self::production( $state ) : null;
		if ( ! $piece || ! $make ) {
			return new \WP_Error( self::CLOSED, __( 'This clip cannot be made again: the episode is not in work at the avatar service.', 'autonewshost' ) );
		}
		$now = self::price( $make, $number - 1 );
		if ( Pieces::OPEN === $piece['state'] || $round !== $piece['round'] || isset( Production::clicks( $episode_id )[ $number - 1 ] ) || null === $now || abs( $now - $price ) > 0.000001 ) {
			return new \WP_Error( self::STALE, __( 'The clip or its price has changed. Please look at it again.', 'autonewshost' ) );
		}
		$micro = (int) round( $now * 1000000 );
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
			return self::FINISHED;
		}
		$render = State::read( $episode_id );
		if ( (int) ( $render['job_id'] ?? 0 ) !== (int) $state['job_id'] || ! in_array( $render['status'] ?? '', array( State::QUEUED, State::RUNNING ), true ) ) {
			return self::STOPPED;
		}
		return in_array( Pieces::FAILED, array_column( $state['pieces'], 'state' ), true ) ? self::WAITING : self::WORKING;
	}

	/**
	 * Why nothing goes on at the moment, such as a limit; empty while there is work.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $phase Result of phase().
	 */
	private static function message( array $state, string $phase ): string {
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
			return $piece['state'];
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
