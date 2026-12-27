<?php
/**
 * Selection against the real tables.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer;
use Autonewshost\Selection\Selector;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Event;

final class SelectionTest extends WP_UnitTestCase {

	public function test_stored_items_are_not_sent_twice(): void {
		Installer::maybe_upgrade();
		$now      = time();
		$event    = new Event( 41, title: 'Titel', status: 'checked', rating: 'multiple', last_at: $now - 60, post_id: 7, language: 'de' );
		$selector = new Selector( new ArrayEventSource( array( $event ) ) );
		$show     = array(
			'id'     => 9,
			'format' => 'short',
		);
		$until    = new DateTimeImmutable( '@' . $now );
		$first    = $selector->select( $show, $until );
		$this->assertCount( 1, $first->items );

		$this->assertTrue( Episodes::set_items( Episodes::create( 9 ), $first->episode_items() ) );
		$second = $selector->select( $show, $until );
		$this->assertSame( array(), $second->items );
		$this->assertSame( 'already_sent', $second->skipped[0]->code );
	}
}
