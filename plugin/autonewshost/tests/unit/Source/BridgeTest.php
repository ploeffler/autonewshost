<?php
/**
 * Tests for the action bridge and the provider.
 *
 * @package Autonewshost
 */

use Autonewshost\Source\Bridge;
use Autonewshost\Source\Provider;
use Brain\Monkey;
use Brain\Monkey\Actions;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class BridgeTest extends TestCase {

	use MockeryPHPUnitIntegration;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_factchecker_actions_are_hooked(): void {
		Bridge::register();
		$this->assertSame( 20, has_action( 'factchecker_event_checked', array( Bridge::class, 'on_checked' ) ) );
		$this->assertSame( 20, has_action( 'factchecker_breaking', array( Bridge::class, 'on_breaking' ) ) );
		$this->assertSame( 30, has_action( 'factchecker_stage_publish', array( Bridge::class, 'on_stage_publish' ) ) );
	}

	public function test_only_finished_checks_are_ready(): void {
		Actions\expectDone( 'anh_event_ready' )->once()->with( 7 );
		foreach ( array( 'error', 'held', 'pending' ) as $status ) {
			Bridge::on_checked( 6, array( 'status' => $status ) );
		}
		Bridge::on_checked( '7', array( 'status' => 'checked' ) );
	}

	public function test_breaking_and_tick_are_translated(): void {
		Actions\expectDone( 'anh_breaking' )->once()->with( 3, 'severe' );
		Actions\expectDone( 'anh_tick_hint' )->once();
		Bridge::on_breaking( 3, 'severe' );
		Bridge::on_stage_publish();
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_nothing_is_loaded_without_factchecker(): void {
		$this->assertNull( Provider::get() );
		$this->assertFalse( class_exists( Autonewshost\Source\FactcheckerStore::class, false ) );
	}
}
