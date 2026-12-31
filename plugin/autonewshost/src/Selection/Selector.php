<?php
/**
 * Chooses the stories of an episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Selection;

use Autonewshost\Data\Episodes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Script\Positions;
use Autonewshost\Show\Focus;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Template;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\SourceRef;

defined( 'ABSPATH' ) || exit;

/**
 * Deterministic selection: the same events, history and time give the same result.
 *
 * An event with a claim the editors judged false is never chosen: its title and summary were
 * written before that verdict and may repeat the claim.
 *
 * A show gets the events its newsroom's sources report on. Those of other newsrooms are not
 * even listed as omissions, but their reports still count as evidence.
 *
 * Order: breaking news first, then stories about the topics the newsroom puts first, then by
 * section (heaviest first). Inside a section by rating,
 * number of media, latest activity and id. The places of an episode are shared between the
 * sections in proportion to their weights.
 */
final class Selector {

	/**
	 * How far back an episode looks, in seconds, by format id.
	 */
	public const LOOKBACK = array(
		'weekly'     => 7 * 86400,
		'breaking'   => 6 * 3600,
		'theme'      => 7 * 86400,
		'discussion' => 7 * 86400,
	);

	public const DEFAULT_LOOKBACK = 86400;

	/**
	 * How much longer than the wanted length a regular episode may get.
	 */
	private const TOLERANCE = 1.1;

	private const PAGE      = 500;
	private const MAX_PAGES = 4;

	/**
	 * Events a show has used: callable(int $show_id, int[] $ids): array<int,int>.
	 *
	 * @var callable
	 */
	private $history;

	/**
	 * Newsroom lookup: callable(int $id): ?Newsroom.
	 *
	 * @var callable
	 */
	private $newsrooms;

	/**
	 * Whether a post belongs to a focus topic: callable(int $post_id, string $slug): bool.
	 *
	 * @var callable
	 */
	private $focus;

	/**
	 * Constructor.
	 *
	 * @param EventSource   $source    Events, usually Source\Provider::get().
	 * @param callable|null $history   Replaces Data\Episodes::used_events() (tests).
	 * @param callable|null $newsrooms Replaces Newsroom\Repository::find() (tests).
	 * @param callable|null $focus     Replaces Show\Focus::has() (tests).
	 */
	public function __construct( private EventSource $source, ?callable $history = null, ?callable $newsrooms = null, ?callable $focus = null ) {
		$this->history   = $history ?? array( Episodes::class, 'used_events' );
		$this->focus     = $focus ?? array( Focus::class, 'has' );
		$this->newsrooms = $newsrooms ?? array( Repository::class, 'find' );
	}

	/**
	 * Stories for an episode of a show that ends at a time.
	 *
	 * @param array<string,mixed> $show  Template from Show\Template::get().
	 * @param \DateTimeInterface  $until Latest report that counts.
	 * @param int                 $videos Seconds of the own videos of the show, which leave less time for stories.
	 * @return Selection Empty when the format of the show does not exist.
	 */
	public function select( array $show, \DateTimeInterface $until, int $videos = 0 ): Selection {
		$show   = array_merge( Template::defaults(), array( 'id' => 0 ), $show );
		$format = Formats::load()[ $show['format'] ] ?? null;
		if ( null === $format ) {
			return new Selection();
		}
		$skipped = array();
		$pool    = $this->candidates( $show, $format, $until->getTimestamp(), $skipped );

		$selection = $this->fill( $show, $format, $pool, $skipped, $videos );
		// A commentary never rests on a single source alone.
		if ( 'analysis' === $format['id'] && $selection->items && ! array_filter( $selection->items, static fn( Item $item ): bool => 'single' !== $item->event->rating ) ) {
			foreach ( $pool as $i => $item ) {
				if ( 'single' === $item->event->rating ) {
					$skipped[] = new Reason( $item->event->id, Reason::FEW_MEDIA );
					unset( $pool[ $i ] );
				}
			}
			$selection = $this->fill( $show, $format, array_values( $pool ), $skipped, $videos );
		}
		return $selection;
	}

	/**
	 * Events that pass all rules of the show.
	 *
	 * @param array<string,mixed> $show    Template.
	 * @param array<string,mixed> $format  Format.
	 * @param int                 $until   Unix time.
	 * @param Reason[]            $skipped Receives the omissions.
	 * @return Item[]
	 */
	private function candidates( array $show, array $format, int $until, array &$skipped ): array {
		$since  = $until - ( self::LOOKBACK[ $format['id'] ] ?? self::DEFAULT_LOOKBACK );
		$events = $this->events( $since, $until, (int) $show['newsroom_id'] );
		$used   = $show['id'] && $events ? ( $this->history )( (int) $show['id'], array_keys( $events ) ) : array();

		$newsroom = $show['newsroom_id'] ? ( $this->newsrooms )( (int) $show['newsroom_id'] ) : null;
		$language = (string) ( $show['language'] ? $show['language'] : ( $newsroom->language ?? '' ) );
		$language = strtolower( substr( $language, 0, 2 ) );

		$weights = array_column( $show['sections'], 'weight', 'section' );
		$allowed = $weights ? array_map( 'strval', array_keys( $weights ) ) : array_map( 'sanitize_title', $newsroom->ressorts ?? array() );

		// The orientation of the newsroom, by the words of the story only.
		$never = array_merge( $show['blocked_terms'], $newsroom?->topics( 'topics_never' ) ?? array() );
		$first = $newsroom?->topics( 'topics_first' ) ?? array();

		$pool = array();
		foreach ( $events as $id => $event ) {
			$path    = array_map( 'sanitize_title', $event->section_path );
			$matches = array_values( array_intersect( $allowed, $path ) );
			$version = Item::version_of( $event );

			if ( $show['newsroom_id'] && ! $event->belongs_to( (int) $show['newsroom_id'] ) ) {
				$skipped[] = new Reason( $id, Reason::NEWSROOM ); // Only from a source that ignores the filter.
			} elseif ( ! $event->post_id ) {
				$skipped[] = new Reason( $id, Reason::NO_POST );
			} elseif ( 'held' === $event->status ) {
				$skipped[] = new Reason( $id, Reason::HELD );
			} elseif ( max( $version, $event->checked_at, $event->breaking_at ) < $since ) {
				// Only the post was edited or the editors added a verdict: no news.
				$skipped[] = new Reason( $id, Reason::OUTDATED );
			} elseif ( 'breaking' === $format['kind'] && ! $event->breaking ) {
				$skipped[] = new Reason( $id, Reason::NOT_BREAKING );
			} elseif ( '' !== $language && $event->language !== $language ) {
				$skipped[] = new Reason( $id, Reason::LANGUAGE, $event->language );
			} elseif ( $allowed && ! $matches ) {
				$skipped[] = new Reason( $id, Reason::SECTION, implode( ' > ', $event->section_path ) );
			} elseif ( ! $this->rating_allowed( $show, $event->rating ) ) {
				$skipped[] = new Reason( $id, Reason::RATING, $event->rating );
			} elseif ( Formats::has_focus( $format, (string) $show['focus'] ) && ! ( $show['focus'] && ( $this->focus )( $event->post_id, (string) $show['focus'] ) ) ) {
				$skipped[] = new Reason( $id, Reason::FOCUS );
			} elseif ( isset( $used[ $id ] ) && $version <= $used[ $id ] ) {
				$skipped[] = new Reason( $id, Reason::ALREADY_SENT );
			} else {
				$claims = $this->source->claims( $id );
				if ( array_filter( $claims, static fn( Claim $claim ): bool => 'falsch' === $claim->editorial_verdict ) ) {
					$skipped[] = new Reason( $id, Reason::EDITORIAL );
					continue;
				}
				$term = $never ? Blocklist::term( $never, $event, $claims ) : '';
				if ( '' !== $term ) {
					$skipped[] = new Reason( $id, Reason::BLOCKED_TERM, $term );
					continue;
				}
				$media   = (int) ( $format['min_media'] ?? 1 );
				$sides   = (int) ( $format['positions'] ?? 0 );
				$sources = $show['blocked_sources'] || $media > 1 || $sides ? $this->source->sources( $id ) : array();
				$blocked = Blocklist::blocked( $show['blocked_sources'], $sources );
				if ( ! Blocklist::still_supported( $event->rating, $sources, $blocked ) ) {
					$skipped[] = new Reason( $id, Reason::BLOCKED_SOURCE, $blocked[0]->publisher );
					continue;
				}
				if ( $media > 1 && self::media( $sources, $blocked ) < $media ) {
					$skipped[] = new Reason( $id, Reason::FEW_MEDIA );
					continue;
				}
				if ( $sides && ! self::is_disputed( $claims, $sources, $blocked, $sides ) ) {
					$skipped[] = new Reason( $id, Reason::NO_POSITIONS );
					continue;
				}
				// The heaviest matching section; without weights the top level.
				$section = $path[0] ?? '';
				if ( $weights ) {
					usort( $matches, static fn( string $a, string $b ): int => $weights[ $b ] <=> $weights[ $a ] );
					$section = $matches[0];
				}
				$pool[] = new Item(
					$event,
					$section,
					Length::of_story( $event ),
					$event->breaking,
					isset( $used[ $id ] ),
					array_map( static fn( $source ): int => $source->id, $blocked ),
					$first && '' !== Blocklist::term( $first, $event, $claims )
				);
			}
		}
		return $pool;
	}

	/**
	 * Number of media among the reports, without blocked ones.
	 *
	 * @param SourceRef[] $sources Reports.
	 * @param SourceRef[] $blocked Blocked ones of them.
	 */
	private static function media( array $sources, array $blocked ): int {
		$names = array_map(
			static fn( SourceRef $source ): string => in_array( $source, $blocked, true ) ? '' : mb_strtolower( trim( $source->publisher ) ),
			$sources
		);
		return count( array_unique( array_filter( $names ) ) );
	}

	/**
	 * Whether media take enough different positions on a claim.
	 *
	 * @param Claim[]     $claims  Claims of the event.
	 * @param SourceRef[] $sources Reports.
	 * @param SourceRef[] $blocked Blocked ones of them.
	 * @param int         $sides   How many positions are needed.
	 */
	private static function is_disputed( array $claims, array $sources, array $blocked, int $sides ): bool {
		$open = array_filter( $sources, static fn( SourceRef $source ): bool => ! in_array( $source, $blocked, true ) );
		foreach ( Positions::of( $claims, $open ) as $topic ) {
			if ( count( $topic['sides'] ) >= $sides ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * All events of the period by id.
	 *
	 * @param int $since    Unix time.
	 * @param int $until    Unix time.
	 * @param int $newsroom Newsroom id, 0 for all.
	 * @return array<int,Event>
	 */
	private function events( int $since, int $until, int $newsroom ): array {
		$events = array();
		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$found = $this->source->events_since(
				$since,
				array(
					'until'    => $until,
					'newsroom' => $newsroom,
					'limit'    => self::PAGE,
					'offset'   => $page * self::PAGE,
				)
			);
			foreach ( $found as $event ) {
				$events[ $event->id ] = $event;
			}
			if ( count( $found ) < self::PAGE ) {
				break;
			}
		}
		return $events;
	}

	/**
	 * Whether the show accepts a rating.
	 *
	 * @param array<string,mixed> $show   Template.
	 * @param string              $rating Rating of the event.
	 */
	private function rating_allowed( array $show, string $rating ): bool {
		$min = Template::MIN_RATINGS[ $show['min_rating'] ] ?? null;
		if ( null === $min ) {
			return false;
		}
		if ( 'contradictory' === $rating ) {
			return (bool) $show['include_contradictory'];
		}
		if ( 'unverifiable' === $rating ) {
			return (bool) $show['include_unverifiable'];
		}
		return ( Template::MIN_RATINGS[ $rating ] ?? 0 ) >= $min;
	}

	/**
	 * Fills the episode from the candidates and orders it.
	 *
	 * @param array<string,mixed> $show    Template.
	 * @param array<string,mixed> $format  Format.
	 * @param Item[]              $pool    Candidates.
	 * @param Reason[]            $skipped Omissions so far.
	 * @param int                 $videos  Seconds of own videos.
	 */
	private function fill( array $show, array $format, array $pool, array $skipped, int $videos ): Selection {
		$duration = $format['duration'];
		$wanted   = $show['length'] ? (int) $show['length'] : $duration['target'];
		$ceiling  = 'breaking' === $format['kind']
			? $duration['max']
			: min( $duration['max'], (int) round( $wanted * self::TOLERANCE ) );
		// However long the videos are, the stories keep the shortest length of the format.
		$ceiling   = max( min( $ceiling, $duration['min'] ), $ceiling - $videos );
		$max_items = $show['max_items'] ? (int) $show['max_items'] : $format['max_items'];
		if ( ! empty( $format['positions'] ) ) {
			// The show may still have the number of another format.
			$max_items = min( $max_items, $format['max_items'] );
		}
		$weights = array_column( $show['sections'], 'weight', 'section' );

		usort( $pool, array( self::class, 'compare' ) );
		$breaking  = array();
		$preferred = array();
		$queues    = array();
		foreach ( $pool as $item ) {
			if ( $item->breaking ) {
				$breaking[] = $item;
			} elseif ( $item->preferred ) {
				$preferred[] = $item;
			} else {
				$queues[ $item->section ][] = $item;
			}
		}
		// Heaviest section first; equal weights in the order of their best story.
		if ( $weights ) {
			$order = array_flip( array_map( 'strval', array_keys( $weights ) ) );
			uksort( $queues, static fn( $a, $b ): int => array( $weights[ $b ], $order[ $a ] ) <=> array( $weights[ $a ], $order[ $b ] ) );
		}

		$seconds = Length::of_frame( $format );
		$count   = 0;
		$take    = static function ( Item $item ) use ( &$seconds, &$count, &$skipped, $ceiling, $max_items ): bool {
			if ( $count >= $max_items ) {
				$skipped[] = new Reason( $item->event->id, Reason::MAX_ITEMS );
			} elseif ( $seconds + $item->seconds > $ceiling ) {
				$skipped[] = new Reason( $item->event->id, Reason::TOO_LONG, (string) $item->seconds );
			} else {
				$seconds += $item->seconds;
				++$count;
				return true;
			}
			return false;
		};

		$items = array_values( array_filter( array_merge( $breaking, $preferred ), $take ) );

		// Highest weight per place already taken gets the next place (D'Hondt).
		$taken = array_fill_keys( array_keys( $queues ), array() );
		$open  = $queues;
		while ( $open ) {
			$next = null;
			$best = 0.0;
			foreach ( $open as $section => $queue ) {
				$share = ( $weights[ $section ] ?? 1 ) / ( count( $taken[ $section ] ) + 1 );
				if ( $share > $best ) {
					$next = $section;
					$best = $share;
				}
			}
			$item = array_shift( $open[ $next ] );
			if ( $take( $item ) ) {
				$taken[ $next ][] = $item;
			}
			if ( ! $open[ $next ] ) {
				unset( $open[ $next ] );
			}
		}
		foreach ( $taken as $list ) {
			array_push( $items, ...$list );
		}

		return new Selection( $items, $skipped, $items ? $seconds : 0, $duration['min'], $ceiling );
	}

	/**
	 * Better story first.
	 *
	 * @param Item $a First.
	 * @param Item $b Second.
	 */
	private static function compare( Item $a, Item $b ): int {
		return self::rank( $b ) <=> self::rank( $a );
	}

	/**
	 * Sort key of a story.
	 *
	 * @param Item $item Story.
	 * @return int[]
	 */
	private static function rank( Item $item ): array {
		$event = $item->event;
		return array(
			$item->breaking ? $event->breaking_at : 0,
			Template::MIN_RATINGS[ $event->rating ] ?? 0,
			$event->publisher_count,
			$event->activity_at(),
			$event->id,
		);
	}
}
