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
use Autonewshost\Design\Workspace;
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

	/**
	 * Text on its surfaces in the workspace. What the variables leave out comes from the stylesheet.
	 *
	 * @param array<string,string> $colors Result of Schemes::colors().
	 */
	private function assert_workspace_readable( array $colors, string $name ): void {
		$set    = Workspace::colors( $colors ) + array(
			'--ink'        => '#0b1b2c',
			'--ink-soft'   => '#4b5d70',
			'--field'      => '#7d8d9d',
			'--paper'      => '#ffffff',
			'--surface'    => '#ffffff',
			'--active'     => '#cfeff5',
			'--active-ink' => '#064a5a',
			'--soft'       => '#edf1f5',
			'--soft-ink'   => '#3a4c5f',
			'--hover'      => '#f3f6f9',
		);
		$papers = array( '--paper', '--surface', '--active', '--soft', '--hover' );
		$pairs  = array(
			'--ink'                  => $papers,
			'--ink-soft'             => $papers,
			'--link'                 => $papers,
			'--active-ink'           => array( '--active' ),
			'--soft-ink'             => array( '--soft' ),
			'--side-ink'             => array( '--base', '--side-hover', '--side-menu-hover' ),
			'--on-accent'            => array( '--accent' ),
			'#ffffff'                => array( '--base', '--side-hover', '--side-menu-hover', '--ink', '--wp-admin-theme-color', '--wp-admin-theme-color-darker-10', '--wp-admin-theme-color-darker-20' ),
			Workspace::FIXED_TEXT[0] => array( '--paper' ),
			Workspace::FIXED_TEXT[1] => array( '--paper' ),
		);
		foreach ( $pairs as $text => $backgrounds ) {
			foreach ( $backgrounds as $background ) {
				$contrast = Color::contrast( $set[ $text ] ?? $text, $set[ $background ] );
				if ( $contrast < Color::TEXT ) {
					$this->fail( "$name: $text on $background has $contrast" );
				}
			}
		}
		$this->assertGreaterThanOrEqual( 3.0, Color::contrast( $set['--field'], $set['--paper'] ), "$name: frame of fields" );
		$this->assertGreaterThanOrEqual( 3.0, Color::contrast( $set['--accent'], $set['--base'] ), "$name: accent in the navigation" );
	}

	public function test_the_workspace_can_be_read_in_every_scheme(): void {
		foreach ( Schemes::NAMES as $name ) {
			$this->assert_workspace_readable( Schemes::colors( array( 'scheme' => $name ) + Settings::DEFAULTS ), $name );
		}
		$parts = array( '00', '55', 'aa', 'ff' );
		$all   = array();
		foreach ( $parts as $red ) {
			foreach ( $parts as $green ) {
				foreach ( $parts as $blue ) {
					$all[] = "#$red$green$blue";
				}
			}
		}
		// Light, cream, medium and dark websites.
		foreach ( array( '#ffffff', '#fbf3e4', '#999999', '#1b242c', '#000000' ) as $background ) {
			foreach ( $all as $base ) {
				foreach ( array( '#07647a', '#0b1b2c', '#ffee00', '#ffffff', '#ff0000', '#777777', $base ) as $accent ) {
					$this->assert_workspace_readable( Schemes::derive( $base, $accent, $background ), "$base $accent $background" );
				}
			}
		}
	}

	public function test_a_dark_website_leaves_the_workspace_light(): void {
		$set = Workspace::colors( Schemes::derive( '#ffffff', '#ff8800', '#1b242c' ) );
		$this->assertSame( '#1b242c', $set['--base'] );
		$this->assertSame( '#ff8800', $set['--accent'] );
		foreach ( array( '--ink', '--ink-soft', '--line', '--paper', '--surface', '--active' ) as $name ) {
			$this->assertArrayNotHasKey( $name, $set );
		}
	}

	/**
	 * Files of the workspace that follow the scheme.
	 *
	 * @return array<string,string[]>
	 */
	public static function workspace_files(): array {
		$files = array();
		foreach ( array( 'redaktion.css', 'bereich-redaktion.css', 'annahme.css', 'annahme.js', 'app.js', 'bausteine.js', 'einladungen.js', 'einrichtung.js', 'meldungen.js', 'auswertung.js', 'kanaele.js', 'anchor.js', 'clips.js', 'fal.js', 'heute.js', 'redaktion.js', 'schreibhilfe.js', 'startbilder.js', 'szenen.js', 'sendungen.js', 'sendung.js', 'folge.js', 'studio-vorschau.js', 'telegram-test.js' ) as $file ) {
			$files[ $file ] = array( $file );
		}
		return $files;
	}

	/**
	 * A new colour is written as var(--name, colour). Only ratings, warnings, errors and shadows
	 * are fixed.
	 *
	 * @dataProvider workspace_files
	 */
	public function test_the_workspace_has_no_new_fixed_colours( string $file ): void {
		$code = (string) file_get_contents( ANH_DIR . 'assets/redaktion/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		$code = (string) preg_replace( '~/\*.*?\*/~s', '', $code );
		// Usual values: definitions in .anh-r and fallbacks; and shadows.
		$code = (string) preg_replace( array( '/^\s*--[a-z0-9-]+:[^;]*;/m', '/var\(\s*--[a-z0-9-]+\s*,\s*#[0-9a-f]+\s*\)/i', '/box-shadow:[^;]*;/' ), '', $code );
		preg_match_all( '/#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b|\b(?:rgb|hsl)a?\(|(?:color|background|border|outline)[a-zA-Z-]*:[^;,}]*\b(?:white|black|gr[ae]y|red|green|blue)\b/i', $code, $found );
		$fixed = array(
			// Error.
			'#ffe0dd',
			'#6f110b',
			'#a3160d',
			// Warning.
			'#ffeec2',
			'#5b3f00',
			'#ffecc2',
			'#5c3d00',
			'#8a4b00',
			// Good.
			'#d5f2dd',
			'#0d4a22',
			'#d3f1dc',
			'#0c4a22',
			// Number of open tasks.
			'#ff5449',
			'#0b1b2c',
			// Errors and warnings of the clips and presenters, states of the start pictures.
			'#a5160c',
			'#8c1d13',
			'#7a4b00',
			'#c77700',
			'#1d7a3e',
		);
		if ( 'sendungen.js' === $file ) {
			// Colours a new studio starts with. They belong to the video, not to the workspace.
			array_push( $fixed, '#13243a', '#19b9b0' );
		}
		$this->assertSame( array(), array_values( array_diff( $found[0], $fixed ) ) );
	}

	public function test_variables_of_the_workspace_are_used_and_documented(): void {
		$code = '';
		foreach ( array_keys( self::workspace_files() ) as $file ) {
			$code .= file_get_contents( ANH_DIR . 'assets/redaktion/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		}
		$doc = (string) file_get_contents( dirname( ANH_DIR, 2 ) . '/docs/website-stil.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		foreach ( array_keys( Workspace::colors( Schemes::derive( '#0b1b2c', '#1fd0ea' ) ) ) as $name ) {
			$this->assertStringContainsString( $name, $code );
			if ( ! str_starts_with( $name, '--wp-' ) ) {
				$this->assertStringContainsString( "`$name`", $doc );
			}
		}
		// Other scripts have fallbacks of their own for these three, so the stylesheet must not set them.
		$this->assertDoesNotMatchRegularExpression( '/^\s*--(surface|paper|active):/m', $code );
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
				'font'     => 'url(//x)',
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
