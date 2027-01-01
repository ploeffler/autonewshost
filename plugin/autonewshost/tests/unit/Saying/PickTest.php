<?php
/**
 * Tests for the choice among the sayings.
 *
 * @package Autonewshost
 */

use Autonewshost\Saying\Pick;
use Autonewshost\Saying\Saying;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class PickTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A saying.
	 *
	 * @param int    $id      Id.
	 * @param string $text    Text.
	 * @param array<string,mixed> $changed Fields that differ.
	 */
	private function saying( int $id, string $text, array $changed = array() ): Saying {
		return Saying::from_array(
			$changed + array(
				'id'       => $id,
				'text'     => $text,
				'kind'     => Saying::KIND_BAUERNREGEL,
				'language' => 'de',
				'origin'   => 'Bauernregeln-API',
				'rights'   => 'Einbindung erlaubt',
				'approved' => true,
			)
		);
	}

	private function now( string $moment = '2027-03-01 06:00:00' ): \DateTimeImmutable {
		return new \DateTimeImmutable( $moment, new \DateTimeZone( 'Europe/Berlin' ) );
	}

	public function test_the_saying_for_todays_date_comes_first(): void {
		$dated  = $this->saying(
			2,
			'Regnet es im März, wird es nass.',
			array( 'day' => '03-01' )
		);
		$other  = $this->saying( 1, 'Der frühe Vogel fängt den Wurm.' );
		$picked = Pick::choose( array( $other, $dated ), Pick::BY_DATE, 365, $this->now(), 'de' );
		$this->assertSame( 2, $picked?->id );
	}

	public function test_without_a_saying_for_the_date_the_one_waiting_longest_comes(): void {
		$first  = $this->saying( 5, 'Der frühe Vogel fängt den Wurm.' );
		$second = $this->saying( 3, 'Morgenstund hat Gold im Mund.' );
		$picked = Pick::choose( array( $first, $second ), Pick::BY_DATE, 365, $this->now(), 'de' );
		$this->assertSame( 3, $picked?->id );
	}

	public function test_a_saying_stays_out_of_use_within_the_repeat_rule(): void {
		$now    = $this->now();
		$saying = $this->saying( 1, 'Der frühe Vogel fängt den Wurm.', array( 'used_at' => $now->getTimestamp() - 10 * DAY_IN_SECONDS ) );
		$this->assertNull( Pick::choose( array( $saying ), Pick::BY_ROW, 365, $now, 'de' ) );
		$this->assertSame( 1, Pick::choose( array( $saying ), Pick::BY_ROW, 7, $now, 'de' )?->id );
	}

	public function test_nothing_comes_twice_on_one_day(): void {
		$now    = $this->now();
		$saying = $this->saying(
			1,
			'Regnet es im März, wird es nass.',
			array(
				'day'     => '03-01',
				'used_at' => $now->getTimestamp() - 3600,
			)
		);
		$this->assertNull( Pick::choose( array( $saying ), Pick::BY_DATE, 1, $now, 'de' ) );
	}

	public function test_a_saying_of_a_fixed_date_comes_again_next_year(): void {
		$now    = $this->now();
		$saying = $this->saying(
			1,
			'Regnet es im März, wird es nass.',
			array(
				'day'     => '03-01',
				'used_at' => $now->getTimestamp() - 365 * DAY_IN_SECONDS,
			)
		);
		$this->assertSame( 1, Pick::choose( array( $saying ), Pick::BY_DATE, 365, $now, 'de' )?->id );
	}

	public function test_only_released_sayings_go_on_air(): void {
		$open    = $this->saying( 1, 'Der frühe Vogel fängt den Wurm.', array( 'approved' => false ) );
		$closed  = $this->saying( 2, 'Morgenstund hat Gold im Mund.', array( 'blocked' => true ) );
		$russian = $this->saying( 3, 'Wer zuletzt lacht.', array( 'language' => 'ru' ) );
		$this->assertNull( Pick::choose( array( $open, $closed, $russian ), Pick::BY_ROW, 1, $this->now(), 'de' ) );
	}

	public function test_a_random_choice_is_the_same_all_day(): void {
		$sayings = array(
			$this->saying( 1, 'Der frühe Vogel fängt den Wurm.' ),
			$this->saying( 2, 'Morgenstund hat Gold im Mund.' ),
			$this->saying( 3, 'Aller Anfang ist schwer.' ),
		);
		$morning = Pick::choose( $sayings, Pick::BY_RANDOM, 1, $this->now( '2027-03-01 06:00:00' ), 'de', '7' );
		$evening = Pick::choose( $sayings, Pick::BY_RANDOM, 1, $this->now( '2027-03-01 20:00:00' ), 'de', '7' );
		$this->assertNotNull( $morning );
		$this->assertSame( $morning?->id, $evening?->id );
	}
}
