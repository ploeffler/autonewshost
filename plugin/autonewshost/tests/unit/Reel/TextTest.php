<?php
/**
 * The short text of a reel.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Reel;

use Autonewshost\Reel\Text;
use PHPUnit\Framework\TestCase;

/**
 * Nothing is reworded; source mention and rating always stay.
 */
final class TextTest extends TestCase {

	private const STORY = 'Die Brücke ist offen. Sie verbindet zwei Viertel. Der Bau dauerte zwei Jahre. Berichtet wird das laut Stadtblatt. Mehrere voneinander unabhängige Quellen berichten das.';

	public function test_short_story_stays_as_it_is(): void {
		$this->assertSame( self::STORY, Text::shorten( self::STORY, 'de', 100 ) );
	}

	public function test_transition_is_dropped(): void {
		$this->assertSame( self::STORY, Text::shorten( 'Außerdem. ' . self::STORY, 'de', 100 ) );
	}

	public function test_middle_sentences_go_first(): void {
		$short = Text::shorten( self::STORY, 'de', 19 );
		$this->assertSame( 'Die Brücke ist offen. Sie verbindet zwei Viertel. Berichtet wird das laut Stadtblatt. Mehrere voneinander unabhängige Quellen berichten das.', $short );
		$this->assertLessThanOrEqual( 19, Text::words( $short ) );
	}

	public function test_too_long_even_when_shortened(): void {
		$this->assertNull( Text::shorten( self::STORY, 'de', 10 ) );
		$this->assertNull( Text::shorten( 'Ein einziger sehr langer Satz ohne jede Stelle zum Kürzen.', 'de', 3 ) );
	}
}
