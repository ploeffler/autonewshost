<?php
/**
 * Order of the approval levels.
 *
 * @package Autonewshost
 */

use Autonewshost\Approval\Policy;
use PHPUnit\Framework\TestCase;

final class PolicyTest extends TestCase {

	public function test_the_stricter_level_counts(): void {
		$this->assertSame( 'auto', Policy::strictest( 'auto', '' ) );
		$this->assertSame( 'auto_rules', Policy::strictest( 'auto', 'auto_rules' ) );
		$this->assertSame( 'human_required', Policy::strictest( 'human_required', 'auto' ) );
		$this->assertSame( 'human_required', Policy::strictest( 'auto', 'nonsense' ) );
		$this->assertSame( 'human_required', Policy::strictest( '', '' ) );
	}

	public function test_only_the_two_automatic_levels_are_automatic(): void {
		$this->assertSame( array( 'auto', 'auto_rules' ), array_values( array_filter( Policy::LEVELS, array( Policy::class, 'is_automatic' ) ) ) );
	}
}
