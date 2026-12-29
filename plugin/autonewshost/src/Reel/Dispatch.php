<?php
/**
 * Hands finished reels to the social channels.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Data\Episodes;
use Autonewshost\Disclosure\Label;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Channels;
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Core\Ledger;
use Autonewshost\Social\Core\Post;
use Autonewshost\Social\Core\Publisher;
use Autonewshost\Social\Text\Composer;
use Autonewshost\Social\Text\History;
use Autonewshost\Social\Text\Networks;
use Autonewshost\Social\Text\Timing;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * One post per reel and enabled channel, as part "r<event>" of the episode. Release,
 * sending, withdrawal and the log are the channel module's job, so by default a person
 * releases every post.
 */
final class Dispatch {

	public const HOOK = 'anh_reel_social';

	/**
	 * A reel finished longer ago is not handed over any more.
	 */
	public const WINDOW = 86400;

	// A bare headline would hide the doubt, so it is not used for these.
	private const DISPUTED = array( 'contradictory', 'unverifiable', 'held' );

	/**
	 * Constructor.
	 *
	 * @param EventSource $source    Events.
	 * @param Gateway     $gateway   AI access of the approval engine; the texts need none.
	 * @param Publisher   $publisher Channel module.
	 */
	public function __construct( private readonly EventSource $source, private readonly Gateway $gateway, private readonly Publisher $publisher ) {}

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'anh_reel_rendered', array( self::class, 'schedule' ), 10, 0 );
		add_action( 'anh_episode_published', array( self::class, 'schedule' ), 20, 0 );
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( self::HOOK, array( self::class, 'cron' ), 10, 0 );
	}

	/**
	 * Schedules a background run.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}

	/**
	 * Cron callback.
	 */
	public static function cron(): void {
		$source    = Provider::get();
		$gateway   = Ai::get();
		$publisher = Publisher::create();
		if ( $source && $gateway && $publisher ) {
			( new self( $source, $gateway, $publisher ) )->run();
		}
	}

	/**
	 * Submits the missing posts of finished reels.
	 *
	 * @param int|null $now Unix time.
	 * @return string[] Names of the submitted records.
	 */
	public function run( ?int $now = null ): array {
		$now = $now ?? time();
		/**
		 * Filters the channels reels are posted to.
		 *
		 * @param string[] $channels Enabled channels with known text limits.
		 */
		$channels = (array) apply_filters(
			'anh_social_reel_channels',
			array_values(
				array_filter(
					array_intersect( array_keys( Channels::all() ), array_keys( Networks::all() ) ),
					static fn( string $id ): bool => Config::enabled_anywhere( $id )
				)
			)
		);
		$names    = array();
		if ( ! $channels ) {
			return $names;
		}
		foreach ( Reels::finished( $now - self::WINDOW ) as $reel ) {
			foreach ( $channels as $channel ) {
				$name = $this->submit( $reel['episode_id'], $reel['event_id'], (string) $channel, $now );
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
		}
		return $names;
	}

	/**
	 * The post of one reel on one channel.
	 *
	 * @param int    $episode_id Episode.
	 * @param int    $event_id   Story.
	 * @param string $channel    Channel and network id.
	 * @param int    $now        Unix time.
	 * @return string Name of a newly submitted record, empty if nothing was submitted.
	 */
	private function submit( int $episode_id, int $event_id, string $channel, int $now ): string {
		$network = Networks::get( $channel );
		$media   = Reels::media( $episode_id, $event_id );
		$row     = Episodes::get( $episode_id );
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $network || ! $media || ! $row || ! $show || ! $episode->script || ! in_array( 'social', (array) $show['channels'], true ) ) {
			return '';
		}
		$newsroom = (int) $show['newsroom_id'];
		if ( ! Config::of( $channel, $newsroom )['enabled'] ) {
			return '';
		}
		$part = 'r' . $event_id;
		$old  = Ledger::get( Ledger::name( $episode_id, $channel, $part ) );
		// Once per approval, and what may be online is not replaced.
		if ( $old && ( Reels::state( $episode_id, $event_id )['key'] === $old['key']
			|| in_array( $old['state'], array( Ledger::SENDING, Ledger::PUBLISHED, Ledger::UNKNOWN, Ledger::KEPT ), true ) ) ) {
			return '';
		}
		$public = $row['post_id'] && 'publish' === get_post_status( $row['post_id'] );
		if ( ( in_array( 'website', (array) $show['channels'], true ) && ! $public )
			|| ! ( new Engine( $this->source, $this->gateway ) )->is_releasable( $episode_id ) ) {
			return '';
		}
		foreach ( $this->source->claims( $event_id ) as $claim ) {
			if ( 'falsch' === $claim->editorial_verdict ) {
				return '';
			}
		}
		$event = $this->source->event( $event_id );
		if ( ! $event ) {
			return '';
		}
		$disputed = in_array( $event->rating, self::DISPUTED, true );
		$draft    = Composer::compose(
			$network,
			array(
				'kind'          => Label::KIND_REEL,
				'language'      => $episode->script->language,
				'auto_approved' => $row['auto_approved'] || $episode->script->auto_approved,
				'title'         => $disputed ? $show['title'] : $event->heading(),
				'hashtags'      => $disputed ? array() : array( (string) ( $event->section_path[0] ?? '' ) ),
				'link'          => $public ? (string) get_permalink( $row['post_id'] ) : '',
				'episode_id'    => $episode_id,
			)
		);
		if ( ! $draft ) {
			return '';
		}

		/** This filter is documented in src/Social/Text/Planner.php */
		$settings = (array) apply_filters( 'anh_social_timing', Timing::defaults(), $channel, $show );
		$account  = (string) Config::connection( $channel, $newsroom )?->id;
		$slot     = Timing::slot( $now, $settings, self::taken( $channel, $account, $now ), wp_timezone(), $episode->breaking );
		$name     = $this->publisher->submit(
			new Post(
				$episode_id,
				$channel,
				$draft->text,
				$draft->link,
				(int) $media['attachment_id'],
				$draft->title,
				Label::KIND_REEL,
				$part,
				$slot
			)
		);
		return is_wp_error( $name ) ? '' : $name;
	}

	/**
	 * Planned times of the other posts of an account.
	 *
	 * @param string $channel Channel id.
	 * @param string $account Connection id, empty if there is none.
	 * @param int    $now     Unix time.
	 * @return int[]
	 */
	private static function taken( string $channel, string $account, int $now ): array {
		$times = History::times( $channel, 0, $account );
		foreach ( Ledger::recent( 100 ) as $record ) {
			if ( $record['channel'] === $channel && '' !== $record['part'] && (int) $record['not_before'] > $now - DAY_IN_SECONDS
				&& ! in_array( $record['state'], array( Ledger::REJECTED, Ledger::CANCELLED, Ledger::WITHDRAWN ), true )
				&& self::account( $record ) === $account ) {
				$times[] = (int) $record['not_before'];
			}
		}
		return $times;
	}

	/**
	 * Id of the connection a record was sent with, or will be: that of its newsroom.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	private static function account( array $record ): string {
		// Without an attempt no connection is stored yet.
		if ( empty( $record['connection'] ) && in_array( $record['state'], array( Ledger::WAITING, Ledger::QUEUED, Ledger::FAILED ), true ) ) {
			$show = Template::get( (int) ( Episodes::get( (int) $record['episode_id'] )['show_id'] ?? 0 ) );
			return (string) Config::connection( (string) $record['channel'], (int) ( $show['newsroom_id'] ?? 0 ) )?->id;
		}
		return Ledger::connection( $record );
	}
}
