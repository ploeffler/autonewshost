<?php
/**
 * Runs the tests of the weekly check of the AI providers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Ai;

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- local test file.

/**
 * The tests of bin/ki-anbieter-pruefen.py are in Python (ki_anbieter_pruefen_test.py) and need no network.
 */
final class ProvidersCheckTest extends TestCase {

	public function test_the_weekly_check(): void {
		exec( 'python3 ' . escapeshellarg( __DIR__ . '/ki_anbieter_pruefen_test.py' ) . ' 2>&1', $lines, $code );
		$output = implode( "\n", $lines );
		$this->assertSame( 0, $code, $output );
		$this->assertMatchesRegularExpression( '/^Ran [1-9]\d+ tests/m', $output );
		$this->assertStringEndsWith( "\nOK", $output );
	}
}
