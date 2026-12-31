<?php
/**
 * Counter research: a story only one medium reports is searched for further independent
 * reports. What belongs to the same event is attached to the story, and the normal check
 * rates it with all texts; there is no rating of its own.
 *
 * Runs before the check of each run and only for newsrooms that switched it on. A find never
 * forms a story of its own. Every search is recorded with its terms, hits, reasons and cost.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Check;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\Base;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Fetch\Drivers\Tavily;
use Autonewshost\Newsdesk\Fetch\Tier;
use Autonewshost\Newsdesk\Fetch\Url;
use Autonewshost\Newsdesk\Grouping\EventMatcher;
use Autonewshost\Newsdesk\Grouping\PairJudge;
use Autonewshost\Newsdesk\Publish\Publisher;
use Autonewshost\Newsdesk\Run\RunLog;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\SourcePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Searches, judges and counts.
 */
final class CounterResearch {

	public const FOUND   = 'found';
	public const NONE    = 'none';
	public const WAITING = 'waiting';
	public const ERROR   = 'error';
	public const SKIPPED = 'skipped';

	/**
	 * A story waits this long, because often another feed of the own sources follows.
	 */
	public const WAIT = HOUR_IN_SECONDS;

	/**
	 * Stories searched per run at most.
	 */
	public const PER_RUN = 5;

	private const TIME_BUDGET_S = 150;
	private const MAX_ATTEMPTS  = 3;
	private const STALE         = 15 * MINUTE_IN_SECONDS;

	/**
	 * Sites of secured sources, per request.
	 *
	 * @var array<string,true>|null
	 */
	private static ?array $secured = null;

	/**
	 * Forgets what was read once per request (tests).
	 */
	public static function reset(): void {
		self::$secured = null;
	}

	/**
	 * Looks at the stories that are due.
	 *
	 * @return array<string,int> Counts.
	 */
	public static function run(): array {
		$now     = time();
		$start   = microtime( true );
		$summary = array(
			'at'       => $now,
			'searched' => 0,
			'found'    => 0,
			'waiting'  => 0,
			'errors'   => 0,
		);
		self::recount( $now );
		$ids = Store::events_to_research( $now - 2 * DAY_IN_SECONDS, $now - self::WAIT );
		if ( ! $ids ) {
			return $summary;
		}
		$newsrooms = Feeds::newsrooms_of_events( $ids );
		$worked    = false;
		foreach ( $ids as $id ) {
			if ( $summary['searched'] >= self::PER_RUN || microtime( true ) - $start > self::TIME_BUDGET_S ) {
				break;
			}
			if ( ! self::newsroom( $newsrooms[ $id ] ?? array() ) ) {
				continue;
			}
			$result = self::run_event( $id );
			if ( self::SKIPPED === $result['status'] ) {
				continue;
			}
			$worked               = true;
			$summary['searched'] += empty( $result['searched'] ) ? 0 : 1;
			$summary['found']    += self::FOUND === $result['status'] ? 1 : 0;
			$summary['waiting']  += self::WAITING === $result['status'] ? 1 : 0;
			$summary['errors']   += self::ERROR === $result['status'] ? 1 : 0;
		}
		self::drafts_due( $now );
		if ( $worked ) {
			RunLog::record( 'research', $summary );
		}
		return $summary;
	}

	/**
	 * Searches one story. By hand ("manual") neither the waiting time nor an earlier search
	 * holds it back, and the check follows at once; the switch of the newsroom and every limit
	 * still apply. Callers check the right.
	 *
	 * @param int  $event_id Event id.
	 * @param bool $manual   Started by a person.
	 * @return array{status:string,reason:string,searched?:bool} Status found, none, waiting, error or skipped.
	 */
	public static function run_event( int $event_id, bool $manual = false ): array {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		$lock = 'anh_nd_research_' . $event_id;
		if ( ! \WP_Upgrader::create_lock( $lock, self::STALE ) ) {
			return self::outcome( self::SKIPPED, 'running' );
		}
		try {
			$result = (array) \Autonewshost\Newsdesk\Lang\Target::run( static fn(): array => self::research( $event_id, $manual ) );
		} finally {
			\WP_Upgrader::release_lock( $lock );
		}
		if ( $manual && self::FOUND === $result['status'] ) {
			CheckStage::check_event( $event_id );
		}
		if ( $manual && self::NONE === $result['status'] ) {
			self::check_for_draft( $event_id );
		}
		return $result;
	}

	/**
	 * The record of a story with its details, null if it was never looked at.
	 *
	 * Details: at, manual, actor, newsroom_id, query, primary (name of the body searched for, "" if none),
	 * hits, findings (article_id, url, publisher, title), protocol (url, title, result), cost (USD,
	 * search and texts, without the AI).
	 *
	 * @param int $event_id Event id.
	 * @return array<string,mixed>|null
	 */
	public static function record( int $event_id ): ?array {
		$row = Store::research( $event_id );
		if ( ! $row ) {
			return null;
		}
		return array(
			'status'      => (string) $row->status,
			'reason'      => (string) $row->reason,
			'newsroom_id' => (int) $row->newsroom_id,
			'updated_at'  => (int) $row->updated_at,
		) + (array) json_decode( (string) $row->details, true );
	}

	/**
	 * Highest cost of one search in US dollars, without the AI.
	 */
	public static function estimate_usd(): float {
		return 2 * ExternalSearch::search_cost() + ExternalSearch::MAX_RESULTS * Tavily::PRICE;
	}

	/**
	 * Time of the search without a find, when the story is to be marked as a single source and may
	 * become a draft; 0 otherwise.
	 *
	 * @param object $event Event row.
	 */
	public static function nothing_found( object $event ): int {
		if ( 1 !== (int) $event->publisher_count ) {
			return 0;
		}
		$row = Store::research( (int) $event->id );
		return $row && self::NONE === (string) $row->status ? (int) $row->updated_at : 0;
	}

	/**
	 * Whether a story without a find may be created as a draft: the second switch of its newsroom
	 * is on and it was checked.
	 *
	 * @param object $event Event row.
	 */
	public static function draft_allowed( object $event ): bool {
		if ( ! self::nothing_found( $event ) || ! (int) ( $event->checked_at ?? 0 ) || 'official' === (string) $event->rating ) {
			return false;
		}
		$row      = Store::research( (int) $event->id );
		$settings = ResearchSettings::get( (int) $row->newsroom_id );
		return $settings['enabled'] && $settings['drafts'];
	}

	/**
	 * Whether an address belongs to the site of a secured source.
	 *
	 * @param string $url Address.
	 */
	public static function secured_address( string $url ): bool {
		if ( null === self::$secured ) {
			self::$secured = array();
			foreach ( self::source_sites() as $site => $source ) {
				if ( $source['secured'] ) {
					self::$secured[ $site ] = true;
				}
			}
		}
		return isset( self::$secured[ ResearchRules::site( Url::host( $url ) ) ] );
	}

	/**
	 * The first of the newsrooms that has the switch on, 0 if none.
	 *
	 * @param int[] $ids Newsroom ids.
	 */
	private static function newsroom( array $ids ): int {
		$first = 0;
		foreach ( $ids as $id ) {
			if ( ! ResearchSettings::get( $id )['enabled'] ) {
				continue;
			}
			// One with room today pays.
			if ( \Autonewshost\Newsdesk\Connectors\Budget::evidence_newsroom_cost_today( $id ) < ResearchSettings::daily_cost_usd( $id ) ) {
				return $id;
			}
			$first = $first ? $first : $id;
		}
		return $first;
	}

	/**
	 * Status and reason of a run.
	 *
	 * @param string $status   Status.
	 * @param string $reason   Reason code.
	 * @param bool   $searched Whether a search went out.
	 * @return array{status:string,reason:string,searched:bool}
	 */
	private static function outcome( string $status, string $reason = '', bool $searched = false ): array {
		return array(
			'status'   => $status,
			'reason'   => $reason,
			'searched' => $searched,
		);
	}

	/**
	 * Searches one story; runs in the target language.
	 *
	 * @param int  $event_id Event id.
	 * @param bool $manual   Started by a person.
	 * @return array{status:string,reason:string,searched:bool}
	 */
	private static function research( int $event_id, bool $manual ): array {
		$event = Store::event( $event_id );
		if ( ! $event ) {
			return self::outcome( self::SKIPPED, 'missing' );
		}
		$newsroom = self::newsroom( Feeds::newsrooms_of_events( array( $event_id ) )[ $event_id ] ?? array() );
		if ( ! $newsroom ) {
			return self::outcome( self::SKIPPED, 'off' );
		}
		$originals = array();
		$attached  = array();
		foreach ( Store::event_articles( $event_id ) as $article ) {
			if ( ExternalSearch::ORIGIN === (string) $article['text_origin'] ) {
				$attached[] = $article;
				continue;
			}
			$originals[] = $article;
			// Warnings and official sources need no counter research.
			if ( (int) ( $article['expires_at'] ?? 0 ) > 0 || SourcePostType::is_secured( (int) $article['source_id'] ) ) {
				return self::outcome( self::SKIPPED, 'official' );
			}
		}
		if ( ! $originals || 'official' === (string) $event->rating ) {
			return self::outcome( self::SKIPPED, 'official' );
		}
		$now = time();
		if ( ! $manual && ( (int) $event->publisher_count > 1 || (int) $event->first_at > $now - self::WAIT ) ) {
			return self::outcome( self::SKIPPED, 'early' );
		}
		$fingerprint = md5( (string) wp_json_encode( array_map( static fn( array $a ): array => array( (int) $a['id'], (string) $a['title'], (string) $a['text'] ), $originals ) ) );
		$previous    = Store::research( $event_id );
		$attempts    = $previous && $previous->fingerprint === $fingerprint ? (int) $previous->attempts : 0;
		if ( ! $manual && $previous && $previous->fingerprint === $fingerprint ) {
			if ( in_array( $previous->status, array( self::FOUND, self::NONE ), true ) ) {
				return self::outcome( self::SKIPPED, 'done' );
			}
			if ( self::ERROR === $previous->status && ( $attempts >= self::MAX_ATTEMPTS || (int) $previous->updated_at > $now - self::WAIT ) ) {
				return self::outcome( self::SKIPPED, 'error' );
			}
		}
		$record = array(
			'at'       => $now,
			'manual'   => $manual,
			'actor'    => null,
			'query'    => '',
			'primary'  => '',
			'hits'     => 0,
			'findings' => array(),
			'protocol' => array(),
			'cost'     => 0.0,
		);
		$save   = static function ( string $status, string $reason = '' ) use ( $event_id, $newsroom, $fingerprint, &$attempts, &$record ): array {
			Store::save_research(
				array(
					'event_id'    => $event_id,
					'newsroom_id' => $newsroom,
					'status'      => $status,
					'reason'      => $reason,
					'fingerprint' => $fingerprint,
					'attempts'    => min( 250, $attempts + ( self::ERROR === $status ? 1 : 0 ) ),
					'updated_at'  => time(),
					'details'     => (string) wp_json_encode( $record ),
				)
			);

			/**
			 * Fires when a story was looked at.
			 *
			 * @param int                 $event_id Story.
			 * @param int                 $newsroom Newsroom that pays.
			 * @param string              $status   found, none, waiting or error.
			 * @param array<string,mixed> $record   Record as stored.
			 */
			do_action( 'anh_research_done', $event_id, $newsroom, $status, $record );
			return self::outcome( $status, $reason, '' !== $record['query'] );
		};

		/**
		 * Filters who carries out the counter research of a newsroom: an array with id and name, or a
		 * WP_Error that keeps the story waiting with the error code as reason.
		 *
		 * @param array{id:int,name:string} $actor    Nobody in particular.
		 * @param int                       $newsroom Newsroom id.
		 * @param int                       $event_id Event id.
		 */
		$actor = apply_filters(
			'anh_research_actor',
			array(
				'id'   => 0,
				'name' => '',
			),
			$newsroom,
			$event_id
		);
		if ( is_wp_error( $actor ) ) {
			return $save( self::WAITING, mb_substr( (string) $actor->get_error_code(), 0, 30 ) );
		}
		$record['actor'] = $actor;
		// A search whose finds nobody can judge would only cost money.
		if ( null !== Gate::check( Registry::active_connection() ) ) {
			return $save( self::WAITING, 'ai' );
		}
		try {
			$provider = Base::tiered( Registry::make(), 'routine' );
		} catch ( AiException $e ) {
			return $save( self::WAITING, 'ai' );
		}

		$first    = $originals[0];
		$language = (string) ( $first['language'] ?? 'de' );
		$settings = ResearchSettings::get( $newsroom );
		$known    = self::known( array_merge( $originals, $attached ) );
		$sites    = self::source_sites();
		$options  = array(
			'language'        => $language,
			'since'           => (int) $event->first_at - 2 * DAY_IN_SECONDS,
			'include_domains' => $settings['allow'],
			'newsroom'        => $newsroom,
			'skip'            => static fn( string $url, string $title, int $published ): string => self::skip_reason( $url, $title, $published, (int) $event->first_at, $settings, $known, $sites ),
		);
		$queries  = array( ResearchRules::query( (string) $first['title'], (string) $first['text'], $language ) );
		$body     = ResearchRules::primary_source( (string) $first['title'] . '. ' . (string) $first['text'] );
		if ( '' !== $body ) {
			$record['primary'] = $body;
			$queries[]         = mb_substr( $body . ' ' . $queries[0], 0, 250 );
		}

		$members = $originals;
		$fetched = 0;
		foreach ( $queries as $number => $query ) {
			if ( $fetched >= ExternalSearch::MAX_RESULTS ) {
				break;
			}
			$found = ExternalSearch::find( $event_id, $query, array( 'limit' => ExternalSearch::MAX_RESULTS - $fetched ) + $options );
			if ( ! $found['searched'] ) {
				// The second search never undoes the first one.
				if ( $number ) {
					break;
				}
				$record['failure'] = $found['failure'];
				return $save( self::WAITING, $found['status'] );
			}
			$record['query']    = $number ? $record['query'] : $found['query'];
			$record['hits']    += $found['hits'];
			$record['cost']    += $found['cost'];
			$record['protocol'] = array_merge( $record['protocol'], $found['protocol'] );
			$fetched           += $found['fetches'];
			if ( ExternalSearch::FAILED === $found['status'] ) {
				if ( $number ) {
					break;
				}
				$record['failure'] = $found['failure'];
				return $save( self::ERROR, 'search' );
			}
			foreach ( $found['candidates'] as $candidate ) {
				$judged               = self::judge( $provider, $event_id, $candidate, $members, $sites, $language );
				$record['protocol'][] = array(
					'url'    => $candidate['url'],
					'title'  => $candidate['title'],
					'result' => $judged['result'],
				);
				if ( 'ai_error' === $judged['result'] ) {
					return $save( $record['findings'] ? self::FOUND : self::ERROR, $record['findings'] ? '' : 'ai' );
				}
				if ( $judged['article'] ) {
					$members[]            = $judged['article'];
					$known[]              = ResearchRules::site( Url::host( $candidate['url'] ) );
					$record['findings'][] = array(
						'article_id' => (int) $judged['article']['id'],
						'url'        => $candidate['url'],
						'publisher'  => (string) $judged['article']['publisher'],
						'title'      => (string) $judged['article']['title'],
					);
				}
			}
		}
		if ( $record['findings'] || $attached ) {
			Store::refresh_event_stats( array( $event_id ) );
		}
		return $save( $record['findings'] || $attached ? self::FOUND : self::NONE );
	}

	/**
	 * Why a hit is not even fetched, "" when it may be.
	 *
	 * @param string              $url       Address.
	 * @param string              $title     Headline.
	 * @param int                 $published Publication time, 0 when unknown.
	 * @param int                 $first_at  First report of the story.
	 * @param array<string,mixed> $settings  Settings of the newsroom.
	 * @param string[]            $known     Sites that report the story already.
	 * @param array<string,array> $sites     Sites of the sources.
	 */
	private static function skip_reason( string $url, string $title, int $published, int $first_at, array $settings, array $known, array $sites ): string {
		$site = ResearchRules::site( Url::host( $url ) );
		if ( ResearchRules::site( Url::host( home_url() ) ) === $site ) {
			return 'own_site';
		}
		$excluded = ResearchRules::excluded( $url );
		if ( '' !== $excluded ) {
			return $excluded;
		}
		if ( ( $settings['block'] && ExternalSearch::host_allowed( $url, $settings['block'] ) ) || ( $settings['allow'] && ! ExternalSearch::host_allowed( $url, $settings['allow'] ) ) ) {
			return 'domain';
		}
		if ( in_array( $site, $known, true ) ) {
			return 'same_medium';
		}
		$owner = $sites[ $site ]['owner'] ?? '';
		foreach ( $known as $other ) {
			if ( '' !== $owner && ( $sites[ $other ]['owner'] ?? '' ) === $owner ) {
				return 'same_owner';
			}
		}
		if ( ResearchRules::opinion( $url, $title ) ) {
			return 'opinion';
		}
		return $published > 0 && $published < $first_at - 3 * DAY_IN_SECONDS ? 'old' : '';
	}

	/**
	 * Decides about one fetched find and attaches it when it counts.
	 *
	 * @param \Autonewshost\Newsdesk\AI\Provider $provider  Language model.
	 * @param int                                $event_id  Story.
	 * @param array<string,mixed>                $candidate url, title, text, published.
	 * @param array<int,array<string,mixed>>     $members   Reports of the story so far.
	 * @param array<string,array>                $sites     Sites of the sources.
	 * @param string                             $language  Language of the search.
	 * @return array{result:string,article:array<string,mixed>|null}
	 */
	private static function judge( $provider, int $event_id, array $candidate, array $members, array $sites, string $language ): array {
		$no     = static fn( string $result ): array => array(
			'result'  => $result,
			'article' => null,
		);
		$uid    = Url::identity( $candidate['url'], $candidate['title'] );
		$stored = Store::article_at( $uid, $candidate['url'] );
		$site   = ResearchRules::site( Url::host( $candidate['url'] ) );
		$report = array(
			'id'        => $stored ? (int) $stored['id'] : 'x' . $uid,
			'publisher' => $stored ? (string) $stored['publisher'] : mb_substr( Store::publisher_of_site( $site ) ?: Url::host( $candidate['url'] ), 0, 190 ),
			'url'       => $candidate['url'],
			'title'     => $stored ? (string) $stored['title'] : $candidate['title'],
			'text'      => $candidate['text'],
			'language'  => $language,
		);
		if ( $stored ) {
			if ( (int) $stored['event_id'] === $event_id || (int) $stored['confirm_event'] ) {
				return $no( 'known' );
			}
			// A story that has a post of its own is not taken apart; merging stories is the repair tool's job.
			if ( (int) $stored['event_id'] && Store::posted_events( array( (int) $stored['event_id'] ) ) ) {
				return $no( 'other_story' );
			}
		}
		// Copies of one agency report are one source. A release of a secured body stays: it confirms.
		if ( ! self::secured_address( $candidate['url'] ) ) {
			$features = Independence::features( $report );
			foreach ( $members as $member ) {
				if ( Independence::related( Independence::compare( $features, Independence::features( $member ) ), Independence::thresholds() ) ) {
					return $no( 'same_report' );
				}
			}
		}
		$key   = EventMatcher::pair_key( $members[0], $report );
		$judge = PairJudge::judge( $provider, array( array( $members[0], $report ) ), 1 );
		if ( '' !== $judge['error'] ) {
			return $no( 'ai_error' );
		}
		if ( true !== ( $judge['decisions'][ $key ] ?? null ) ) {
			return $no( 'other_event' );
		}
		$now = time();
		if ( $stored ) {
			$from = (int) $stored['event_id'];
			if ( Tier::FULL !== Tier::of( (string) $stored['text_origin'], (string) $stored['title'], (string) $stored['text'] ) ) {
				Store::update_article(
					(int) $stored['id'],
					array(
						'text'         => $candidate['text'],
						'text_origin'  => 'linked_article',
						'fetch_status' => 'success',
						'updated_at'   => $now,
					)
				);
			}
			Store::assign( array( (int) $stored['id'] ), $event_id );
			// Keeps the grouping of the next runs together.
			$decisions = array();
			foreach ( $members as $member ) {
				$decisions[ EventMatcher::pair_key( $member, $report ) ] = true;
			}
			Store::save_decisions( $decisions, $provider::id() );
			if ( $from ) {
				Store::refresh_event_stats( array( $from ) );
				Store::delete_empty_events();
			}
		} else {
			$report['id'] = Store::insert_article(
				array(
					'uid'              => $uid,
					'source_id'        => 0,
					'publisher'        => $report['publisher'],
					'url'              => $candidate['url'],
					'title'            => $candidate['title'],
					'rss_text'         => '',
					'text'             => $candidate['text'],
					'text_origin'      => ExternalSearch::ORIGIN,
					'image_url'        => '',
					'categories'       => '[]',
					'fetch_status'     => 'success',
					'fetch_attempt_at' => $now,
					'published_at'     => $candidate['published'] > 0 ? min( (int) $candidate['published'], $now ) : 0,
					'first_seen_at'    => $now,
					'updated_at'       => $now,
					'event_id'         => $event_id,
				)
			);
			if ( ! $report['id'] ) {
				return $no( 'not_stored' );
			}
		}
		return array(
			'result'  => self::FOUND,
			'article' => $report,
		);
	}

	/**
	 * Sites of the reports of a story.
	 *
	 * @param array<int,array<string,mixed>> $articles Reports.
	 * @return string[]
	 */
	private static function known( array $articles ): array {
		return array_values( array_unique( array_map( static fn( array $a ): string => ResearchRules::site( Url::host( (string) $a['url'] ) ), $articles ) ) );
	}

	/**
	 * Owner and secured flag of the site of every source.
	 *
	 * @return array<string,array{owner:string,secured:bool}>
	 */
	private static function source_sites(): array {
		$sites = array();
		$ids   = get_posts(
			array(
				'post_type'      => SourcePostType::NAME,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$url = (string) get_post_meta( (int) $id, Feeds::URL_META, true );
			if ( '' === $url ) {
				continue;
			}
			$site           = ResearchRules::site( Url::host( $url ) );
			$owner          = \Autonewshost\Newsdesk\Grouping\Text::fold( trim( (string) get_post_meta( (int) $id, 'anh_nd_owner', true ) ) );
			$sites[ $site ] = array(
				'owner'   => '' !== $owner ? $owner : ( $sites[ $site ]['owner'] ?? '' ),
				'secured' => SourcePostType::is_secured( (int) $id ) || ! empty( $sites[ $site ]['secured'] ),
			);
		}
		return $sites;
	}

	/**
	 * Checks a story without a find when its newsroom wants a draft of it, and creates the draft.
	 *
	 * @param int $event_id Event id.
	 */
	private static function check_for_draft( int $event_id ): void {
		$event = Store::event( $event_id );
		$row   = Store::research( $event_id );
		if ( ! $event || (int) $event->post_id || ! $row || self::NONE !== $row->status || ! ResearchSettings::get( (int) $row->newsroom_id )['drafts'] ) {
			return;
		}
		if ( (int) $event->checked_at && (int) $event->checked_count === (int) $event->article_count ) {
			Publisher::publish_event( $event_id );
			return;
		}
		CheckStage::check_event( $event_id );
	}

	/**
	 * Drafts that had to wait for the check.
	 *
	 * @param int $now Current time.
	 */
	private static function drafts_due( int $now ): void {
		$done = 0;
		foreach ( Store::research_with( self::NONE, $now - 2 * DAY_IN_SECONDS ) as $row ) {
			if ( ! ResearchSettings::get( (int) $row->newsroom_id )['drafts'] ) {
				continue;
			}
			$event = Store::event( (int) $row->event_id );
			if ( ! $event || (int) $event->post_id || 1 !== (int) $event->publisher_count ) {
				continue;
			}
			self::check_for_draft( (int) $event->id );
			if ( ++$done >= self::PER_RUN ) {
				break;
			}
		}
	}

	/**
	 * Stories that lost a find (deleted or moved away): medium count and rating again.
	 *
	 * @param int $now Current time.
	 */
	private static function recount( int $now ): void {
		foreach ( Store::research_with( self::FOUND, $now - 2 * DAY_IN_SECONDS ) as $row ) {
			$details = (array) json_decode( (string) $row->details, true );
			$ids     = array_map( 'intval', array_column( (array) ( $details['findings'] ?? array() ), 'article_id' ) );
			$present = array_map( 'intval', array_column( Store::event_articles( (int) $row->event_id ), 'id' ) );
			if ( ! array_diff( $ids, $present ) ) {
				continue;
			}
			Store::refresh_event_stats( array( (int) $row->event_id ) );
			$details['findings'] = array_values( array_filter( (array) $details['findings'], static fn( $f ): bool => in_array( (int) $f['article_id'], $present, true ) ) );
			Store::save_research(
				array(
					'status'  => $details['findings'] ? self::FOUND : self::WAITING,
					'reason'  => $details['findings'] ? '' : 'removed',
					'details' => (string) wp_json_encode( $details ),
				) + (array) $row
			);
			if ( $present ) {
				CheckStage::check_event( (int) $row->event_id );
			}
		}
	}
}
