<?php
/**
 * Program calls. Not a unit test: Brain Monkey replaces the file stream, which proc_open cannot use.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Local\Process;

/**
 * No shell, time limit, errors.
 */
class ProcessTest extends WP_UnitTestCase {

	public function test_arguments_are_never_read_by_a_shell(): void {
		$marker = get_temp_dir() . 'anh-' . wp_generate_password( 12, false );
		$evil   = array( '"; touch ' . $marker . '; "', '$(touch ' . $marker . ')', '`touch ' . $marker . '`', '| touch ' . $marker, "a\nb" );
		$out    = ( new Process() )->run( array_merge( array( PHP_BINARY, '-r', 'echo json_encode( array_slice( $argv, 1 ) ), stream_get_contents( STDIN );', '--' ), $evil ), 20, '', '$(id)' );
		$this->assertSame( json_encode( $evil ) . '$(id)', $out );
		$this->assertFileDoesNotExist( $marker );
	}

	public function test_time_limit_stops_a_program(): void {
		$start = microtime( true );
		try {
			( new Process() )->run( array( PHP_BINARY, '-r', 'sleep( 30 );' ), 1 );
			$this->fail( 'Not stopped.' );
		} catch ( RenderException $error ) {
			$this->assertStringContainsString( 'took too long', $error->getMessage() );
		}
		$this->assertLessThan( 10, microtime( true ) - $start );
	}

	public function test_failing_program_is_reported(): void {
		$this->expectException( RenderException::class );
		$this->expectExceptionMessage( 'broken' );
		( new Process() )->run( array( PHP_BINARY, '-r', 'fwrite( STDERR, "broken" ); exit( 3 );' ), 20 );
	}
}
