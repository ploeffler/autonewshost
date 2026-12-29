<?php
/**
 * Finds requests to resemble a real person.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Writing;

use Autonewshost\Admin\NewsroomGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Presenters are invented, so neither tone nor way of speaking nor looks may follow a real
 * person. This finds comparisons with a name, such as "speaks like …" or "wie …", in German and
 * English. It cannot know every name; the note at the field stays necessary.
 */
final class Persons {

	private const NAME = '\p{Lu}[\p{L}\'’.-]*';

	/**
	 * Words before a name that ask for a copy.
	 */
	private const COPY = 'im stile? (?:von|des|der)|nach art (?:von|des|der)|[àa] la|(?:stimme|aussehen|gesicht|frisur|double|doppelgänger(?:in)?|parodie|kopie|imitation) (?:von|des|der|auf)|imitier\p{L}*|in the (?:style|manner) of|(?:voice|face|looks|double|lookalike|impression|parody|copy|imitation) of|imitat(?:e|es|ing)|impersonat(?:e|es|ing)';

	/**
	 * Words before "wie" or "like" that make it a comparison of a person.
	 */
	private const MANNER = 'kling\p{L}*|spr[ie]ch\p{L}*|red(?:e|en|et)|moderier\p{L}*|aus(?:sehen|schauen|sieht|schaut)|sieht|schaut|wirk(?:t|en|e)|auftreten|lach\p{L}*|sound\p{L}*|speak\p{L}*|talk\p{L}*|look\p{L}*|act|acts|laugh\p{L}*|present\p{L}*';

	/**
	 * Capitalized words after "wie" or "like" that are no names.
	 */
	private const COMMON = array( 'sie', 'ihr', 'ihnen', 'du', 'dich', 'i', 'nachbarn', 'freunde', 'freundinnen', 'kollegen', 'bekannte', 'familie', 'nachrichten', 'radio', 'lokalradio', 'fernsehen', 'zuhause', 'lehrer', 'lehrerinnen', 'profis', 'menschen', 'leute', 'sprecher', 'moderatoren', 'reporter', 'schlagzeilen', 'english', 'german' );

	/**
	 * Whether a text asks for the likeness of a real person, as far as that can be seen.
	 *
	 * @param string $text Text of a field or an answer.
	 */
	public static function named( string $text ): bool {
		$name  = self::NAME;
		$after = "(?:(?i:der|die|dem|den|the)\\s+)?({$name}(?:\\s+{$name})*)";
		// "like Jane Doe" is a name wherever it stands, "like Jane" only in a comparison of a person.
		if ( preg_match_all( "/(?<!\\p{L})(?i:wie|like)\\s+{$after}/u", $text, $found, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $found[1] as $i => $match ) {
				$before = trim( substr( $text, 0, $found[0][ $i ][1] ) );
				$manner = '' === $before || preg_match( '/[.,;:!?(-]$/', $before ) || preg_match( '/(?<!\p{L})(?:' . self::MANNER . ')(?:\s+\p{L}+){0,3}$/iu', $before );
				$rest   = substr( $text, $match[1] + strlen( $match[0] ) );
				$manner = $manner || preg_match( '/^\s+(?:' . self::MANNER . ')(?!\p{L})/iu', $rest );
				if ( self::is_name( $match[0], (bool) $manner ) ) {
					return true;
				}
			}
		}
		preg_match_all( '/(?<!\p{L})(?i:' . self::COPY . ")\\s+{$after}/u", $text, $found );
		foreach ( $found[1] as $words ) {
			if ( self::is_name( $words, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The error if a changed text asks for a real person. A text that is stored already must not
	 * keep other fields from being saved.
	 *
	 * @param string $label  Name of the field.
	 * @param string $text   Text sent.
	 * @param string $stored Text so far.
	 * @return string[] Empty if it is fine.
	 */
	public static function errors( string $label, string $text, string $stored = '' ): array {
		if ( trim( $text ) === trim( $stored ) || ! self::named( $text ) ) {
			return array();
		}
		/* translators: %s: name of a field. */
		return array( sprintf( __( '%s: Do not name a real person as a model. Describe the manner instead, for example "calm, short sentences".', 'autonewshost' ), $label ) );
	}

	/**
	 * The same as an error of a REST route.
	 *
	 * @param string $label Name of the field.
	 * @param string $text  Text sent.
	 */
	public static function deny( string $label, string $text ): ?\WP_Error {
		$errors = self::errors( $label, $text );
		return $errors ? NewsroomGuard::invalid( $errors ) : null;
	}

	/**
	 * Whether capitalized words are a name.
	 *
	 * @param string $words  One or more words.
	 * @param bool   $single Whether one word is enough.
	 */
	private static function is_name( string $words, bool $single ): bool {
		$words = (array) preg_split( '/\s+/', trim( $words ) );
		if ( in_array( mb_strtolower( rtrim( (string) $words[0], '.' ) ), self::COMMON, true ) ) {
			return false;
		}
		return $single || count( $words ) > 1;
	}
}
