<?php
/**
 * Tests for the comparison of a wording with the text of Wikipedia.
 *
 * @package Autonewshost
 */

use Autonewshost\OnThisDay\Similarity;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class SimilarityTest extends TestCase {

	protected function setUp(): void {
			parent::setUp();
			Monkey\setUp();
			Functions\when( 'wp_strip_all_tags' )->alias( static fn( string $text ): string => (string) preg_replace( '/<[^>]*>/', '', $text ) );
	}

	protected function tearDown(): void {
			Monkey\tearDown();
			parent::tearDown();
	}

	public function test_a_copied_sentence_is_found(): void {
			$source = 'Albrecht II. wird in Stuhlweißenburg zum König gewählt und regiert danach lange.';
			$text   = 'Kurz gesagt: Albrecht II. wird in Stuhlweißenburg zum König gewählt und regiert danach lange.';
			$this->assertTrue( Similarity::too_close( $text, $source ) );
			$this->assertNotSame( '', Similarity::copied( $text, $source ) );
	}

	public function test_a_wording_of_its_own_is_not_copied(): void {
			$source = 'Albrecht II. wird in Stuhlweißenburg zum König gewählt und regiert danach lange.';
			$text   = 'In Ungarn fiel die Entscheidung für einen Habsburger, der die Krone annahm, ohne dass das Reich geeint war.';
			$this->assertFalse( Similarity::too_close( $text, $source ) );
			$this->assertSame( '', Similarity::copied( $text, $source ) );
	}

	public function test_short_common_phrases_do_not_count_as_copied(): void {
			$source = 'In Compiègne wird Odo zum König erhoben.';
			$text   = 'Vor den Toren von Compiègne wird ein König erhoben, dessen Herrschaft umstritten bleibt.';
			$this->assertFalse( Similarity::too_close( $text, $source ) );
	}

	public function test_the_overlap_tells_whether_a_text_tells_of_an_event(): void {
			$headline = 'Odo von Paris wird in Compiègne zum König erhoben.';
			$this->assertGreaterThan( 0.5, Similarity::overlap( 'Erzbischof Walter krönte Odo von Paris in Compiègne zum König.', $headline ) );
			$this->assertLessThan( 0.5, Similarity::overlap( 'Ein Erdbeben erschüttert die Küste.', $headline ) );
	}
}
