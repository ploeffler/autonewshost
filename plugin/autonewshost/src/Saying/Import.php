<?php
/**
 * Bringing sayings into the collection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a text file, a CSV file or a fortune file and writes the sayings into the collection. An
 * imported saying waits for a person unless the import was checked once for all of its entries: the
 * rights on a single line are almost never known.
 */
final class Import {

	public const FORMATS = array( 'text', 'csv', 'fortune' );

	public const MAX_TEXT = 500;

	/**
	 * How many lines an import reads; more is no saying collection but a mistake.
	 */
	private const MAX_LINES = 20000;

	/**
	 * Reads an uploaded file, without storing anything.
	 *
	 * @param string $body   Content of the file.
	 * @param string $format text, csv or fortune.
	 * @return array{items:array<int,array{text:string,day:string,note:string}>,skipped:int}|\WP_Error
	 */
	public static function parse( string $body, string $format ) {
		if ( ! in_array( $format, self::FORMATS, true ) ) {
			return new \WP_Error( 'anh_saying_format', __( 'Unknown format of the file.', 'autonewshost' ) );
		}
		$body = str_replace( array( "\r\n", "\r" ), "\n", $body );
		if ( '' === trim( $body ) ) {
			return new \WP_Error( 'anh_saying_empty', __( 'The file is empty.', 'autonewshost' ) );
		}
		$rows = 'fortune' === $format ? self::fortune( $body ) : ( 'csv' === $format ? self::csv( $body ) : self::text( $body ) );
		$rows = array_slice( $rows, 0, self::MAX_LINES );
		$kept = array();
		$skip = 0;
		foreach ( $rows as $row ) {
			$text = trim( (string) ( $row['text'] ?? '' ) );
			$row  = $row + array(
				'day'  => '',
				'note' => '',
			);
			$day  = self::day( (string) $row['day'] );
			$note = mb_substr( trim( (string) $row['note'] ), 0, self::MAX_TEXT );
			if ( mb_strlen( $text ) < 3 || mb_strlen( $text ) > self::MAX_TEXT || '' === Dict::normal( $text ) ) {
				++$skip;
				continue;
			}
			$kept[] = array(
				'text' => $text,
				'day'  => $day,
				'note' => $note,
			);
		}
		if ( ! $kept ) {
			return new \WP_Error( 'anh_saying_nothing', __( 'The file held no saying that could be taken over.', 'autonewshost' ) );
		}
		return array(
			'items'   => $kept,
			'skipped' => $skip,
		);
	}

	/**
	 * Writes read sayings into the collection.
	 *
	 * @param array<int,array{text:string,day:string,note:string}> $items    Result of parse().
	 * @param array<string,mixed>                                 $fields   "source", "kind", "origin", "rights", "approved", "language".
	 * @return array{added:int,known:int}
	 */
	public static function store( array $items, array $fields ) {
		if ( '' === trim( (string) ( $fields['rights'] ?? '' ) ) ) {
			return new \WP_Error( 'anh_saying_rights', __( 'Enter the rights of use first, once for the whole file.', 'autonewshost' ) );
		}
		$added = 0;
		$known = 0;
		foreach ( $items as $item ) {
			$there = Store::by_text( (string) $item['text'] );
			if ( $there ) {
				++$known;
				continue;
			}
			$saying = new Saying(
				0,
				(string) $item['text'],
				(string) ( $fields['kind'] ?? Saying::KIND_PROVERB ),
				(string) ( $fields['language'] ?? 'de' ),
				(string) ( $fields['origin'] ?? '' ),
				(string) ( $fields['rights'] ?? '' ),
				(string) ( $fields['source'] ?? 'list' ),
				(string) ( $item['day'] ?? '' ),
				(string) ( $item['note'] ?? '' )
			);
			if ( Store::add( $saying, ! empty( $fields['approved'] ) ) > 0 ) {
				++$added;
			}
		}
		return array(
			'added' => $added,
			'known' => $known,
		);
	}

	/**
	 * One saying per line.
	 *
	 * @param string $body Content.
	 * @return array<int,array{text:string}>
	 */
	private static function text( string $body ): array {
		$rows = array();
		foreach ( explode( "\n", $body ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || str_starts_with( $line, '#' ) ) {
				continue;
			}
			$rows[] = array( 'text' => $line );
		}
		return $rows;
	}

	/**
	 * Comma or semicolon separated lines: text, date (MM-DD), explanation. A heading line is
	 * skipped.
	 *
	 * @param string $body Content.
	 * @return array<int,array{text:string,day:string,note:string}>
	 */
	private static function csv( string $body ): array {
		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $body ) ), static fn( string $line ): bool => '' !== $line ) );
		$half  = substr_count( $lines[0] ?? '', ';' ) >= substr_count( $lines[0] ?? '', ',' ) ? ';' : ',';
		$rows  = array();
		foreach ( $lines as $number => $line ) {
			$cells = str_getcsv( $line, $half, '"', '' );
			$word  = strtolower( trim( (string) ( $cells[0] ?? '' ) ) );
			if ( 0 === $number && in_array( $word, array( 'text', 'spruch', 'saying', 'satz' ), true ) ) {
				continue;
			}
			$rows[] = array(
				'text' => (string) ( $cells[0] ?? '' ),
				'day'  => (string) ( $cells[1] ?? '' ),
				'note' => (string) ( $cells[2] ?? '' ),
			);
		}
		return $rows;
	}

	/**
	 * A fortune file: entries separated by a line with only "%". A line starting with "--" names
	 * the author in some collections and is left out, because a saying with a person in it never
	 * goes on air.
	 *
	 * @param string $body Content.
	 * @return array<int,array{text:string}>
	 */
	private static function fortune( string $body ): array {
		$rows  = array();
		$part  = array();
		$flush = static function () use ( &$rows, &$part ): void {
			$lines = array();
			foreach ( $part as $line ) {
				$line = trim( $line );
				if ( '' === $line || str_starts_with( $line, '--' ) ) {
					continue;
				}
				$lines[] = $line;
			}
			$part = array();
			if ( $lines ) {
				$rows[] = array( 'text' => Dict::join( ...$lines ) );
			}
		};
		foreach ( explode( "\n", $body ) as $line ) {
			if ( '%' === trim( $line ) ) {
				$flush();
				continue;
			}
			$part[] = $line;
		}
		$flush();
		return $rows;
	}

	/**
	 * A date of the year as MM-DD, empty if the text is none.
	 *
	 * @param string $day Raw date.
	 */
	private static function day( string $day ): string {
		$day = trim( $day );
		if ( preg_match( '/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/', $day ) ) {
			return $day;
		}
		if ( preg_match( '/^(\d{1,2})[.\/-](\d{1,2})\.?$/', $day, $match ) ) {
			$day = sprintf( '%02d-%02d', (int) $match[2], (int) $match[1] );
		}
		return preg_match( '/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/', $day ) ? $day : '';
	}
}
