<?php
/**
 * Tests for the symbol that shows work in the background in the newsroom workspace.
 *
 * @package Autonewshost
 */

use PHPUnit\Framework\TestCase;

final class RunningSymbolTest extends TestCase {

	/**
	 * Scripts whose hint field shows an order at fal.
	 *
	 * @return array<string,string[]>
	 */
	public static function order_places(): array {
		return array(
			'anchor.js'      => array( 'anchor.js' ),
			'fal.js'         => array( 'fal.js' ),
			'startbilder.js' => array( 'startbilder.js' ),
			'szenen.js'      => array( 'szenen.js' ),
		);
	}

	private static function asset( string $file ): string {
		return (string) file_get_contents( ANH_DIR . 'assets/redaktion/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
	}

	/**
	 * The symbol moves only while the order is still worked on.
	 */
	public function test_only_open_orders_show_the_symbol(): void {
		$script = self::asset( 'bausteine.js' );
		$this->assertSame( 1, preg_match( '/const OPEN_STATES = \[ (.*?) \];/', $script, $found ), 'bausteine.js names the open states.' );
		preg_match_all( "/'([a-z]+)'/", $found[1], $states );
		$this->assertSame( array( 'queued', 'sending', 'running', 'ready', 'storing' ), $states[1] );
	}

	/**
	 * Every hint field of an order uses the shared part, so all of them look the same.
	 *
	 * @dataProvider order_places
	 */
	public function test_every_order_hint_uses_the_shared_symbol( string $file ): void {
		$script = self::asset( $file );
		$this->assertStringContainsString( 'el( Working, { running:', $script, "$file shows a running order with the shared part." );
		$this->assertStringNotContainsString( "el( 'p', { className: 'anh-r-note' + ( bad ? ' is-error' : '' ), role: 'status' }", $script, "$file keeps no hint field of its own." );
	}

	/**
	 * The clips of an episode and the first run of the setup show the symbol too.
	 */
	public function test_the_symbol_is_used_outside_the_order_hint(): void {
		foreach ( array( 'clips.js', 'einrichtung.js' ) as $file ) {
			$this->assertStringContainsString( 'el( Running )', self::asset( $file ), "$file uses the symbol." );
		}
	}

	/**
	 * The symbol is decoration and the text stays the content of the status region.
	 */
	public function test_screen_readers_read_the_text_only(): void {
		$script = self::asset( 'bausteine.js' );
		$this->assertSame( 1, preg_match( '/function Running\(\).*?\n\t\}/s', $script, $found ) );
		$this->assertStringContainsString( "'aria-hidden': 'true'", $found[0], 'The symbol stays out of what a screen reader reads.' );
		$this->assertSame( 1, preg_match( '/function Working\(.*?\n\t\}/s', $script, $found ) );
		$this->assertStringContainsString( "role: 'status'", $found[0], 'The text stays in a status region.' );
		$this->assertLessThan( strpos( $found[0], "el( 'span'" ), strpos( $found[0], 'el( Running )' ), 'The symbol stands in front of the text.' );
	}

	/**
	 * Without movement the symbol stands still and stays visible.
	 */
	public function test_the_symbol_stands_still_when_movement_is_reduced(): void {
		$css = self::asset( 'redaktion.css' );
		$this->assertSame( 1, preg_match( '/@media \(prefers-reduced-motion: reduce\) \{(.*?)\n\}/s', $css, $found ), 'redaktion.css answers the wish for less movement.' );
		$rules = $found[1];
		$this->assertStringContainsString( '.components-spinner', $rules, 'The rules reach the symbol of WordPress.' );
		$this->assertStringContainsString( 'animation: none !important;', $rules );
		$this->assertStringNotContainsString( 'display: none', $rules, 'The symbol stays visible.' );
		$this->assertStringNotContainsString( 'visibility: hidden', $rules, 'The symbol stays visible.' );
	}
}
