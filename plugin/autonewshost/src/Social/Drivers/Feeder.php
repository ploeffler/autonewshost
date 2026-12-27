<?php
/**
 * Takes the planned posts over into the channel module.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Drivers;

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Social\Core\Channels;
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Core\Module as Core;
use Autonewshost\Social\Core\Post;
use Autonewshost\Social\Core\Publisher;
use Autonewshost\Social\Text\Builder;
use Autonewshost\Social\Text\Draft;
use Autonewshost\Social\Text\History;
use Autonewshost\Social\Text\Planner;

defined( 'ABSPATH' ) || exit;

/**
 * A due job of the planner becomes a post: the text is built now and submitted to the
 * channel module, which handles approval, release and sending. What was told is recorded
 * only once a post has, or may have, gone out.
 */
final class Feeder {

	/**
	 * Submitted texts whose posts have not gone out yet.
	 */
	public const PENDING = 'anh_social_drafts';

	/**
	 * A job that still has to wait this long after its planned time is dropped.
	 */
	private const WINDOW = DAY_IN_SECONDS;

	private const RETRY = 300;

	private const PER_RUN = 10;

	private const MAX_PENDING = 100;

	/**
	 * Works off the due jobs.
	 *
	 * @param Builder|null   $builder   Null for the one of this site.
	 * @param Publisher|null $publisher Null for the one of this site.
	 */
	public static function run( ?Builder $builder = null, ?Publisher $publisher = null ): void {
		$builder   = $builder ?? Builder::create();
		$publisher = $publisher ?? Publisher::create();
		if ( ! $builder || ! $publisher ) {
			return;
		}
		$submitted = false;
		for ( $n = 0; $n < self::PER_RUN; ++$n ) {
			$job = Jobs::claim( array( Planner::JOB ) );
			if ( ! $job ) {
				break;
			}
			$submitted = self::take( $job, $builder, $publisher ) || $submitted;
		}
		if ( $submitted ) {
			Core::schedule();
		}
	}

	/**
	 * Records what a sent post has told, so it is not told again.
	 *
	 * @param string              $name   Record of the channel module.
	 * @param array<string,mixed> $record The record.
	 */
	public static function sent( string $name, array $record ): void {
		$pending = (array) get_option( self::PENDING, array() );
		$entry   = $pending[ $name ] ?? null;
		if ( ! is_array( $entry ) || ( $entry['text'] ?? '' ) !== md5( (string) ( $record['text'] ?? '' ) ) ) {
			return;
		}
		History::record(
			new Draft( $entry['network'], '', '', '', array(), array(), false, false, $entry['episode'], $entry['events'] )
		);
		unset( $pending[ $name ] );
		update_option( self::PENDING, $pending, false );
	}

	/**
	 * One job.
	 *
	 * @param array<string,mixed> $job       Claimed job.
	 * @param Builder             $builder   Texts.
	 * @param Publisher           $publisher Channel module.
	 * @return bool Whether a post was submitted.
	 */
	private static function take( array $job, Builder $builder, Publisher $publisher ): bool {
		$episode_id = (int) ( $job['payload']['episode_id'] ?? 0 );
		$network    = (string) ( $job['payload']['network'] ?? '' );
		$channel    = Channels::get( $network );
		if ( ! $channel || ! Config::of( $network )['enabled'] ) {
			self::wait( $job, 'the channel is off' );
			return false;
		}
		$draft = $builder->build( $episode_id, $network );
		if ( is_wp_error( $draft ) ) {
			if ( Builder::LATER === $draft->get_error_code() ) {
				self::wait( $job, $draft->get_error_message() );
			} else {
				Jobs::fail( $job['id'], $job['claim_token'], $draft->get_error_message(), 0, true );
			}
			return false;
		}
		$video = 0;
		if ( YouTube::ID === $network ) {
			$video = self::video( $episode_id );
			if ( ! $video ) {
				self::wait( $job, 'no video yet' );
				return false;
			}
		}
		$name = $publisher->submit(
			new Post( $episode_id, $network, $draft->text, $draft->link, $video, $draft->title, (string) $draft->disclosure['kind'] )
		);
		if ( is_wp_error( $name ) ) {
			Jobs::fail( $job['id'], $job['claim_token'], $name->get_error_message(), self::RETRY );
			return false;
		}
		$pending          = (array) get_option( self::PENDING, array() );
		$pending[ $name ] = array(
			'network' => $network,
			'episode' => $episode_id,
			'events'  => $draft->events,
			// The record stores the text in this form.
			'text'    => md5( trim( wp_check_invalid_utf8( wp_strip_all_tags( $draft->text ) ) ) ),
		);
		update_option( self::PENDING, array_slice( $pending, -self::MAX_PENDING, null, true ), false );
		Jobs::complete( $job['id'], $job['claim_token'] );
		return true;
	}

	/**
	 * Puts a job back, or drops it when its time is long gone.
	 *
	 * @param array<string,mixed> $job    Claimed job.
	 * @param string              $reason Why it waits.
	 */
	private static function wait( array $job, string $reason ): void {
		if ( time() - (int) ( $job['payload']['planned_at'] ?? 0 ) > self::WINDOW ) {
			Jobs::fail( $job['id'], $job['claim_token'], $reason, 0, true );
			return;
		}
		Jobs::defer( $job['id'], $job['claim_token'], time() + self::RETRY, $reason );
	}

	/**
	 * The video of an episode, 0 if it has none.
	 *
	 * @param int $episode_id Episode.
	 */
	private static function video( int $episode_id ): int {
		foreach ( (array) ( Episodes::get( $episode_id )['media_ids'] ?? array() ) as $id ) {
			if ( str_starts_with( (string) get_post_mime_type( (int) $id ), 'video/' ) ) {
				return (int) $id;
			}
		}
		return 0;
	}
}
