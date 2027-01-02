<?php
/**
 * Every text of the partner area has a German one.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Partner;

use PHPUnit\Framework\TestCase;

/**
 * The script is its own source for the browser, so its texts live in the JSON files of the plugin.
 */
final class TextsTest extends TestCase {

	private const SCRIPT = 'assets/redaktion/partner.js';

	/**
	 * The German files of the three German locales.
	 *
	 * @return array<int,array{0:string}>
	 */
	public static function locales(): array {
		return array( array( 'de_DE' ), array( 'de_AT' ), array( 'de_DE_formal' ) );
	}

	/**
	 * @dataProvider locales
	 */
	public function test_every_text_of_the_script_is_german( string $locale ): void {
		$root   = dirname( __DIR__, 3 ) . '/';
		$script = (string) file_get_contents( $root . self::SCRIPT ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the plugin.
		$file   = $root . 'languages/autonewshost-' . $locale . '-' . md5( self::SCRIPT ) . '.json';
		$this->assertFileExists( $file );
		$texts  = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the plugin.
		$german = $texts['locale_data']['messages'] ?? array();
		$this->assertSame( $locale, $german['']['lang'] ?? '' );

		$found_count = preg_match_all( "/__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $script, $found );
		$this->assertGreaterThan( 15, $found_count );
		foreach ( array_unique( $found[1] ) as $text ) {
			$this->assertArrayHasKey( $text, $german, "$locale: $text" );
			$this->assertNotSame( '', (string) ( $german[ $text ][0] ?? '' ), "$locale: $text" );
		}
	}

	public function test_the_area_is_registered_with_the_workspace(): void {
		$root = dirname( __DIR__, 3 ) . '/';
		$this->assertStringContainsString( 'api.register( AREA, Area );', (string) file_get_contents( $root . self::SCRIPT ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the plugin.
		$this->assertStringContainsString( '/autonewshost/v1/partner', (string) file_get_contents( $root . self::SCRIPT ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the plugin.
	}
}
