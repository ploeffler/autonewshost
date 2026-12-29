<?php
/**
 * Chapter marks.
 *
 * @package Autonewshost
 */

use Autonewshost\Episode\Chapters;
use PHPUnit\Framework\TestCase;

/**
 * Reading subtitles and finding stories.
 */
class ChaptersTest extends TestCase {

	public function test_reads_vtt_and_srt(): void {
		$vtt = Chapters::cues( "WEBVTT\n\n00:01.500 --> 00:03.000\nBrot &amp; Spiele\n\n01:00:02.000 --> 01:00:03.000\nZwei\nZeilen\n" );
		$this->assertSame( array( 1.5, 3602.0 ), array_column( $vtt, 'start' ) );
		$this->assertSame( array( 'Brot & Spiele', 'Zwei Zeilen' ), array_column( $vtt, 'text' ) );
		$srt = Chapters::cues( "1\r\n00:00:04,250 --> 00:00:05,000\r\nHallo\r\n" );
		$this->assertSame( 4.25, $srt[0]['start'] );
	}

	public function test_names_the_speaker_where_somebody_else_begins(): void {
		$vtt   = "WEBVTT\n\n00:00:00.000 --> 00:00:02.000 line:0\nGuten Abend.\n\n00:00:02.000 --> 00:00:04.300\nDer Zug\nfährt.\n";
		$turns = array(
			array(
				'name'  => 'A & B',
				'start' => 0.0,
			),
			array(
				'name'  => 'C',
				'start' => null,
			),
			array(
				'name'  => 'D',
				'start' => 2.0,
			),
		);
		$this->assertSame(
			"WEBVTT\n\n00:00:00.000 --> 00:00:02.000 line:0\nA &amp; B: Guten Abend.\n\n00:00:02.000 --> 00:00:04.300\nD: Der Zug\nfährt.\n",
			Chapters::name( $vtt, $turns )
		);
		$this->assertSame( $vtt, Chapters::name( $vtt, array() ) );
	}

	public function test_finds_stories_in_order(): void {
		$cues = array(
			array(
				'start' => 0.0,
				'text'  => 'Guten Abend.',
			),
			array(
				'start' => 3.0,
				'text'  => "Die Brücke ist wieder\noffen.",
			),
			array(
				'start' => 9.0,
				'text'  => 'Der Zug fährt.',
			),
		);
		$this->assertSame(
			array( 3.0, 9.0, null ),
			Chapters::starts( $cues, array( 'Die Brücke ist wieder offen.', 'Der Zug fährt.', 'Etwas ganz anderes.' ) )
		);
	}
}
