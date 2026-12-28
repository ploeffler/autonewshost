<?php
/**
 * Tests for the action bridge and the provider.
 *
 * @package Autonewshost
 */

use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Bridge;
use Autonewshost\Source\Event;
use Autonewshost\Source\FactcheckerApi;
use Autonewshost\Source\NewsdeskSource;
use Autonewshost\Source\Provider;
use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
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

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_factchecker_actions_are_hooked_while_it_is_active(): void {
		define( 'FACTCHECKER_VERSION', '2.1.0' );
		Bridge::register();
		$this->assertFalse( has_action( 'anh_nd_event_published' ) );
		$this->assertSame( 20, has_action( 'factchecker_event_published', array( Bridge::class, 'on_public' ) ) );
		$this->assertSame( 20, has_action( 'factchecker_event_updated', array( Bridge::class, 'on_public' ) ) );
		$this->assertSame( 20, has_action( 'factchecker_event_checked', array( Bridge::class, 'on_checked' ) ) );
		$this->assertSame( 20, has_action( 'factchecker_breaking', array( Bridge::class, 'on_breaking' ) ) );
		$this->assertSame( 30, has_action( 'factchecker_stage_publish', array( Bridge::class, 'on_stage_publish' ) ) );
	}

	public function test_otherwise_the_actions_of_the_newsdesk_are_hooked(): void {
		Bridge::register();
		$this->assertSame( 20, has_action( 'anh_nd_event_published', array( Bridge::class, 'on_public' ) ) );
		$this->assertSame( 20, has_action( 'anh_nd_event_updated', array( Bridge::class, 'on_public' ) ) );
		$this->assertSame( 20, has_action( 'anh_nd_event_checked', array( Bridge::class, 'on_checked' ) ) );
		$this->assertSame( 20, has_action( 'anh_nd_breaking', array( Bridge::class, 'on_breaking' ) ) );
		$this->assertSame( 30, has_action( 'anh_nd_stage_publish', array( Bridge::class, 'on_stage_publish' ) ) );
		$this->assertFalse( has_action( 'factchecker_event_published' ) );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_only_checked_public_events_are_ready_and_only_once(): void {
		define( 'FACTCHECKER_VERSION', '2.1.0' );
		define( 'FACTCHECKER_API_VERSION', '1.0.0' );
		Filters\expectApplied( 'anh_event_source' )->andReturn(
			new ArrayEventSource(
				array(
					new Event( 6, status: 'held', post_id: 60 ),
					new Event( 7, status: 'checked', post_id: 70 ),
					new Event( 8, status: 'checked' ),
				)
			)
		);
		Actions\expectDone( 'anh_event_ready' )->once()->with( 7 );

		Bridge::on_public( 6 );
		Bridge::on_public( 8 );
		Bridge::on_public( 99 );
		Bridge::on_checked( 7, array( 'status' => 'error' ) );
		Bridge::on_public( '7' );
		Bridge::on_checked( 7, array( 'status' => 'checked' ) );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_public_interface_is_the_default(): void {
		define( 'FACTCHECKER_VERSION', '2.1.0' );
		define( 'FACTCHECKER_API_VERSION', '1.0.0' );
		$this->assertInstanceOf( FactcheckerApi::class, Provider::get() );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_another_major_version_of_the_interface_is_not_read(): void {
		define( 'FACTCHECKER_VERSION', '3.0.0' );
		define( 'FACTCHECKER_API_VERSION', '2.0.0' );
		$this->assertNull( Provider::get() );
	}

	public function test_breaking_and_tick_are_translated(): void {
		Actions\expectDone( 'anh_breaking' )->once()->with( 3, 'severe' );
		Actions\expectDone( 'anh_tick_hint' )->once();
		Bridge::on_breaking( 3, 'severe' );
		Bridge::on_stage_publish();
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_without_factchecker_the_newsdesk_is_read(): void {
		$this->assertInstanceOf( NewsdeskSource::class, Provider::get() );
		$this->assertFalse( class_exists( Autonewshost\Source\FactcheckerApi::class, false ) );
	}
}
