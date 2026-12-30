<?php
/**
 * What the media take different positions on.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\Source\Claim;
use Autonewshost\Source\SourceRef;

defined( 'ABSPATH' ) || exit;

/**
 * Topics of a discussion. A position is a side towards a claim that at least one medium takes
 * in its own words; without a quote there is no position. No AI judges here.
 */
final class Positions {

	/**
	 * The sides in the order they speak.
	 */
	public const SIDES = array( 'for', 'against', 'partly' );

	/**
	 * How many positions a topic needs.
	 */
	public const LEAST = 2;

	/**
	 * What is officially confirmed or reported by several independent media is not up for
	 * discussion; the newsdesk rates a claim lower as soon as a medium really contradicts it.
	 */
	private const SETTLED = array( 'official', 'multiple', 'held' );

	/**
	 * Disputed claims, each with the sides towards it: media and quotes.
	 *
	 * @param Claim[]     $claims  Claims of an event, disputed ones included.
	 * @param SourceRef[] $sources Reports without blocked ones.
	 * @return array<int,array{claim:Claim,sides:array<string,array{media:string[],quotes:array<int,array{text:string,language:string}>}>}>
	 *         Claims that a medium contradicts come first.
	 */
	public static function of( array $claims, array $sources ): array {
		$claims = array_filter( $claims, static fn( Claim $c ): bool => ! in_array( $c->editorial_verdict, array( 'falsch', 'richtig' ), true ) );
		$by_id  = array();
		foreach ( $sources as $source ) {
			$by_id[ $source->id ] = $source;
		}
		$found = array(
			'against' => array(),
			'partly'  => array(),
		);
		foreach ( Comparison::of( $claims, $sources )->differ as $row ) {
			$claim = $row['claim'];
			if ( in_array( $claim->rating, self::SETTLED, true ) ) {
				continue;
			}
			$sides = array();
			foreach ( self::SIDES as $side ) {
				$position = self::position( $claim, $side, $row[ $side ], $by_id );
				if ( $position['media'] ) {
					$sides[ $side ] = $position;
				}
			}
			if ( isset( $sides['for'] ) && count( $sides ) >= self::LEAST ) {
				$found[ isset( $sides['against'] ) ? 'against' : 'partly' ][] = array(
					'claim' => $claim,
					'sides' => $sides,
				);
			}
		}
		return array_merge( $found['against'], $found['partly'] );
	}

	/**
	 * One side: its media that are quoted, and the quotes.
	 *
	 * @param Claim                $claim Claim.
	 * @param string               $side  One of SIDES.
	 * @param string[]             $media Media on this side.
	 * @param array<int,SourceRef> $by_id Reports.
	 * @return array{media:string[],quotes:array<int,array{text:string,language:string}>}
	 */
	private static function position( Claim $claim, string $side, array $media, array $by_id ): array {
		$position = array(
			'media'  => array(),
			'quotes' => array(),
		);
		foreach ( $claim->evidence as $evidence ) {
			$report = $by_id[ $evidence['source_id'] ] ?? null;
			$quote  = trim( $evidence['quote'] );
			$medium = $report ? trim( $report->publisher ) : '';
			if ( '' !== $quote && in_array( $medium, $media, true ) && Comparison::side( $evidence['stance'] ) === $side ) {
				$position['media'][]  = $medium;
				$position['quotes'][] = array(
					'text'     => $quote,
					'language' => $report->language,
				);
			}
		}
		$position['media'] = array_values( array_unique( $position['media'] ) );
		return $position;
	}
}
