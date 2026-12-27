<?php
/**
 * Language codes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the language settings of shows and newsrooms ("de", "en_US", "pt-BR") into one code.
 */
final class Language {

	public const DEFAULT = 'de';

	private const NAMES = array(
		'ar' => 'Arabic',
		'bg' => 'Bulgarian',
		'cs' => 'Czech',
		'da' => 'Danish',
		'de' => 'German',
		'el' => 'Greek',
		'en' => 'English',
		'es' => 'Spanish',
		'fi' => 'Finnish',
		'fr' => 'French',
		'hr' => 'Croatian',
		'hu' => 'Hungarian',
		'it' => 'Italian',
		'ja' => 'Japanese',
		'nl' => 'Dutch',
		'pl' => 'Polish',
		'pt' => 'Portuguese',
		'ro' => 'Romanian',
		'ru' => 'Russian',
		'sk' => 'Slovak',
		'sl' => 'Slovenian',
		'sv' => 'Swedish',
		'tr' => 'Turkish',
		'uk' => 'Ukrainian',
		'zh' => 'Chinese',
	);

	/**
	 * The language part of a code or locale, German if there is none.
	 *
	 * @param string $tag E.g. "de_AT", "en", "pt-br".
	 */
	public static function of( string $tag ): string {
		return preg_match( '/^([a-z]{2,3})(?:[_-]|$)/', strtolower( trim( $tag ) ), $m ) ? $m[1] : self::DEFAULT;
	}

	/**
	 * English name for instructions to the AI.
	 *
	 * @param string $language Result of of().
	 */
	public static function name( string $language ): string {
		return self::NAMES[ $language ] ?? 'the language with the ISO 639 code "' . $language . '"';
	}
}
