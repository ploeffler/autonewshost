<?php
/**
 * Where the media agree about an event and where they do not.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\Source\Claim;
use Autonewshost\Source\SourceRef;

defined( 'ABSPATH' ) || exit;

/**
 * Read from the evidence of the claims alone; no AI judges here.
 */
final class Comparison {

	// Stances as the newsdesk stores them, and as they are called in its interface.
	private const FOR     = array( 'stuetzt', 'supports' );
	private const PARTLY  = array( 'teilweise', 'partially_supports' );
	private const AGAINST = array( 'widerspricht', 'contradicts' );

	/**
	 * Constructor.
	 *
	 * @param Claim[]                                                                       $agreed Claims that several media support and nobody limits.
	 * @param array<int,array{claim:Claim,for:string[],partly:string[],against:string[]}> $differ Claims that a medium contradicts or supports only in part.
	 */
	private function __construct( public readonly array $agreed, public readonly array $differ ) {}

	/**
	 * Compares the reports of an event.
	 *
	 * @param Claim[]     $claims  Claims that may be spoken about, disputed ones included.
	 * @param SourceRef[] $sources Reports without blocked ones.
	 */
	public static function of( array $claims, array $sources ): self {
		$names = array();
		foreach ( $sources as $source ) {
			if ( '' !== trim( $source->publisher ) ) {
				$names[ $source->id ] = trim( $source->publisher );
			}
		}
		$agreed = array();
		$differ = array();
		foreach ( $claims as $claim ) {
			$sides = array(
				'for'     => self::media( $claim, self::FOR, $names ),
				'partly'  => self::media( $claim, self::PARTLY, $names ),
				'against' => self::media( $claim, self::AGAINST, $names ),
			);
			// A medium with several reports counts where it is most critical.
			$sides['partly'] = array_values( array_diff( $sides['partly'], $sides['against'] ) );
			$sides['for']    = array_values( array_diff( $sides['for'], $sides['against'], $sides['partly'] ) );
			if ( ( $sides['against'] || $sides['partly'] ) && count( array_merge( ...array_values( $sides ) ) ) > 1 ) {
				$differ[] = array( 'claim' => $claim ) + $sides;
			} elseif ( count( $sides['for'] ) > 1 && ! in_array( $claim->rating, Material::DISPUTED, true ) ) {
				$agreed[] = $claim;
			}
		}
		return new self( $agreed, $differ );
	}

	/**
	 * The side a stance stands for.
	 *
	 * @param string $stance Stance as stored with the evidence.
	 * @return string for, partly, against or empty.
	 */
	public static function side( string $stance ): string {
		foreach ( array( 'for' => self::FOR, 'partly' => self::PARTLY, 'against' => self::AGAINST ) as $side => $stances ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			if ( in_array( $stance, $stances, true ) ) {
				return $side;
			}
		}
		return '';
	}

	/**
	 * Media with one of some stances towards a claim, each once.
	 *
	 * @param Claim             $claim   Claim.
	 * @param string[]          $stances Stances.
	 * @param array<int,string> $names   Media by report.
	 * @return string[]
	 */
	private static function media( Claim $claim, array $stances, array $names ): array {
		$media = array();
		foreach ( $claim->evidence as $evidence ) {
			if ( in_array( $evidence['stance'], $stances, true ) && isset( $names[ $evidence['source_id'] ] ) ) {
				$media[] = $names[ $evidence['source_id'] ];
			}
		}
		return array_values( array_unique( $media ) );
	}
}
