<?php
/**
 * Blocked terms and sources of a show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Selection;

use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the blocklists of a show template.
 */
final class Blocklist {

	/**
	 * First blocked term that starts a word in the texts, empty if none. Case does not matter.
	 *
	 * "Fußball" also blocks "Fußballspiel", "Wahl" does not block "Auswahl".
	 *
	 * @param string[] $terms  Blocked terms.
	 * @param Event    $event  Event.
	 * @param Claim[]  $claims Its claims.
	 */
	public static function term( array $terms, Event $event, array $claims ): string {
		$texts = array( $event->title, $event->headline, $event->summary );
		foreach ( $claims as $claim ) {
			$texts[] = $claim->text;
		}
		$text = implode( "\n", $texts );
		foreach ( $terms as $term ) {
			$term = trim( (string) $term );
			if ( '' !== $term && preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $term, '/' ) . '/iu', $text ) ) {
				return $term;
			}
		}
		return '';
	}

	/**
	 * Reports from a blocked domain or one of its subdomains.
	 *
	 * @param string[]    $domains Blocked domains without "www.".
	 * @param SourceRef[] $sources Reports.
	 * @return SourceRef[]
	 */
	public static function blocked( array $domains, array $sources ): array {
		return array_values(
			array_filter(
				$sources,
				static function ( SourceRef $source ) use ( $domains ): bool {
					$host = '.' . strtolower( (string) wp_parse_url( $source->url, PHP_URL_HOST ) );
					foreach ( $domains as $domain ) {
						if ( str_ends_with( $host, '.' . $domain ) ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}

	/**
	 * Whether the rating of an event still holds without the blocked reports.
	 *
	 * "official" needs an allowed primary source, "multiple" two allowed media, everything
	 * else one allowed report.
	 *
	 * @param string      $rating  Rating of the event.
	 * @param SourceRef[] $sources All reports.
	 * @param SourceRef[] $blocked Result of blocked().
	 */
	public static function still_supported( string $rating, array $sources, array $blocked ): bool {
		if ( ! $blocked ) {
			return true;
		}
		$ids     = array_map( static fn( SourceRef $source ): int => $source->id, $blocked );
		$allowed = array_filter( $sources, static fn( SourceRef $source ): bool => ! in_array( $source->id, $ids, true ) );
		if ( 'official' === $rating ) {
			return array() !== array_filter( $allowed, static fn( SourceRef $source ): bool => $source->secured );
		}
		if ( 'multiple' === $rating ) {
			return count( array_unique( array_map( static fn( SourceRef $source ): string => $source->publisher, $allowed ) ) ) >= 2;
		}
		return array() !== $allowed;
	}
}
