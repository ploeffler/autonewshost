<?php
/**
 * REST routes for the area "Meldungen": stories, their statements and the focus topics.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Approval\Episode;
use Autonewshost\Coverage\Archive;
use Autonewshost\Coverage\Overview;
use Autonewshost\Data\Episodes;
use Autonewshost\Episode\Mentions;
use Autonewshost\Episode\Record;
use Autonewshost\Newsdesk\Admin\AiFigures;
use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Check\CheckStage;
use Autonewshost\Newsdesk\Check\CounterResearch;
use Autonewshost\Newsdesk\Check\Details;
use Autonewshost\Newsdesk\Check\ExternalSearch;
use Autonewshost\Newsdesk\Check\ResearchLimits;
use Autonewshost\Newsdesk\Check\Review;
use Autonewshost\Newsdesk\Connections\Currency;
use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Newsdesk\Focus\Page as FocusPage;
use Autonewshost\Newsdesk\Focus\Rules;
use Autonewshost\Newsdesk\Focus\Topics;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsdesk\Publish\Publisher;
use Autonewshost\Newsdesk\Publish\Rights;
use Autonewshost\Newsdesk\Publish\Stories;
use Autonewshost\Newsdesk\Publish\StoryImage;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Redaktion\Address;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * Checks and changes are in Newsdesk\Publish\Desk and Newsdesk\Focus\Topics.
 */
final class Meldungen extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$topic = '/meldungen/schwerpunkte';
		$story = '/meldungen/(?P<id>\d+)';
		$folge = '/meldungen/folgen/(?P<id>\d+)';
		return array(
			array( 'GET', '/meldungen', Capabilities::VIEW, 'index' ),
			array( 'GET', $story, Capabilities::VIEW, 'show' ),
			array( 'POST', $story . '/aussagen/(?P<key>[0-9a-f]{64})', Capabilities::REVIEW_SCRIPTS, 'correct' ),
			array( 'GET', $story . '/pruefung', Capabilities::VIEW, 'check_details' ),
			array( 'POST', $story . '/pruefung', Capabilities::REVIEW_SCRIPTS, 'recheck' ),
			array( 'POST', $story . '/gegenrecherche', Capabilities::COUNTER_RESEARCH, 'research' ),
			array( 'GET', $story . '/bild', Capabilities::MANAGE_MEDIA, 'image_state' ),
			array( 'POST', $story . '/bild', Capabilities::MANAGE_MEDIA, 'create_image' ),
			array( 'POST', $story . '/freigabe', Capabilities::APPROVE_EPISODES, 'release' ),
			array( 'POST', $story . '/eilmeldung', Capabilities::TRIGGER_BREAKING, 'breaking' ),
			array( 'GET', $folge, Capabilities::VIEW, 'episode' ),
			array( 'GET', $folge . '/meldungen', Capabilities::VIEW, 'episode_stories' ),
			array( 'GET', $topic, Capabilities::VIEW, 'topics' ),
			array( 'GET', $topic . '/(?P<id>\d+)', Capabilities::VIEW, 'topic' ),
			array( 'POST', $topic, Capabilities::MANAGE_NEWSROOMS, 'save_topic' ),
			array( 'POST', $topic . '/(?P<id>\d+)', Capabilities::MANAGE_NEWSROOMS, 'save_topic' ),
			array( 'DELETE', $topic . '/(?P<id>\d+)', Capabilities::MANAGE_NEWSROOMS, 'delete_topic' ),
		);
	}

	/**
	 * List of stories. Filters: newsroom, status, rating, post, breaking, search.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$newsrooms = self::scope( $actor, (int) self::filter( $request, 'newsroom' ) );
		if ( is_wp_error( $newsrooms ) ) {
			return $newsrooms;
		}
		$filters = array( 'breaking' => rest_sanitize_boolean( self::filter( $request, 'breaking' ) ) );
		foreach ( array( 'status', 'rating', 'post', 'search' ) as $name ) {
			$filters[ $name ] = self::filter( $request, $name );
		}
		list( $limit, $offset ) = self::paging( $request );
		$found                  = Stories::find( $actor, $newsrooms, $filters, $limit, $offset );
		return self::page( $request, self::summaries( $found['events'], true ), $found['total'] );
	}

	/**
	 * Newsrooms whose stories an actor gets.
	 *
	 * @param Actor $actor  Who asks.
	 * @param int   $chosen Only this newsroom; 0 for all the actor sees.
	 * @return int[]|\WP_Error|null Null for all stories, also those of no newsroom.
	 */
	public static function scope( Actor $actor, int $chosen = 0 ) {
		$seen = self::newsrooms( $actor );
		if ( $chosen ) {
			return isset( $seen[ $chosen ] ) ? array( $chosen ) : self::forbidden();
		}
		return user_can( $actor->user_id, 'manage_options' ) ? null : array_keys( $seen );
	}

	/**
	 * Main data of some stories.
	 *
	 * @param object[] $events      Event rows.
	 * @param bool     $with_claims Also the statements in short form, for the lamps of the list.
	 * @return array<int,array<string,mixed>>
	 */
	public static function summaries( array $events, bool $with_claims = false ): array {
		$ids       = array_map( static fn( object $event ): int => (int) $event->id, $events );
		$newsrooms = Feeds::newsrooms_of_events( $ids );
		$details   = Store::check_details( array_map( static fn( object $event ): int => (int) $event->check_id, $events ) );
		$claims    = $with_claims ? self::claims_short( Store::claims_of( $ids ), Store::articles_of( $ids ) ) : array();
		_prime_post_caches( array_filter( array_map( static fn( object $event ): int => (int) $event->post_id, $events ) ), false, true );
		$rows = array();
		foreach ( $events as $event ) {
			$check = $details[ (int) $event->check_id ] ?? array();
			$post  = (int) $event->post_id ? get_post( (int) $event->post_id ) : null;
			$until = Publisher::breaking_until( $event );
			$row   = array(
				'id'             => (int) $event->id,
				'title'          => Publisher::event_title( $event ),
				'summary'        => (string) $event->summary,
				'status'         => (string) $event->status,
				'rating'         => (string) $event->rating,
				'section'        => Rights::event_path( $check ),
				'first_at'       => (int) $event->first_at,
				'last_at'        => (int) $event->last_at,
				'checked_at'     => (int) $event->checked_at,
				'articles'       => (int) $event->article_count,
				'publishers'     => (int) $event->publisher_count,
				'newsrooms'      => $newsrooms[ (int) $event->id ] ?? array(),
				'breaking'       => $until > time(),
				'breaking_until' => $until,
				'post'           => $post && 'trash' !== $post->post_status ? array(
					'id'     => $post->ID,
					'status' => $post->post_status,
					'url'    => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
				) : null,
			);
			if ( $with_claims ) {
				$row['claims'] = $claims[ (int) $event->id ] ?? array();
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Statements of some stories in short form: key, text, rating, hints and the outlets that back
	 * them. Statements the newsroom hid are already left out by Store::claims_of().
	 *
	 * @param array<int,object[]> $claims   Statements by story, as Store::claims_of() returns them.
	 * @param array<int,object[]> $articles Reports by story, as Store::articles_of() returns them.
	 * @return array<int,array<int,array{key:string,text:string,rating:string,flags:string[],publishers:string[]}>>
	 */
	public static function claims_short( array $claims, array $articles ): array {
		$short = array();
		foreach ( $claims as $event_id => $rows ) {
			$outlets = array();
			foreach ( $articles[ (int) $event_id ] ?? array() as $article ) {
				$outlets[ (int) $article->id ] = (string) $article->publisher;
			}
			$list = array();
			foreach ( (array) $rows as $claim ) {
				$list[] = array(
					'key'        => Review::key( (int) $event_id, (string) $claim->claim ),
					'text'       => (string) $claim->claim,
					'rating'     => (string) $claim->rating,
					'flags'      => array_values( array_filter( explode( ',', (string) $claim->flags ) ) ),
					'publishers' => self::claim_publishers( $claim, $outlets ),
				);
			}
			$short[ (int) $event_id ] = $list;
		}
		return $short;
	}

	/**
	 * Outlets that back one statement: those of its supporting reports, once each, without the
	 * contradicting ones. A teaser counts, it is a report all the same.
	 *
	 * @param object            $claim   Statement with evidence.
	 * @param array<int,string> $outlets Publisher by report id.
	 * @return string[]
	 */
	private static function claim_publishers( object $claim, array $outlets ): array {
		$publishers = array();
		foreach ( (array) ( $claim->evidence ?? array() ) as $item ) {
			$name = 'widerspricht' === (string) $item->stance ? '' : ( $outlets[ (int) $item->article_id ] ?? '' );
			if ( '' !== $name && ! in_array( $name, $publishers, true ) ) {
				$publishers[] = $name;
			}
		}
		return $publishers;
	}

	/**
	 * One story with statements, evidence and reports.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		return $error ? $error : self::detail( $actor, self::id( $request ) );
	}

	/**
	 * Data of show().
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Event id.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function detail( Actor $actor, int $id ) {
		$event = Desk::event( $actor, Capabilities::VIEW, $id );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		$reports = array();
		foreach ( Store::event_articles( $id ) as $article ) {
			$reports[ (int) $article['id'] ] = array(
				'id'           => (int) $article['id'],
				'source_id'    => (int) $article['source_id'],
				'publisher'    => (string) $article['publisher'],
				'title'        => (string) $article['title'],
				'url'          => (string) $article['url'],
				'language'     => (string) $article['language'],
				'published_at' => (int) $article['published_at'],
				// Found by the counter research, not delivered by a source.
				'found'        => ExternalSearch::ORIGIN === (string) $article['text_origin'],
			);
		}
		$reviews = Review::of_events( array( $id ) )[ $id ] ?? array();
		$claims  = array();
		foreach ( Store::claims_of( array( $id ), true )[ $id ] ?? array() as $claim ) {
			$key      = Review::key( $id, (string) $claim->claim );
			$review   = $reviews[ $key ] ?? null;
			$claims[] = array(
				'key'        => $key,
				'text'       => (string) $claim->claim,
				'kind'       => (string) $claim->kind,
				'rating'     => (string) $claim->rating,
				'flags'      => array_values( array_filter( explode( ',', (string) $claim->flags ) ) ),
				'verdict'    => (string) ( $review->verdict ?? '' ),
				'note'       => (string) ( $review->note ?? '' ),
				'hidden'     => ! empty( $review->hidden ),
				'reason'     => (string) ( $review->hide_reason ?? '' ),
				// The outlets that back the statement, for the lamps.
				'publishers' => self::claim_publishers( $claim, array_column( $reports, 'publisher', 'id' ) ),
				'evidence'   => array_map(
					static fn( object $item ): array => array(
						'article_id' => (int) $item->article_id,
						'publisher'  => $reports[ (int) $item->article_id ]['publisher'] ?? '',
						'stance'     => (string) $item->stance,
						'quote'      => (string) $item->quote,
					),
					$claim->evidence
				),
			);
		}
		$summary  = self::summaries( array( $event ) )[0];
		$checking = CheckStage::waits() ? 'waiting' : '';
		$rendered = Publisher::data( $event );
		if ( $summary['post'] ) {
			$summary['post'] += self::post_data( get_post( $summary['post']['id'] ) );
		}
		return $summary + array(
			'claims'    => $claims,
			'reports'   => array_values( $reports ),
			'conflicts' => $rendered['conflicts'],
			'coverage'  => array_map( 'intval', array_intersect_key( $rendered['coverage'], array_flip( array( 'media', 'secured', 'independent' ) ) ) ) + array(
				'media'       => 0,
				'secured'     => 0,
				'independent' => 0,
			),
			'history'   => self::history( $id ),
			'episodes'  => $summary['post'] ? self::episodes( $actor, (int) $summary['post']['id'] ) : array(),
			'research'  => self::research_data( $actor, $event ),
			// Whether a check could start now: "running", "waiting" or empty.
			'checking'  => CheckStage::running( $id ) ? 'running' : $checking,
			'can'       => array(
				'check'    => Desk::may_check( $actor, $event ),
				'image'    => Desk::may( $actor, Capabilities::MANAGE_MEDIA, $id ),
				'correct'  => Desk::may( $actor, Capabilities::REVIEW_SCRIPTS, $id ),
				'release'  => Desk::may( $actor, Capabilities::APPROVE_EPISODES, $id ),
				'breaking' => Desk::may( $actor, Capabilities::TRIGGER_BREAKING, $id ),
			),
		);
	}

	/**
	 * Counter research of a story, null if no newsroom of it has it switched on and it was
	 * never looked at. Amounts are in the currency of the website.
	 *
	 * @param Actor  $actor Who asks.
	 * @param object $event Event row.
	 * @return array<string,mixed>|null
	 */
	private static function research_data( Actor $actor, object $event ): ?array {
		$record = CounterResearch::record( (int) $event->id );
		$on     = (bool) Desk::research_newsrooms( (int) $event->id );
		if ( ! $record && ! $on ) {
			return null;
		}
		$record = (array) $record;
		return array(
			'on'       => $on,
			'status'   => (string) ( $record['status'] ?? '' ),
			'reason'   => (string) ( $record['reason'] ?? '' ),
			'at'       => (int) ( $record['updated_at'] ?? 0 ),
			'manual'   => ! empty( $record['manual'] ),
			// Which service failed why; for a switched off search also until when.
			'detail'   => self::research_detail( $record ),
			// Which limit holds the search back, and where it is changed.
			'limit'    => self::research_limit( $actor, $record ),
			// Always a virtual member.
			'searcher' => (string) ( $record['actor']['name'] ?? '' ),
			'query'    => (string) ( $record['query'] ?? '' ),
			'primary'  => (string) ( $record['primary'] ?? '' ),
			'hits'     => (int) ( $record['hits'] ?? 0 ),
			'findings' => array_values( (array) ( $record['findings'] ?? array() ) ),
			'protocol' => array_values( (array) ( $record['protocol'] ?? array() ) ),
			'cost'     => isset( $record['cost'] ) && (float) $record['cost'] > 0 ? Currency::format_usd( (float) $record['cost'] ) : '',
			'estimate' => Currency::format_usd( CounterResearch::estimate_usd() ),
			'can'      => $on && 'official' !== (string) $event->rating && Desk::may_research( $actor, $event ),
		);
	}

	/**
	 * What the reason of a counter research does not say: the failed service, and for a switched off
	 * search its end and who can lift it earlier.
	 *
	 * @param array<string,mixed> $record Record of the search.
	 */
	private static function research_detail( array $record ): string {
		if ( 'errors' !== ( $record['reason'] ?? '' ) ) {
			return (string) ( $record['failure'] ?? '' );
		}
		if ( ! Budget::evidence_off() ) {
			return __( 'The search has been switched on again since.', 'autonewshost' );
		}
		$reason = Budget::evidence_reason();
		/* translators: %s: date and time. */
		$until = sprintf( __( 'It starts again on %s. An administrator can switch it on earlier under Connections, section Connectors.', 'autonewshost' ), wp_date( 'Y-m-d H:i', Budget::evidence_off_until() ) );
		return trim( $reason . ( '' === $reason ? '' : ' - ' ) . $until );
	}

	/**
	 * Which limit holds the search back and where it is changed: the link when the person may open
	 * the field, otherwise who can change it. Null for a reason that is no limit.
	 *
	 * @param Actor               $actor  Who asks.
	 * @param array<string,mixed> $record Record of the search.
	 * @return array{name:string,url:string,who:string,workspace:bool}|null
	 */
	private static function research_limit( Actor $actor, array $record ): ?array {
		$reason = (string) ( $record['reason'] ?? '' );
		$name   = ResearchLimits::name( $reason );
		if ( '' === $name ) {
			return null;
		}
		$newsroom = (int) ( $record['newsroom_id'] ?? 0 );
		$backend  = ResearchLimits::in_backend( $reason );
		$may      = $backend
			? ! $actor->is_virtual() && user_can( $actor->user_id, 'manage_options' )
			: $newsroom > 0 && Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
		$url      = $backend ? ConnectionsPage::limit_url( $reason ) : Address::url( ResearchLimits::WORKSPACE );
		$who      = $backend
			? __( 'Only an administrator can change it: backend, Connections, section Connectors.', 'autonewshost' )
			: __( 'Only whoever manages the newsroom can change it: in the newsroom, tab Profile, Counter research.', 'autonewshost' );
		return array(
			'name'      => $name,
			'url'       => $may ? $url : '',
			'who'       => $may ? '' : $who,
			// The field is in the workspace itself, so the link stays in the same tab.
			'workspace' => ! $backend,
		);
	}

	/**
	 * Starts the counter research of a story by hand.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function research( Actor $actor, \WP_REST_Request $request ) {
		$error  = self::newsdesk_error();
		$result = $error ? $error : Desk::research( $actor, self::id( $request ) );
		return is_wp_error( $result ) ? $result : self::detail( $actor, self::id( $request ) );
	}

	/**
	 * What a person needs to know about the post before releasing or correcting it. The roles of
	 * the newsroom have no access to the editor of WordPress.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{edited:bool,modified_at:int,text:string[],image_url:string,image_own:bool}
	 */
	private static function post_data( \WP_Post $post ): array {
		$text = '';
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			// The fact check of the post is a block of HTML; its statements are listed on their own.
			$text .= 'core/html' === $block['blockName'] ? '' : "\n\n" . $block['innerHTML'];
		}
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		return array(
			// Like Publisher, which leaves such a post alone.
			'edited'      => '' !== (string) get_post_meta( $post->ID, '_anh_nd_content_hash', true )
				&& md5( $post->post_content ) !== (string) get_post_meta( $post->ID, '_anh_nd_saved_hash', true ),
			'modified_at' => (int) get_post_modified_time( 'U', true, $post ),
			'text'        => array_values( array_filter( array_map( 'trim', (array) preg_split( '/\n{2,}/', $text ) ) ) ),
			'image_url'   => (string) get_the_post_thumbnail_url( $post, 'medium' ),
			// Not the default image of the website.
			'image_own'   => StoryImage::has_own( $post->ID ),
		);
	}

	/**
	 * Corrections of a story, newest first.
	 *
	 * @param int $id Event id.
	 * @return array<int,array<string,mixed>>
	 */
	private static function history( int $id ): array {
		return array_map(
			static function ( object $row ): array {
				$user = get_userdata( (int) $row->user_id );
				return array(
					'id'        => (int) $row->id,
					'at'        => (int) $row->created_at,
					'statement' => (string) $row->claim,
					'action'    => (string) $row->action,
					'verdict'   => (string) $row->verdict,
					'reason'    => (string) $row->reason,
					'person'    => $user ? $user->display_name : '',
				);
			},
			Review::recent_log( array( $id ), 50 )
		);
	}

	/**
	 * Published episodes a post was in, newest first; only those of shows the actor sees.
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $post  Post id.
	 * @return array<int,array{id:int,show:string,time:int,start:float|null,url:string}>
	 */
	private static function episodes( Actor $actor, int $post ): array {
		$list = array();
		foreach ( Mentions::of( $post ) as $mention ) {
			$id   = (int) Record::get( $mention['post_id'] )['episode_id'];
			$show = self::show_for( $actor, (int) ( Episodes::get( $id )['show_id'] ?? 0 ) );
			if ( ! is_wp_error( $show ) ) {
				$list[] = array(
					'id'    => $id,
					'show'  => (string) $show['title'],
					'time'  => $mention['time'],
					'start' => $mention['start'],
					'url'   => (string) get_permalink( $mention['post_id'] ),
				);
			}
		}
		return $list;
	}

	/**
	 * The stories of an episode, in the show or not.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $search  Only stories with these words.
	 * @return array<string,mixed>|\WP_Error Result of Overview::of() plus `episode` and `show_data`.
	 */
	private static function coverage( Actor $actor, \WP_REST_Request $request, string $search = '' ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$episode = Episode::load( self::id( $request ) );
		$show    = $episode ? self::show_for( $actor, $episode->show_id ) : self::missing();
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		return Overview::of( $actor, self::scope( $actor ), $episode, $show, $search ) + array(
			'episode'   => $episode,
			'show_data' => $show,
		);
	}

	/**
	 * An episode and how many stories were in it, held or not in it. `recorded`: whether the
	 * reasons were stored; `cut`: omissions beyond the most that are stored; `gone`: stories
	 * that have been removed since; `days`: how long reasons are kept.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function episode( Actor $actor, \WP_REST_Request $request ) {
		$found = self::coverage( $actor, $request );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$episode = $found['episode'];
		$counts  = array_count_values( array_column( $found['rows'], 'state' ) );
		return array(
			'episode'  => SendungenFolgen::summaries( array( $episode->id ), array( $episode->show_id => $found['show_data'] ) )[0],
			'counts'   => array(
				'in'   => $counts[ Overview::IN ] ?? 0,
				'held' => $counts[ Overview::HELD ] ?? 0,
				'out'  => $counts[ Overview::OUT ] ?? 0,
			),
			'recorded' => $found['recorded'],
			'cut'      => $found['cut'],
			'gone'     => $found['gone'],
			'days'     => Archive::DAYS,
		);
	}

	/**
	 * List of the stories of an episode with `state` (in, held or out), `reason` and `detail`.
	 * Filters: state, media (several or single), search.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function episode_stories( Actor $actor, \WP_REST_Request $request ) {
		$found = self::coverage( $actor, $request, self::filter( $request, 'search' ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$state = self::filter( $request, 'state' );
		$media = self::filter( $request, 'media' );
		$rows  = array_values(
			array_filter(
				$found['rows'],
				static fn( array $row ): bool => ( '' === $state || $row['state'] === $state )
					&& ( '' === $media || ( 'single' === $media ) === ( (int) $row['event']->publisher_count < 2 ) )
			)
		);

		list( $limit, $offset ) = self::paging( $request );
		$shown                  = array_slice( $rows, $offset, $limit );
		$list                   = array();
		foreach ( self::summaries( array_column( $shown, 'event' ) ) as $index => $story ) {
			$list[] = $story + array_diff_key( $shown[ $index ], array( 'event' => true ) );
		}
		return self::page( $request, $list, count( $rows ) );
	}

	/**
	 * Judges, hides or shows a statement: `action`, `note`, `reason`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function correct( Actor $actor, \WP_REST_Request $request ) {
		$error  = self::newsdesk_error();
		$result = $error ? $error : Desk::correct( $actor, self::id( $request ), (string) $request->get_url_params()['key'], self::input( $request ) );
		return is_wp_error( $result ) ? $result : self::detail( $actor, self::id( $request ) );
	}

	/**
	 * How the last check came to its result; without connections, models and limits. For
	 * administrators `errors_url` leads to the messages of failed tools in wp-admin.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function check_details( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		$event = $error ? $error : Desk::event( $actor, Capabilities::VIEW, self::id( $request ) );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		return Details::of( $event ) + array(
			'errors_url' => user_can( $actor->user_id, 'manage_options' ) ? AiFigures::tools_url( (int) $event->id ) : '',
		);
	}

	/**
	 * Checks a story again.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function recheck( Actor $actor, \WP_REST_Request $request ) {
		$error  = self::newsdesk_error();
		$result = $error ? $error : Desk::recheck( $actor, self::id( $request ) );
		return is_wp_error( $result ) ? $result : self::detail( $actor, self::id( $request ) );
	}

	/**
	 * Why the post of a story has no image of its own, and whether a try makes sense.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function image_state( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		return $error ? $error : Desk::image_state( $actor, self::id( $request ) );
	}

	/**
	 * Finds or makes an image for the post of a story: `overrule` for the softer reasons against it.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create_image( Actor $actor, \WP_REST_Request $request ) {
		$error  = self::newsdesk_error();
		$input  = self::switches( self::input( $request ), array( 'overrule' ) );
		$result = $error ? $error : Desk::create_image( $actor, self::id( $request ), ! empty( $input['overrule'] ) );
		return is_wp_error( $result ) ? $result : self::detail( $actor, self::id( $request ) );
	}

	/**
	 * Publishes the waiting post of a story.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function release( Actor $actor, \WP_REST_Request $request ) {
		$error  = self::newsdesk_error();
		$result = $error ? $error : Desk::release( $actor, self::id( $request ) );
		return is_wp_error( $result ) ? $result : self::detail( $actor, self::id( $request ) );
	}

	/**
	 * Marks a story as breaking news.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function breaking( Actor $actor, \WP_REST_Request $request ) {
		$error  = self::newsdesk_error();
		$result = $error ? $error : Desk::breaking( $actor, self::id( $request ) );
		return is_wp_error( $result ) ? $result : self::detail( $actor, self::id( $request ) );
	}

	/**
	 * List of focus topics. Filters: status, search.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function topics( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$terms  = get_terms(
			array(
				'taxonomy'   => Focus::TAXONOMY,
				'hide_empty' => false,
				'search'     => self::filter( $request, 'search' ),
			)
		);
		$status = self::filter( $request, 'status' );
		$terms  = array_filter(
			is_array( $terms ) ? $terms : array(),
			static fn( \WP_Term $term ): bool => '' === $status || self::topic_status( $term->term_id ) === $status
		);
		return self::slice( $request, $terms, array( self::class, 'topic_data' ) );
	}

	/**
	 * One focus topic.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function topic( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$term = get_term( self::id( $request ), Focus::TAXONOMY );
		return $term instanceof \WP_Term ? self::topic_data( $term ) : self::missing();
	}

	/**
	 * Creates or changes a focus topic: `name`, `description`, `parent` and Topics::FIELDS.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save_topic( Actor $actor, \WP_REST_Request $request ) {
		$id    = self::id( $request );
		$error = self::newsdesk_error();
		if ( ! $error && isset( $request->get_url_params()['id'] ) && ! get_term( $id, Focus::TAXONOMY ) instanceof \WP_Term ) {
			$error = self::missing();
		}
		$saved = $error ? $error : Topics::save( $actor, self::input( $request ), $id );
		return is_wp_error( $saved ) ? $saved : self::topic_data( get_term( $saved, Focus::TAXONOMY ) );
	}

	/**
	 * Deletes a focus topic.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{deleted:int}|\WP_Error
	 */
	public static function delete_topic( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( ! $error && ! get_term( self::id( $request ), Focus::TAXONOMY ) instanceof \WP_Term ) {
			$error = self::missing();
		}
		$deleted = $error ? $error : Topics::delete( $actor, self::id( $request ) );
		return is_wp_error( $deleted ) ? $deleted : array( 'deleted' => $deleted );
	}

	/**
	 * State of a focus topic; one without a stored state runs.
	 *
	 * @param int $id Term id.
	 */
	private static function topic_status( int $id ): string {
		return 'closed' === get_term_meta( $id, 'anh_nd_status', true ) ? 'closed' : 'running';
	}

	/**
	 * Data of one focus topic.
	 *
	 * @param \WP_Term $term Term.
	 * @return array<string,mixed>
	 */
	public static function topic_data( \WP_Term $term ): array {
		$meta = static fn( string $field ): string => (string) get_term_meta( $term->term_id, 'anh_nd_' . $field, true );
		$link = get_term_link( $term );
		return array(
			'id'                 => $term->term_id,
			// WordPress stores both with HTML entities.
			'name'               => wp_specialchars_decode( $term->name, ENT_QUOTES ),
			'description'        => wp_specialchars_decode( $term->description, ENT_QUOTES ),
			'parent'             => (int) $term->parent,
			'url'                => is_wp_error( $link ) ? '' : $link,
			'image_url'          => $meta( 'image_url' ),
			'from'               => $meta( 'from' ),
			'to'                 => $meta( 'to' ),
			'status'             => self::topic_status( $term->term_id ),
			'running'            => Rules::running( $meta( 'status' ), Focus::time_of( $meta( 'to' ), true ), time() ),
			'rules'              => $meta( 'rules' ),
			'auto'               => '1' === $meta( 'auto' ),
			'focus_text_auto_on' => '0' !== $meta( 'focus_text_auto_on' ),
			'focus_text_manual'  => '1' === $meta( 'focus_text_manual' ),
			'stats'              => FocusPage::stats( $term->term_id ),
		);
	}
}
