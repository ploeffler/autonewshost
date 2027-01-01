<?php
/**
 * Scripts of discussions.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Script;

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;
use Autonewshost\Script\Discussion;
use Autonewshost\Script\Editor;
use Autonewshost\Script\Phrases;
use Autonewshost\Script\Positions;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DiscussionTest extends TestCase {

	private const VIRTUAL = 'Alle Personen in dieser Diskussion sind virtuell. Das Gespräch wurde von einer KI erstellt.';

	private const COSTS = 'Die Stadtbahn wird teurer als geplant.';
	private const BUSES = 'Die Stadtbahn ersetzt mehrere Buslinien.';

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
	 * A claim with what media say about it: report => stance and quote.
	 */
	private static function claim( string $text, string $rating, array $evidence, string $verdict = '' ): Claim {
		$rows = array();
		foreach ( $evidence as $source => list( $stance, $quote ) ) {
			$rows[] = array(
				'source_id' => $source,
				'stance'    => $stance,
				'quote'     => $quote,
			);
		}
		// Claims of the newsdesk have no id.
		return new Claim( 0, 1, text: $text, rating: $rating, evidence: $rows, editorial_verdict: $verdict );
	}

	private static function vote(): Claim {
		$text = 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.';
		return self::claim( $text, 'multiple', array( 11 => array( 'stuetzt', $text ), 12 => array( 'stuetzt', $text ) ) ); // phpcs:ignore WordPress.Arrays
	}

	private static function costs( bool $third = true, string $rating = 'contradictory', string $verdict = '' ): Claim {
		return self::claim(
			self::COSTS,
			$rating,
			array(
				11 => array( 'stuetzt', 'Die Kosten steigen laut Rathaus auf 900 Millionen Euro.' ),
				12 => array( 'widerspricht', 'Der Kostenrahmen von 700 Millionen Euro wird eingehalten.' ),
			) + ( $third ? array( 13 => array( 'teilweise', 'Nur die Tunnelstrecke wird teurer.' ) ) : array() ),
			$verdict
		);
	}

	private static function buses(): Claim {
		return self::claim(
			self::BUSES,
			'contradictory',
			array(
				12 => array( 'stuetzt', 'Vier Buslinien entfallen.' ),
				13 => array( 'widerspricht', 'Alle Buslinien bleiben bestehen.' ),
			)
		);
	}

	private static function open(): Claim {
		return self::claim( 'Die ersten Züge kommen aus Wien.', 'single', array( 11 => array( 'stuetzt', 'Die ersten Züge kommen aus Wien.' ) ) );
	}

	private static function source( array $claims, array $event = array() ): ArrayEventSource {
		return new ArrayEventSource(
			array(
				new Event(
					...$event + array(
						'id'       => 1,
						'title'    => 'Linz beschließt die neue Stadtbahn',
						'summary'  => 'Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.',
						'rating'   => 'contradictory',
						'language' => 'de',
					)
				),
			),
			array( 1 => $claims ),
			array( 1 => array( new SourceRef( 11, 'Kurier' ), new SourceRef( 12, 'APA' ), new SourceRef( 13, 'Landesfunk' ) ) )
		);
	}

	private static function show( int $people, array $change = array() ): array {
		return $change + array(
			'id'          => 7,
			'newsroom_id' => 1,
			'format'      => 'discussion',
			'language'    => 'de',
			'approval'    => 'human_required',
			'at'          => gmmktime( 10, 0, 0, 12, 29, 2026 ),
			'speakers'    => array_slice( array( 5, 6, 7, 8 ), 0, $people ),
		);
	}

	private static function write( FakeAi $ai, array $claims, int $people = 3, array $show = array(), array $event = array() ): Script {
		$source = self::source( $claims, $event );
		$writer = new Writer( $source, $ai, static fn(): array => array(), static fn(): string => 'Always shouts.' );
		return $writer->write( new Selection( array( new Item( $source->event( 1 ), '', 60, false, false, array() ) ) ), self::show( $people, $show ) );
	}

	/**
	 * Words both disputed claims. $change replaces or, with null, removes parts for the costs.
	 */
	private static function ai( array $change = array() ): FakeAi {
		return new FakeAi(
			static function ( Request $r ) use ( $change ): array {
				$answers = str_contains( $r->prompt, 'Buslinien' )
					? array(
						'question' => 'Was wird aus den Buslinien?',
						'for'      => 'Vier Buslinien sollen demnach entfallen.',
						'against'  => 'Demnach bleiben alle Buslinien bestehen.',
					)
					: array_filter(
						$change + array(
							'question' => 'Wie viel kostet die Stadtbahn?',
							'for'      => 'Die Kosten steigen demnach auf 900 Millionen Euro.',
							'against'  => 'Der Kostenrahmen von 700 Millionen Euro soll halten.',
							'partly'   => 'Teurer wird demnach nur die Tunnelstrecke.',
						),
						'is_string'
					);
				return array_intersect_key( $answers, $r->schema['properties'] + $change );
			}
		);
	}

	private static function failing(): FakeAi {
		return new FakeAi( static fn(): array => array() );
	}

	/**
	 * Role and speaker of each block.
	 *
	 * @return string[]
	 */
	private static function order( Script $script ): array {
		return array_map( static fn( Segment $s ): string => trim( ( $s->role ?: $s->type ) . ' ' . $s->speaker ), $script->segments );
	}

	/**
	 * Texts of the blocks with a role.
	 *
	 * @return string[]
	 */
	private static function texts( Script $script, string $role ): array {
		return array_values( array_column( array_filter( $script->segments, static fn( Segment $s ): bool => $role === $s->role ), 'text' ) );
	}

	public function test_three_people_discuss_two_claims(): void {
		$ai     = self::ai();
		$script = self::write( $ai, array( self::vote(), self::costs( false ), self::buses(), self::open() ) );
		$this->assertSame( Script::READY, $script->status );
		$this->assertTrue( $script->is_talk() );
		$this->assertTrue( $script->is_discussion() );
		$this->assertSame( array(), $script->notes );
		// The APA keeps its voice in the second round, where it speaks first.
		$this->assertSame( array( 'intro 5', 'facts 5', 'round 5', 'position 6', 'position 7', 'round 5', 'position 7', 'position 6', 'summary 5', 'outro 5' ), self::order( $script ) );

		$facts = self::texts( $script, 'facts' )[0];
		$this->assertStringContainsString( 'Belegt ist: Der Gemeinderat in Linz hat die neue Stadtbahn beschlossen.', $facts );
		$this->assertStringContainsString( 'Die Quellen widersprechen einander.', $facts );
		$this->assertStringNotContainsString( 'teurer', $facts );

		$this->assertStringContainsString( 'Umstritten ist diese Aussage: ' . self::COSTS . ' Wie viel kostet die Stadtbahn?', self::texts( $script, 'round' )[0] );
		$positions = self::texts( $script, 'position' );
		$this->assertStringStartsWith( 'Laut Kurier trifft diese Aussage zu. Die Kosten steigen demnach auf neunhundert Millionen Euro.', $positions[0] );
		$this->assertMatchesRegularExpression( '/^Laut .+ trifft diese Aussage nicht zu\. Der Kostenrahmen von siebenhundert Millionen/', $positions[1] );

		$summary = self::texts( $script, 'summary' )[0];
		foreach ( array( 'Belegt ist:', 'Umstritten ist diese Aussage: ' . self::COSTS, 'Bestätigt wird sie von Kurier.', 'Widersprochen wird ihr von Landesfunk.', 'Bisher nur aus einer Quelle stammt diese Aussage: Die ersten Züge' ) as $part ) {
			$this->assertStringContainsString( $part, $summary );
		}
		foreach ( $script->segments as $segment ) {
			$this->assertGreaterThanOrEqual( 2, preg_match_all( '/[.!?](\s|$)/', $segment->text ), $segment->text );
		}
		// One request for each claim, without the style of one of the people.
		$this->assertCount( 2, $ai->requests );
		$this->assertStringNotContainsString( 'Always shouts', $ai->requests[0]->system . $ai->requests[0]->prompt );
	}

	public function test_four_people_take_three_positions(): void {
		$script = self::write( self::ai(), array( self::vote(), self::costs() ), 4 );
		// The only disputed claim gets a second round about the evidence.
		$this->assertSame( array( 'intro 5', 'facts 5', 'round 5', 'position 6', 'position 7', 'position 8', 'round 5', 'position 6', 'position 7', 'position 8', 'summary 5', 'outro 5' ), self::order( $script ) );
		$positions = self::texts( $script, 'position' );
		$this->assertSame( 'Laut Kurier trifft diese Aussage zu. Die Berichterstattung dort bestätigt sie.', $positions[0] );
		$this->assertSame( 'Laut Landesfunk stützt sich diese Sicht auf Folgendes. Teurer wird demnach nur die Tunnelstrecke.', $positions[5] );
	}

	public function test_no_third_position_is_invented(): void {
		$script = self::write( self::ai(), array( self::costs( false ) ), 4 );
		$this->assertSame( array( 5, 6, 7 ), $script->speakers() );
		// And the third position is named even if nobody is there to take it.
		$script = self::write( self::ai(), array( self::costs() ), 3 );
		$this->assertSame( array( 5, 6, 7 ), $script->speakers() );
		$this->assertStringContainsString( 'Nur teilweise bestätigt wird sie von Landesfunk.', self::texts( $script, 'summary' )[0] );
	}

	public function test_every_block_keeps_its_claims(): void {
		$script = self::write( self::ai(), array( self::vote(), self::costs(), self::open() ) );
		$vote   = Segment::claim_key( self::vote() );
		$costs  = Segment::claim_key( self::costs() );
		$open   = Segment::claim_key( self::open() );
		foreach ( $script->segments as $segment ) {
			$expected = match ( $segment->role ) {
				'facts'   => array( $vote ),
				'summary' => array( $vote, $costs, $open ),
				''        => array(),
				default   => array( $costs ),
			};
			$this->assertSame( $expected, $segment->claims, $segment->role );
		}
		$data   = $script->to_array();
		$stored = Script::from_array( json_decode( (string) json_encode( $data ), true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertSame( $script->hash(), $stored->hash() );
		$this->assertEquals( $script->segments, $stored->segments );
		$data['segments'][2]['claims'] = array( $vote );
		$this->assertNotSame( $script->hash(), Script::from_array( $data )->hash() );
		$this->assertSame( $segment->claims, $segment->reworded( 'Anders.', 'person' )->claims );
	}

	public static function invented(): array {
		return array(
			'number'                => array( 'for', 'Die Kosten steigen auf 4711 Millionen Euro.' ),
			'name'                  => array( 'for', 'Das sagt Bürgermeister Huber.' ),
			'number of other side'  => array( 'for', 'Es bleibt bei 700 Millionen Euro.' ),
			'first person'          => array( 'against', 'Ich halte den Kostenrahmen von 700 Millionen Euro für sicher.' ),
			'first person, several' => array( 'against', 'Unser Kostenrahmen von 700 Millionen Euro soll halten.' ),
			'empty'                 => array( 'partly', '' ),
			'missing'               => array( 'partly', null ),
			'question'              => array( 'question', 'Die Kosten steigen.' ),
			'invented position'     => array( 'neutral', 'Die Stadtbahn ist schön.' ),
		);
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @dataProvider invented
	 */
	#[DataProvider( 'invented' )]
	public function test_what_the_sources_do_not_say_is_rejected( string $part, ?string $text ): void {
		$ai     = self::ai( array( $part => $text ) );
		$script = self::write( $ai, array( self::costs(), self::buses() ), 4 );
		$this->assertSame( Script::READY, $script->status );
		$this->assertStringContainsString( 'rejected: ', $script->notes[0]['note'] );
		$this->assertStringContainsString( 'Your last answer was rejected', implode( '', array_column( $ai->requests, 'prompt' ) ) );
		$spoken = $script->text();
		foreach ( array( 'viertausend', 'Huber', 'bei siebenhundert', 'Ich halte', 'Unser Kostenrahmen', 'schön' ) as $wrong ) {
			$this->assertStringNotContainsString( $wrong, $spoken );
		}
		$read = array(
			'for'      => 'Laut Kurier trifft diese Aussage zu. Wörtlich heißt es dort: Die Kosten steigen laut Rathaus auf neunhundert Millionen Euro.',
			'against'  => 'trifft diese Aussage nicht zu. Wörtlich heißt es dort: Der Kostenrahmen von siebenhundert Millionen Euro wird eingehalten.',
			'partly'   => 'Laut Landesfunk trifft diese Aussage nur zum Teil zu. Wörtlich heißt es dort: Nur die Tunnelstrecke wird teurer.',
			'question' => self::COSTS . ' Was sagen die Quellen dazu?',
			'neutral'  => 'Teurer wird demnach nur die Tunnelstrecke.',
		);
		$this->assertStringContainsString( $read[ $part ], $spoken );
	}

	public function test_without_an_answer_the_sources_are_read_word_for_word(): void {
		$script = self::write( self::failing(), array( self::vote(), self::costs() ), 4 );
		$this->assertSame( Script::READY, $script->status );
		$this->assertSame( array( Segment::ORIGIN_SOURCE ), array_values( array_unique( array_column( array_filter( $script->segments, static fn( Segment $s ): bool => 'story' === $s->type ), 'origin' ) ) ) );
		$this->assertStringContainsString( 'Wörtlich heißt es dort: Nur die Tunnelstrecke wird teurer.', $script->text() );
	}

	public function test_without_words_for_the_evidence_the_story_is_left_out(): void {
		$claim  = self::claim( self::COSTS, 'contradictory', array( 11 => array( 'stuetzt', 'Wir zahlen mehr.' ), 12 => array( 'widerspricht', 'Unsere Kosten bleiben gleich.' ) ) ); // phpcs:ignore WordPress.Arrays
		$script = self::write( self::failing(), array( $claim ) );
		$this->assertSame( Script::EMPTY, $script->status );
		$this->assertSame( 'no_text_in_language', $script->skipped[0]['reason'] );
	}

	public static function no_topic(): array {
		$text = self::COSTS;
		return array(
			'nobody contradicts'  => array( self::vote() ),
			'official'            => array( self::costs( true, 'official' ) ),
			'several media'       => array( self::costs( true, 'multiple' ) ),
			'judged false'        => array( self::costs( true, 'contradictory', 'falsch' ) ),
			'judged right'        => array( self::costs( true, 'contradictory', 'richtig' ) ),
			'side without quote'  => array( self::claim( $text, 'contradictory', array( 11 => array( 'stuetzt', $text ), 12 => array( 'widerspricht', ' ' ) ) ) ), // phpcs:ignore WordPress.Arrays
			'side without report' => array( self::claim( $text, 'contradictory', array( 11 => array( 'stuetzt', $text ), 99 => array( 'widerspricht', 'Nein.' ) ) ) ), // phpcs:ignore WordPress.Arrays
			'nobody confirms'     => array( self::claim( $text, 'contradictory', array( 11 => array( 'teilweise', $text ), 12 => array( 'widerspricht', 'Nein.' ) ) ) ), // phpcs:ignore WordPress.Arrays
			'not about the claim' => array( self::claim( $text, 'single', array( 11 => array( 'stuetzt', $text ), 12 => array( 'erwaehnt', 'Es geht um Geld.' ) ) ) ), // phpcs:ignore WordPress.Arrays
		);
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @dataProvider no_topic
	 */
	#[DataProvider( 'no_topic' )]
	public function test_no_topic_without_two_positions( Claim $claim ): void {
		$this->assertSame( array(), Positions::of( array( $claim ), self::source( array() )->sources( 1 ) ) );
		$this->assertSame( Script::EMPTY, self::write( self::ai(), array( $claim, self::open() ) )->status );
	}

	public function test_a_partial_position_is_enough(): void {
		$claim  = self::claim( self::COSTS, 'single', array( 11 => array( 'stuetzt', 'Alles wird teurer.' ), 13 => array( 'teilweise', 'Nur die Tunnelstrecke wird teurer.' ) ) ); // phpcs:ignore WordPress.Arrays
		$topics = Positions::of( array( $claim, self::costs() ), self::source( array() )->sources( 1 ) );
		$this->assertSame( array( 'for', 'partly' ), array_keys( $topics[1]['sides'] ) );
		$this->assertArrayHasKey( 'against', $topics[0]['sides'], 'Contradicted claims come first.' );
		$this->assertStringContainsString( 'Nur zum Teil gemeinsam berichtet wird diese Aussage', self::write( self::ai(), array( $claim ), 3, array(), array( 'rating' => 'single' ) )->text() );
	}

	public function test_two_people_are_too_few(): void {
		$script = self::write( self::ai(), array( self::costs() ), 2 );
		$this->assertSame( 'too_few_speakers', $script->skipped[0]['reason'] );
	}

	public function test_claims_in_another_language_are_not_read(): void {
		$script = self::write( self::ai(), array( self::costs() ), 3, array(), array( 'language' => 'en' ) );
		$this->assertSame( 'no_text_in_language', $script->skipped[0]['reason'] );
	}

	public function test_both_ends_say_that_everybody_is_virtual_and_editing_keeps_it(): void {
		$script = self::write( self::ai(), array( self::costs() ) );
		foreach ( array( 0, array_key_last( $script->segments ) ) as $index ) {
			$this->assertStringContainsString( self::VIRTUAL, $script->segments[ $index ]->text );
			$this->assertStringEndsWith( self::VIRTUAL, Editor::fixed( $script, $index )['disclosure'] );
			$changed = Editor::change( $script, $index, Editor::fixed( $script, $index )['disclosure'] . ' Schön, dass Sie da sind.' );
			$this->assertStringContainsString( self::VIRTUAL, $changed->segments[ $index ]->text );
			try {
				Editor::change( $script, $index, str_replace( self::VIRTUAL, '', $script->segments[ $index ]->text ) );
				$this->fail( 'The disclosure must stay.' );
			} catch ( \InvalidArgumentException $error ) {
				$this->assertStringContainsString( 'disclosure', $error->getMessage() );
			}
		}
	}

	public function test_a_position_keeps_whose_it_is(): void {
		$script  = self::write( self::ai(), array( self::costs(), self::buses() ), 4 );
		$opening = 'Laut Kurier trifft diese Aussage zu.';
		$this->assertSame( 3, array_search( 'position', array_column( $script->segments, 'role' ), true ) );
		$this->assertSame( $opening, Editor::fixed( $script, 3 )['opening'] );
		$changed = Editor::change( $script, 3, $opening . ' die Kosten steigen' );
		$this->assertSame( $opening . ' die Kosten steigen.', $changed->segments[3]->text );
		$this->assertSame( $script->segments[3]->claims, $changed->segments[3]->claims );
		$this->expectException( \InvalidArgumentException::class );
		Editor::change( $script, 3, 'Die Kosten steigen.' );
	}

	public function test_changed_blocks_are_checked_against_their_own_claims(): void {
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'get_post' )->justReturn( null );
		Functions\when( 'taxonomy_exists' )->justReturn( false );
		$claims = array( self::vote(), self::costs(), self::buses(), self::open() );
		$script = self::write( self::ai(), $claims, 4 );
		$find   = function ( string $role, string $text ) use ( $script, $claims ): array {
			$index    = array_search( $role, array_column( $script->segments, 'role' ), true );
			$segments = $script->segments;
			// The first position is the one of the Kurier on the costs.
			$start              = 'position' === $role ? 'Laut Kurier trifft diese Aussage zu. ' : '';
			$segments[ $index ] = $segments[ $index ]->reworded( $start . $text, Segment::ORIGIN_PERSON );
			return Editor::unsupported( $script->with_segments( $segments ), array( 'station_name' => 'Radio' ) + self::show( 4 ), self::source( $claims ) );
		};
		$this->assertSame( array(), $find( 'position', 'Die Kosten steigen auf 900 Millionen Euro.' ) );
		$this->assertNotSame( array(), $find( 'position', 'Es bleibt bei 700 Millionen Euro.' ), 'That is what another medium says.' );
		$this->assertSame( array( 'Ich' ), $find( 'position', 'Ich sehe die Kosten steigen.' ) );
		$this->assertSame( array( 'Züge', 'Wien' ), $find( 'round', 'Kommen die Züge aus Wien?' ), 'That is another claim.' );
		$this->assertSame( array(), $find( 'summary', 'Offen ist, ob die Züge aus Wien kommen.' ) );
		$this->assertSame( array(), $find( 'facts', 'Linz beschließt die neue Stadtbahn.' ) );
	}

	public function test_first_person_in_every_language(): void {
		foreach ( array(
			'de' => array( 'Das ist unsere Sicht.', 'Eine Mirabelle ist michelwüchsig.' ),
			'en' => array( "That is what I'm saying.", 'The US and Iran agree with Mexico.' ),
			'fr' => array( 'C’est ce que j’ai dit.', 'Le jeu est jugé montant.' ),
			'es' => array( 'Es nuestra postura.', 'El minero está misionando.' ),
			'it' => array( 'Questa è la nostra posizione.', 'Il ministro ionico è noioso.' ),
		) as $language => list( $first, $other ) ) {
			$this->assertNotSame( array(), Discussion::first_person( $first, $language ), $first );
			$this->assertSame( array(), Discussion::first_person( $other, $language ), $other );
		}
	}

	public function test_phrases_exist_in_every_language(): void {
		$german = array_keys( Phrases::texts( 'de' ) );
		foreach ( array( 'en', 'fr', 'es', 'it' ) as $language ) {
			$phrases = Phrases::texts( $language );
			$this->assertSame( array(), array_diff( $german, array_keys( $phrases ), array( 'asking', 'reporting' ) ), $language );
			foreach ( array( 'for', 'against', 'partly', 'evidence' ) as $side ) {
				$opening = sprintf( $phrases[ 'according_' . $side ], 'A und B' );
				$this->assertSame( $opening, Discussion::opening( $opening . ' Mehr dazu.', $language ) );
				$this->assertSame( array(), Discussion::first_person( $opening . ' ' . ( $phrases[ 'plain_' . $side ] ?? '' ) . ' ' . $phrases['quoted'], $language ) );
			}
		}
	}

	public function test_scenes_and_inserts(): void {
		$script = self::write( self::ai(), array( self::costs() ) );
		$scenes = array_map( static fn( Segment $s ): string => Scenes::of( $s, false, true, true, true, true ), $script->segments );
		$this->assertSame( array( 'round', 'close', 'close' ), array_slice( $scenes, 0, 3 ) );
		$this->assertSame( 'round', end( $scenes ) );
		// Every round of a discussion begins with everybody or with the leader and the person speaking,
		// never with the empty round view, and never twice the same establishing shot in a row (issue #630).
		$this->assertSame( array( 'total', '', 'pair', '', '', 'total', '', '', '', '' ), Scenes::inserts( $script->segments, Formats::load()['discussion'] ) );

		$talk = array( new Segment( 'intro', '' ), new Segment( 'story', '', role: 'question' ), new Segment( 'story', '', role: 'answer' ), new Segment( 'story', '', role: 'question' ), new Segment( 'outro', '' ) );
		$this->assertSame( array( 'total', '', '', 'talk', '' ), Scenes::inserts( $talk, Formats::load()['talk'] ) );
		foreach ( array( 'short', 'press', 'breaking' ) as $format ) {
			$this->assertSame( array( '' ), Scenes::inserts( array( new Segment( 'intro', '' ) ), Formats::load()[ $format ] ), $format );
		}
	}
}
