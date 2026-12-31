<?php
/**
 * Analyses and commentaries.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\Newsdesk\Check\CounterResearch;
use Autonewshost\Source\Claim;
use Autonewshost\Source\SourceRef;

defined( 'ABSPATH' ) || exit;

/**
 * What tells an analysis or a commentary apart from news. The kind comes from the roles of the
 * script, not from the settings of the show, so an episode keeps its label. It is in the title, in
 * the picture and in the spoken text and cannot be switched off.
 *
 * Other shows may carry one such block as a section after their stories. Its blocks are marked
 * (Segment::$section): they say what they are and are not the kind of the whole episode.
 *
 * The AI only writes analyses. The words of a commentary come from the person named in it.
 */
final class Commentary {

	public const ANALYSIS = 'analysis';
	public const COMMENT  = 'comment';

	/**
	 * Role of the block with the counter positions.
	 */
	public const COUNTER = 'counter';

	/**
	 * Most counter positions of a story that are read out.
	 */
	private const MAX_COUNTER = 3;

	/**
	 * The kind of a script. An episode that only carries such a block as its commentary section is
	 * no analysis itself: it stays the show it is, and its title keeps its name.
	 *
	 * @param Script|null $script Script.
	 * @return string ANALYSIS, COMMENT or empty for news.
	 */
	public static function kind( ?Script $script ): string {
		$roles = $script ? array_column( array_filter( $script->segments, static fn( Segment $s ): bool => ! $s->section ), 'role' ) : array();
		foreach ( array( self::COMMENT, self::ANALYSIS ) as $kind ) {
			if ( in_array( $kind, $roles, true ) ) {
				return $kind;
			}
		}
		return '';
	}

	/**
	 * The word that labels the episode, in its language; empty for news.
	 *
	 * @param Script|null $script Script.
	 */
	public static function word( ?Script $script ): string {
		$kind = self::kind( $script );
		return '' === $kind ? '' : (string) ( Phrases::texts( $script->language )[ $kind . '_word' ] ?? '' );
	}

	/**
	 * A title that starts with the label.
	 *
	 * @param string      $title  Title of the show or episode.
	 * @param Script|null $script Script.
	 */
	public static function title( string $title, ?Script $script ): string {
		$word = self::word( $script );
		return '' === $word ? $title : $word . ': ' . $title;
	}

	/**
	 * The sentence that announces the kind, at the start or at the end.
	 *
	 * @param string $kind     ANALYSIS or COMMENT.
	 * @param string $author   Who wrote a commentary.
	 * @param bool   $end      Whether it ends the episode.
	 * @param string $language Result of Language::of(), one with Phrases.
	 */
	public static function announcement( string $kind, string $author, bool $end, string $language ): string {
		$phrase = (string) ( Phrases::texts( $language )[ $kind . ( $end ? '_close' : '_open' ) ] ?? '' );
		return sprintf( $phrase, $author );
	}

	/**
	 * The announcement that follows the disclosure in a text, empty if there is none.
	 *
	 * @param string $text       Text of a block.
	 * @param string $disclosure Spoken disclosure.
	 * @param string $language   Language.
	 */
	public static function announced( string $text, string $disclosure, string $language ): string {
		$phrases = Phrases::texts( $language );
		foreach ( array( 'analysis_open', 'analysis_close', 'comment_open', 'comment_close' ) as $key ) {
			$pattern = str_replace( '%s', '.+?', preg_quote( (string) ( $phrases[ $key ] ?? '' ), '/' ) );
			// A name may have full stops, so the end of the sentence is the end of the phrase.
			if ( '' !== $pattern && preg_match( '/' . preg_quote( $disclosure, '/' ) . ' (' . $pattern . ')/u', $text, $found ) ) {
				return $found[1];
			}
		}
		return '';
	}

	/**
	 * The sentence that announces an analysis or a commentary at the start of a block, empty if
	 * there is none.
	 *
	 * @param string $text     Text of a block.
	 * @param string $language Language.
	 */
	public static function leading( string $text, string $language ): string {
		$phrases = Phrases::texts( $language );
		foreach ( array( 'analysis_open', 'comment_open', 'analysis_close', 'comment_close' ) as $key ) {
			$pattern = str_replace( '%s', '.+?', preg_quote( (string) ( $phrases[ $key ] ?? '' ), '/' ) );
			if ( '' !== $pattern && preg_match( '/^' . $pattern . '/u', $text, $found ) ) {
				return $found[0];
			}
		}
		return '';
	}

	/**
	 * Whether an episode tells a story only in its commentary section. A short video of it would
	 * lose the label, so there is none.
	 *
	 * @param Script $script   Script.
	 * @param int    $event_id Story.
	 */
	public static function only_in_section( Script $script, int $event_id ): bool {
		$blocks = array_filter(
			$script->segments,
			static fn( Segment $s ): bool => $event_id === $s->event_id && ! $s->is_video()
		);
		return array() !== $blocks && ! array_filter( $blocks, static fn( Segment $s ): bool => ! $s->section );
	}

	/**
	 * The words before the commentary of a person.
	 *
	 * @param string $author   Name.
	 * @param string $language Language.
	 */
	public static function lead( string $author, string $language ): string {
		return sprintf( (string) ( Phrases::texts( $language )['comment_lead'] ?? '' ), $author );
	}

	/**
	 * The start of a block of a commentary that says whose it is.
	 *
	 * @param string $text     Text of the block.
	 * @param string $language Language.
	 */
	public static function opening( string $text, string $language ): string {
		$pattern = str_replace( '%s', '.+?', preg_quote( (string) ( Phrases::texts( $language )['comment_lead'] ?? '' ), '/' ) );
		return '' !== $pattern && preg_match( '/^' . $pattern . '/u', $text, $found ) ? $found[0] : '';
	}

	/**
	 * Whether a person has written the commentary of every story, and it is not empty.
	 *
	 * @param Script $script Script.
	 */
	public static function written( Script $script ): bool {
		foreach ( $script->segments as $segment ) {
			if ( self::COMMENT !== $segment->role ) {
				continue;
			}
			$body = substr( $segment->text, strlen( self::opening( $segment->text, $script->language ) ) );
			if ( Segment::ORIGIN_PERSON !== $segment->origin || '' === trim( $body, " \t.:" ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * What speaks against the claims of a story, each with its medium and its own words. A quote
	 * in another language is not read out, only the medium is named. Without any it says so.
	 *
	 * @param Claim[]     $claims   Claims of the story, disputed ones included.
	 * @param SourceRef[] $sources  Reports without blocked ones.
	 * @param int         $event_id Event.
	 * @param string      $language Language.
	 */
	public static function counter( array $claims, array $sources, int $event_id, string $language ): string {
		$phrases = Phrases::texts( $language );
		$by_id   = array();
		foreach ( $sources as $source ) {
			$by_id[ $source->id ] = $source;
		}
		$found = array();
		$seen  = array();
		foreach ( $claims as $claim ) {
			if ( in_array( $claim->editorial_verdict, array( 'falsch', 'richtig' ), true ) ) {
				continue;
			}
			foreach ( $claim->evidence as $evidence ) {
				$report = $by_id[ $evidence['source_id'] ] ?? null;
				$quote  = trim( (string) $evidence['quote'] );
				$side   = Comparison::side( $evidence['stance'] );
				$medium = $report ? Normalizer::publisher( trim( $report->publisher ), $language ) : '';
				if ( '' === $quote || '' === $medium || ! in_array( $side, array( 'against', 'partly' ), true ) || isset( $seen[ $medium ] ) ) {
					continue;
				}
				$seen[ $medium ] = true;
				$said            = sprintf( $phrases[ 'counter_' . $side ], $medium, RoleWriter::spoken( $claim->text, $language ) );
				if ( in_array( $report->language, array( '', $language ), true ) ) {
					$said = Writer::join( $said, sprintf( $phrases['quoted'], RoleWriter::spoken( $quote, $language ) ) );
				}
				$found[] = $said;
			}
		}
		if ( $found ) {
			return implode( ' ', array_slice( $found, 0, self::MAX_COUNTER ) );
		}
		return $phrases[ self::searched( $event_id ) ? 'no_counter_search' : 'no_counter' ];
	}

	/**
	 * Whether a search on the web has found no other report about an event.
	 *
	 * @param int $event_id Event.
	 */
	private static function searched( int $event_id ): bool {
		// Only the own newsdesk searches.
		if ( ! function_exists( 'get_option' ) || ! class_exists( CounterResearch::class ) || empty( $GLOBALS['wpdb'] ) ) {
			return false;
		}
		return CounterResearch::NONE === ( CounterResearch::record( $event_id )['status'] ?? '' );
	}
}
