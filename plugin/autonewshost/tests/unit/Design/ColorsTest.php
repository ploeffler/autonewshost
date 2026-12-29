<?php
/**
 * Contrast of the colour schemes, and the shared variables in the stylesheets.
 *
 * @package Autonewshost
 */

use Autonewshost\Design\Color;
use Autonewshost\Design\Palette;
use Autonewshost\Design\Schemes;
use Autonewshost\Design\Settings;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ColorsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\when( 'get_option' )->justReturn( false );
		Functions\when( 'get_template' )->justReturn( 'other' );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @param array<string,string> $colors Result of Schemes::colors().
	 */
	private function assert_readable( array $colors, string $name ): void {
		foreach ( array( 'text', 'muted', 'link' ) as $text ) {
			foreach ( array( 'background', 'surface', 'active' ) as $paper ) {
				$this->assertGreaterThanOrEqual( Color::TEXT, Color::contrast( $colors[ $text ], $colors[ $paper ] ), "$name: $text on $paper" );
			}
		}
		foreach ( array( 'base', 'accent' ) as $filled ) {
			$this->assertGreaterThanOrEqual( Color::TEXT, Color::contrast( $colors[ "on-$filled" ], $colors[ $filled ] ), "$name: on $filled" );
		}
	}

	public function test_contrast_follows_wcag(): void {
		$this->assertEqualsWithDelta( 21.0, Color::contrast( '#000000', '#ffffff' ), 0.001 );
		$this->assertEqualsWithDelta( 4.54, Color::contrast( '#767676', '#ffffff' ), 0.01 );
	}

	public function test_every_scheme_can_be_read(): void {
		foreach ( Schemes::NAMES as $name ) {
			$this->assert_readable( Schemes::colors( array( 'scheme' => $name ) + Settings::DEFAULTS ), $name );
		}
	}

	public function test_own_colours_can_always_be_read(): void {
		$parts = array( '00', '55', 'aa', 'ff' );
		$all   = array();
		foreach ( $parts as $red ) {
			foreach ( $parts as $green ) {
				foreach ( $parts as $blue ) {
					$all[] = "#$red$green$blue";
				}
			}
		}
		foreach ( $all as $base ) {
			foreach ( $all as $accent ) {
				$this->assert_readable( Schemes::derive( $base, $accent ), "$base $accent" );
			}
		}
	}

	public function test_weak_colours_are_shaded_and_reported(): void {
		$this->assertSame( array(), Schemes::warnings( '#0b1b2c', '#07647a' ) );
		$notes = Schemes::warnings( '#ffcc00', '#ffee00' );
		$this->assertSame( array( 'base', 'accent' ), array_keys( $notes ) );
		$colors = Schemes::derive( '#ffcc00', '#ffee00' );
		$this->assertStringContainsString( $colors['base'], $notes['base'] );
		$this->assertStringContainsString( $colors['link'], $notes['accent'] );
		$this->assertSame( '#ffee00', $colors['accent'], 'Marks keep the chosen accent.' );
	}

	public function test_the_scheme_autonewshost_has_the_colours_of_the_workspace(): void {
		$css = (string) file_get_contents( ANH_DIR . 'assets/redaktion/redaktion.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		foreach ( Schemes::colors( array( 'scheme' => 'autonewshost' ) + Settings::DEFAULTS ) as $name => $color ) {
			if ( ! in_array( $name, array( 'background', 'on-base', 'on-accent' ), true ) ) {
				$this->assertStringContainsString( $color, $css, $name );
			}
		}
	}

	public function test_wrong_values_become_the_default(): void {
		foreach ( array(
			null,
			'x',
			5,
			array(
				'style'    => array(),
				'scheme'   => 'pink',
				'base'     => 'red;}body{',
				'accent'   => "#1234567\n",
				'episode'  => 1,
				'newsroom' => 'yes',
			),
		) as $input ) {
			$this->assertSame( Settings::DEFAULTS, Settings::sanitize( $input ) );
		}
		$this->assertSame( '#aabbcc', Settings::sanitize( array( 'base' => '#ABC' ) )['base'] );
		$this->assertSame( '', Color::hex( "#aabbcc\n;" ) );
	}

	public function test_a_backup_keeps_the_names_of_blocksy_and_nothing_else(): void {
		Functions\when( 'sanitize_text_field' )->alias( 'strip_tags' );
		$palette = array(
			'color1' => array( 'color' => '#2872fa' ),
			'color9' => array(
				'color'    => 'rgba(0, 0, 0, 0.5)',
				'title'    => 'Marke',
				'variable' => 'brand',
			),
		);
		$this->assertSame( $palette, Palette::sanitize_backup( $palette + array( 'other' => array( 'color' => '#000000' ) ) ) );
		$this->assertSame( '', Palette::sanitize_backup( 'x' ) );
	}

	public function test_shared_variables_have_a_fallback_and_are_documented(): void {
		$names = array( 'radius', 'font' );
		foreach ( array_keys( Schemes::derive( '#000000', '#ffffff' ) ) as $name ) {
			$names[] = $name;
		}
		$doc = (string) file_get_contents( dirname( ANH_DIR, 2 ) . '/docs/website-stil.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		foreach ( $names as $name ) {
			$this->assertStringContainsString( "`--anh-$name`", $doc );
		}
		$used = 0;
		foreach ( array( 'assets/broadcasts.css', 'assets/player.css', 'assets/newsdesk/frontend.css', 'assets/newsdesk/how.css', 'src/Newsdesk/Breaking/Ticker.php', 'src/Newsdesk/Breaking/Banner.php' ) as $file ) {
			preg_match_all( '/var\(\s*--anh-(?!c-)([a-z-]+)\s*(,|\))/', (string) file_get_contents( ANH_DIR . $file ), $found ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
			$used += count( $found[1] );
			$this->assertSame( array(), array_values( array_diff( $found[1], $names ) ), $file );
			$this->assertNotContains( ')', $found[2], "$file: no fallback" );
		}
		$this->assertGreaterThan( 15, $used );
	}
}
