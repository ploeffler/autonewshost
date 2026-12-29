<?php
/**
 * Tests for the state of stories in the overview of an episode.
 *
 * @package Autonewshost
 */

use Autonewshost\Approval\Status;
use Autonewshost\Coverage\Overview;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Selection\Reason;
use PHPUnit\Framework\TestCase;

final class CoverageOverviewTest extends TestCase {

	private const SCRIPT_REASONS = array( 'no_warning_in_language', 'claims_rejected', 'nothing_to_compare', 'no_text_in_language', 'no_claims' );

	private static function script(): Script {
		return new Script(
			Script::READY,
			'de',
			false,
			array(
				new Segment( 'intro', 'Guten Abend.' ),
				new Segment( 'story', 'Zuerst.', 5 ),
				new Segment( 'story', 'Danach.', 2, role: 'open' ),
			),
			array(
				array(
					'event_id' => 3,
					'reason'   => 'no_claims',
				),
			)
		);
	}

	private static function record(): array {
		return array(
			'at'      => 1,
			'chosen'  => array( 2, 3, 5, 9 ),
			'skipped' => array( array( 7, Reason::RATING, 'single' ), array( 8, Reason::HELD, '' ) ),
			'cut'     => 0,
		);
	}

	private static function pairs( array $states ): array {
		return array_map( static fn( array $s ): string => trim( $s['state'] . ' ' . $s['reason'] ), $states );
	}

	public function test_only_the_script_puts_a_story_into_the_show(): void {
		$states = Overview::states( Status::APPROVED, self::script(), self::record() );
		$this->assertSame(
			array(
				5 => 'in',
				2 => 'in',
				3 => 'out no_claims',
				7 => 'out rating',
				8 => 'held held',
				9 => 'out not_written',
			),
			self::pairs( $states )
		);
		$this->assertSame( 'single', $states[7]['detail'] );
	}

	public function test_an_unfinished_or_skipped_episode_told_nothing(): void {
		$planned = self::pairs( Overview::states( Status::PLANNED, self::script(), self::record() ) );
		$this->assertSame( array( 'held in_progress', 'out rating' ), array( $planned[5], $planned[7] ) );
		$skipped = self::pairs( Overview::states( Status::SKIPPED, self::script(), self::record() ) );
		$this->assertSame( 'out not_written', $skipped[5] );
		$this->assertSame( array(), Overview::states( Status::DISCARDED, self::script(), self::record() ) );
	}

	public function test_without_a_record_no_reason_is_made_up(): void {
		$this->assertSame(
			array(
				5 => 'in',
				2 => 'in',
				3 => 'out no_claims',
				6 => 'out not_stored',
			),
			self::pairs( Overview::states( Status::APPROVED, self::script(), null, array( 5, 6 ) ) )
		);
	}

	/**
	 * @dataProvider locales
	 */
	public function test_every_reason_has_a_text_in_german( string $locale ): void {
		$root   = dirname( __DIR__, 3 ) . '/';
		$name   = 'assets/redaktion/meldungen.js';
		$script = (string) file_get_contents( $root . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		$texts  = json_decode( (string) file_get_contents( $root . "languages/autonewshost-$locale-" . md5( $name ) . '.json' ), true )['locale_data']['messages']; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
		$codes  = array_merge(
			array_values( ( new ReflectionClass( Reason::class ) )->getConstants() ),
			self::SCRIPT_REASONS,
			array( Overview::IN_PROGRESS, Overview::NOT_WRITTEN, Overview::NOT_STORED )
		);
		$this->assertSame( 1, preg_match( '/const REASONS = \{(.*?)\n\t\};/s', $script, $block ) );
		foreach ( $codes as $code ) {
			$this->assertSame( 1, preg_match( "/^\t\t$code: __\( '([^']+)'/m", $block[1], $text ), "$code has no text." );
			$this->assertNotSame( '', $texts[ $text[1] ][0] ?? '', "$code has no German text." );
		}
		// Unknown ones get this text instead of their code.
		$this->assertStringContainsString( "__( 'It was left out for another reason.'", $script );
		$this->assertNotSame( '', $texts['It was left out for another reason.'][0] );
	}

	public static function locales(): array {
		return array( array( 'de_DE' ), array( 'de_AT' ), array( 'de_DE_formal' ) );
	}
}
