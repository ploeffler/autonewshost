<?php
/**
 * Key figures of the sources with filters, and everything about one source.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Stats;

use Autonewshost\Newsdesk\Sources\Folders;
use Autonewshost\Newsdesk\Sources\SourceList;

defined( 'ABSPATH' ) || exit;

/**
 * Reads only stored counters. `$sources` limits everything to these source ids; null means all.
 */
final class SourceFigures {

	/**
	 * Attributes of a source the statistics use, without the prefix of the meta fields.
	 */
	private const ATTRIBUTES = array( 'language', 'country', 'owner', 'financing', 'genre' );

	/**
	 * Events in which a source was first, and partners with the same wording, that are listed.
	 */
	private const FIRSTS   = 20;
	private const PARTNERS = 10;

	/**
	 * Counters of a period.
	 *
	 * @param int        $days    Period in days.
	 * @param int[]|null $sources Source ids.
	 * @return array<int,array<string,mixed>> In the shape of Table::rows().
	 */
	public static function counters( int $days, ?array $sources = null ): array {
		return Scope::rows( Evaluation::stored( $days ), $sources );
	}

	/**
	 * Distinct source ids of some counters.
	 *
	 * @param array<int,array<string,mixed>> $rows Counters.
	 * @return int[]
	 */
	public static function ids( array $rows ): array {
		return array_values( array_unique( array_filter( array_map( 'intval', array_column( $rows, 'source_id' ) ), static fn( int $id ): bool => $id > 0 ) ) );
	}

	/**
	 * Language, country, owner, funding and type of sources.
	 *
	 * @param int[] $source_ids Source ids.
	 * @return array<int,array<string,string>> By source id.
	 */
	public static function attributes( array $source_ids ): array {
		if ( ! $source_ids ) {
			return array();
		}
		update_meta_cache( 'post', $source_ids );
		$out = array();
		foreach ( $source_ids as $id ) {
			foreach ( self::ATTRIBUTES as $name ) {
				$out[ (int) $id ][ $name ] = (string) get_post_meta( (int) $id, 'anh_nd_' . $name, true );
			}
		}
		return $out;
	}

	/**
	 * Folders of sources.
	 *
	 * @param int[] $source_ids Source ids.
	 * @return array{0:array<int,string[]>,1:array<int,string>} Folder ids as text by source id, and names by folder id, sorted.
	 */
	private static function folders( array $source_ids ): array {
		$terms = $source_ids ? wp_get_object_terms( $source_ids, Folders::TAXONOMY, array( 'fields' => 'all_with_object_id' ) ) : array();
		$of    = array();
		$names = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$of[ (int) $term->object_id ][] = (string) $term->term_id;
			$names[ (int) $term->term_id ]  = html_entity_decode( $term->name, ENT_QUOTES );
		}
		natcasesort( $names );
		return array( $of, $names );
	}

	/**
	 * One sorted row per source or domain, with what the filters can be set to.
	 *
	 * @param int                  $days    Period in days.
	 * @param array<string,string> $filters ressort, folder (id), language, country, genre; empty = all.
	 * @param string               $sort    Column.
	 * @param bool                 $desc    Descending.
	 * @param int[]|null           $sources Source ids.
	 * @param bool                 $domains One row per domain, see Report::by_domain().
	 * @return array{rows:array<int,array<string,mixed>>,volume:array<string,int>,options:array<string,string[]>,folders:array<int,string>} `folders` holds the names by id.
	 */
	public static function table( int $days, array $filters, string $sort, bool $desc, ?array $sources = null, bool $domains = false ): array {
		$counters             = self::counters( $days, $sources );
		$ids                  = self::ids( $counters );
		$attributes           = self::attributes( $ids );
		list( $of, $folders ) = self::folders( $ids );
		foreach ( $of as $id => $list ) {
			$attributes[ $id ]['folders'] = $list;
		}
		$filtered = Report::filter( $counters, $filters, $attributes );
		$rows     = $domains ? Report::by_domain( $filtered, array_combine( $ids, array_map( array( SourceList::class, 'domain' ), $ids ) ) ) : Report::by_source( $filtered );
		if ( $domains ) {
			foreach ( $rows as &$row ) {
				$row['sources'] = Report::sort( $row['sources'], $sort, $desc );
			}
			unset( $row );
		}
		return array(
			'rows'    => Report::sort( $rows, $sort, $desc ),
			'volume'  => Report::volume( $filtered ),
			'options' => array(
				'section'  => self::values( array_column( $counters, 'ressort' ) ),
				'language' => self::values( array_column( $attributes, 'language' ) ),
				'country'  => self::values( array_column( $attributes, 'country' ) ),
				'genre'    => self::values( array_column( $attributes, 'genre' ) ),
				'folder'   => array_map( 'strval', array_keys( $folders ) ),
			),
			'folders' => $folders,
		);
	}

	/**
	 * Distinct values, sorted, without empty ones.
	 *
	 * @param array<int,mixed> $values Values.
	 * @return string[]
	 */
	private static function values( array $values ): array {
		$values = array_values( array_unique( array_filter( array_map( 'strval', $values ), static fn( string $value ): bool => '' !== $value ) ) );
		sort( $values );
		return $values;
	}

	/**
	 * One source: figures, history, sources with the same wording, events it reported first, and
	 * the standard period next to the longer one.
	 *
	 * @param int        $source  Source id.
	 * @param int        $days    Period in days.
	 * @param int[]|null $visible Sources that may be named; others are summed up without a name.
	 * @return array<string,mixed> `figures` is null without counted reports; `firsts` holds all events, see firsts().
	 */
	public static function detail( int $source, int $days, ?array $visible = null ): array {
		list( $from, $to, $days ) = Evaluation::period( $days, time() );

		$all     = self::counters( $days, $visible );
		$names   = array_map( static fn( array $row ): string => (string) $row['name'], Report::by_source( $all ) );
		$figures = Report::by_source( Scope::rows( $all, array( $source ) ) )[ $source ] ?? null;
		$derived = $figures && $figures['enough_statements'] ? (int) $figures['derived'] : 0;
		$pairs   = Report::pair_rows( Table::source_pairs( $source, $from, $to ), $source, $names, $derived );
		$compare = array();
		foreach ( array( Evaluation::DEFAULT_DAYS, Evaluation::COMPARE_DAYS ) as $period ) {
			$compare[] = Report::by_source( self::counters( $period, array( $source ) ) );
		}
		return array(
			'days'       => $days,
			'from'       => $from,
			'to'         => $to,
			'figures'    => $figures,
			'history'    => Report::history( Table::source_rows( $source, $from, $to ), $source ),
			'takes'      => self::partners( $pairs['takes'], $visible ),
			'gives'      => self::partners( $pairs['gives'], $visible ),
			'firsts'     => Report::first_events( Table::source_event_members( $source, $from, $to ), $source, 0 ),
			'comparison' => array(
				'days'    => array( Evaluation::DEFAULT_DAYS, Evaluation::COMPARE_DAYS ),
				'figures' => Report::comparison( ...$compare )[0] ?? null,
			),
		);
	}

	/**
	 * The events of detail() that are listed.
	 *
	 * @param array<int,array<string,mixed>> $events Events, newest first.
	 * @return array<int,array<string,mixed>>
	 */
	public static function firsts( array $events ): array {
		return array_slice( $events, 0, self::FIRSTS );
	}

	/**
	 * The most frequent partners. Those that may not be named become one row with the id 0 at the end.
	 *
	 * @param array<int,array<string,mixed>> $pairs   Rows of Report::pair_rows().
	 * @param int[]|null                     $visible Sources that may be named.
	 * @return array<int,array<string,mixed>>
	 */
	private static function partners( array $pairs, ?array $visible ): array {
		$named = Scope::rows( $pairs, $visible );
		$other = array();
		if ( null !== $visible ) {
			$own = array_flip( $visible );
			foreach ( $pairs as $pair ) {
				if ( isset( $own[ $pair['source_id'] ] ) ) {
					continue;
				}
				$other = array(
					'source_id' => 0,
					'name'      => '',
					'n'         => ( $other['n'] ?? 0 ) + $pair['n'],
				) + ( array_key_exists( 'share', $pair ) ? array( 'share' => null === $pair['share'] ? null : ( $other['share'] ?? 0 ) + $pair['share'] ) : array() );
			}
		}
		$named = array_slice( $named, 0, self::PARTNERS );
		return $other ? array_merge( $named, array( $other ) ) : $named;
	}

	/**
	 * Hosts of sources as the test set names them, see SourceQuality.
	 *
	 * @param int[] $source_ids Source ids.
	 * @return string[]
	 */
	public static function hosts( array $source_ids ): array {
		if ( ! $source_ids ) {
			return array();
		}
		update_meta_cache( 'post', $source_ids );
		$hosts = array();
		foreach ( $source_ids as $id ) {
			foreach ( array( 'anh_nd_site_url', 'anh_nd_feed_url' ) as $key ) {
				$host = SourceQuality::source_name( (string) get_post_meta( (int) $id, $key, true ) );
				if ( '' !== $host ) {
					$hosts[ $host ] = $host;
				}
			}
		}
		return array_values( $hosts );
	}
}
