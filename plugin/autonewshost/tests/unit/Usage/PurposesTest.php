<?php
/**
 * Every purpose under which the plugin records costs has a name in the evaluation.
 *
 * @package Autonewshost
 */

use Autonewshost\Render\Avatar\Clip;
use PHPUnit\Framework\TestCase;

/**
 * Reads the purposes from the source, so a new one cannot be forgotten.
 */
final class UsagePurposesTest extends TestCase {

	/**
	 * The purpose an expression in the source stands for.
	 *
	 * @param string $expression Code, e.g. "'episode'" or "self::PURPOSE".
	 * @param string $code       File the expression is from.
	 * @param string $file       Name of the file.
	 * @return string[]
	 */
	private function purposes( string $expression, string $code, string $file ): array {
		if ( preg_match( "/^'([a-z_]+)'$/", $expression, $literal ) ) {
			return array( $literal[1] );
		}
		if ( 'self::PURPOSE' === $expression && preg_match( "/const PURPOSE\s*=\s*'([a-z_]+)'/", $code, $constant ) ) {
			return array( $constant[1] );
		}
		if ( '$kind' === $expression && str_ends_with( $file, 'Render/Avatar/Production.php' ) ) {
			return array( Clip::SOUND, Clip::VIDEO );
		}
		if ( '$task->purpose' === $expression ) {
			// An episode, and the test video of a person, see Render\Sandbox\Task.
			return array( 'episode', 'anchor_test' );
		}
		if ( '$request->purpose' === $expression ) {
			return array(); // The purpose of an Ai\Request, which is found where it is made.
		}
		$this->fail( "$file: unknown purpose $expression" );
	}

	public function test_every_purpose_has_a_name(): void {
		$found = array();
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( ANH_DIR . 'src', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$path = str_replace( '\\', '/', $file->getPathname() );
			// The newsdesk counts its own costs, by task.
			if ( ! str_ends_with( $path, '.php' ) || str_contains( $path, '/src/Newsdesk/' ) ) {
				continue;
			}
			$code = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
			preg_match_all( "/\bUsage::add\(.*?'purpose'\s*=>\s*([^,\n]+),/s", $code, $records );
			$expressions = $records[1];
			$this->assertSame( preg_match_all( '/(?<!Connection)\bUsage::add\(/', $code ), count( $expressions ), "$path: costs without a purpose" );
			if ( str_contains( $code, 'use Autonewshost\Ai\Request;' ) ) {
				preg_match_all( '/\bnew Request\(\s*([^,]+),/', $code, $requests );
				$expressions = array_merge( $expressions, $requests[1] );
			}
			foreach ( $expressions as $expression ) {
				array_push( $found, ...$this->purposes( trim( $expression ), $code, $path ) );
			}
		}
		$found = array_values( array_unique( $found ) );
		foreach ( array( 'script_story', 'episode', 'speech', 'fal_image', 'website_style' ) as $known ) {
			$this->assertContains( $known, $found, 'The search still finds the purposes.' );
		}

		$script = (string) file_get_contents( ANH_DIR . 'assets/redaktion/auswertung.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		$this->assertSame( 1, preg_match( '/const purposes = \{(.*?)\};/s', $script, $names ) );
		preg_match_all( "/^\s*([a-z_]+): __\( '[^']+', 'autonewshost' \),$/m", $names[1], $named );
		$this->assertSame( array(), array_values( array_diff( $found, $named[1] ) ), 'Purposes without a name.' );
	}
}
