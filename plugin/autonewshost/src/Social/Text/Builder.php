<?php
/**
 * Draft of a post about an episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Disclosure\Label;
use Autonewshost\Script\Commentary;
use Autonewshost\Selection\Item;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Config;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Approval, page and editorial verdicts are read anew; the channel module checks them again
 * before sending.
 *
 * The error code says whether it is worth trying again (LATER) or not (NEVER).
 */
final class Builder {

	public const LATER = 'anh_social_later';
	public const NEVER = 'anh_social_never';

	// A bare headline would hide the doubt, so these are not named.
	private const DISPUTED = array( 'contradictory', 'unverifiable', 'held' );

	/**
	 * Constructor.
	 *
	 * @param EventSource $source  Events.
	 * @param Gateway     $gateway AI access of the approval engine; the texts need none.
	 */
	public function __construct( private readonly EventSource $source, private readonly Gateway $gateway ) {}

	/**
	 * For this site; null without a usable event source.
	 */
	public static function create(): ?self {
		$source  = Provider::get();
		$gateway = Ai::get();
		return $source && $gateway ? new self( $source, $gateway ) : null;
	}

	/**
	 * The draft of one episode for one network.
	 *
	 * @param int    $episode_id Episode.
	 * @param string $network_id Network.
	 * @return Draft|\WP_Error
	 */
	public function build( int $episode_id, string $network_id ) {
		$network = Networks::get( $network_id );
		$row     = Episodes::get( $episode_id );
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $network || ! $row || ! $show || ! $episode->script || ! in_array( 'social', (array) $show['channels'], true ) ) {
			return self::never( 'not for this channel' );
		}
		if ( Status::APPROVED !== $row['status'] ) {
			return self::later( 'not approved' );
		}

		$stories = array();
		$events  = array();
		$tags    = array();
		foreach ( $episode->script->segments as $segment ) {
			if ( 'story' !== $segment->type ) {
				continue;
			}
			// The linked episode contains the story, so one false claim stops the whole post.
			foreach ( $this->source->claims( $segment->event_id ) as $claim ) {
				if ( 'falsch' === $claim->editorial_verdict ) {
					return self::never( 'a claim was judged false' );
				}
			}
			$event = $this->source->event( $segment->event_id );
			if ( ! $event ) {
				return self::later( 'event cannot be read' );
			}
			if ( ! in_array( $event->rating, self::DISPUTED, true ) ) {
				$stories[ $event->id ] = $event->heading();
				$events[ $event->id ]  = Item::version_of( $event );
				$tags[ $event->id ]    = (string) ( $event->section_path[0] ?? '' );
			}
		}

		$post    = $row['post_id'] ? (string) get_post_status( $row['post_id'] ) : '';
		$public  = 'publish' === $post;
		$website = in_array( 'website', (array) $show['channels'], true );
		if ( 'trash' === $post || ( $row['post_id'] && '' === $post ) ) {
			return self::never( 'the page was removed' );
		}
		if ( ( $website && ! $public ) || ! ( new Engine( $this->source, $this->gateway ) )->is_releasable( $episode_id ) ) {
			return self::later( 'not released' );
		}

		$account = (string) Config::connection( $network_id, (int) $show['newsroom_id'] )?->id;
		$fresh   = History::fresh( $network_id, $events, $episode_id, $account );
		if ( $events && ! $fresh ) {
			return self::never( 'all stories were posted before' );
		}
		$time  = $row['planned_at'] ?? $row['approved_at'];
		$draft = Composer::compose(
			$network,
			array(
				'kind'          => Label::KIND_EPISODE,
				'language'      => $episode->script->language,
				'auto_approved' => $row['auto_approved'] || $episode->script->auto_approved,
				'title'         => Commentary::title( $show['title'], $episode->script ) . ', ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ),
				// In the order of the episode, without what was told before.
				'stories'       => array_values( array_intersect_key( $stories, $fresh ) ),
				'events'        => array_intersect_key( $events, $fresh ),
				'hashtags'      => array_values( array_intersect_key( $tags, $fresh ) ),
				'link'          => $public ? (string) get_permalink( $row['post_id'] ) : '',
				'episode_id'    => $episode_id,
			)
		);
		return $draft ?? self::never( 'disclosure and link do not fit' );
	}

	/**
	 * Error that may pass.
	 *
	 * @param string $reason Reason for the log.
	 */
	private static function later( string $reason ): \WP_Error {
		return new \WP_Error( self::LATER, $reason );
	}

	/**
	 * Final error.
	 *
	 * @param string $reason Reason for the log.
	 */
	private static function never( string $reason ): \WP_Error {
		return new \WP_Error( self::NEVER, $reason );
	}
}
