<?php
/**
 * Puts a post text together.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\Label;

defined( 'ABSPATH' ) || exit;

/**
 * Disclosure, title, stories, link, hashtags. Disclosure and link are never shortened;
 * if they do not fit, there is no post. No AI is asked: the text only repeats titles.
 */
final class Composer {

	// A title cut shorter than this says nothing.
	private const MIN_TITLE = 8;

	// A long title must not push the stories out of a short post.
	private const MAX_TITLE = 100;

	/**
	 * Builds the draft.
	 *
	 * @param Network              $network Network.
	 * @param array<string,mixed>  $facts   title, stories (string[]), link, hashtags (string[] of free words),
	 *                                      language, auto_approved, kind (Label::KIND_*), episode_id, events.
	 * @return Draft|null Null if disclosure and link alone exceed the limit.
	 * @throws \Autonewshost\Disclosure\MissingDisclosure If the disclosure got lost.
	 */
	public static function compose( Network $network, array $facts ): ?Draft {
		$auto  = ! empty( $facts['auto_approved'] );
		$label = Label::for(
			$network->long ? (string) ( $facts['kind'] ?? Label::KIND_EPISODE ) : Label::KIND_POST,
			array(
				'language'      => (string) ( $facts['language'] ?? '' ),
				'auto_approved' => $auto,
			)
		);
		$head  = $label[ $network->long ? 'description' : 'short' ];
		$link  = trim( (string) ( $facts['link'] ?? '' ) );
		$tail  = '' === $link ? '' : "\n\n" . $link;
		$fits  = static fn( string $text ): bool => $network->length( $text, $link ) <= $network->limit;
		if ( ! $fits( $head . $tail ) ) {
			return null;
		}

		$title = self::clean( (string) ( $facts['title'] ?? '' ) );
		$body  = $head;
		$short = self::cut( $network, $title, min( self::MAX_TITLE, $network->limit - $network->length( $head . $tail . "\n\n", $link ) ) );
		if ( '' !== $short ) {
			$body .= "\n\n" . $short;
		}

		$stories = array_values( array_filter( array_map( array( self::class, 'clean' ), (array) ( $facts['stories'] ?? array() ) ) ) );
		$named   = 0;
		$add     = static function ( string $story ) use ( &$body, &$named, &$tail, $fits ): bool {
			$line = ( $named ? "\n" : "\n\n" ) . '• ' . $story;
			if ( ! $fits( $body . $line . $tail ) ) {
				return false;
			}
			$body .= $line;
			++$named;
			return true;
		};
		// The first story goes before the hashtags, the others after them.
		$first = $stories && $add( $stories[0] );

		$tags = array();
		foreach ( self::hashtags( (array) ( $facts['hashtags'] ?? array() ) ) as $tag ) {
			$next = array_merge( $tags, array( $tag ) );
			if ( count( $next ) > $network->hashtags || ! $fits( $body . $tail . self::tag_line( $next ) ) ) {
				break;
			}
			$tags = $next;
		}
		$tail .= self::tag_line( $tags );
		foreach ( $first ? array_slice( $stories, 1 ) : array() as $story ) {
			if ( ! $add( $story ) ) {
				break;
			}
		}

		$draft = new Draft(
			$network->id,
			$network->title_limit ? self::cut( $network, $title, $network->title_limit, true ) : '',
			$body . $tail,
			$link,
			$tags,
			$label,
			$network->long,
			$auto,
			(int) ( $facts['episode_id'] ?? 0 ),
			// Only what the text names counts as told.
			array_slice( (array) ( $facts['events'] ?? array() ), 0, $named, true )
		);
		Gate::assert( $draft->payload() );
		return $draft;
	}

	/**
	 * Turns free words into hashtags: letters, digits and underscores, no duplicates.
	 *
	 * @param string[] $words E.g. section names.
	 * @return string[]
	 */
	public static function hashtags( array $words ): array {
		$tags = array();
		foreach ( $words as $word ) {
			$parts = preg_split( '/[^\p{L}\p{M}\p{N}_]+/u', html_entity_decode( (string) $word, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY );
			$tag   = '';
			foreach ( (array) $parts as $i => $part ) {
				$tag .= $i ? mb_strtoupper( mb_substr( $part, 0, 1 ) ) . mb_substr( $part, 1 ) : $part;
			}
			// Networks ignore hashtags that are only a number.
			if ( '' !== $tag && preg_match( '/\p{L}/u', $tag ) && mb_strlen( $tag ) <= 40 ) {
				$tags[ mb_strtolower( $tag ) ] ??= $tag;
			}
		}
		return array_values( $tags );
	}

	/**
	 * The hashtag paragraph.
	 *
	 * @param string[] $tags Tags.
	 */
	private static function tag_line( array $tags ): string {
		return $tags ? "\n\n#" . implode( ' #', $tags ) : '';
	}

	/**
	 * One line of plain text that neither mentions anyone nor adds links or angle brackets.
	 *
	 * @param mixed $text Title from a source.
	 */
	private static function clean( $text ): string {
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/<[^>]*>|\bhttps?:\/\/\S+/iu', ' ', $text );
		$text = str_replace( array( '<', '>', '@', '#' ), array( '‹', '›', '＠', '＃' ), $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Shortens a title to a length, empty if too little would be left.
	 *
	 * @param Network $network Network.
	 * @param string  $text    Title.
	 * @param int     $max     Longest result.
	 * @param bool    $keep    Keep even a very short rest.
	 */
	private static function cut( Network $network, string $text, int $max, bool $keep = false ): string {
		if ( $network->length( $text ) <= $max ) {
			return $text;
		}
		if ( $max < ( $keep ? 4 : self::MIN_TITLE ) ) {
			return '';
		}
		$chars = (array) preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		do {
			array_pop( $chars );
			$result = rtrim( implode( '', $chars ) ) . '…';
		} while ( $chars && $network->length( $result ) > $max );
		return $result;
	}
}
