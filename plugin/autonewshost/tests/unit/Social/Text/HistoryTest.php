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
		// No ledger records: get_option() only serves the history.
		Functions\when( 'get_option' )->alias( fn() => $this->stored );
		$GLOBALS['wpdb'] = new class() {
			public string $options = 'options';

			public function prepare( string $query ): string {
				return $query;
			}

			public function get_var(): ?string {
				return null;
			}
		};
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->stored = $value;
				return true;
			}
		);
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_locks_per_network_until_the_event_changes_or_the_window_ends(): void {
		History::record( new Draft( 'mastodon', '', 't', '', array(), array(), false, false, 7, array( 1 => 100 ) ), time() );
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
		$this->assertSame( array( 1 => 100 ), History::fresh( 'mastodon', array( 1 => 100 ), 7 ) );
		$this->assertCount( 1, History::times( 'mastodon' ) );

		$this->stored[0]['at'] -= History::WINDOW;
		$this->assertSame( array(), History::times( 'mastodon' ) );
	}
}
