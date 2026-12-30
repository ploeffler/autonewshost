<?php
/**
 * Breaking news on the page of a show and of an episode.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema as Tables;
use Autonewshost\Episode\PostType;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;

require_once __DIR__ . '/RestCase.php';

/**
 * Settings, readiness and times.
 */
class SendungenEilmeldungTest extends RestCase {

	private const URL = '/sendungen/{show}/eilmeldung';

	private function answers( int $status, string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, $path, $body );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return (array) $response->get_data();
	}

	private function breaking_format(): int {
		$show = $this->ids['show'];
		Template::save( array( 'format' => 'breaking' ) + Template::get( $show ), $show );
		return Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'presenter',
				'name'        => 'Geheim Deputy',
			)
		);
	}

	public function test_other_shows_have_nothing_of_it(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertNull( $this->answers( 200, 'GET', '/sendungen/{show}' )['eilmeldung'] );
		$this->assertNull( $this->answers( 200, 'GET', '/sendungen/folgen/{episode}' )['eilmeldung'] );
		$this->answers( 400, 'POST', self::URL, array( 'on' => true, 'person' => $this->ids['member'] ) ); // phpcs:ignore WordPress.Arrays
		$this->assertFalse( Breaking::get( $this->ids['show'] )['on'] );
	}

	public function test_person_deputy_and_deadline_are_saved(): void {
		$deputy = $this->breaking_format();
		$member = $this->ids['member'];
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$data = $this->answers( 200, 'GET', '/sendungen/{show}' )['eilmeldung'];
		$this->assertSame( array( false, 15 ), array( $data['on'], $data['minutes'] ) );
		$this->assertFalse( $data['ready'] );

		$data = $this->answers( 200, 'POST', self::URL, array( 'on' => true, 'person' => $deputy, 'deputy' => $member, 'minutes' => 5 ) )['eilmeldung']; // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( true, 5, $deputy, $member ), array( $data['on'], $data['minutes'], $data['person'], $data['deputy'] ) );
		$this->assertSame( array( 'Geheim Deputy', 'Geheim Presenter' ), array_slice( array_column( $data['checks'], 'name' ), 0, 2 ) );
		$chosen = Presenters::of_show( $this->ids['show'] );
		$this->assertSame( array( $deputy, $member ), $chosen['ids'] );
		$this->assertSame( Rotation::FIXED, $chosen['mode'] );

		// What is left out stays.
		$data = $this->answers( 200, 'POST', self::URL, array( 'minutes' => 20 ) )['eilmeldung'];
		$this->assertSame( array( true, 20, $deputy, $member ), array( $data['on'], $data['minutes'], $data['person'], $data['deputy'] ) );

		foreach ( array(
			array( 'minutes' => 0 ),
			array( 'minutes' => 1441 ),
			array( 'minutes' => '5.5' ),
			array( 'minutes' => array( 5 ) ),
			array( 'person' => 0 ),
			array( 'person' => $member ),
		) as $wrong ) {
			$this->answers( 400, 'POST', self::URL, $wrong );
		}
		$this->assertSame( 20, Breaking::get( $this->ids['show'] )['minutes'] );
		$this->assertSame( array( $deputy, $member ), Presenters::of_show( $this->ids['show'] )['ids'] );
	}

	public function test_the_address_of_the_service_is_only_for_those_who_may_set_it_up(): void {
		$this->breaking_format();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertSame( '', $this->answers( 200, 'GET', '/sendungen/{show}' )['eilmeldung']['service'] );
		self::login( 'administrator' );
		$this->assertStringContainsString( 'avatar-service', $this->answers( 200, 'GET', '/sendungen/{show}' )['eilmeldung']['service'] );
	}

	public function test_an_episode_says_that_it_is_a_text_and_how_long_it_took(): void {
		$this->breaking_format();
		$episode = $this->ids['episode'];
		$start   = time() - 1000;
		Breaking::save( $this->ids['show'], true, 15 );
		Log::add( 'episode', $episode, 'triggered', Log::VIRTUAL, 0, array( 'at' => $start ) );
		foreach ( array( 'rendered', 'published' ) as $action ) {
			Log::add( 'episode', $episode, $action, Log::VIRTUAL, 0, array() );
		}
		$log = Tables::table( 'log' );
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "UPDATE {$log} SET created_at = %d WHERE object_id = %d AND action = 'rendered'", $start + 900, $episode ) ); // phpcs:ignore WordPress.DB
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( "UPDATE {$log} SET created_at = %d WHERE object_id = %d AND action = 'published'", $start + 300, $episode ) ); // phpcs:ignore WordPress.DB
		$post = self::factory()->post->create( array( 'post_type' => PostType::NAME, 'post_status' => 'draft' ) ); // phpcs:ignore WordPress.Arrays
		update_post_meta( $post, PostType::RECORD, array( 'episode_id' => $episode, 'text' => true, 'media' => array() ) ); // phpcs:ignore WordPress.Arrays
		$GLOBALS['wpdb']->update(
			Tables::table( 'episodes' ),
			array(
				'status'      => 'approved',
				'approved_at' => $start + 60,
				'post_id'     => $post,
			),
			array( 'id' => $episode )
		);
		wp_cache_flush();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->assertSame(
			array(
				'text'  => true,
				'times' => array(
					'triggered' => $start,
					'approved'  => $start + 60,
					'published' => $start + 300,
					'video'     => $start + 900,
				),
			),
			$this->answers( 200, 'GET', '/sendungen/folgen/{episode}' )['eilmeldung']
		);
		$this->assertSame( 'approved', Episodes::get( $episode )['status'] );
	}
}
