<?php
/**
 * The area "Clips": what people see and how a clip is ordered again.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Jobs;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\State;

require_once __DIR__ . '/RestCase.php';
require_once __DIR__ . '/ClipsState.php';

/**
 * Prices, rights, limits and changed clips.
 */
class RestClipsTest extends RestCase {

	use ClipsState;

	private int $job;

	public function set_up(): void {
		parent::set_up();
		$this->job = $this->clips( $this->ids['episode'] );
	}

	private function look( string $role = 'anh_approver' ): array {
		self::login( $role, $this->ids['home'] );
		$answer = $this->call( 'GET', '/clips/{episode}' );
		$this->assertSame( 200, $answer->get_status() );
		return $answer->get_data();
	}

	private function again( int $clip, array $body, int $status ): array {
		$answer = $this->call( 'POST', '/clips/{episode}/' . $clip, $body );
		$this->assertSame( $status, $answer->get_status(), (string) wp_json_encode( $answer->get_data() ) );
		return $answer->get_data();
	}

	public function test_what_is_shown(): void {
		$data = $this->look();
		$this->assertSame( array( 'waiting', '', 0.7 ), array( $data['state'], $data['message'], $data['paid'] ) );
		$this->assertSame(
			array(
				'again' => true,
				'costs' => true,
			),
			$data['can']
		);
		$this->assertSame( array( 'done', 'failed', 'spoken' ), array_column( $data['clips'], 'state' ) );
		$failed = $data['clips'][1];
		$this->assertSame( array( 2, 2, 'story', 'Ada', 6.4, true, 0 ), array( $failed['id'], $failed['block'], $failed['type'], $failed['person'], $failed['seconds'], $failed['exact'], $failed['round'] ) );
		$this->assertSame( 'fal.ai: out of memory', $failed['error'] );
		$this->assertEqualsWithDelta( 0.3514, $failed['price'], 0.00001, 'Seven seconds and 14 characters.' );
		$this->assertNull( $data['clips'][2]['price'], 'It is still in work.' );
		$text = (string) wp_json_encode( $data );
		$this->assertStringNotContainsString( 'secret', $text );
		$this->assertStringNotContainsString( (string) Production::read( $this->ids['episode'] )['folder'], $text );
	}

	public function test_costs_are_only_for_those_who_may_see_them(): void {
		$data = $this->look( 'anh_observer' );
		$this->assertSame(
			array(
				'again' => false,
				'costs' => false,
			),
			$data['can']
		);
		$this->assertArrayNotHasKey( 'paid', $data );
		$this->assertSame( array(), array_column( $data['clips'], 'price' ) );
		$this->assertSame( array(), array_column( $data['clips'], 'paid' ) );
		$this->again(
			2,
			array(
				'round' => 0,
				'price' => 0.3514,
			),
			403
		);
		$this->assertSame( array(), Production::clicks( $this->ids['episode'] ) );
	}

	public function test_a_click_notes_the_order_and_wakes_the_job(): void {
		$price = $this->look()['clips'][1]['price'];
		wp_clear_scheduled_hook( Runner::HOOK );
		$data = $this->again( 2, compact( 'price' ) + array( 'round' => 0 ), 200 );
		$this->assertSame( 'asked', $data['clips'][1]['state'] );
		$this->assertNull( $data['clips'][1]['price'] );
		$this->assertSame( array( 1 => array( 0, (int) round( $price * 1000000 ) ) ), Production::clicks( $this->ids['episode'] ) );
		$this->assertLessThanOrEqual( time(), Jobs::get( $this->job )['available_at'] );
		$this->assertNotFalse( wp_next_scheduled( Runner::HOOK ) );
		$this->again( 2, compact( 'price' ) + array( 'round' => 0 ), 409 );
	}

	public function test_nothing_is_ordered_for_another_price_round_or_clip(): void {
		$price = $this->look()['clips'][1]['price'];
		foreach ( array(
			array( 2, array( 'round' => 0 ) ),
			array(
				2,
				array(
					'round' => 0,
					'price' => $price / 2,
				),
			),
			array(
				2,
				array(
					'round' => 1,
					'price' => $price,
				),
			),
			array(
				3,
				array(
					'round' => 0,
					'price' => $price,
				),
			),
			array(
				9,
				array(
					'round' => 0,
					'price' => $price,
				),
			),
		) as list( $clip, $body ) ) {
			$this->again( $clip, $body, 409 );
		}
		$this->clips( $this->ids['episode'], 0.3 );
		$this->assertStringContainsString(
			'daily limit',
			$this->again(
				2,
				array(
					'round' => 0,
					'price' => $price,
				),
				409
			)['message']
		);
		$this->assertSame( array(), Production::clicks( $this->ids['episode'] ) );
	}

	public function test_an_episode_that_is_not_in_work(): void {
		$body = array(
			'round' => 0,
			'price' => $this->look()['clips'][1]['price'],
		);
		State::update( $this->ids['episode'], array( 'status' => State::FAILED ) );
		$this->assertSame( 'stopped', $this->look()['state'] );
		$this->again( 2, $body, 409 );
		Production::finish( $this->ids['episode'] );
		$data = $this->look();
		$this->assertSame( array( 'finished', 3, null ), array( $data['state'], count( $data['clips'] ), $data['clips'][1]['price'] ) );
		$this->again( 2, $body, 409 );
		Production::forget( $this->ids['episode'] );
		$data = $this->look();
		$this->assertSame( array( 'none', array() ), array( $data['state'], $data['clips'] ) );
		$this->again( 2, $body, 409 );
	}

	public function test_a_service_that_is_switched_off_makes_nothing_again(): void {
		Config::save( false, 'fal', '', 5.0, 0.0 );
		$this->assertSame( array( null, null, null ), array_column( $this->look()['clips'], 'price' ) );
	}

	public function test_other_newsrooms_see_nothing(): void {
		self::login( 'anh_approver', $this->ids['general'] );
		$this->assertSame( 403, $this->call( 'GET', '/clips/{episode}' )->get_status() );
		$this->assertSame( 404, $this->call( 'GET', '/clips/999999' )->get_status() );
	}
}
