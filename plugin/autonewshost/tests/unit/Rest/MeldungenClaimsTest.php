<?php
/**
 * The short form of the statements that the list of stories shows as lamps (issue #591).
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Check\Review;
use Autonewshost\Rest\Meldungen;

/**
 * One lamp per statement stands for its text, its rating, its hints and the outlets behind it.
 */
final class MeldungenClaimsTest extends \PHPUnit\Framework\TestCase {

		/**
		 * A statement with two supporting and one contradicting report.
		 *
		 * @return object
		 */
	private function claim(): object {
			return (object) array(
				'claim'    => 'Die Brücke in Salzburg ist wieder offen',
				'rating'   => 'single',
				'flags'    => 'teaser_basis,missing_quote',
				'evidence' => array(
					(object) array(
						'article_id' => 7,
						'stance'     => 'stuetzt',
					),
					(object) array(
						'article_id' => 7,
						'stance'     => 'teilweise',
					),
					(object) array(
						'article_id' => 8,
						'stance'     => 'widerspricht',
					),
				),
			);
	}

		/**
		 * Reports of that statement, by story.
		 *
		 * @return array<int,object[]>
		 */
	private function articles(): array {
			return array(
				12 => array(
					(object) array(
						'id'        => 7,
						'publisher' => 'Geheim Paper',
					),
					(object) array(
						'id'        => 8,
						'publisher' => 'Andere Zeitung',
					),
				),
			);
	}

	public function test_a_statement_names_its_rating_hints_and_outlets(): void {
			$short = Meldungen::claims_short( array( 12 => array( $this->claim() ) ), $this->articles() );
			$this->assertSame(
				array(
					12 => array(
						array(
							'key'        => Review::key( 12, 'Die Brücke in Salzburg ist wieder offen' ),
							'text'       => 'Die Brücke in Salzburg ist wieder offen',
							'rating'     => 'single',
							'flags'      => array( 'teaser_basis', 'missing_quote' ),
							// Only the outlets that back it, once each; the contradicting one is no backing.
							'publishers' => array( 'Geheim Paper' ),
						),
					),
				),
				$short
			);
	}

	public function test_a_statement_without_reports_names_no_outlets(): void {
			$claim = (object) array(
				'claim'    => 'Das Wetter bleibt mild',
				'rating'   => 'unverifiable',
				'flags'    => '',
				'evidence' => array(),
			);
			$short = Meldungen::claims_short( array( 13 => array( $claim ) ), array() );
			$this->assertSame( array(), $short[13][0]['publishers'] );
			$this->assertSame( array(), $short[13][0]['flags'] );
			$this->assertSame( 'unverifiable', $short[13][0]['rating'] );
	}

	public function test_a_report_of_another_story_names_no_outlets(): void {
			$short = Meldungen::claims_short( array( 12 => array( $this->claim() ) ), array( 99 => $this->articles()[12] ) );
			$this->assertSame( array(), $short[12][0]['publishers'] );
	}

	public function test_a_story_without_statements_is_not_in_the_answer(): void {
			$this->assertSame( array(), Meldungen::claims_short( array(), array() ) );
	}
}
