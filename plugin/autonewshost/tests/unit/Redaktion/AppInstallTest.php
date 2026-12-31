<?php
/**
 * The account menu offers the installation as an app only where it can succeed. The rule sits in
 * assets/redaktion/app.js; the test runs it with Node, without a browser.
 *
 * @package Autonewshost
 */

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.AlternativeFunctions -- no WordPress here: the test runs the script with Node.

final class AppInstallTest extends TestCase {

	private const APP = __DIR__ . '/../../../assets/redaktion/app.js';

	/**
	 * What the rule makes of one situation.
	 *
	 * @param array<string,mixed> $env What the browser reports.
	 */
	private static function hint( array $env ): string {
		$code    = 'const fs = require("fs"), vm = require("vm");'
			. 'const ctx = { module: { exports: {} }, window: {} };'
			. 'vm.runInNewContext(fs.readFileSync(process.argv[1], "utf8"), ctx);'
			. 'process.stdout.write(ctx.module.exports.installHint(JSON.parse(process.argv[2])));';
		$process = proc_open( array( 'node', '-e', $code, '--', self::APP, self::json( $env ) ), array( 1 => array( 'pipe', 'w' ) ), $pipes );
		$out     = (string) stream_get_contents( $pipes[1] );
		fclose( $pipes[1] );
		self::assertSame( 0, proc_close( $process ) );
		return $out;
	}

	/**
	 * Without WordPress in this test the JSON of the situation is written here.
	 *
	 * @param array<string,mixed> $env What the browser reports.
	 */
	private static function json( array $env ): string {
		return (string) json_encode( $env );
	}

	public function test_nothing_is_offered_inside_the_app(): void {
		$this->assertSame(
			'',
			self::hint(
				array(
					'standalone' => true,
					'secure'     => true,
					'prompt'     => true,
					'ios'        => true,
				)
			)
		);
	}

	/**
	 * The browser offers the installation once; afterwards the menu says nothing about it.
	 */
	public function test_nothing_is_offered_after_the_browser_asked(): void {
		$this->assertSame(
			'',
			self::hint(
				array(
					'standalone' => false,
					'done'       => true,
					'secure'     => true,
					'prompt'     => false,
					'ios'        => false,
				)
			)
		);
	}

	public function test_the_button_appears_where_the_browser_offers_it(): void {
		$this->assertSame(
			'button',
			self::hint(
				array(
					'standalone' => false,
					'secure'     => true,
					'prompt'     => true,
					'ios'        => false,
				)
			)
		);
	}

	public function test_an_iphone_gets_the_way_through_the_share_menu(): void {
		$this->assertSame(
			'ios',
			self::hint(
				array(
					'standalone' => false,
					'secure'     => true,
					'prompt'     => false,
					'ios'        => true,
				)
			)
		);
	}

	public function test_other_browsers_get_the_way_through_their_menu(): void {
		$this->assertSame(
			'menu',
			self::hint(
				array(
					'standalone' => false,
					'secure'     => true,
					'prompt'     => false,
					'ios'        => false,
				)
			)
		);
	}

	/**
	 * Chromium installs only from a trusted address, so the menu says that instead of a button.
	 */
	public function test_an_untrusted_address_is_named(): void {
		$this->assertSame(
			'insecure',
			self::hint(
				array(
					'standalone' => false,
					'secure'     => false,
					'prompt'     => true,
					'ios'        => true,
				)
			)
		);
	}
}
