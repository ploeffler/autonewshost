<?php
/**
 * What the episode says around a saying.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

defined( 'ABSPATH' ) || exit;

/**
 * The block of a saying: the announcement that names what it is, the saying itself and, if the
 * show wants one, one sentence of explanation. A saying of a model says so in its announcement, in
 * the tone and in the picture, because the announcement belongs to the spoken block.
 */
final class Speech {

	/**
	 * How each kind is announced. The words are part of the spoken text and stand in the picture
	 * as well, so a viewer sees where the saying comes from.
	 */
	public const ANNOUNCEMENT = array(
		Saying::KIND_BAUERNREGEL => 'Eine Bauernregel, also Brauchtum und keine Wettervorhersage',
		Saying::KIND_INSULT      => 'Mundart, zum Spaß',
		Saying::KIND_PROVERB     => 'Ein Sprichwort',
		Saying::KIND_FORTUNE     => 'Aus einer alten Sprichwortsammlung',
		Saying::KIND_AI          => 'Von einer KI geschrieben',
	);

	/**
	 * The block of one saying.
	 *
	 * @param Saying $saying      Saying.
	 * @param bool   $explanation Whether the one sentence of explanation is wanted.
	 */
	public static function block( Saying $saying, bool $explanation ): string {
		$announcement = self::ANNOUNCEMENT[ $saying->kind ] ?? self::ANNOUNCEMENT[ Saying::KIND_PROVERB ];
		$explained    = $explanation && '' !== trim( $saying->note ) ? Dict::sentence( $saying->note ) : '';
		return Dict::join( $announcement . ':', Dict::sentence( $saying->text ), $explained );
	}

	/**
	 * The saying alone, out of a block read back from a script.
	 *
	 * @param string $block Spoken block.
	 */
	public static function saying( string $block ): string {
		$block = trim( $block );
		foreach ( self::ANNOUNCEMENT as $announcement ) {
			$prefix = $announcement . ':';
			if ( str_starts_with( $block, $prefix ) ) {
				return trim( substr( $block, strlen( $prefix ) ) );
			}
		}
		return $block;
	}

	/**
	 * What a viewer reads as the origin of the saying, for lists and offers.
	 *
	 * @param Saying $saying Saying.
	 */
	public static function origin( Saying $saying ): string {
		$words = array(
			Saying::KIND_BAUERNREGEL => __( 'Farm rule', 'autonewshost' ),
			Saying::KIND_INSULT      => __( 'Dialect, for fun', 'autonewshost' ),
			Saying::KIND_PROVERB     => __( 'Proverb', 'autonewshost' ),
			Saying::KIND_FORTUNE     => __( 'Old collection', 'autonewshost' ),
			Saying::KIND_AI          => __( 'Written by AI', 'autonewshost' ),
		);
		return $words[ $saying->kind ] ?? $words[ Saying::KIND_PROVERB ];
	}
}
