<?php
/**
 * Approved voices per language.
 *
 * @package Autonewshost
 */

namespace Autonewshost\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Piper voices whose model card names a free licence and no research-only base model
 * (docs/lizenzen.md). The same lists as in worker/anh_render/job.py and worker/install.py.
 */
final class Voices {

	public const DEFAULTS = array(
		'de' => 'de_DE-thorsten-medium',
		'en' => 'en_US-joe-medium',
		'es' => 'es_ES-davefx-medium',
		'fr' => 'fr_FR-siwis-medium',
		'it' => 'it_IT-paola-medium',
		'nl' => 'nl_BE-rdh-medium',
		'pl' => 'pl_PL-darkman-medium',
		'pt' => 'pt_BR-faber-medium',
		'sv' => 'sv_SE-nst-medium',
	);

	/**
	 * More voices of a language, besides its default. "#" and a number is a speaker in a
	 * model with several; female and male ones take turns.
	 */
	private const MORE = array(
		'de' => array(
			'de_DE-kerstin-medium',
			'de_DE-mls-medium#148',
			'de_DE-mls-medium#106',
			'de_DE-mls-medium#156',
			'de_DE-mls-medium#173',
			'de_DE-mls-medium#34',
			'de_DE-mls-medium#192',
		),
		'en' => array( 'en_US-kathleen-medium' ),
	);

	/**
	 * All approved voices, the default of each language first.
	 *
	 * @return array<string,string[]>
	 */
	public static function all(): array {
		$all = array();
		foreach ( self::DEFAULTS as $language => $voice ) {
			$all[ $language ] = array_merge( array( $voice ), self::MORE[ $language ] ?? array() );
		}
		return $all;
	}

	/**
	 * Whether a voice is approved and speaks this language.
	 *
	 * @param string $language Language code.
	 * @param string $voice    Name of the voice.
	 */
	public static function allowed( string $language, string $voice ): bool {
		return in_array( $voice, self::all()[ $language ] ?? array(), true );
	}

	/**
	 * The model of a voice, which is what has to be installed.
	 *
	 * @param string $voice Name of the voice.
	 */
	public static function model( string $voice ): string {
		return explode( '#', $voice )[0];
	}

	/**
	 * A voice of their own for everybody who speaks in an episode. Who has none, one that
	 * is not approved or that of somebody before gets another approved voice of the language.
	 *
	 * @param string   $language Language code.
	 * @param string[] $wanted   Voices of the speakers in order.
	 * @return string[] In the same order; if there are not enough, the same one for all.
	 */
	public static function cast( string $language, array $wanted ): array {
		$cast = array();
		foreach ( $wanted as $key => $voice ) {
			$cast[ $key ] = self::allowed( $language, $voice ) && ! in_array( $voice, $cast, true ) ? $voice : '';
		}
		$free = array_diff( self::all()[ $language ] ?? array(), $cast );
		if ( count( $free ) < count( array_keys( $cast, '', true ) ) ) {
			$known = array_values( array_filter( $cast ) );
			return array_fill_keys( array_keys( $cast ), $known[0] ?? self::DEFAULTS[ $language ] ?? '' );
		}
		foreach ( $cast as $key => $voice ) {
			$cast[ $key ] = '' === $voice ? array_shift( $free ) : $voice;
		}
		return $cast;
	}
}
