<?php
/**
 * Tests for the numbers that tell why a selection found nothing.
 *
 * @package Autonewshost
 */

use Autonewshost\Coverage\Summary;
use Autonewshost\Selection\Reason;
use PHPUnit\Framework\TestCase;

final class CoverageSummaryTest extends TestCase {

	private static function record( array $reasons, array $chosen = array(), int $cut = 0 ): array {
		return array(
			'at'      => 1,
			'chosen'  => $chosen,
			'skipped' => array_map( static fn( int $id, array $reason ): array => array( $id, $reason[0], $reason[1] ?? '' ), array_keys( $reasons ), $reasons ),
			'cut'     => $cut,
		);
	}

	public function test_reasons_are_counted_most_frequent_first(): void {
		$summary = Summary::of_record(
			self::record(
				array(
					array( Reason::SECTION, 'Tirol' ),
					array( Reason::RATING, 'single' ),
					array( Reason::RATING, '' ),
					array( Reason::RATING, 'contradictory' ),
					array( Reason::NO_POST ),
					array( Reason::HELD ),
					array( Reason::NEWSROOM ),
				),
				array( 9, 10, 11 ),
				4
			),
			array( 'sections' => array( array( 'section' => 'politik' ) ) )
		);
		$this->assertSame(
			array(
				'chosen'         => 3,
				'rating'         => 2,
				'section'        => 1,
				'special_rating' => 1,
			),
			array_column( $summary['reasons'], 'count', 'code' )
		);
		unset( $summary['reasons'] );
		$this->assertSame(
			array(
				'checked'      => 7,
				'waiting'      => 2,
				'cut'          => 4,
				'own_sections' => true,
			),
			$summary
		);
	}

	public function test_nothing_at_all(): void {
		$this->assertSame(
			array(
				'checked'      => 0,
				'reasons'      => array(),
				'waiting'      => 0,
				'cut'          => 0,
				'own_sections' => false,
			),
			Summary::of_record( self::record( array() ), array() )
		);
	}

	/**
	 * Every reason needs a text in the workspace.
	 */
	public function test_every_code_has_a_text(): void {
		$script = (string) file_get_contents( ANH_DIR . 'assets/redaktion/bausteine.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$codes  = array_diff( ( new ReflectionClass( Reason::class ) )->getConstants(), array( Reason::NEWSROOM, Reason::NO_POST, Reason::HELD ) );
		foreach ( array_merge( $codes, array( Summary::CHOSEN, Summary::SPECIAL ) ) as $code ) {
			$this->assertStringContainsString( "\t$code: ( count )", $script );
		}
	}
}
