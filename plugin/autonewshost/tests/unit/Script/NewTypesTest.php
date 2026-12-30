<?php
/**
 * Scripts of topic shows, press reviews and talks.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Script;

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Script\Editor;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Item;
use Autonewshost\Selection\Selection;
use Autonewshost\Show\Scenes;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NewTypesTest extends TestCase {

	private const VIRTUAL = 'Die beiden Personen in diesem Gespräch sind virtuell.';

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

	/**
	 * A story two media report on; they agree on the vote, one contradicts the costs.
	 */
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

	private static function claim( int $id, string $text, string $rating = 'multiple', array $stances = array(), string $verdict = '' ): Claim {
		$evidence = array();
		foreach ( $stances as $source => $stance ) {
			$evidence[] = array(
				'source_id' => $source,
				'stance'    => $stance,
				'quote'     => $text,
			);
		}
		return new Claim( $id, 1, text: $text, rating: $rating, evidence: $evidence, editorial_verdict: $verdict );
	}

	/**
	 * All claims of the story.
	 *
	 * @return Claim[]
	 */
	private static function claims(): array {
		$both = array(
			11 => 'stuetzt',
			12 => 'stuetzt',
		);
		return array(
			self::claim( 1, 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.', 'multiple', $both ),
			self::claim( 2, 'Der Bau der Stadtbahn beginnt am 12. April 2027.', 'multiple', $both ),
			self::claim( 3, 'Die Stadtbahn wird teurer als geplant.', 'contradictory', array( 11 => 'stuetzt', 12 => 'widerspricht' ) ), // phpcs:ignore WordPress.Arrays
			self::claim( 4, 'Die Stadtbahn ersetzt alle Busse.', 'multiple', $both, 'falsch' ),
		);
	}

	private function write( string $format, FakeAi $ai, ?array $claims = null, array $show = array(), array $event = array() ): Script {
		$event   = $this->event( $event );
		$sources = array( 1 => array( new SourceRef( 11, 'kurier.at' ), new SourceRef( 12, 'APA' ) ) );
		$writer  = new Writer( new ArrayEventSource( array( $event ), array( 1 => $claims ?? self::claims() ), $sources ), $ai, static fn(): array => array(), static fn(): string => '' );
		return $writer->write(
			new Selection( array( new Item( $event, '', 60, false, false, array() ) ) ),
			$show + array(
				'id'          => 7,
				'newsroom_id' => 1,
				'format'      => $format,
				'language'    => 'de',
				'approval'    => 'auto_rules',
				'focus_name'  => 'Verkehr',
				'at'          => gmmktime( 10, 0, 0, 12, 29, 2026 ),
				'speakers'    => 'talk' === $format ? array( 5, 6 ) : array(),
			)
		);
	}

	/**
	 * Answers each task of the writer.
	 */
	private function ai( array $change = array() ): FakeAi {
		$answers = $change + array(
			'core'    => 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.',
			'outlook' => 'Der Bau der Stadtbahn beginnt am 12. April 2027.',
			'turns'   => array(
				array(
					'question' => 'Was hat der Gemeinderat in Linz beschlossen?',
					'answer'   => 'Er hat die neue Stadtbahn beschlossen.',
				),
				array(
					'question' => 'Wann beginnt der Bau?',
					'answer'   => 'Der Bau beginnt am 12. April 2027.',
				),
			),
		);
		return new FakeAi(
			static function ( Request $r ) use ( $answers ): array {
				if ( str_contains( $r->system, 'conversation' ) ) {
					return array( 'turns' => $answers['turns'] );
				}
				return array( 'text' => $answers[ str_contains( $r->system, 'outlook' ) ? 'outlook' : 'core' ] );
			}
		);
	}

	/**
	 * Script and hash of the types of S-D, worded by the AI and not.
	 *
	 * @return array<string,array{hash:string,script:array<string,mixed>}>
	 */
	private function scripts(): array {
		$result = array();
		$silent = array(
			'core'    => '',
			'outlook' => '',
			'turns'   => array(),
		);
		foreach ( array( 'theme', 'press', 'talk' ) as $format ) {
			foreach ( array( 'ai' => array(), 'source' => $silent ) as $name => $change ) { // phpcs:ignore WordPress.Arrays
				$script = $this->write( $format, $this->ai( $change ) );

				$result[ $format . ' ' . $name ] = array(
					'hash'   => $script->hash(),
					'script' => $script->to_array(),
				);
			}
		}
		return $result;
	}

	/**
	 * The file talk-types.json was written by the code from before the discussion. A difference
	 * means that approved episodes of existing shows would change.
	 */
	public function test_scripts_and_hashes_are_as_before_the_discussion(): void {
		$before = json_decode( file_get_contents( __DIR__ . '/talk-types.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertCount( 6, $before );
		$this->assertSame( $before, $this->scripts() );
	}

	private static function text( Script $script, string $role ): string {
		return implode( ' ', array_map( static fn( Segment $s ): string => $s->role === $role ? $s->text : '', $script->segments ) );
	}

	/**
	 * Type, role, speaker and scene of each block.
	 *
	 * @return array<int,array{0:string,1:string,2:int,3:string}>
	 */
	private static function outline( Script $script ): array {
		$several = count( $script->speakers() ) > 1;
		return array_map(
			static fn( Segment $s ): array => array( $s->type, $s->role, $s->speaker, Scenes::of( $s, false, $script->is_talk(), $several, false ) ),
			$script->segments
		);
	}

	public function test_topic_show(): void {
		$script = $this->write( 'theme', $this->ai() );
		$this->assertSame( Script::READY, $script->status );
		$this->assertSame( array(), $script->notes );
		$this->assertSame(
			array(
				array( 'intro', '', 0, 'desk' ),
				array( 'story', 'known', 0, 'screen' ),
				array( 'story', 'open', 0, 'desk' ),
				array( 'story', 'outlook', 0, 'screen' ),
				array( 'outro', '', 0, 'desk' ),
			),
			self::outline( $script )
		);
		$this->assertStringContainsString( 'Unser Schwerpunkt: Verkehr.', $script->segments[0]->text );
		$this->assertStringContainsString( 'Umstritten ist diese Aussage: Die Stadtbahn wird teurer als geplant.', self::text( $script, 'open' ) );
		$this->assertStringNotContainsString( 'teurer', self::text( $script, 'known' ) );
		$this->assertStringNotContainsString( 'Busse', $script->text() );
		Gate::assert( $script->payload() );
	}

	public function test_press_review(): void {
		$script = $this->write( 'press', $this->ai() );
		$this->assertSame( Script::READY, $script->status );
		$this->assertSame(
			array(
				array( 'intro', '', 0, 'desk' ),
				array( 'story', 'agreement', 0, 'screen' ),
				array( 'story', 'difference', 0, 'desk' ),
				array( 'outro', '', 0, 'desk' ),
			),
			self::outline( $script )
		);
		$difference = self::text( $script, 'difference' );
		$this->assertStringContainsString( 'Umstritten ist diese Aussage: Die Stadtbahn wird teurer als geplant.', $difference );
		$this->assertStringContainsString( 'Bestätigt wird sie von kurier.', $difference );
		$this->assertStringContainsString( 'Widersprochen wird ihr von APA.', $difference );
		$this->assertStringNotContainsString( 'teurer', self::text( $script, 'agreement' ) );
		$this->assertStringNotContainsString( 'Busse', $script->text() );
	}

	public function test_press_review_invents_no_difference(): void {
		$script = $this->write( 'press', $this->ai(), array_slice( self::claims(), 0, 2 ) );
		$this->assertSame( 'Einen Unterschied zwischen den Quellen haben wir hier nicht gefunden.', trim( explode( 'nterscheiden sich die Quellen.', self::text( $script, 'difference' ) )[0] ) );
	}

	public function test_press_review_needs_something_to_compare(): void {
		$claims = array( self::claim( 1, 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.', 'single', array( 11 => 'stuetzt' ) ) );
		$script = $this->write( 'press', $this->ai(), $claims );
		$this->assertSame( Script::EMPTY, $script->status );
	}

	public function test_talk(): void {
		$script = $this->write( 'talk', $this->ai() );
		$this->assertSame( Script::READY, $script->status );
		$this->assertTrue( $script->is_talk() );
		$this->assertSame(
			array(
				array( 'intro', '', 5, 'talk' ),
				array( 'story', 'question', 5, 'close' ),
				array( 'story', 'answer', 6, 'close' ),
				array( 'story', 'question', 5, 'close' ),
				array( 'story', 'answer', 6, 'close' ),
				array( 'outro', '', 5, 'talk' ),
			),
			self::outline( $script )
		);
		$this->assertStringContainsString( self::VIRTUAL, $script->segments[0]->text );
		$this->assertStringContainsString( self::VIRTUAL, $script->segments[5]->text );
		$this->assertStringContainsString( 'laut kurier und APA', $script->segments[2]->text );
		$this->assertStringContainsString( self::VIRTUAL, implode( ' ', Editor::fixed( $script, 0 ) ) );
	}

	public function test_talk_without_a_usable_answer_reads_the_material(): void {
		$script = $this->write( 'talk', $this->ai( array( 'turns' => array() ) ) );
		$this->assertSame( array( 'question', 'answer' ), array( $script->segments[1]->role, $script->segments[2]->role ) );
		$this->assertStringContainsString( 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.', $script->segments[2]->text );
		$this->assertStringNotContainsString( 'teurer', $script->text() );
	}

	public static function invented(): array {
		$turn = static fn( string $question, string $answer ): array => array(
			'question' => $question,
			'answer'   => $answer,
		);
		$good = $turn( 'Was hat der Gemeinderat in Linz beschlossen?', 'Er hat die neue Stadtbahn beschlossen.' );
		return array(
			'known'     => array( 'theme', array( 'core' => 'Der Gemeinderat in Linz hat 4711 Millionen beschlossen.' ) ),
			'outlook'   => array( 'theme', array( 'outlook' => 'Am 4. Mai 4711 fährt die Stadtbahn.' ) ),
			'agreement' => array( 'press', array( 'core' => 'Beide berichten von 4711 Bäumen.' ) ),
			'question'  => array( 'talk', array( 'turns' => array( $good, $turn( 'Warum kostet sie 4711 Millionen?', 'Der Bau beginnt am 12. April 2027.' ) ) ) ),
			'answer'    => array( 'talk', array( 'turns' => array( $good, $turn( 'Wann beginnt der Bau?', 'Erst in 4711 Tagen.' ) ) ) ),
			'statement' => array( 'talk', array( 'turns' => array( $good, $turn( 'Der Bau beginnt.', 'Der Bau beginnt am 12. April 2027.' ) ) ) ),
		);
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @dataProvider invented
	 */
	#[DataProvider( 'invented' )]
	public function test_an_unsupported_answer_of_the_ai_is_rejected( string $format, array $change ): void {
		$ai     = $this->ai( $change );
		$script = $this->write( $format, $ai );
		$this->assertStringContainsString( 'rejected: ', $script->notes[0]['note'] );
		$this->assertStringContainsString( 'Your last answer was rejected', implode( '', array_column( $ai->requests, 'prompt' ) ) );
		$this->assertStringNotContainsStringIgnoringCase( 'siebenundvierzig', $script->text() );
		$this->assertStringNotContainsStringIgnoringCase( 'viertausendsiebenhundertelf', $script->text() );
		$this->assertStringNotContainsString( '4711', $script->text() );
	}

	public function test_no_outlook_without_a_date_to_come(): void {
		$claims = array( self::claim( 1, 'Der Gemeinderat in Linz hat am 12. April 2025 getagt.', 'multiple', array( 11 => 'stuetzt', 12 => 'stuetzt' ) ) ); // phpcs:ignore WordPress.Arrays
		$ai     = $this->ai();
		$script = $this->write( 'theme', $ai, $claims );
		$this->assertSame( '', trim( self::text( $script, 'outlook' ) ) );
		$this->assertStringNotContainsString( 'outlook', implode( '', array_column( $ai->requests, 'system' ) ) );
	}

	public function test_a_language_without_phrases_gets_no_script(): void {
		$script = $this->write( 'talk', $this->ai(), null, array( 'language' => 'fi' ) );
		$this->assertSame( Script::EMPTY, $script->status );
		$this->assertContains( 'type_language', array_column( $script->notes, 'note' ) );
	}

	public function test_roles_count_for_the_hash_and_are_stored(): void {
		$script = $this->write( 'talk', $this->ai() );
		$stored = Script::from_array( json_decode( (string) json_encode( $script->to_array() ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertSame( $script->hash(), $stored->hash() );
		$this->assertSame( array_column( $script->segments, 'role' ), array_column( $stored->segments, 'role' ) );
		$data = $script->to_array();
		unset( $data['segments'][1]['role'] );
		$this->assertNotSame( $script->hash(), Script::from_array( $data )->hash() );
	}
}
