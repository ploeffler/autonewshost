<?php
/**
 * Appearance rules of presenters.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Staff;

use Autonewshost\Staff\Rotation;
use PHPUnit\Framework\TestCase;

/**
 * Choice of the presenter.
 */
class RotationTest extends TestCase {

	private const EVERY_DAY = array(
		1 => array(),
		2 => array(),
		3 => array(),
	);

	public function test_fixed_takes_the_first_chosen(): void {
		$this->assertSame( 2, Rotation::pick( self::EVERY_DAY, array( 2, 3 ), Rotation::FIXED, 1, 2 ) );
		$this->assertSame( 1, Rotation::pick( self::EVERY_DAY, array(), Rotation::FIXED, 1, 3 ) );
	}

	public function test_presenters_take_turns_in_the_order_of_the_list(): void {
		$this->assertSame( 3, Rotation::pick( self::EVERY_DAY, array( 3, 1 ), Rotation::ROTATE, 1, 0 ) );
		$this->assertSame( 1, Rotation::pick( self::EVERY_DAY, array( 3, 1 ), Rotation::ROTATE, 1, 3 ) );
		$this->assertSame( 3, Rotation::pick( self::EVERY_DAY, array( 3, 1 ), Rotation::ROTATE, 1, 1 ) );
		$this->assertSame( 1, Rotation::pick( self::EVERY_DAY, array(), Rotation::ROTATE, 1, 3 ) );
	}

	public function test_a_day_off_does_not_restart_the_turns(): void {
		$active = array(
			1 => array(),
			2 => array( 2 ),
			3 => array(),
		);
		$this->assertSame( 3, Rotation::pick( $active, array(), Rotation::ROTATE, 1, 1 ) );
		$this->assertSame( 2, Rotation::pick( $active, array(), Rotation::ROTATE, 2, 1 ) );
	}

	public function test_a_deactivated_presenter_is_replaced(): void {
		$this->assertSame( 2, Rotation::pick( array( 2 => array() ), array( 1, 2 ), Rotation::FIXED, 1, 1 ) );
		$this->assertSame( 2, Rotation::pick( array( 2 => array() ), array( 1 ), Rotation::FIXED, 1, 0 ) );
	}

	public function test_several_presenters_for_one_episode(): void {
		$this->assertSame( array( 1, 2 ), Rotation::pick_several( self::EVERY_DAY, array(), Rotation::FIXED, 1, 0, 2 ) );
		$this->assertSame( array( 3, 1 ), Rotation::pick_several( self::EVERY_DAY, array( 3, 1 ), Rotation::FIXED, 1, 3, 2 ) );
		// Taking turns moves on by one, so everybody opens an episode now and then.
		$this->assertSame( array( 2, 3 ), Rotation::pick_several( self::EVERY_DAY, array(), Rotation::ROTATE, 1, 1, 2 ) );
		$this->assertSame( array( 3, 1 ), Rotation::pick_several( self::EVERY_DAY, array(), Rotation::ROTATE, 1, 2, 2 ) );
		$this->assertSame( array( 2 ), Rotation::pick_several( self::EVERY_DAY, array(), Rotation::ROTATE, 1, 1, 1 ) );
	}

	public function test_too_few_presenters_give_a_smaller_cast(): void {
		$this->assertSame( array( 1 ), Rotation::pick_several( array( 1 => array() ), array(), Rotation::ROTATE, 1, 1, 2 ) );
		$this->assertSame( array(), Rotation::pick_several( array(), array(), Rotation::FIXED, 1, 0, 2 ) );
		$active = array(
			1 => array(),
			2 => array( 6 ),
			3 => array(),
		);
		// The second chosen one has a day off: another one joins, but nobody on a day off.
		$this->assertSame( array( 1, 3 ), Rotation::pick_several( $active, array( 1, 2 ), Rotation::FIXED, 1, 0, 2 ) );
		unset( $active[3] );
		$this->assertSame( array( 1 ), Rotation::pick_several( $active, array( 1, 2 ), Rotation::FIXED, 1, 0, 2 ) );
	}

	public function test_a_show_for_two_gets_two_even_on_a_day_off(): void {
		$active = array(
			1 => array(),
			2 => array( 6 ),
			3 => array( 6 ),
		);
		$this->assertSame( array( 1, 2 ), Rotation::pick_several( $active, array(), Rotation::FIXED, 1, 0, 2, 2 ) );
		$this->assertSame( array( 1, 3 ), Rotation::pick_several( $active, array( 1, 3 ), Rotation::FIXED, 1, 0, 2, 2 ) );
		$this->assertSame( array( 1, 2 ), Rotation::pick_several( $active, array(), Rotation::FIXED, 1, 0, 3, 2 ), 'Only as many as the show needs.' );
	}

	public function test_the_rules_are_relaxed_rather_than_leaving_nobody(): void {
		$active = array(
			1 => array( 1 ),
			2 => array( 6 ),
		);
		// Another presenter stands in on a day the chosen one is off.
		$this->assertSame( 2, Rotation::pick( $active, array( 1 ), Rotation::FIXED, 6, 0 ) );
		// Nobody works today: the chosen one still appears.
		$this->assertSame( 2, Rotation::pick( $active, array( 2 ), Rotation::FIXED, 3, 0 ) );
		$this->assertSame( 0, Rotation::pick( array(), array( 1 ), Rotation::ROTATE, 3, 0 ) );
	}
}
