<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Check\Details;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AiWpStubs.php';
require_once __DIR__ . '/Support/AdminWpStubs.php';

final class ToolLogViewTest extends TestCase {

	private const TOKEN = 'apify_api_SECRETTOKEN123456';

	protected function setUp(): void {
		anh_nd_test_reset();
		Registry::register();
		Repository::save(
			Connection::from_array(
				array(
					'id'       => 'anthropic-1',
					'driver'   => 'anthropic',
					'label'    => 'Claude',
					'purposes' => array( 'check' ),
					'settings' => array(
						'api_key'   => 'sk-ant-api03-ZZZZZZZZZZZZ',
						'mcp_token' => self::TOKEN,
					),
				)
			)
		);
	}

	/**
	 * What the workspace gets of a stored report.
	 *
	 * @param array<string,mixed> $report Report.
	 */
	private function tools( array $report ): ?array {
		return ( new \ReflectionMethod( Details::class, 'tools' ) )->invoke( null, $report );
	}

	public function test_nothing_to_show_gives_nothing(): void {
		$this->assertNull( $this->tools( array() ) );
		$this->assertNull(
			$this->tools(
				array(
					'calls' => array(),
					'hints' => array(),
					'error' => '',
				)
			)
		);
	}

	public function test_calls_and_hints_are_masked_and_errors_stay_inside(): void {
		$tools = $this->tools(
			array(
				'calls' => array(
					array(
						'tool'    => 'search-actors',
						'server'  => 'apify',
						'input'   => '{"q":"<b>x</b>","auth":"Bearer abcdefgh12345678"}',
						'ok'      => true,
						'excerpt' => 'found ' . self::TOKEN,
					),
					array(
						'tool'    => 'call-actor',
						'server'  => 'apify',
						'input'   => '{}',
						'ok'      => false,
						'excerpt' => 'denied',
					),
				),
				'hints' => array( 'https://example.org/a?x=1&y=2', 'javascript:alert(1)' ),
				'error' => 'HTTP 424 with key sk-ant-api03-ZZZZZZZZZZZZ',
			)
		);
		$text  = (string) wp_json_encode( $tools );
		$this->assertSame( 'search-actors', $tools['calls'][0]['tool'] );
		$this->assertTrue( $tools['failed'] );
		$this->assertFalse( $tools['calls'][1]['ok'] );
		$this->assertStringNotContainsString( self::TOKEN, $text );
		$this->assertStringNotContainsString( 'abcdefgh12345678', $text );
		$this->assertStringNotContainsString( 'sk-ant-api03-ZZZZZZZZZZZZ', $text );
		$this->assertStringNotContainsString( 'denied', $text );
	}
}
