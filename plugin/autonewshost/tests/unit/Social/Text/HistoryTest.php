<?php
/**
 * Locks against repeating a post.
 *
 * @package Autonewshost
 */

use Autonewshost\Social\Text\Draft;
use Autonewshost\Social\Text\History;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class HistoryTest extends TestCase {

	private array $stored = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_option' )->alias( fn() => $this->stored );
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->stored = $value;
				return true;
			}
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_locks_per_network_until_the_event_changes_or_the_window_ends(): void {
		History::record( new Draft( 'mastodon', '', 't', '', array(), array(), false, false, 7, array( 1 => 100 ) ) );
		$this->assertTrue( History::has_episode( 'mastodon', 7 ) );
		$this->assertFalse( History::has_episode( 'bluesky', 7 ) );
		$this->assertSame(
			array( 2 => 100 ),
			History::fresh(
				'mastodon',
				array(
					1 => 100,
					2 => 100,
				)
			)
		);
		$this->assertSame( array( 1 => 101 ), History::fresh( 'mastodon', array( 1 => 101 ) ) );
		$this->assertSame( array( 1 => 100 ), History::fresh( 'bluesky', array( 1 => 100 ) ) );

		$this->stored[0]['at'] -= History::WINDOW;
		$this->assertFalse( History::has_episode( 'mastodon', 7 ) );
	}
}
