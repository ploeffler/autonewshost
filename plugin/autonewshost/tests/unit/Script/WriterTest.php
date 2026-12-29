<?php
/**
 * Tests for the script writer.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Script;

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\GatewayException;
use Autonewshost\Ai\LimitReached;
use Autonewshost\Ai\Request;
use Autonewshost\Ai\Unavailable;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Script\Script;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Item;
use Autonewshost\Selection\Selection;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WriterTest extends TestCase {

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

	public static function samples(): array {
		$rows  = require __DIR__ . '/samples.php';
		$cases = array();
		foreach ( $rows as $i => $row ) {
			$cases[ $row[0] . ' ' . $i ] = $row;
		}
		return $cases;
	}

	private function writer( array $events, FakeAi $ai, array $claims = array(), array $sources = array(), array $style = array() ): Writer {
		return new Writer( new ArrayEventSource( $events, $claims, $sources ), $ai, static fn(): array => $style );
	}

	private function selection( array $events, array $extra = array() ): Selection {
		return new Selection(
			array_map(
				static fn( Event $e ): Item => new Item(
					$e,
					'',
					30,
					$extra['breaking'] ?? false,
					$extra['update'] ?? false,
					$extra['blocked_source_ids'] ?? array()
				),
				$events
			)
		);
	}

	private function show( array $data = array() ): array {
		return $data + array(
			'id'          => 7,
			'newsroom_id' => 1,
			'format'      => 'short',
			'language'    => 'de',
			'approval'    => 'auto_rules',
		);
	}

	private function event( array $data = array() ): Event {
		$data += array(
			'id'       => 1,
			'title'    => 'Brand in Graz',
			'summary'  => 'In Graz brannte am 12.03. eine Lagerhalle. 3 Menschen wurden verletzt.',
			'rating'   => 'multiple',
			'language' => 'de',
		);
		return new Event( ...$data );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @dataProvider samples
	 */
	#[DataProvider( 'samples' )]
	public function test_samples_become_speakable_text( string $language, string $title, string $summary ): void {
		$event  = $this->event(
			array(
				'title'    => $title,
				'summary'  => $summary,
				'language' => $language,
			)
		);
		$ai     = new FakeAi( array( 'text' => $summary ) );
		$script = $this->writer( array( $event ), $ai )->write( $this->selection( array( $event ) ), $this->show( array( 'language' => $language ) ) );

		$this->assertSame( Script::READY, $script->status );
		$this->assertSame( array(), $script->notes, 'The faithful wording passes the guard.' );
		$this->assertDoesNotMatchRegularExpression( '#[()\[\]{}<>%€$§&\d]|https?:|www\.#u', $script->text() );
		Gate::assert( $script->payload() );
	}

	public function test_twenty_samples_in_two_languages(): void {
		$rows = require __DIR__ . '/samples.php';
		$this->assertCount( 20, $rows );
		$this->assertSame( array( 'de', 'en' ), array_values( array_unique( array_column( $rows, 0 ) ) ) );
	}

	public function test_structure_of_an_episode(): void {
		$events  = array(
			$this->event(),
			$this->event(
				array(
					'id'      => 2,
					'title'   => 'Neue Brücke in Linz',
					'rating'  => 'official',
					'summary' => 'In Linz wurde eine neue Brücke eröffnet.',
				)
			),
		);
		$sources = array(
			1 => array( new SourceRef( 11, 'kurier.at' ), new SourceRef( 12, 'APA' ), new SourceRef( 13, 'Gesperrt' ) ),
			2 => array( new SourceRef( 21, 'ORF' ), new SourceRef( 22, 'Land Oberösterreich', secured: true ) ),
		);
		$style   = array(
			'station_name' => 'Radio Beispiel',
			'greeting'     => 'Servus',
			'sign_off'     => 'Bis morgen',
		);
		$ai      = new FakeAi( static fn( Request $r ): array => array( 'text' => str_contains( $r->prompt, 'Brücke' ) ? 'In Linz wurde eine neue Brücke eröffnet.' : 'In Graz brannte eine Lagerhalle.' ) );
		$script  = $this->writer( $events, $ai, array(), $sources, $style )->write( $this->selection( $events, array( 'blocked_source_ids' => array( 13 ) ) ), $this->show( array( 'format' => 'main' ) ) );

		$this->assertSame( array( 'intro', 'headlines', 'story', 'story', 'outro' ), array_column( $script->to_array()['segments'], 'type' ) );
		$this->assertSame( 'Servus. Hier ist Radio Beispiel. Automatisch erstellt und freigegeben, mit KI-Unterstützung.', $script->segments[0]->text );
		$this->assertSame( 'In Graz brannte eine Lagerhalle. Berichtet wird das laut kurier und APA. Mehrere voneinander unabhängige Quellen berichten das.', $script->segments[2]->text );
		$this->assertStringContainsString( 'laut Land Oberösterreich und ORF.', $script->segments[3]->text );
		$this->assertStringContainsString( 'amtlich bestätigt', $script->segments[3]->text );
		$this->assertStringNotContainsString( 'Gesperrt', $script->text() );
		$this->assertStringEndsWith( 'Bis morgen.', $script->text() );
		$this->assertSame( 7, $ai->requests[0]->show_id );
	}

	public function test_breaking_format_starts_with_alert_and_disclosure(): void {
		$event  = $this->event();
		$ai     = new FakeAi( array( 'text' => 'In Graz brannte eine Lagerhalle.' ) );
		$script = $this->writer( array( $event ), $ai )->write(
			$this->selection( array( $event ), array( 'breaking' => true ) ),
			$this->show(
				array(
					'format'   => 'breaking',
					'approval' => 'human_required',
				)
			)
		);

		$this->assertSame( 'Eilmeldung. Automatisch erstellt mit KI-Unterstützung.', $script->segments[0]->text );
		$this->assertStringStartsWith( 'In Graz', $script->segments[1]->text );
	}

	public function test_invented_number_and_name_are_retried_with_correction(): void {
		$event  = $this->event();
		$ai     = new FakeAi(
			array( 'text' => 'In Graz wurden 17 Menschen verletzt, sagte Huber.' ),
			array( 'text' => 'In Graz wurden drei Menschen verletzt.' )
		);
		$script = $this->writer( array( $event ), $ai )->write( $this->selection( array( $event ) ), $this->show() );

		$this->assertCount( 2, $ai->requests );
		$this->assertStringContainsString( 'siebzehn', $ai->requests[1]->prompt );
		$this->assertStringContainsString( 'Huber', $ai->requests[1]->prompt );
		$this->assertStringNotContainsString( 'Huber', $script->text() );
		$this->assertSame( 'ai', $script->segments[1]->origin );
	}

	public function test_repeatedly_invented_facts_give_the_wording_of_the_material(): void {
		$event  = $this->event();
		$ai     = new FakeAi( array( 'text' => 'In Wien wurden 40 Menschen verletzt.' ) );
		$script = $this->writer( array( $event ), $ai )->write( $this->selection( array( $event ) ), $this->show() );

		$this->assertCount( 2, $ai->requests );
		$this->assertSame( 'source', $script->segments[1]->origin );
		$this->assertStringNotContainsString( 'Wien', $script->text() );
		$this->assertStringNotContainsString( 'vierzig', $script->text() );
		$this->assertStringContainsString( 'am zwölften März eine Lagerhalle. drei Menschen', $script->text() );
	}

	public function test_story_without_text_in_the_show_language_is_left_out(): void {
		$event  = $this->event();
		$ai     = new FakeAi( new GatewayException( 'too long' ) );
		$script = $this->writer( array( $event ), $ai )->write( $this->selection( array( $event ) ), $this->show( array( 'language' => 'en' ) ) );

		$this->assertSame( Script::EMPTY, $script->status );
		$this->assertSame( 1, $script->skipped[0]['event_id'] );
		$this->assertSame( '', $script->hash() );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @dataProvider waiting_errors
	 */
	#[DataProvider( 'waiting_errors' )]
	public function test_limit_and_missing_access_mean_waiting( GatewayException $error ): void {
		$event  = $this->event();
		$script = $this->writer( array( $event ), new FakeAi( $error ) )->write( $this->selection( array( $event ) ), $this->show() );

		$this->assertSame( Script::WAITING, $script->status );
		$this->assertSame( array(), $script->segments );
		$this->assertSame( '', $script->hash() );
	}

	public static function waiting_errors(): array {
		return array(
			'limit'       => array( new LimitReached( 'limit' ) ),
			'unavailable' => array( new Unavailable( 'none' ) ),
		);
	}

	public function test_disputed_and_blocked_claims_are_not_given_to_the_ai(): void {
		$event  = $this->event();
		$claims = array(
			1 => array(
				new Claim( 1, 1, text: 'Die Halle brannte.', rating: 'multiple' ),
				new Claim( 2, 1, text: 'Umstrittene Zahl.', rating: 'contradictory' ),
				new Claim(
					3,
					1,
					text: 'Nur gesperrt belegt.',
					rating: 'single',
					evidence: array(
						array(
							'source_id' => 13,
							'stance'    => 'supports',
							'quote'     => 'x',
						),
					)
				),
			),
		);
		$ai     = new FakeAi( array( 'text' => 'Die Halle brannte.' ) );
		$this->writer( array( $event ), $ai, $claims )->write( $this->selection( array( $event ), array( 'blocked_source_ids' => array( 13 ) ) ), $this->show() );

		$this->assertStringContainsString( 'Die Halle brannte.', $ai->requests[0]->prompt );
		$this->assertStringNotContainsString( 'Umstrittene', $ai->requests[0]->prompt );
		$this->assertStringNotContainsString( 'gesperrt', $ai->requests[0]->prompt );
	}

	public function test_claims_judged_false_are_never_read(): void {
		$event  = $this->event();
		$false  = new Claim( 1, 1, text: '3 Menschen wurden verletzt.', rating: 'multiple', editorial_verdict: 'falsch' );
		$claims = array( 1 => array( $false, new Claim( 2, 1, text: 'Eine Lagerhalle brannte.', rating: 'multiple' ) ) );
		$ai     = new FakeAi( array( 'text' => 'In Graz wurden 3 Menschen verletzt.' ) );
		$script = $this->writer( array( $event ), $ai, $claims )->write( $this->selection( array( $event ) ), $this->show() );

		$this->assertStringNotContainsString( 'verletzt', $ai->requests[0]->prompt );
		$this->assertStringNotContainsString( 'verletzt', $script->text() );
		$this->assertStringContainsString( 'Eine Lagerhalle brannte.', $script->text() );
	}

	public function test_story_with_only_false_claims_is_left_out(): void {
		$event  = $this->event();
		$claims = array( 1 => array( new Claim( 1, 1, text: 'Falsch.', editorial_verdict: 'falsch' ) ) );
		$ai     = new FakeAi( array( 'text' => 'Falsch.' ) );
		$script = $this->writer( array( $event ), $ai, $claims )->write( $this->selection( array( $event ) ), $this->show() );

		$this->assertSame( Script::EMPTY, $script->status );
		$this->assertSame( 'claims_rejected', $script->skipped[0]['reason'] );
		$this->assertSame( array(), $ai->requests );
	}

	public function test_hash_and_stored_form(): void {
		$event = $this->event();
		$write = fn( string $text ): Script => $this->writer( array( $event ), new FakeAi( array( 'text' => $text ) ) )->write( $this->selection( array( $event ) ), $this->show() );
		$first = $write( 'In Graz brannte eine Lagerhalle.' );

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $first->hash() );
		$this->assertSame( $first->hash(), $write( 'In Graz brannte eine Lagerhalle.' )->hash() );
		$this->assertNotSame( $first->hash(), $write( 'Eine Lagerhalle brannte in Graz.' )->hash() );
		$this->assertSame( $first->to_array(), Script::from_array( $first->to_array() )->to_array() );
	}

	public function test_two_presenters_take_turns_story_by_story(): void {
		$events = array_map(
			fn( int $id ): Event => $this->event(
				array(
					'id'    => $id,
					'title' => "Brand in Graz $id",
				)
			),
			array( 1, 2, 3 )
		);
		$write  = fn( array $extra ): Script => $this->writer( $events, new FakeAi( array( 'text' => 'In Graz brannte eine Lagerhalle.' ) ) )
			->write( $this->selection( $events ), $this->show( $extra + array( 'format' => 'main' ) ) );
		$one    = $write( array() );
		$two    = $write( array( 'speakers' => array( 8, 5 ) ) );

		$this->assertSame( array( 'intro', 'headlines', 'story', 'story', 'story', 'outro' ), array_column( $two->segments, 'type' ) );
		$this->assertSame( array( 8, 8, 8, 5, 8, 8 ), array_column( $two->segments, 'speaker' ) );
		$this->assertSame( array( 8, 5 ), $two->speakers() );
		// No words are added for the change of the speaker.
		$this->assertSame( $one->text(), $two->text() );
		$this->assertNotSame( $one->hash(), $two->hash() );
		$this->assertNotSame( $two->hash(), $write( array( 'speakers' => array( 5, 8 ) ) )->hash() );
		$this->assertSame( $two->to_array(), Script::from_array( $two->to_array() )->to_array() );
		$this->assertSame( $one->to_array(), $write( array( 'speakers' => array( 8 ) ) )->to_array() );
		$this->assertSame( array(), $one->speakers() );
	}

	/**
	 * Hash and stored form as version 1.1 wrote them.
	 */
	public function test_a_script_with_one_presenter_is_the_same_as_in_1_1(): void {
		$events = array(
			$this->event(),
			$this->event(
				array(
					'id'      => 2,
					'title'   => 'Neue Brücke in Linz',
					'summary' => 'In Linz wurde eine neue Brücke eröffnet.',
				)
			),
		);
		$ai     = new FakeAi( static fn( Request $r ): array => array( 'text' => str_contains( $r->prompt, 'Brücke' ) ? 'In Linz wurde eine neue Brücke eröffnet.' : 'In Graz brannte eine Lagerhalle.' ) );
		$script = $this->writer( $events, $ai )->write( $this->selection( $events ), $this->show( array( 'format' => 'main' ) ) );

		$this->assertSame( '50402e3a011989446eb4c1b0d17bdaadfee00edc8471989ae747a8b5ae831bf3', $script->hash() );
		$this->assertSame( 'eee78c88a0dc0dba24ebd71e9c5fe9bd72df2e33bca67759217a60eef69d452e', hash( 'sha256', serialize( $script->to_array() ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public function test_a_french_show_uses_french_phrases_and_an_english_disclosure(): void {
		$event  = new Event( 1, 'Un pont ouvre', 'Un pont ouvre', 'La ville ouvre un pont.', 'checked', 'single', language: 'fr', post_id: 5 );
		$ai     = new FakeAi( array( 'text' => 'La ville ouvre un pont.' ) );
		$script = $this->writer( array( $event ), $ai )->write( $this->selection( array( $event ) ), $this->show( array( 'language' => 'fr_FR' ) ) );

		$this->assertSame( Script::READY, $script->status );
		$this->assertSame( 'fr', $script->language );
		$this->assertStringContainsString( 'Bonjour.', $script->text() );
		$this->assertStringContainsString( 'une seule source', $script->text() );
		$this->assertStringContainsString( 'with AI assistance', $script->text() );
		$this->assertStringContainsString( 'French', $ai->requests[0]->system );
		Gate::assert( $script->payload() );
	}

	public function test_the_neutral_profile_runs_and_leaves_out_what_it_cannot_warn_about(): void {
		$told   = new Event( 1, 'Nova ponto', 'Nova ponto', 'La urbo malfermas ponton.', 'checked', 'multiple', language: 'eo', post_id: 5 );
		$unsure = new Event( 2, 'Dua afero', 'Dua afero', 'Io okazis.', 'checked', 'single', language: 'eo', post_id: 6 );
		$ai     = new FakeAi( array( 'text' => 'La urbo malfermas ponton.' ) );
		$script = $this->writer( array( $told, $unsure ), $ai )->write(
			$this->selection( array( $told, $unsure ) ),
			$this->show(
				array(
					'language' => 'eo',
					'format'   => 'main',
				)
			)
		);

		$this->assertSame( Script::READY, $script->status );
		$this->assertSame(
			array(
				array(
					'event_id' => 2,
					'reason'   => 'no_warning_in_language',
				),
			),
			$script->skipped
		);
		foreach ( $script->segments as $segment ) {
			$this->assertNotSame( '', $segment->text );
		}
		$this->assertStringNotContainsString( 'Guten Tag', $script->text() );
		Gate::assert( $script->payload() );
	}
}
