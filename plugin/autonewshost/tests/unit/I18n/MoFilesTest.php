<?php
/**
 * Tests that every .mo file holds the texts of its .po file.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\I18n;

use PHPUnit\Framework\TestCase;

final class MoFilesTest extends TestCase {

	private static function languages_dir(): string {
		return dirname( __DIR__, 3 ) . '/languages';
	}

	/**
	 * @return string[] Base names of the files with that extension.
	 */
	private static function files( string $extension ): array {
		$files = glob( self::languages_dir() . '/*.' . $extension );
		self::assertIsArray( $files );
		self::assertNotEmpty( $files, 'No *.' . $extension . ' in ' . self::languages_dir() );
		return array_map( 'basename', $files );
	}

	public static function without_extension( string $file ): string {
		return substr( $file, 0, (int) strrpos( $file, '.' ) );
	}

	public function test_every_po_has_an_mo(): void {
		$po = array_map( array( self::class, 'without_extension' ), self::files( 'po' ) );
		$mo = array_map( array( self::class, 'without_extension' ), self::files( 'mo' ) );
		self::assertSame( $po, $mo, 'Every .po needs a .mo of the same name and the other way round.' );
	}

	public function test_every_mo_holds_all_texts_of_its_po(): void {
		foreach ( self::files( 'po' ) as $file ) {
			$language   = self::without_extension( $file );
			$translated = self::texts_in_po( $language );
			$delivered  = self::texts_in_mo( $language );
			self::assertSame(
				$translated,
				$delivered,
				sprintf( '%s: %d texts in the .po, %d in the .mo', $language, $translated, $delivered )
			);
		}
	}

	/**
	 * Texts a .po file translates: non-empty, not fuzzy, without the header.
	 */
	private static function texts_in_po( string $language ): int {
		$content = file_get_contents( self::languages_dir() . '/' . $language . '.po' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		self::assertIsString( $content, $language . ': cannot read the .po file' );
		$texts = 0;
		foreach ( self::po_entries( $content ) as $entry ) {
			if ( $entry['fuzzy'] || '' === $entry['msgid'] ) {
				continue;
			}
			foreach ( $entry['translations'] as $translation ) {
				if ( '' !== $translation ) {
					++$texts;
					break;
				}
			}
		}
		return $texts;
	}

	/**
	 * Splits a .po file into its entries.
	 *
	 * @return array<int, array{msgid: string, translations: string[], fuzzy: bool}>
	 */
	private static function po_entries( string $content ): array {
		$entries = array();
		$blocks  = preg_split( '/\n{2,}/', str_replace( "\r\n", "\n", $content ) );
		self::assertIsArray( $blocks );
		foreach ( $blocks as $block ) {
			$entry = array(
				'msgid'        => '',
				'translations' => array(),
				'fuzzy'        => false,
			);
			$field = '';
			foreach ( explode( "\n", $block ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				if ( '#' === $line[0] ) {
					$entry['fuzzy'] = $entry['fuzzy'] || str_contains( $line, 'fuzzy' );
					continue;
				}
				if ( preg_match( '/^([a-z_]+(?:\[\d+\])?)\s+"(.*)"$/s', $line, $match ) ) {
					$field = $match[1];
					$value = (string) stripcslashes( $match[2] );
				} elseif ( '"' === $line[0] && '' !== $field ) {
					$value = (string) stripcslashes( substr( $line, 1, -1 ) );
				} else {
					continue;
				}
				if ( 'msgid' === $field ) {
					$entry['msgid'] .= $value;
				} elseif ( 'msgstr' === $field ) {
					$entry['translations'] = array( $value );
				} elseif ( str_starts_with( $field, 'msgstr[' ) ) {
					$entry['translations'][] = $value;
				}
			}
			$entries[] = $entry;
		}
		return $entries;
	}

	/**
	 * Texts a .mo file delivers: entries with an original, without the header.
	 */
	private static function texts_in_mo( string $language ): int {
		$data = file_get_contents( self::languages_dir() . '/' . $language . '.mo' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		self::assertIsString( $data, $language . ': cannot read the .mo file' );
		$magic = unpack( 'Vmagic', substr( $data, 0, 4 ) );
		self::assertIsArray( $magic, $language . ': no .mo header' );
		self::assertSame( 0x950412de, $magic['magic'], $language . ': not a little-endian .mo file' );
		$count = unpack( 'Vcount', substr( $data, 8, 4 ) );
		self::assertIsArray( $count, $language . ': no text count in the .mo header' );
		$texts = 0;
		for ( $i = 0; $i < $count['count']; $i++ ) {
			$length = unpack( 'Vlength', substr( $data, 12 + 8 * $i, 4 ) );
			if ( is_array( $length ) && $length['length'] > 0 ) {
				++$texts;
			}
		}
		return $texts;
	}
}
