<?php
/**
 * Voices of presenters kept at fal, taken over from there, and who may see earlier orders.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\Shelf\People;
use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Maintenance\Module as Maintenance;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\PersonVoice;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/ShelfAnswers.php';

/**
 * No request leaves the test.
 */
class VoiceShelfTest extends RestCase {

	use ShelfAnswers;

	private const VOICE  = '/redaktion/mitarbeiter/{member}/stimme';
	private const ORDERS = self::VOICE . '/auftraege';

	public function set_up(): void {
		parent::set_up();
		self::login( 'administrator' );
		$file = get_temp_dir() . 'voice-shelf.png';
		imagepng( imagecreatetruecolor( 40, 30 ), $file );
		$this->ask( 'POST', '/redaktion/mitarbeiter/{member}', array( 'images' => array( self::factory()->attachment->create_upload_object( $file ) ) ) );
		update_option(
			Config::OPTION,
			array(
				'enabled'      => true,
				'driver'       => FalDriver::ID,
				'usd_per_1000' => 0.1,
			)
		);
	}

	/**
	 * Nothing is ever deleted and no model is started, whatever a test does.
	 */
	public function tear_down(): void {
		foreach ( $this->sent as $request ) {
			$this->assertNotSame( 'DELETE', $request['method'] );
			$this->assertStringNotContainsString( 'fal.run', $request['url'] );
		}
		parent::tear_down();
	}

	private function voice( array $fields, int $status = 200 ): array {
		return $this->ask( 'POST', self::VOICE, $fields, $status );
	}

	private function ask( string $method, string $path, ?array $fields = null, int $status = 200 ): array {
		$response = $this->call( $method, $path, $fields );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	private function say( string $kind, bool $consent = false ): void {
		$this->ask( 'POST', '/redaktion/mitarbeiter/{member}/herkunft', compact( 'kind', 'consent' ) );
	}

	private function agree( bool $consent = true ): array {
		return $this->ask( 'POST', self::VOICE . '/einwilligung', compact( 'consent' ) );
	}

	private function shelf(): ?array {
		return $this->ask( 'GET', self::VOICE )['shelf'];
	}

	private function decide( string $action, array $more = array(), int $status = 200 ): array {
		return $this->ask( 'POST', self::VOICE . '/ablage', $more + compact( 'action' ) + array( 'version' => $this->shelf()['theirs']['version'] ?? '' ), $status );
	}

	/**
	 * An invented person with a voice, kept at fal.
	 */
	private function keep(): void {
		$this->say( 'invented' );
		$this->voice(
			array(
				'voice'   => 'Calm_Woman',
				'speed'   => 0.9,
				'pitch'   => -2,
				'emotion' => 'happy',
			)
		);
		$this->connect_shelf();
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'], $this->shelf()['reason'] );
	}

	/**
	 * Collections of voices in the account.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function voices(): array {
		return array_filter( $this->rooms, static fn( array $room ): bool => str_starts_with( $room['description'] ?? '', 'Voice of a presenter' ) );
	}

	private function only_voice(): array {
		$this->assertCount( 1, $this->voices() );
		return current( $this->voices() );
	}

	/**
	 * Changes a line of the description at fal.
	 */
	private function rewrite( string $from, string $to ): void {
		$id                                = $this->only_voice()['id'];
		$this->rooms[ $id ]['description'] = str_replace( $from, $to, $this->rooms[ $id ]['description'] );
	}

	/**
	 * As if the last failed or unclear attempt was long ago.
	 */
	private function later( string $key = '_anh_fal_shelf_voice' ): void {
		foreach ( array( '_anh_fal_shelf', $key ) as $meta ) {
			$all = get_post_meta( $this->ids['member'], $meta, true );
			foreach ( is_array( $all ) ? $all : array() as $connection => $row ) {
				$all[ $connection ]['open'] = $row['open'] ? $row['open'] - DAY_IN_SECONDS : 0;
			}
			if ( $all ) {
				update_post_meta( $this->ids['member'], $meta, $all );
			}
		}
		update_post_meta( $this->ids['member'], '_anh_fal_shelf_due', ( time() - 1 ) . '-later' );
		wp_clear_scheduled_hook( Queue::HOOK );
		wp_schedule_single_event( time() - 1, Queue::HOOK );
		$this->transfer();
	}

	public function test_a_voice_is_kept_in_one_collection_and_only_changes_are_sent(): void {
		$this->keep();
		$voice = $this->only_voice();
		$this->assertSame( 'Geheim Presenter, voice', $voice['name'] );
		$this->assertMatchesRegularExpression( '/^Voice of a presenter, kept by Autonewshost \(anh-[0-9a-f]{16}\)\nFormat: 1\nModel: fal-ai\/minimax\/speech-2\.8-hd\nVoice: Calm_Woman\nSpeed: 0\.9\nPitch: -2\nEmotion: happy$/', $voice['description'] );
		$room = $this->ask( 'GET', '/redaktion/{home}' )['shelf']['collection']['id'];
		$this->assertContains( $room, $voice, 'It lies inside the collection of the newsroom.' );

		$this->sent = array();
		$this->voice( array( 'voice' => 'Calm_Woman' ) );
		$this->voice( array( 'prefer' => true ) );
		$this->assertFalse( wp_next_scheduled( Queue::HOOK ), 'Who speaks is no matter of fal.' );
		$this->voice( array( 'speed' => 1.1 ) );
		$this->voice( array( 'speed' => 1.2 ) );
		$this->assertSame( array(), $this->sent, 'Saving never waits for fal.' );
		$this->transfer();
		$this->assertSame( array( 'PATCH /v1/assets/collections/' . $voice['id'] ), $this->sent() );
		$this->assertStringContainsString( "Speed: 1.2\n", $this->only_voice()['description'] );
		$this->assertStringNotContainsStringIgnoringCase( 'prefer', $this->only_voice()['description'] );

		$this->sent = array();
		$this->ask( 'POST', '/redaktion/mitarbeiter/{member}', array( 'name' => 'Geheim Renamed' ) );
		$this->transfer();
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( array(), preg_grep( '/collections/', $this->sent() ) );
		$this->only_voice();
	}

	public function test_only_the_person_whose_voice_changed_is_due(): void {
		$this->keep();
		$first               = $this->ids['member'];
		$this->ids['member'] = Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'presenter',
				'name'        => 'Second',
			)
		);
		$this->transfer();
		$this->voice( array( 'voice' => 'Abbess' ) );
		$this->assertTrue( Queue::waits( $this->ids['member'] ) );
		$this->assertFalse( Queue::waits( $first ) );
	}

	public function test_nothing_leaves_the_site_while_the_switch_is_off(): void {
		$this->connect_shelf( 'off' );
		$this->say( 'invented' );
		$this->voice( array( 'voice' => 'Calm_Woman' ) );
		$this->transfer();
		$this->assertSame( array(), $this->sent );
		$this->assertNull( $this->shelf() );
		$this->ask( 'POST', self::VOICE . '/ablage', array( 'action' => 'check' ), 400 );
	}

	public function test_a_lost_answer_makes_no_second_collection(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$this->transfer();
		$this->trouble = array( 'POST assets/collections' => 'lost' );
		$this->voice( array( 'voice' => 'Calm_Woman' ) );
		$this->transfer();
		$this->only_voice();
		$this->assertSame( 'failed', $this->shelf()['state'] );
		$this->assertStringNotContainsString( 'secret', $this->shelf()['reason'] );
		$this->trouble = array();
		$this->voice( array( 'speed' => 1.5 ) ); // Changed before the outcome was clear.
		$this->later();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertStringContainsString( "Speed: 1.5\n", $this->only_voice()['description'] );
		// The same for a change.
		$this->trouble = array( 'PATCH assets/collections' => 'lost' );
		$this->voice( array( 'speed' => 1.6 ) );
		$this->transfer();
		$this->trouble = array();
		$this->voice( array( 'speed' => 1.7 ) );
		$this->later();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertStringContainsString( "Speed: 1.7\n", $this->only_voice()['description'] );
	}

	public function test_a_request_that_never_arrived_is_repeated_only_later(): void {
		$this->say( 'invented' );
		$this->connect_shelf();
		$this->transfer();
		$this->trouble = array( 'POST assets/collections' => 'never' );
		$this->voice( array( 'voice' => 'Calm_Woman' ) );
		$this->transfer();
		$this->trouble = array();
		$this->decide( 'check' );
		$this->transfer();
		$this->assertSame( array(), $this->voices() );
		$this->assertStringContainsString( 'unclear', $this->shelf()['reason'] );
		$this->later();
		$this->only_voice();
	}

	public function test_the_voice_does_not_wait_for_the_pictures_nor_they_for_it(): void {
		$this->say( 'real' );
		$this->agree();
		$this->voice( array( 'voice' => 'Calm_Woman' ) );
		$this->connect_shelf();
		$this->transfer();
		$person = $this->ask( 'GET', '/redaktion/mitarbeiter/{member}' )['shelf'];
		$this->assertSame( array( 'held', 'stored' ), array( $person['state'], $this->shelf()['state'] ) );

		$this->say( 'invented' );
		$this->trouble = array( 'POST assets/characters' => 500 );
		$this->voice( array( 'voice' => 'Abbess' ) );
		$this->transfer();
		$person = $this->ask( 'GET', '/redaktion/mitarbeiter/{member}' )['shelf'];
		$this->assertSame( array( 'failed', 'stored' ), array( $person['state'], $this->shelf()['state'] ) );
		$this->assertStringContainsString( 'Voice: Abbess', $this->only_voice()['description'] );

		$this->trouble = array( 'PATCH assets/collections' => 500 );
		$this->voice( array( 'voice' => 'Calm_Woman' ) );
		$this->later();
		$person = $this->ask( 'GET', '/redaktion/mitarbeiter/{member}' )['shelf'];
		$this->assertSame( array( 'stored', 'failed' ), array( $person['state'], $this->shelf()['state'] ) );
		$this->assertCount( 1, $this->people );
		$this->assertGreaterThan( time(), $this->shelf()['again'] );
		$this->trouble = array();
		$this->later();
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_a_real_voice_needs_a_consent_of_its_own(): void {
		$this->voice( array( 'voice' => 'Calm_Woman' ) );
		$this->connect_shelf();
		$this->transfer();
		$this->assertSame( 'held', $this->shelf()['state'] );
		$this->assertStringContainsString( 'invented or real', $this->shelf()['reason'] );
		$this->ask( 'POST', self::VOICE . '/einwilligung', array( 'consent' => true ), 400 );

		$this->say( 'real', true );
		$this->transfer();
		$this->assertCount( 1, $this->people, 'The pictures may go.' );
		$this->assertSame( array(), $this->voices() );
		$this->assertStringContainsString( 'consent for pictures', $this->shelf()['reason'] );

		$this->agree();
		$this->say( 'real', true ); // Says nothing about the voice, so that stays.
		$this->assertTrue( $this->shelf()['statement']['voice'] );
		$this->transfer();
		$this->only_voice();

		$this->agree( false );
		$this->voice( array( 'speed' => 2 ) );
		$this->transfer();
		$this->assertSame( 'held', $this->shelf()['state'] );
		$this->assertStringNotContainsString( 'Speed: 2', $this->only_voice()['description'] );
		$this->say( 'invented' );
		$this->transfer();
		$this->assertStringContainsString( 'Speed: 2', $this->only_voice()['description'] );
	}

	public function test_a_change_at_fal_asks_which_version_counts(): void {
		$this->keep();
		$this->rewrite( 'Speed: 0.9', 'Speed: 1.3' );
		do_action( Maintenance::HOOK );
		$this->transfer();
		$shelf = $this->shelf();
		$this->assertSame( array( 'changed', true, 1.3 ), array( $shelf['state'], $shelf['theirs']['usable'], $shelf['theirs']['voice']['speed'] ) );
		$this->sent = array();
		$this->voice( array( 'pitch' => 5 ) );
		$this->transfer();
		$this->assertSame( array(), $this->sent() );
		// Changed once more after somebody has looked at it.
		$old = $this->shelf()['theirs']['version'];
		$this->rewrite( 'Speed: 1.3', 'Speed: 1.4' );
		$this->decide( 'fal', array( 'version' => $old ), 400 );
		$this->assertSame( 0.9, PersonVoice::of( $this->ids['member'] )['speed'] );
		$this->transfer();
		$answer = $this->decide( 'fal' );
		$this->assertSame( array( 1.4, -2, false ), array( $answer['speed'], $answer['pitch'], $answer['prefer'] ) );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->assertSame( array(), $this->sent() );

		$this->rewrite( 'Speed: 1.4', 'Speed: 0.7' );
		$this->decide( 'check' );
		$this->transfer();
		$this->decide( 'anh' );
		$this->transfer();
		$this->assertStringContainsString( 'Speed: 1.4', $this->only_voice()['description'] );
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->decide( 'anh', array(), 400 );
	}

	/** @return array<string,array{0:string,1:string}> */
	public static function foreign(): array {
		return array(
			'free text'     => array( 'Format: 1', 'Hello' ),
			'other format'  => array( 'Format: 1', 'Format: 2' ),
			'other model'   => array( 'speech-2.8-hd', 'speech-9' ),
			'unknown voice' => array( 'Voice: Calm_Woman', 'Voice: moss_audio_clone_1' ),
			'too fast'      => array( 'Speed: 0.9', 'Speed: 9' ),
			'not a number'  => array( 'Speed: 0.9', 'Speed: fast' ),
			'too high'      => array( 'Pitch: -2', 'Pitch: 13' ),
			'unknown mood'  => array( 'Emotion: happy', 'Emotion: <b>evil</b>' ),
			'two voices'    => array( 'Voice: Calm_Woman', "Voice: Calm_Woman\nVoice: Abbess" ),
		);
	}

	/** @dataProvider foreign */
	public function test_what_cannot_be_used_leaves_the_voice_alone( string $from, string $to ): void {
		$this->keep();
		$before = PersonVoice::of( $this->ids['member'] );
		$this->rewrite( $from, $to );
		$this->decide( 'check' );
		$this->transfer();
		$shelf = $this->shelf();
		$this->assertSame( array( 'changed', false ), array( $shelf['state'], $shelf['theirs']['usable'] ) );
		$this->assertStringContainsString( 'keeps the voice', $this->decide( 'fal', array(), 400 )['message'] );
		$this->assertSame( $before, PersonVoice::of( $this->ids['member'] ) );
		$this->decide( 'anh' );
		$this->transfer();
		$this->assertStringContainsString( "Voice: Calm_Woman\nSpeed: 0.9\nPitch: -2\nEmotion: happy", $this->only_voice()['description'] );
	}

	public function test_a_form_may_change_line_ends(): void {
		$this->keep();
		$this->rewrite( "\n", "\r\n" );
		$this->decide( 'check' );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
	}

	public function test_a_voice_deleted_at_fal_comes_back_only_on_request(): void {
		$this->keep();
		unset( $this->rooms[ $this->only_voice()['id'] ] );
		$this->voice( array( 'speed' => 1.5 ) );
		$this->transfer();
		$this->assertSame( 'gone', $this->shelf()['state'] );
		$this->assertSame( array(), $this->voices() );
		$this->decide( 'new' );
		$this->transfer();
		$this->assertStringContainsString( 'Speed: 1.5', $this->only_voice()['description'] );
	}

	public function test_a_voice_removed_here_can_be_taken_from_fal_again(): void {
		$this->keep();
		$this->voice(
			array(
				'voice' => '',
				'speed' => 1,
			)
		);
		$this->transfer();
		$this->only_voice();
		$shelf = $this->shelf();
		$this->assertSame( array( '', true ), array( $shelf['state'], $shelf['source'] ) );
		$answer = $this->decide( 'take' );
		$this->assertSame( array( 'Calm_Woman', 0.9, -2, 'happy', false ), array( $answer['voice'], $answer['speed'], $answer['pitch'], $answer['emotion'], $answer['prefer'] ) );
		$this->transfer();
		$this->assertSame( 'stored', $this->shelf()['state'] );
		$this->decide( 'take', array(), 400 );
	}

	/**
	 * A second person who is the character of the first one, in another newsroom.
	 */
	private function second(): int {
		$character = current( $this->people );
		$id        = People::take(
			Actor::real( get_current_user_id() ),
			$character + array( 'images' => array() ),
			array(
				'confirmed'   => true,
				'newsroom_id' => $this->ids['general'],
				'name'        => $character['name'],
				'appearance'  => $character['description'],
				'images'      => array(),
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	public function test_a_character_brings_its_voice_into_a_second_newsroom(): void {
		$this->keep();
		$this->ids['member'] = $this->second();
		$this->assertSame(
			array(
				'voice'   => 'Calm_Woman',
				'speed'   => 0.9,
				'pitch'   => -2,
				'emotion' => 'happy',
				'prefer'  => false,
			),
			array_intersect_key( $this->ask( 'GET', self::VOICE ), array_flip( array( 'voice', 'speed', 'pitch', 'emotion', 'prefer' ) ) )
		);
		$this->say( 'invented' );
		$this->transfer();
		$this->assertCount( 1, $this->people );
		$this->assertCount( 2, $this->voices(), 'Each person has settings of their own from now on.' );
	}

	public function test_a_character_with_an_unusable_voice_comes_without_it_and_says_why(): void {
		$this->keep();
		$this->rewrite( 'Voice: Calm_Woman', 'Voice: cloned' );
		$this->ids['member'] = $this->second();
		$this->assertSame( '', $this->ask( 'GET', self::VOICE )['voice'] );
		$this->assertStringContainsString( 'not supported', $this->shelf()['note'] );
		$this->voice( array( 'voice' => 'Abbess' ) );
		$this->assertSame( '', $this->shelf()['note'] );
	}

	public function test_only_administrators_take_over_and_only_presenters_have_a_voice(): void {
		$this->keep();
		self::login( 'anh_observer', $this->ids['home'] );
		$seen = $this->ask( 'GET', self::VOICE );
		$this->assertSame( 'Calm_Woman', $seen['voice'] );
		$this->assertSame( array( false, false, false ), array( $seen['can']['edit'], $seen['can']['take'], $seen['can']['choose'] ) );
		$this->voice( array( 'prefer' => true ), 403 );
		$this->decide( 'take', array(), 403 );
		$this->ask( 'GET', self::ORDERS, null, 403 );
		self::login( 'administrator' );
		$this->ask( 'POST', '/redaktion/mitarbeiter/{member}', array( 'role' => 'editor' ) );
		$this->assertSame( array( 'available' => false ), $this->ask( 'GET', self::VOICE ) );
	}

	private static function order( array $setting, string $sound = 'https://v3.fal.media/files/a.mp3' ): array {
		return array(
			'request_id'  => 'req-1',
			'endpoint_id' => FalDriver::SPEECH,
			'ended_at'    => '2026-12-29T10:00:00Z',
			'json_input'  => array(
				'prompt'        => 'Geheimtext <b>von</b> gestern ' . str_repeat( 'lang ', 60 ),
				'voice_setting' => $setting,
			),
			'json_output' => array( 'audio' => array( 'url' => $sound ) ),
		);
	}

	public function test_earlier_orders_are_shown_and_never_stored(): void {
		global $wpdb;
		$this->connect_shelf();
		$this->orders      = array_fill( 0, 21, self::order( array( 'voice_id' => 'Abbess' ) ) );
		$this->orders[1]   = self::order(
			array(
				'voice_id' => 'my-clone',
				'speed'    => 1.2,
			),
			'https://evil.example.org/a.mp3'
		);
		$this->orders[2]   = self::order(
			array(
				'voice_id' => 'Abbess',
				'speed'    => 7,
			)
		);
		$this->orders[3]   = array( 'json_input' => 'odd' );
		$this->orders[20]  = self::order(
			array(
				'voice_id' => 'Calm_Woman',
				'speed'    => 0.8,
				'pitch'    => 3,
				'emotion'  => 'sad',
			)
		);
		$page              = $this->ask( 'GET', self::ORDERS );
		list( $url, $all ) = array( end( $this->sent )['url'], $page['items'] );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame( array( FalDriver::SPEECH, 'payloads', 'success' ), array( $query['endpoint_id'], $query['expand'], $query['status'] ) );
		$this->assertLessThanOrEqual( 90 * DAY_IN_SECONDS, time() - strtotime( $query['start'] ) );
		$this->assertStringContainsString( 'shelf-secret-123:abcdef', end( $this->sent )['headers']['Authorization'] );
		$this->assertCount( 20, $all );
		$this->assertSame( array( 'Abbess', true, 'https://v3.fal.media/files/a.mp3' ), array( $all[0]['name'], $all[0]['usable'], $all[0]['sound'] ) );
		$this->assertStringStartsWith( 'Geheimtext von gestern', $all[0]['text'] );
		$this->assertLessThan( 150, mb_strlen( $all[0]['text'] ) );
		$this->assertSame( array( '', 'my-clone', false, '' ), array( $all[1]['name'], $all[1]['voice'], $all[1]['usable'], $all[1]['sound'] ) );
		$this->assertFalse( $all[2]['usable'] );
		$this->assertFalse( $all[3]['usable'] );
		$second = $this->ask( 'GET', self::ORDERS . '?cursor=' . $page['cursor'] );
		$this->assertSame( '', $second['cursor'] );
		$this->assertSame( array( 'Calm_Woman', 0.8, 3, 'sad' ), array( $second['items'][0]['voice'], $second['items'][0]['speed'], $second['items'][0]['pitch'], $second['items'][0]['emotion'] ) );

		$answer = $this->voice( array_intersect_key( $second['items'][0], array_flip( array( 'voice', 'speed', 'pitch', 'emotion' ) ) ) );
		$this->assertSame( array( 'Calm_Woman', false ), array( $answer['voice'], $answer['prefer'] ) );
		$this->voice( array( 'voice' => 'my-clone' ), 400 );
		foreach ( $wpdb->get_col( 'SHOW TABLES' ) as $table ) {
			$this->assertStringNotContainsString( 'Geheimtext', (string) wp_json_encode( $wpdb->get_results( "SELECT * FROM `$table`" ) ), $table ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- name from the database.
		}
	}

	public function test_a_key_without_the_right_to_read_orders_is_explained(): void {
		$this->connect_shelf();
		$this->trouble = array( 'GET by-endpoint' => 403 );
		$response      = $this->call( 'GET', self::ORDERS );
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertStringContainsString( 'models:requests:read', $response->get_data()['message'] );
		$this->trouble = array( 'GET by-endpoint' => 'never' );
		$this->assertStringNotContainsString( 'secret', $this->call( 'GET', self::ORDERS )->get_data()['message'] );
	}

	/**
	 * A voice that was taken over speaks, once the service is set up.
	 */
	public function test_the_server_goes_on_speaking_until_the_service_is_set_up(): void {
		$id     = $this->ids['member'];
		$driver = new FalDriver();
		$this->assertSame( PersonVoice::SERVER, PersonVoice::speaker( $id, $driver, true ) );
		$this->keep();
		$this->voice( array( 'voice' => '' ) );
		$this->decide( 'take' );
		$this->assertSame( PersonVoice::SERVER, PersonVoice::speaker( $id, $driver, true ) );
		$this->assertTrue( Config::save( true, 'fal', 'service-key', 5.0, 1.0, false, array( 'prices' => array( Config::model() => 3.0 ) ) ) );
		$this->assertSame( '', Config::missing() );
		$this->assertSame( PersonVoice::SERVICE, PersonVoice::speaker( $id, $driver, true ) );
	}

	public function test_only_a_voice_at_fal_is_enough_for_the_daily_check(): void {
		$this->say( 'real' );
		$this->agree();
		$this->voice( array( 'voice' => 'Calm_Woman' ) );
		$this->connect_shelf();
		$this->transfer();
		$this->assertSame( array( 'Geheim Presenter' ), People::kept( $this->ids['home'] ) );
		$this->rewrite( 'Speed: 1', 'Speed: 2' );
		do_action( Maintenance::HOOK );
		$this->transfer();
		$this->assertSame( 'changed', $this->shelf()['state'] );
	}
}
