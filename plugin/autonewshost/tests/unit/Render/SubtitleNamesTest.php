<?php
/**
 * Speaker names in the subtitles of the render scripts.
 *
 * @package Autonewshost
 */

use Autonewshost\Episode\Chapters;
use PHPUnit\Framework\TestCase;

/**
 * The scripts write a voice tag, which players do not show; the episode page adds the
 * visible name. So it must be there exactly once, and the blocks must still be found.
 */
final class SubtitleNamesTest extends TestCase {

	public function test_the_visible_name_is_there_once(): void {
		$vtt    = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\n<v Alex (virtuell)>Guten Abend.\n\n00:00:01.500 --> 00:00:03.000\n<v Kim (virtuell)>In Beispielstadt ist\ndie Brücke offen.\n";
		$starts = Chapters::starts( Chapters::cues( $vtt ), array( 'Guten Abend.', 'In Beispielstadt ist die Brücke offen.' ) );
		$this->assertSame( array( 0.0, 1.5 ), $starts );
		$turns = array(
			array(
				'name'  => 'Alex (virtuell)',
				'start' => $starts[0],
			),
			array(
				'name'  => 'Kim (virtuell)',
				'start' => $starts[1],
			),
		);
		$shown = (string) preg_replace( '/<v [^>]*>/', '', Chapters::name( $vtt, $turns ) );
		$this->assertStringContainsString( "\nKim (virtuell): In Beispielstadt ist\n", $shown );
		$this->assertSame( 1, substr_count( $shown, 'Kim' ) );
		$this->assertSame( 1, substr_count( $shown, 'Alex' ) );
	}
}
