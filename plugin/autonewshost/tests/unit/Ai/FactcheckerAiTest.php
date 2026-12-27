<?php
/**
 * Tests for the AI access through Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Ai;

use Autonewshost\Ai\FactcheckerAi;
use Autonewshost\Ai\GatewayException;
use Autonewshost\Ai\LimitReached;
use Autonewshost\Ai\Request;
use Autonewshost\Ai\Unavailable;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/ErrorStub.php';

final class FactcheckerAiTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'is_wp_error' )->alias( static fn( $v ): bool => $v instanceof ErrorStub );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_passes_the_task_and_records_the_cost(): void {
		$sent     = array();
		$recorded = array();
		$ai       = new FactcheckerAi(
			static function ( array $request ) use ( &$sent ): array {
				$sent = $request;
				return array(
					'data'       => array( 'text' => 'ok' ),
					'connection' => 'c1',
					'provider'   => 'ollama',
					'usage'      => array( 'usd' => 0.0021 ),
				);
			},
			static function ( string $type, array $data ) use ( &$recorded ): void {
				$recorded = array( $type, $data );
			}
		);
		$response = $ai->complete( new Request( 'script_story', 'p', 's', array(), 'routine', 7 ) );

		$this->assertSame( 'ok', $response->data['text'] );
		$this->assertSame( 'autonewshost', $sent['caller'] );
		$this->assertSame( 'routine', $sent['tier'] );
		$this->assertSame( 'ai', $recorded[0] );
		$this->assertSame( 2100, $recorded[1]['cost_micro'] );
		$this->assertSame( 7, $recorded[1]['show_id'] );
	}

	public function test_errors_are_told_apart(): void {
		foreach ( array(
			'factchecker_ai_failed' => LimitReached::class,
			'factchecker_too_large' => GatewayException::class,
		) as $code => $class ) {
			try {
				( new FactcheckerAi( static fn() => new ErrorStub( $code ) ) )->complete( new Request( 'x', 'p' ) );
				$this->fail( $code );
			} catch ( GatewayException $e ) {
				$this->assertSame( $class, get_class( $e ) );
			}
		}
	}

	public function test_without_the_interface_it_is_not_available(): void {
		$this->expectException( Unavailable::class );
		( new FactcheckerAi() )->complete( new Request( 'x', 'p' ) );
	}
}
