<?php
/**
 * The role table: who gets which capability.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Roles;

use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Definitions;
use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class DefinitionsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_there_are_nine_roles_and_presenters_have_none(): void {
		$this->assertSame(
			array( 'editor_in_chief', 'editor', 'script_editor', 'producer', 'approver', 'observer', 'operator', 'deep_search', 'special_editor' ),
			array_keys( Definitions::all() )
		);
		$this->assertSame( array(), Definitions::capabilities( 'presenter' ) );
	}

	public function test_configuration_does_not_include_approval(): void {
		$operator = Definitions::capabilities( 'operator' );
		$this->assertContains( Capabilities::MANAGE_SETTINGS, $operator );
		$this->assertNotContains( Capabilities::APPROVE_EPISODES, $operator );
		$this->assertNotContains( Capabilities::PUBLISH_EPISODES, $operator );
	}

	public function test_only_editor_in_chief_and_approver_may_approve(): void {
		$may = array_keys(
			array_filter( Definitions::all(), static fn( array $r ): bool => in_array( Capabilities::APPROVE_EPISODES, $r['capabilities'], true ) )
		);
		$this->assertSame( array( 'editor_in_chief', 'approver' ), $may );
	}

	public function test_every_capability_has_a_role(): void {
		$granted = array_merge( ...array_values( array_column( Definitions::all(), 'capabilities' ) ) );
		$this->assertSame( array(), array_values( array_diff( Capabilities::all(), $granted ) ) );
	}

	public function test_filter_cannot_grant_foreign_capabilities(): void {
		Filters\expectApplied( 'anh_roles' )->andReturn(
			array(
				'guest'    => array( 'capabilities' => array( 'manage_options', Capabilities::VIEW ) ),
				'Bad key!' => array( 'capabilities' => array( Capabilities::VIEW ) ),
			)
		);
		$this->assertSame(
			array(
				'guest' => array(
					'name'         => 'guest',
					'capabilities' => array( Capabilities::VIEW ),
				),
			),
			Definitions::all()
		);
	}
}
