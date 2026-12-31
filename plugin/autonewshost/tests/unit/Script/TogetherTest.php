<?php
/**
 * Tests for two presenters who are on air together.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Script;

use Autonewshost\Ai\FakeAi;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Item;
use Autonewshost\Selection\Selection;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Scenes;
use Autonewshost\Show\Together;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Event;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class TogetherTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( '__' )->returnArg();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function write( array $show = array(), array $speakers = array( 5, 6 ) ): Script {
		$text   = 'In Linz wurde eine neue Brücke eröffnet.';
		$event  = new Event( id: 1, title: 'Neue Brücke in Linz', summary: $text, rating: 'multiple', language: 'de' );
		$writer = new Writer( new ArrayEventSource( array( $event ) ), new FakeAi( array( 'text' => $text ) ), static fn(): array => array(), static fn(): string => '' );
		return $writer->write(
			new Selection( array( new Item( $event, '', 30, false, false, array() ) ) ),
			$show + array(
				'id'           => 7,
				'newsroom_id'  => 1,
				'format'       => 'main',
				'language'     => 'de',
				'approval'     => 'auto_rules',
				'station_name' => 'Radio Beispiel',
				'speakers'     => $speakers,
			)
		);
	}

	private static function blocks( Script $script ): array {
		return array_map( static fn( Segment $s ): array => array( $s->type, $s->speaker, $s->text ), $script->segments );
	}

	public function test_taking_turns_is_the_script_of_before(): void {
		$before = $this->write();
		$this->assertSame( array( 'intro', 'story', 'outro' ), array_column( $before->to_array()['segments'], 'type' ) );
		foreach ( array( Together::ALTERNATE, '', 'other' ) as $mode ) {
			$script = $this->write( array( 'together' => $mode ) );
			$this->assertSame( $before->text(), $script->text() );
			$this->assertSame( $before->hash(), $script->hash() );
		}
	}

	public function test_both_presenters_share_greeting_and_sign_off(): void {
		foreach ( array( Together::ENDS, Together::ALWAYS ) as $mode ) {
			$script = $this->write( array( 'together' => $mode ) );
			$blocks = self::blocks( $script );
			$this->assertSame(
				array( array( 'intro', 5 ), array( 'intro', 6 ), array( 'story', 5 ), array( 'outro', 5 ), array( 'outro', 6 ) ),
				array_map( static fn( array $b ): array => array( $b[0], $b[1] ), $blocks )
			);
			$this->assertStringStartsWith( 'Guten Tag. ', $blocks[0][2] );
			$this->assertStringContainsString( $script->payload()['disclosure']['spoken'], $blocks[0][2] );
			$this->assertSame( 'Hier ist Radio Beispiel.', $blocks[1][2] );
			$this->assertSame( 'Das waren die Meldungen.', $blocks[3][2] );
			$this->assertStringStartsWith( $script->payload()['disclosure']['spoken'], $blocks[4][2] );
			$this->assertStringEndsWith( 'Auf Wiederhören.', $blocks[4][2] );
			Gate::assert( $script->payload() );
		}
	}

	public function test_no_word_is_added_or_left_out(): void {
		$words = static function ( Script $script ): array {
			$words = preg_split( '/\s+/', $script->text() );
			sort( $words );
			return $words;
		};
		$this->assertSame( $words( $this->write() ), $words( $this->write( array( 'together' => Together::ENDS ) ) ) );
	}

	public function test_one_presenter_shares_nothing(): void {
		$this->assertSame( $this->write( array(), array( 5 ) )->hash(), $this->write( array( 'together' => Together::ENDS ), array( 5 ) )->hash() );
	}

	public function test_a_greeting_without_station_stays_one_block(): void {
		$script = $this->write(
			array(
				'together'     => Together::ENDS,
				'station_name' => '',
			)
		);
		$this->assertSame( array( 'intro', 'story', 'outro', 'outro' ), array_column( $script->to_array()['segments'], 'type' ) );
	}

	public function test_no_double_presentation_in_discussions_and_breaking_news(): void {
		$formats = Formats::load();
		$show    = array( 'together' => Together::ALWAYS );
		foreach ( array( 'main', 'talk', 'weekly', 'theme', 'press', 'analysis' ) as $id ) {
			$this->assertTrue( Together::applies( $show, $formats[ $id ], 2 ), $id );
		}
		$this->assertFalse( Together::applies( $show, $formats['discussion'], 2 ) );
		$this->assertFalse( Together::applies( $show, $formats['breaking'], 2 ) );
		$this->assertFalse( Together::applies( $show, $formats['main'], 3 ) );
	}

	public function test_who_is_in_the_picture(): void {
		$rows = array(
			// Type, role, picture, shown with ends, shown with always.
			array( 'intro', '', false, true, true ),
			array( 'outro', '', false, true, true ),
			array( 'headlines', '', false, false, true ),
			array( 'recap', '', false, false, true ),
			array( 'story', '', false, false, true ),
			array( 'story', '', true, false, false ),
			array( 'story', 'question', true, false, true ),
			array( 'story', 'answer', true, false, true ),
			array( Segment::VIDEO, '', false, false, false ),
		);
		foreach ( $rows as list( $type, $role, $picture, $ends, $always ) ) {
			$segment = new Segment( $type, '', 0, Segment::ORIGIN_TEMPLATE, 0, $role );
			$this->assertFalse( Together::shown( $segment, Together::ALTERNATE, $picture ) );
			$this->assertSame( $ends, Together::shown( $segment, Together::ENDS, $picture ), "$type $role" );
			$this->assertSame( $always, Together::shown( $segment, Together::ALWAYS, $picture ), "$type $role" );
		}
	}

	public function test_a_shared_greeting_shows_the_studio_once(): void {
		$script = $this->write( array( 'together' => Together::ENDS ) );
		$this->assertSame( array( 'total', '', '', '', '' ), Scenes::inserts( $script->segments, Formats::load()['main'] ) );
	}
}
