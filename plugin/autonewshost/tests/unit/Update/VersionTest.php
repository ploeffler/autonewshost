<?php
/**
 * The three places that carry the version must agree, or no release is made.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Update;

use PHPUnit\Framework\TestCase;

final class VersionTest extends TestCase {

	public function test_header_constant_and_stable_tag_agree(): void {
		$dir    = dirname( __DIR__, 3 );
		$main   = (string) file_get_contents( $dir . '/autonewshost.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$readme = (string) file_get_contents( $dir . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$this->assertSame( 1, preg_match( '/^ \* Version:\s+(\S+)/m', $main, $header ) );
		$this->assertSame( 1, preg_match( "/'ANH_VERSION', '([^']+)'/", $main, $constant ) );
		$this->assertSame( 1, preg_match( '/^Stable tag:\s*(\S+)/m', $readme, $stable ) );
		$this->assertSame( $header[1], $constant[1] );
		$this->assertSame( $header[1], $stable[1] );
		$this->assertStringContainsString( "\n= " . $header[1] . " =\n", $readme, 'The changelog names the version.' );
	}
}
