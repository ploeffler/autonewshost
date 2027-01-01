<?php
/**
 * Tests for the text of a saying block and for names in a text.
 *
 * @package Autonewshost
 */

use Autonewshost\Saying\Dict;
use Autonewshost\Saying\Names;
use Autonewshost\Saying\Saying;
use Autonewshost\Saying\Speech;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class SpeechTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_a_farm_rule_is_announced_as_custom_not_as_a_weather_report(): void {
		$saying = new Saying( 1, 'Regnet es im März, wird es nass.', Saying::KIND_BAUERNREGEL );
		$block  = Speech::block( $saying, false );
		$this->assertStringStartsWith( 'Eine Bauernregel, also Brauchtum und keine Wettervorhersage:', $block );
		$this->assertStringContainsString( 'Regnet es im März, wird es nass.', $block );
	}

	public function test_a_saying_of_a_model_names_the_model_in_the_block(): void {
		$saying = new Saying( 1, 'Wer heute schweigt, hört morgen zu.', Saying::KIND_AI, 'de' );
		$this->assertStringStartsWith( 'Von einer KI geschrieben:', Speech::block( $saying, false ) );
	}

	public function test_a_dialect_saying_is_announced_as_fun(): void {
		$saying = new Saying( 1, 'Du bist a Grammatik-Hobler.', Saying::KIND_INSULT );
		$this->assertStringStartsWith( 'Mundart, zum Spaß:', Speech::block( $saying, false ) );
	}

	public function test_the_explanation_comes_only_when_it_is_wanted(): void {
		$saying = new Saying( 1, 'Der frühe Vogel fängt den Wurm.', Saying::KIND_PROVERB, 'de', '', '', 'list', '', 'Es geht um den frühen Anfang.' );
		$this->assertStringNotContainsString( 'frühen Anfang', Speech::block( $saying, false ) );
		$this->assertStringContainsString( 'Es geht um den frühen Anfang.', Speech::block( $saying, true ) );
	}

	public function test_an_empty_explanation_adds_no_sentence(): void {
		$saying = new Saying( 1, 'Der frühe Vogel fängt den Wurm.', Saying::KIND_PROVERB );
		$this->assertSame( 1, substr_count( Speech::block( $saying, true ), '.' ) );
	}

	public function test_two_imports_of_one_text_are_the_same_saying(): void {
		$first  = new Saying( 0, '  Der frühe Vogel  fängt den Wurm ' );
		$second = new Saying( 0, 'der frühe vogel fängt den wurm.' );
		$this->assertSame( $first->hash(), $second->hash() );
	}

	public function test_a_text_with_a_name_of_a_person_is_found(): void {
		foreach ( array( 'Konfuzius sagte: Der Weg ist das Ziel.', 'Laut Meister Eckhart zählt der Anfang.', 'Ein kluger Satz – Seneca.', 'Konfuzius: Der Weg ist das Ziel.' ) as $text ) {
			$this->assertNotEmpty( Names::found( $text ), $text );
			$this->assertFalse( Names::none( $text ), $text );
		}
	}

	public function test_a_saying_without_a_person_passes_the_name_check(): void {
		foreach ( array( 'Der frühe Vogel fängt den Wurm.', 'Regnet es im März, wird es nass.', 'Morgenstund hat Gold im Mund.', 'Wer im Winter schwitzt, friert im Sommer.' ) as $text ) {
			$this->assertSame( array(), Names::found( $text ), $text );
		}
	}

	public function test_common_capitalised_words_are_no_names(): void {
		$this->assertTrue( Names::none( 'Im Januar viel Regen bringt Segen.' ) );
		$this->assertTrue( Names::none( 'Der Mond nimmt zu.' ) );
	}

	public function test_a_sentence_gets_its_closing_period_once(): void {
		$this->assertSame( 'Ein Satz.', Dict::sentence( 'Ein Satz' ) );
		$this->assertSame( 'Ein Satz!', Dict::sentence( 'Ein Satz!' ) );
		$this->assertSame( '', Dict::sentence( '  ' ) );
	}
}
