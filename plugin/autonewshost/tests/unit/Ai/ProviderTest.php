<?php
/**
 * Tests for the choice of the AI access.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Ai;

use Autonewshost\Ai\FactcheckerAi;
use Autonewshost\Ai\GatewayException;
use Autonewshost\Ai\LimitReached;
use Autonewshost\Ai\NewsdeskAi;
use Autonewshost\Ai\Provider;
use Autonewshost\Ai\Request;
use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ErrorStub.php';

final class ProviderTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_the_own_connections_are_the_default(): void {
		$this->assertInstanceOf( NewsdeskAi::class, Provider::get() );
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_an_active_factchecker_is_asked_instead(): void {
		define( 'FACTCHECKER_VERSION', '2.1.0' );
		$this->assertInstanceOf( FactcheckerAi::class, Provider::get() );
	}

	public function test_a_filter_that_returns_something_else_gives_nothing(): void {
		Filters\expectApplied( 'anh_ai_gateway' )->andReturn( false );
		$this->assertNull( Provider::get() );
	}

	public function test_errors_of_the_newsdesk_are_told_apart(): void {
		Functions\when( 'is_wp_error' )->alias( static fn( $v ): bool => $v instanceof ErrorStub );
		foreach ( array(
			'anh_nd_ai_failed' => LimitReached::class,
			'anh_nd_too_large' => GatewayException::class,
		) as $code => $class ) {
			try {
				( new NewsdeskAi( static fn() => new ErrorStub( $code ) ) )->complete( new Request( 'x', 'p' ) );
				$this->fail( $code );
			} catch ( GatewayException $e ) {
				$this->assertSame( $class, get_class( $e ) );
			}
		}
	}
}
