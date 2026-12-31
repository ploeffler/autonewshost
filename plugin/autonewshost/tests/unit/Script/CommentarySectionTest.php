<?php
/**
 * The analysis or commentary that other shows carry as a section after their stories.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Script;

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;
use Autonewshost\Script\Commentary;
use Autonewshost\Script\Editor;
use Autonewshost\I18n\Profile;
use Autonewshost\Script\RoleWriter;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Item;
use Autonewshost\Selection\Selection;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Scenes;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class CommentarySectionTest extends TestCase {

	private const ANALYSIS = 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.';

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

	private function event( array $data = array() ): Event {
		return new Event(
			...$data + array(
				'id'       => 1,
				'title'    => 'Linz beschließt die neue Stadtbahn',
				'summary'  => 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.',
				'rating'   => 'multiple',
				'language' => 'de',
			)
		);
	}

	/**
	 * One claim two media report on, one they contradict.
	 *
	 * @return Claim[]
	 */
	private static function claims(): array {
		return array(
			new Claim(
				1,
				1,
				text: 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.',
				rating: 'multiple',
				evidence: array(
					array(
						'source_id' => 11,
						'stance'    => 'stuetzt',
						'quote'     => 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.',
					),
					array(
						'source_id' => 12,
						'stance'    => 'stuetzt',
						'quote'     => 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.',
					),
				)
			),
			new Claim(
				2,
				1,
				text: 'Die Stadtbahn wird teurer als geplant.',
				rating: 'contradictory',
				evidence: array(
					array(
						'source_id' => 11,
						'stance'    => 'stuetzt',
						'quote'     => 'Die Stadtbahn wird teurer als geplant.',
					),
					array(
						'source_id' => 12,
						'stance'    => 'widerspricht',
						'quote'     => 'Die Kosten bleiben, wie sie geplant waren.',
					),
				)
			),
		);
	}

	private static function source( Event $event, ?array $claims = null ): ArrayEventSource {
		return new ArrayEventSource(
			array( $event ),
			array( 1 => $claims ?? self::claims() ),
			array( 1 => array( new SourceRef( 11, 'kurier.at' ), new SourceRef( 12, 'APA' ) ) )
		);
	}

	/**
	 * Answers the analysis of the section and nothing else.
	 */
	private function ai(): FakeAi {
		return new FakeAi( static fn( Request $r ): array => array( 'text' => str_contains( $r->system, 'analysis of one news item' ) ? self::ANALYSIS : '' ) );
	}

	private function write( array $show = array(), ?FakeAi $ai = null, ?array $claims = null, array $change = array() ): Script {
		$event  = $this->event( $change );
		$source = self::source( $event, $claims );
		$writer = new Writer( $source, $ai ?? $this->ai(), static fn(): array => array(), static fn(): string => '' );
		return $writer->write(
			new Selection( array( new Item( $event, '', 60, false, false, array() ) ) ),
			$show + array(
				'id'                 => 7,
				'newsroom_id'        => 1,
				'format'             => 'main',
				'language'           => 'de',
				'approval'           => 'auto_rules',
				'commentary_section' => true,
				'at'                 => gmmktime( 10, 0, 0, 12, 29, 2026 ),
				'speakers'           => array(),
			)
		);
	}

	/**
	 * The blocks of the section, in their order.
	 *
	 * @return Segment[]
	 */
	private static function section( Script $script ): array {
		return array_values( array_filter( $script->segments, static fn( Segment $s ): bool => $s->section ) );
	}

	/**
	 * Where the section begins.
	 */
	private static function place( Script $script ): int {
		return (int) array_key_first( array_filter( $script->segments, static fn( Segment $s ): bool => $s->section ) );
	}

	/**
	 * A note of the script, empty if it has none of this kind.
	 */
	private static function note( Script $script, string $note ): bool {
		return in_array( $note, array_column( $script->notes, 'note' ), true );
	}

	public function test_the_section_comes_after_the_stories_and_says_what_it_is(): void {
		$script = $this->write();
		$place  = self::place( $script );
		$blocks = self::section( $script );

		$this->assertSame( Script::READY, $script->status );
		$this->assertSame( array( 'known', 'open', 'analysis', 'counter' ), array_column( $blocks, 'role' ) );
		$this->assertSame( 'outro', $script->segments[ array_key_last( $script->segments ) ]->type );
		$this->assertSame( 'outro', $script->segments[ $place + count( $blocks ) ]->type, 'The section ends before the sign-off.' );
		$this->assertStringStartsWith( 'Es folgt eine Analyse.', $blocks[0]->text );
		$this->assertSame( array( 1 ), array_values( array_unique( array_column( $blocks, 'event_id' ) ) ) );

		// The episode stays the show it is: its name and its label do not change.
		$this->assertSame( '', Commentary::kind( $script ) );
		$this->assertCount( 1, array_filter( $script->segments, static fn( Segment $s ): bool => 'intro' === $s->type ) );
	}

	public function test_the_section_starts_with_its_own_picture(): void {
		$script = $this->write();
		$place  = self::place( $script );
		$format = Formats::load()['main'];
		$shown  = Scenes::inserts( $script->segments, $format );

		$this->assertSame( 'total', $shown[ $place ] );
		$this->assertSame( '', $shown[ $place + 1 ] );
		$this->assertSame( 'total', $shown[0], 'The greeting keeps its own insert.' );
	}

	public function test_without_the_switch_there_is_no_section(): void {
		$script = $this->write( array( 'commentary_section' => false ) );
		$this->assertSame( array(), self::section( $script ) );
		$this->assertSame( Script::READY, $script->status );
	}

	public function test_a_commentary_of_a_person_needs_their_name(): void {
		$script = $this->write(
			array(
				'commentary'     => 'comment',
				'comment_author' => '',
			)
		);
		$this->assertSame( array(), self::section( $script ) );
		$this->assertTrue( self::note( $script, 'commentary_section_author' ) );
		$this->assertSame( Script::READY, $script->status, 'The episode itself goes on.' );
	}

	public function test_the_commentary_of_a_person_is_written_by_them(): void {
		$script = $this->write(
			array(
				'commentary'     => 'comment',
				'comment_author' => 'Eva Muster',
			)
		);
		$texts  = array_column( self::section( $script ), 'text', 'role' );
		$this->assertStringStartsWith( 'Es folgt ein Kommentar von Eva Muster.', $texts['known'] );
		$this->assertSame( 'Der Kommentar von Eva Muster:', $texts['comment'] );
	}

	public function test_a_story_of_a_single_source_alone_is_no_section(): void {
		$claims = array(
			new Claim(
				1,
				1,
				text: 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.',
				rating: 'single',
				evidence: array(
					array(
						'source_id' => 11,
						'stance'    => 'stuetzt',
						'quote'     => 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.',
					),
				)
			),
		);
		$script = $this->write( array( 'min_rating' => 'single' ), null, $claims, array( 'rating' => 'single' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array(), self::section( $script ) );
		$this->assertTrue( self::note( $script, 'commentary_section_single_source' ) );
	}

	public function test_the_words_of_the_section_name_no_source_and_no_rating(): void {
		$event  = $this->event();
		$source = self::source( $event );
		$writer = new RoleWriter( $source, $this->ai() );
		$show   = array(
			'id'          => 7,
			'newsroom_id' => 1,
			'commentary'  => 'analysis',
			'speakers'    => array(),
		);
		$item   = new Item( $event, '', 60, false, true, array() );
		$texts  = Profile::texts( 'de' );
		$notes  = array();
		$cited  = $writer->write( $item, array( 'analysis' ), $show, 'de', array(), $notes );
		$plain  = $writer->write( $item, array( 'analysis' ), $show, 'de', array(), $notes, false );

		$this->assertIsArray( $cited );
		$this->assertIsArray( $plain );
		$this->assertStringStartsWith( $texts['update'], $cited[0]->text );
		$this->assertStringContainsString( Writer::attribution( $source, $event, array(), 'de' ), $cited[0]->text );
		$this->assertStringNotContainsString( $texts['update'], $plain[0]->text );
		$this->assertStringNotContainsString( $texts['ratings']['multiple'], $plain[0]->text );
		$this->assertStringNotContainsString( Writer::attribution( $source, $event, array(), 'de' ), $plain[0]->text );
		$this->assertSame( array(), array_filter( array_column( $plain, 'speaker' ) ) );
	}

	public function test_the_section_says_what_follows_and_it_stays(): void {
		$script = $this->write();
		$place  = self::place( $script );
		$this->assertSame( 'Es folgt eine Analyse.', Editor::fixed( $script, $place )['opening'] );

		try {
			Editor::change( $script, $place, 'Die Stadtbahn ist teuer.' );
			$this->fail( 'The announcement of the section must stay.' );
		} catch ( \InvalidArgumentException $error ) {
			$this->assertStringContainsString( 'Es folgt eine Analyse.', $error->getMessage() );
		}

		$changed = Editor::change( $script, $place, 'Es folgt eine Analyse. ' . self::ANALYSIS );
		$this->assertStringStartsWith( 'Es folgt eine Analyse. ' . self::ANALYSIS, $changed->segments[ $place ]->text );
	}

	public function test_the_marker_is_kept_and_changes_the_version(): void {
		$script = $this->write();
		$place  = self::place( $script );
		$marked = $script->segments[ $place ];

		$this->assertTrue( $marked->section );
		$this->assertArrayHasKey( 'section', $script->to_array()['segments'][ $place ] );
		$this->assertArrayNotHasKey( 'section', $script->to_array()['segments'][1], 'The stories stay as they are.' );

		$back = Script::from_array( $script->to_array() );
		$this->assertSame( $script->hash(), $back->hash() );
		$this->assertTrue( $back->segments[ $place ]->section );

		$segments           = $script->segments;
		$segments[ $place ] = new Segment( $marked->type, $marked->text, $marked->event_id, $marked->origin, $marked->speaker, $marked->role );
		$plain              = new Script( $script->status, $script->language, $script->auto_approved, $segments );
		$this->assertNotSame( $script->hash(), $plain->hash(), 'A block of the section is another version.' );
	}

	public function test_only_a_section_story_has_no_short_video(): void {
		$script = $this->write();
		$this->assertFalse( Commentary::only_in_section( $script, 1 ), 'The story is told before the section.' );
		$this->assertTrue( Commentary::only_in_section( new Script( Script::READY, 'de', false, array_values( array_filter( $script->segments, static fn( Segment $s ): bool => $s->section ) ) ), 1 ) );
		$this->assertFalse( Commentary::only_in_section( $script, 99 ) );
	}

	public function test_show_types_offer_the_section(): void {
		$formats = Formats::load();
		foreach ( array( 'main', 'theme', 'press', 'talk', 'discussion', 'weekly' ) as $id ) {
			$this->assertNotNull( Formats::commentary( $formats[ $id ] ), $id );
			$this->assertContains( Commentary::ANALYSIS, Formats::commentary( $formats[ $id ] )['roles'], $id );
		}
		foreach ( array( 'analysis', 'short', 'breaking' ) as $id ) {
			$this->assertNull( Formats::commentary( $formats[ $id ] ), $id );
		}

		$broken               = $formats['main'];
		$broken['commentary'] = array(
			'roles'  => array( 'known' ),
			'insert' => 'nowhere',
		);
		$this->assertNotSame( array(), Formats::validate_format( $broken ) );

		$broken['commentary'] = array(
			'roles'  => array( 'known', 'analysis' ),
			'insert' => 'total',
		);
		$this->assertSame( array(), Formats::validate_format( $broken ) );
	}
}
