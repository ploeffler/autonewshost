<?php
/**
 * Speaker names in the subtitles of the render scripts.
 *
 * @package Autonewshost
 */

use Autonewshost\Episode\Chapters;
use PHPUnit\Framework\TestCase;

/**
 * The scripts write the name in front of the text where somebody else begins. The episode
 * page must not add it again, and the blocks must still be found.
 */
final class SubtitleNamesTest extends TestCase {

	public function test_the_visible_name_is_there_once(): void {
		$vtt    = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nAlex (virtuell): Guten Abend.\n\n00:00:01.500 --> 00:00:03.000\nKim (virtuell): In Beispielstadt ist\ndie Brücke offen.\n";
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
		$this->assertSame( $vtt, Chapters::name( $vtt, $turns ) );
	}
}
