<?php
/**
 * Parts of the renderer on this server that need no WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Render;

use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Local\Text;
use Autonewshost\Render\Local\Wav;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

/**
 * Sentences, subtitles and WAV files.
 */
final class LocalTest extends TestCase {

	/** @var string[] */
	private array $files = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'esc_html' )->returnArg();
	}

	protected function tearDown(): void {
		array_map( 'unlink', array_filter( $this->files, 'is_file' ) );
		Monkey\tearDown();
		parent::tearDown();
	}

	private function file( string $content = '' ): string {
		$file = (string) tempnam( sys_get_temp_dir(), 'anh' );
		file_put_contents( $file, $content );
		$this->files[] = $file;
		return $file;
	}

	private function wav( int $samples, int $rate = 8000, string $extra = '' ): string {
		$data = str_repeat( "\1\0", $samples );
		return $this->file( 'RIFF' . pack( 'V', 36 + strlen( $extra . $data ) ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16 ) . $extra . 'data' . pack( 'V', strlen( $data ) ) . $data );
	}

	public function test_sentences_keep_ordinals_and_abbreviations_together(): void {
		$this->assertSame(
			array( 'Am 3. November kommt z. B. Dr. Huber.', 'Er sagte: „Ja.“', 'Wirklich?' ),
			Text::sentences( "Am 3. November kommt z. B. Dr. Huber.\nEr sagte: „Ja.“ Wirklich?" )
		);
		$this->assertSame( array(), Text::sentences( "  \n " ) );
	}

	public function test_long_sentences_become_several_cues_and_markup_is_escaped(): void {
		$text = str_repeat( 'Wort ', 40 ) . '<b> & Ende.';
		$vtt  = Text::vtt(
			array(
				array(
					'start' => 1.0,
					'end'   => 3661.5,
					'text'  => $text,
				),
			)
		);
		$this->assertStringStartsWith( "WEBVTT\n\n00:00:01.000 --> ", $vtt );
		$this->assertStringContainsString( '--> 01:01:01.500', $vtt );
		$this->assertGreaterThan( 1, substr_count( $vtt, '-->' ) );
		$this->assertStringContainsString( '&lt;b&gt; &amp; Ende.', $vtt );
		foreach ( explode( "\n", $vtt ) as $line ) {
			$this->assertLessThanOrEqual( 60, mb_strlen( $line ) );
		}
	}

	public function test_wav_files_are_joined_with_pauses_and_extra_chunks_are_skipped(): void {
		$target = $this->file();
		$times  = Wav::join( array( $this->wav( 8000 ), $this->wav( 4000, 8000, 'LIST' . pack( 'V', 3 ) . "abc\0" ) ), $target, 0.5 );
		$this->assertSame( array( 0.0, 1.0 ), array( (float) $times[0]['start'], (float) $times[0]['end'] ) );
		$this->assertSame( array( 1.5, 2.0 ), array( (float) $times[1]['start'], (float) $times[1]['end'] ) );
		$this->assertSame( 2 * 8000 * 5 / 2, Wav::info( $target )['bytes'] );
		$this->assertSame( 44 + Wav::info( $target )['bytes'], filesize( $target ) );
	}

	public function test_wrong_or_different_audio_is_refused(): void {
		foreach ( array( array( $this->file( str_repeat( 'x', 200 ) ) ), array( $this->wav( 100 ), $this->wav( 100, 16000 ) ), array() ) as $parts ) {
			try {
				Wav::join( $parts, $this->file() );
				$this->fail( 'Accepted.' );
			} catch ( RenderException $error ) {
				$this->assertNotSame( '', $error->getMessage() );
			}
		}
	}
}
