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
	 * More voices of a language, besides its default.
	 */
	private const MORE = array(
		'de' => array( 'de_DE-kerstin-medium' ),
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
}
