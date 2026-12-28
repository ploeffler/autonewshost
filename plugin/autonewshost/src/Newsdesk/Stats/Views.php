<?php
/**
 * Data of the evaluations next to the table of sources, for some newsrooms or the whole website.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Stats;

use Autonewshost\Newsdesk\Breaking\Detector;
use Autonewshost\Newsdesk\Check\Rating;
use Autonewshost\Newsdesk\Sources\SourcePostType;

defined( 'ABSPATH' ) || exit;

/**
 * The figures come from the classes the page "Source evaluation" uses. Nothing here names a
 * connection, provider or model: those figures stay in the WordPress admin.
 *
 * `$newsrooms` are newsroom ids; null means the whole website.
 */
final class Views {

	/**
	 * First and last second of a period.
	 *
	 * @param int $days Period in days.
	 * @return array{0:int,1:int} Start and end; the end is not included.
	 */
	private static function bounds( int $days ): array {
		list( $from, $to ) = Evaluation::period( $days, time() );
		return array( (int) strtotime( $from . ' 00:00:00 UTC' ), (int) strtotime( $to . ' 00:00:00 UTC' ) + DAY_IN_SECONDS );
	}

	/**
	 * Counts as a list, so that names made of digits or empty names stay as they are.
	 *
	 * @param array<int|string,mixed> $counts Name => value.
	 * @param string                  $name   Key of the name.
	 * @param string                  $value  Key of the value.
	 * @return array<int,array<string,mixed>>
	 */
	private static function pairs( array $counts, string $name, string $value ): array {
		$out = array();
		foreach ( $counts as $key => $count ) {
			$out[] = array(
				$name  => (string) $key,
				$value => $count,
			);
		}
		return $out;
	}

	/**
	 * Breaking news: how many, why, and how many the check did not confirm.
	 *
	 * @param int        $days      Period in days.
	 * @param int[]|null $newsrooms Newsroom ids.
	 * @return array<string,mixed>
	 */
	public static function breaking( int $days, ?array $newsrooms ): array {
		$events  = Extra::breaking_events( ...self::bounds( $days ), newsrooms: $newsrooms );
		$sum     = Extra::breaking( $events );
		$labels  = Detector::reasons();
		$reasons = array();
		foreach ( $sum['reasons'] as $reason => $count ) {
			$reasons[] = array( 'reason' => $labels[ $reason ] ?? (string) $reason ) + $count;
		}
		return array(
			'reasons' => $reasons,
			'events'  => array_map(
				static fn( array $event ): array => array(
					'id'       => $event['id'],
					'headline' => $event['headline'],
					'at'       => $event['at'],
					'reason'   => $labels[ $event['reason'] ] ?? $event['reason'],
					'rating'   => '' === $event['rating'] ? '' : Rating::label( $event['rating'] ),
				),
				$events
			),
		) + $sum;
	}

	/**
	 * Checked events that rest on a single source or on teasers.
	 *
	 * @param int        $days      Period in days.
	 * @param int[]|null $newsrooms Newsroom ids.
	 * @return array<string,mixed>
	 */
	public static function weak( int $days, ?array $newsrooms ): array {
		$sum = Quality::weak_events( Quality::weak_event_rows( ...self::bounds( $days ), newsrooms: $newsrooms ) );
		return array(
			'total'    => $sum['total'],
			'sections' => self::pairs( $sum['by_ressort'], 'section', 'events' ),
			'events'   => array_map(
				static fn( array $event ): array => array(
					'id'       => $event['id'],
					'headline' => $event['headline'],
					'at'       => $event['at'],
					'section'  => $event['ressort'],
					'teaser'   => $event['teaser'],
				),
				$sum['list']
			),
		);
	}

	/**
	 * Reports per section and source, with the sections that rest on one source.
	 *
	 * @param int        $days      Period in days.
	 * @param int[]|null $newsrooms Newsroom ids.
	 * @return array<string,mixed>
	 */
	public static function coverage( int $days, ?array $newsrooms ): array {
		$table    = Coverage::table( SourceFigures::counters( $days, Scope::sources( $newsrooms ) ) );
		$sections = array();
		foreach ( $table['sections'] as $section ) {
			$counts     = array_filter( array_map( static fn( array $source ): int => (int) ( $source['counts'][ $section ] ?? 0 ), $table['sources'] ) );
			$sections[] = array(
				'section'  => $section,
				'articles' => array_sum( $counts ),
				'sources'  => count( $counts ),
				'only'     => $table['gaps'][ $section ][0] ?? '',
			);
		}
		return array(
			'sections' => $sections,
			'sources'  => array_map(
				static fn( array $source ): array => array( 'counts' => self::pairs( $source['counts'], 'section', 'articles' ) ) + $source,
				$table['sources']
			),
		);
	}

	/**
	 * Reports by country, owner, funding or type of the source.
	 *
	 * @param int        $days      Period in days.
	 * @param int[]|null $newsrooms Newsroom ids.
	 * @param string     $by        One of Distribution::KEYS; anything else is the country.
	 * @return array<string,mixed>
	 */
	public static function distribution( int $days, ?array $newsrooms, string $by ): array {
		$by                = in_array( $by, Distribution::KEYS, true ) ? $by : 'country';
		list( $from, $to ) = Evaluation::period( $days, time() );
		$sources           = Scope::sources( $newsrooms );
		$rows              = SourceFigures::counters( $days, $sources );
		$daily             = Scope::rows( Table::rows( $from, $to ), $sources );
		$attributes        = SourceFigures::attributes( SourceFigures::ids( array_merge( $rows, $daily ) ) );
		$labels            = array(
			'financing' => SourcePostType::financing_options(),
			'genre'     => SourcePostType::genre_options(),
		)[ $by ] ?? array();
		unset( $labels[''] );
		return array(
			'by'       => $by,
			'labels'   => (object) $labels,
			'values'   => Distribution::by_value( $rows, $attributes, $by ),
			'sections' => Distribution::by_section( $rows, $attributes, $by ),
			'weeks'    => array_map(
				static fn( array $week ): array => array( 'values' => self::pairs( $week['values'], 'value', 'articles' ) ) + $week,
				Distribution::by_week( $daily, $attributes, $by )
			),
		);
	}

	/**
	 * Ratings of the checked events per week and section.
	 *
	 * @param int        $days      Period in days.
	 * @param int[]|null $newsrooms Newsroom ids.
	 * @return array<string,mixed>
	 */
	public static function ratings( int $days, ?array $newsrooms ): array {
		$events   = Ratings::rows( ...self::bounds( $days ), newsrooms: $newsrooms );
		$weeks    = Ratings::by_week( $events );
		$sections = Ratings::by_section( $events );
		$object   = static fn( array $group ): array => array(
			'counts' => (object) $group['counts'],
			'shares' => (object) $group['shares'],
		) + $group;
		return array(
			'ratings'  => array_map(
				static fn( string $key ): array => array(
					'key'   => $key,
					'label' => Rating::label( $key ),
				),
				Ratings::keys( array_merge( $weeks, $sections ) )
			),
			'weeks'    => array_map( $object, $weeks ),
			'sections' => array_map( $object, $sections ),
		);
	}

	/**
	 * Where the images of the published posts come from. Without the split by provider and model.
	 *
	 * @param int        $days      Period in days.
	 * @param int[]|null $newsrooms Newsroom ids.
	 * @return array<string,mixed>
	 */
	public static function pictures( int $days, ?array $newsrooms ): array {
		$figures = Pictures::figures( Pictures::rows( ...self::bounds( $days ), newsrooms: $newsrooms ), Pictures::prices() );
		$kinds   = array();
		foreach ( $figures['kinds'] as $kind => $count ) {
			$kinds[] = array(
				'kind'  => $kind,
				'posts' => $count,
				'share' => $figures['shares'][ $kind ],
			);
		}
		return array(
			'total'      => $figures['total'],
			'kinds'      => $kinds,
			'ai_cost'    => $figures['ai']['cost'],
			'ai_unknown' => $figures['ai']['unknown'],
		);
	}

	/**
	 * Reliability of the sources, measured with the test set.
	 *
	 * @param int[]|null $newsrooms Newsroom ids.
	 * @return array<string,mixed> `at` is 0 before the first measurement.
	 */
	public static function reliability( ?array $newsrooms ): array {
		$stored = SourceQuality::stored();
		$rows   = array_values( array_filter( (array) ( $stored['rows'] ?? array() ), 'is_array' ) );
		if ( null !== $newsrooms ) {
			$own  = array_flip( SourceFigures::hosts( (array) Scope::sources( $newsrooms ) ) );
			$rows = array_values( array_filter( $rows, static fn( array $row ): bool => isset( $own[ (string) ( $row['source'] ?? '' ) ] ) ) );
		}
		$min    = max( 1, (int) ( $stored['min'] ?? SourceQuality::MIN ) );
		$labels = SourcePostType::reliability_options();
		$answer = static fn( array $row ): array => array(
			'reliability'  => $labels[ $row['reliability'] ?? 'normal' ] ?? (string) $row['reliability'],
			'claims'       => (int) ( $row['claims'] ?? 0 ),
			'covered'      => (int) ( $row['gedeckt'] ?? 0 ),
			'partly'       => (int) ( $row['teilweise'] ?? 0 ),
			'unverifiable' => (int) ( $row['nicht belegbar'] ?? 0 ),
			'hit_rate'     => $row['hit_rate'] ?? null,
		);
		return array(
			'at'      => (int) ( $stored['at'] ?? 0 ),
			'min'     => $min,
			'sources' => array_map( static fn( array $row ): array => array( 'source' => (string) ( $row['source'] ?? '' ) ) + $answer( $row ), $rows ),
			'groups'  => array_map( static fn( array $row ): array => array( 'sources' => (int) $row['sources'] ) + $answer( $row ), SourceQuality::by_reliability( $rows, $min ) ),
		);
	}
}
