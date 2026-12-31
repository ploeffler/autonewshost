<?php
/**
 * What the REST routes store and answer.
 *
 * @package Autonewshost
 */

use Autonewshost\I18n\Voices;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Publish\Telegram\Config as Telegram;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema as Tables;
use Autonewshost\Data\Usage;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Publish\Publisher;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Migration\Names;
use Autonewshost\Migration\Takeover;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\ServiceAccount;
use Autonewshost\Render\Core\State;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Access;
use Autonewshost\Studio\Repository as Studios;
use Autonewshost\Studio\Station;
use Autonewshost\Usage\Report;

require_once __DIR__ . '/RestCase.php';

/**
 * Partial changes, paging, conflicts and the way into the published post.
 */
class RestBehaviourTest extends RestCase {

	private function chief(): int {
		return self::login( 'anh_editor_in_chief', $this->ids['home'], $this->ids['general'] );
	}

	/**
	 * Sends a request that must succeed.
	 *
	 * @param array<string,mixed>|null $body Body.
	 * @return mixed
	 */
	private function ok( string $method, string $path, ?array $body = null ) {
		$response = $this->call( $method, $path, $body );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	/**
	 * Sends a request that must fail with a status.
	 *
	 * @param array<string,mixed>|null $body Body.
	 * @return array<string,mixed>
	 */
	private function refused( int $status, string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, $path, $body );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	public function test_a_changed_show_keeps_what_was_left_out(): void {
		$this->chief();
		$before = Template::get( $this->ids['show'] );
		$data   = $this->ok( 'POST', '/sendungen/{show}', array( 'title' => 'Renamed' ) );
		$this->assertSame( 'Renamed', $data['title'] );
		$this->assertSame( array( 'title' => 'Renamed' ) + $before, array( 'title' => 'Renamed' ) + Template::get( $this->ids['show'] ) );

		$this->ok(
			'POST',
			'/sendungen/{show}',
			array(
				'include_unverifiable' => 'false',
				'sections'             => array( array( 'section' => 'kultur' ) ),
			)
		);
		$show = Template::get( $this->ids['show'] );
		$this->assertFalse( $show['include_unverifiable'] );
		$this->assertSame(
			array(
				array(
					'section' => 'kultur',
					'weight'  => 1,
				),
			),
			$show['sections']
		);
		$errors = $this->refused( 400, 'POST', '/sendungen/{show}', array( 'title' => '' ) );
		$this->assertNotEmpty( $errors['data']['errors'] );
	}

	public function test_only_approvers_change_what_goes_on_air_without_a_person(): void {
		self::login( 'anh_editor', $this->ids['home'] );
		$this->refused( 403, 'POST', '/sendungen/{show}', array( 'approval' => 'auto' ) );
		$this->refused( 403, 'POST', '/sendungen/{show}/freigaberegeln', array( 'max_per_day' => 9 ) );
	}

	public function test_a_state_needs_a_clear_answer(): void {
		$this->chief();
		$this->refused( 400, 'POST', '/sendungen/{show}/status', array() );
		$this->refused( 400, 'POST', '/sendungen/{show}/zeitplan', array() );
		$this->assertFalse( $this->ok( 'POST', '/sendungen/{show}/status', array( 'active' => 'false' ) )['active'] );
		$this->assertSame( 'draft', get_post_status( $this->ids['show'] ) );
	}

	public function test_limits_and_release_rules_are_kept_apart(): void {
		$this->chief();
		$this->ok( 'POST', '/sendungen/{show}/freigaberegeln', array( 'second_review' => true ) );
		$data = $this->ok( 'POST', '/sendungen/{show}/grenzen', array( 'max_month_usd' => 30 ) );
		$this->assertTrue( $data['release']['second_review'] );
		$this->assertSame( 30.0, $data['limits']['max_month_usd'] );
		$this->assertNull( $this->ok( 'POST', '/sendungen/{show}/grenzen', array( 'max_month_usd' => null ) )['limits']['max_month_usd'] );
		$this->refused( 400, 'POST', '/sendungen/{show}/grenzen', array( 'max_cost_usd' => -1 ) );
	}

	public function test_costs_are_only_shown_to_those_who_may_see_them(): void {
		self::login( 'anh_editor', $this->ids['home'] );
		$this->assertNull( $this->ok( 'GET', '/sendungen/{show}' )['limits'] );
	}

	public function test_a_new_schedule_reaches_the_show_and_a_change_keeps_it(): void {
		$this->chief();
		$plan = $this->ok(
			'POST',
			'/sendungen/zeitplaene',
			array(
				'title' => 'Morning',
				'times' => array( '6:00', '18:30' ),
				'shows' => array( '{show}' ),
			)
		);
		$this->assertSame( array( '06:00', '18:30' ), $plan['times'] );
		$this->assertSame( $plan['id'], Template::get( $this->ids['show'] )['schedule_id'] );
		$this->assertGreaterThan( time(), $plan['next'] );

		$plan = $this->ok( 'POST', '/sendungen/zeitplaene/' . $plan['id'], array( 'enabled' => 'false' ) );
		$this->assertFalse( $plan['enabled'] );
		$this->assertSame( array( '06:00', '18:30' ), $plan['times'] );
		$this->assertSame( array( $this->ids['show'] ), array_column( $plan['shows'], 'id' ) );
		$this->assertSame( 0, $plan['next'] );
	}

	public function test_a_shared_studio_hides_other_shows_and_cannot_be_changed(): void {
		self::login( 'anh_producer', $this->ids['general'] );
		$studio = $this->ok( 'GET', '/sendungen/studios/{studio}' );
		$this->assertSame( array( array(), 1, false ), array( $studio['shows'], $studio['other_shows'], $studio['can']['edit'] ) );
		$this->refused( 403, 'POST', '/sendungen/studios/{studio}', array( 'title' => 'Mine' ) );
	}

	public function test_a_studio_keeps_its_shows_and_can_be_trashed(): void {
		self::login( 'anh_producer', $this->ids['home'] );
		$studio = $this->ok( 'POST', '/sendungen/studios/{studio}', array( 'accent_color' => '#ff0000' ) );
		$this->assertSame( array( '#ff0000', 'Blue studio' ), array( $studio['accent_color'], $studio['title'] ) );
		$this->assertSame( $this->ids['studio'], Template::get( $this->ids['show'] )['studio_id'] );
		$this->ok( 'DELETE', '/sendungen/studios/{studio}' );
		$this->assertSame( array(), Studios::get( $this->ids['studio'] ) );
		$this->refused( 404, 'GET', '/sendungen/studios/{studio}' );
	}

	public function test_an_episode_on_demand_is_a_job(): void {
		$user    = self::login( 'anh_producer', $this->ids['home'] );
		$episode = $this->ok( 'POST', '/sendungen/{show}/folge' )['episode_id'];
		$job     = $GLOBALS['wpdb']->get_row( $GLOBALS['wpdb']->prepare( 'SELECT * FROM ' . Tables::table( 'jobs' ) . ' WHERE episode_id = %d', $episode ) );
		$this->assertSame( array( Schedule::JOB, Jobs::QUEUED ), array( $job->type, $job->status ) );
		$log = Log::of( 'episode', $episode );
		$this->assertSame( array( 'requested', $user ), array( end( $log )['action'], (int) end( $log )['actor_id'] ) );

		wp_update_post(
			array(
				'ID'          => $this->ids['show'],
				'post_status' => 'draft',
			)
		);
		$this->refused( 400, 'POST', '/sendungen/{show}/folge' );
	}

	public function test_episodes_are_paged_and_filtered(): void {
		$this->chief();
		$this->episode( $this->ids['show'], 60 );
		$this->episode( $this->ids['other'], 60 );
		$response = $this->call( 'GET', '/sendungen/folgen?per_page=2&page=2' );
		$this->assertCount( 1, $response->get_data() );
		$this->assertSame( array( '3', '2' ), array( $response->get_headers()['X-WP-Total'], $response->get_headers()['X-WP-TotalPages'] ) );
		$this->assertCount( 2, $this->ok( 'GET', '/sendungen/folgen?show={show}&status=pending,draft' ) );
		$this->assertCount( 0, $this->ok( 'GET', '/sendungen/folgen?status=approved' ) );
	}

	public function test_an_episode_shows_script_and_the_open_decisions(): void {
		$this->chief();
		$episode = $this->ok( 'GET', '/sendungen/folgen/{episode}' );
		$this->assertSame( $this->ids['hash'], $episode['hash'] );
		$this->assertStringContainsString( 'Geheim', implode( ' ', array_column( $episode['script']['segments'], 'text' ) ) );
		$this->assertTrue( $episode['can']['approve'] );
		$this->assertFalse( $episode['can']['withdraw'] );
		self::login( 'anh_editor', $this->ids['home'] );
		$this->assertFalse( $this->ok( 'GET', '/sendungen/folgen/{episode}' )['can']['approve'] );
	}

	public function test_a_correction_reaches_the_story(): void {
		$this->chief();
		$claims = $this->ok(
			'POST',
			'/meldungen/{story}/aussagen/{key}',
			array(
				'action' => 'falsch',
				'note'   => 'Still closed',
			)
		)['claims'];
		$this->assertSame( array( 'falsch', 'Still closed', false ), array( $claims[0]['verdict'], $claims[0]['note'], $claims[0]['hidden'] ) );
		$this->assertSame( 'Geheim Paper', $claims[0]['evidence'][0]['publisher'] );
		$this->refused( 400, 'POST', '/meldungen/{story}/aussagen/{key}', array( 'action' => 'hide' ) );
		$this->refused( 400, 'POST', '/meldungen/{story}/aussagen/{key}', array( 'action' => 'unknown' ) );
		$this->refused( 404, 'POST', '/meldungen/{story}/aussagen/' . str_repeat( '0', 64 ), array( 'action' => 'richtig' ) );
	}

	public function test_a_hidden_statement_leaves_the_published_post(): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'events' ), array( 'post_id' => 0 ), array( 'id' => $this->ids['story'] ) );
		update_option( Publisher::THRESHOLD_OPTION, 1 );
		Publisher::publish_event( $this->ids['story'] );
		$post = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM %i WHERE id = %d', Schema::table( 'events' ), $this->ids['story'] ) );
		$this->assertGreaterThan( 0, $post );
		wp_update_post(
			array(
				'ID'          => $post,
				'post_status' => 'publish',
			)
		);
		$count = static fn(): int => substr_count( get_post( $post )->post_content, self::STATEMENT );
		$shown = $count();

		$this->chief();
		$hide = array(
			'action' => 'hide',
			'reason' => 'Not true',
		);
		$this->assertTrue( $this->ok( 'POST', '/meldungen/{story}/aussagen/{key}', $hide )['claims'][0]['hidden'] );
		$this->assertLessThan( $shown, $count() );
		$this->assertSame( 'publish', get_post_status( $post ) );

		$this->ok(
			'POST',
			'/meldungen/{story}/aussagen/{key}',
			array(
				'action' => 'show',
				'reason' => 'Checked again',
			)
		);
		$this->assertSame( $shown, $count() );
	}

	public function test_a_story_is_released_and_marked_once(): void {
		self::login( 'anh_approver', $this->ids['home'] );
		$this->assertSame( 'publish', $this->ok( 'POST', '/meldungen/{story}/freigabe' )['post']['status'] );
		$this->refused( 409, 'POST', '/meldungen/{story}/freigabe' );
		self::login( 'anh_editor', $this->ids['home'] );
		$this->assertTrue( $this->ok( 'POST', '/meldungen/{story}/eilmeldung' )['breaking'] );
		$this->refused( 409, 'POST', '/meldungen/{story}/eilmeldung' );
		$this->assertCount( 1, $this->ok( 'GET', '/meldungen?breaking=true' ) );
	}

	public function test_stories_are_filtered(): void {
		$this->chief();
		$this->assertSame( array( $this->ids['story'] ), array_column( $this->ok( 'GET', '/meldungen?search=Salzburg&rating=multiple&post=pending' ), 'id' ) );
		foreach ( array( 'search=Nowhere', 'rating=single', 'post=publish', 'post=none', 'breaking=true', 'status=new', 'newsroom={general}' ) as $filter ) {
			$this->assertSame( array(), $this->ok( 'GET', '/meldungen?' . $filter ), $filter );
		}
	}

	public function test_a_section_that_others_may_not_view_stays_hidden(): void {
		update_option(
			Autonewshost\Newsdesk\Publish\Rights::OPTION,
			array( 'Politik' => array( 'view' => array( 'anh_operator' ) ) )
		);
		$this->chief();
		$response = $this->call( 'GET', '/meldungen' );
		$this->assertSame( array( array(), '0' ), array( $response->get_data(), $response->get_headers()['X-WP-Total'] ) );
		$this->refused( 403, 'GET', '/meldungen/{story}' );
		self::login( 'administrator' );
		$this->assertCount( 1, $this->ok( 'GET', '/meldungen' ) );
	}

	public function test_a_topic_keeps_what_was_left_out(): void {
		$this->chief();
		$topic = $this->ok(
			'POST',
			'/meldungen/schwerpunkte',
			array(
				'name'  => 'Floods',
				'rules' => 'flood',
				'auto'  => true,
			)
		);
		$topic = $this->ok( 'POST', '/meldungen/schwerpunkte/' . $topic['id'], array( 'status' => 'closed' ) );
		$this->assertSame( array( 'Floods', 'flood', true, 'closed' ), array( $topic['name'], $topic['rules'], $topic['auto'], $topic['status'] ) );
		$this->assertCount( 1, $this->ok( 'GET', '/meldungen/schwerpunkte?status=closed' ) );
		$this->ok( 'DELETE', '/meldungen/schwerpunkte/' . $topic['id'] );
		$this->refused( 404, 'GET', '/meldungen/schwerpunkte/' . $topic['id'] );
	}

	public function test_a_newsroom_keeps_what_was_left_out(): void {
		$this->chief();
		$room = $this->ok(
			'POST',
			'/redaktion/{home}',
			array(
				'description' => 'Changed',
				'style'       => array( 'tone' => 'calm' ),
			)
		);
		$this->assertSame( array( 'Geheim Newsroom', array( 'politik' ), 'de', 'calm' ), array( $room['name'], $room['ressorts'], $room['language'], $room['style']['tone'] ) );
		$this->refused( 400, 'DELETE', '/redaktion/{home}', array( 'confirmed' => true ) );
		self::login( 'administrator' );
		$this->refused( 400, 'DELETE', '/redaktion/{empty}' );
		$this->ok( 'DELETE', '/redaktion/{empty}?confirmed=true' );
		$this->refused( 404, 'GET', '/redaktion/{empty}' );
	}

	public function test_a_tone_from_an_older_version_counts_once_it_is_saved(): void {
		Repository::save_newsroom(
			array(
				'id'    => $this->ids['home'],
				'style' => array( 'tone' => 'calm' ),
			)
		);
		$this->chief();
		$style = fn( array $body ): array => $this->ok( 'POST', '/redaktion/{home}', $body )['style'];
		$this->assertSame( '', $style( array( 'description' => 'Changed' ) )['tone_confirmed'] );
		$this->assertSame( '', $style( array( 'style' => array( 'greeting' => 'Hi', 'tone_confirmed' => '1' ) ) )['tone_confirmed'], 'Nobody has seen the tone.' ); // phpcs:ignore WordPress.Arrays
		$saved = $style( array( 'style' => array( 'tone' => 'calm' ) ) );
		$this->assertSame( array( 'calm', '1', 'Hi' ), array( $saved['tone'], $saved['tone_confirmed'], $saved['greeting'] ) );
	}

	public function test_orientation_and_way_of_speaking_are_checked_and_need_the_newsroom(): void {
		$this->chief();
		$sent  = array(
			'audience'     => 'Families',
			'region'       => 'Graz',
			'topics_first' => " Kultur \r\n\nOper",
			'topics_never' => array( 'Lotto', 'Quiz' ),
			'knowledge'    => 'little',
		);
		$style = $this->ok( 'POST', '/redaktion/{home}', array( 'style' => $sent ) )['style'];
		$this->assertSame( array_replace( $sent, array( 'topics_first' => "Kultur\nOper", 'topics_never' => "Lotto\nQuiz" ) ), array_intersect_key( $style, $sent ) ); // phpcs:ignore WordPress.Arrays
		$this->refused( 400, 'POST', '/redaktion/{home}', array( 'style' => array( 'tone' => str_repeat( 'ä', 301 ) ) ) );
		$this->refused( 400, 'POST', '/redaktion/{home}', array( 'style' => array( 'knowledge' => 'all' ) ) );

		$member = '/redaktion/mitarbeiter/{member}';
		$this->assertSame( 'lively', $this->ok( 'POST', $member, array( 'speaking_style' => " lively\n" ) )['speaking_style'] );
		$this->assertSame( 'lively', $this->ok( 'POST', $member, array( 'appearance' => 'Blue' ) )['speaking_style'] );
		$this->refused( 400, 'POST', $member, array( 'name' => 'Other', 'speaking_style' => str_repeat( 'ä', 301 ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 'Geheim Presenter', $this->ok( 'GET', $member )['name'] );

		self::login( 'anh_chief', $this->ids['general'] );
		$this->refused( 403, 'POST', '/redaktion/{home}', array( 'style' => $sent ) );
		$this->refused( 403, 'POST', $member, array( 'speaking_style' => 'calm' ) );
	}

	public function test_the_forms_get_all_voices_by_language(): void {
		self::login( 'administrator' );
		$this->assertSame( Voices::all(), $this->ok( 'GET', '/redaktion/auswahl' )['voices'] );
		$choices = $this->ok( 'GET', '/einrichtung?newsroom={home}' )['choices'];
		$this->assertSame( array( Voices::all(), 'de' ), array( $choices['voices'], $choices['language'] ) );
	}

	public function test_a_presenter_keeps_what_was_left_out(): void {
		$this->chief();
		$member = $this->ok(
			'POST',
			'/redaktion/mitarbeiter/{member}',
			array(
				'appearance' => 'Blue jacket',
				'weekdays'   => array( 1, 2 ),
			)
		);
		$this->assertSame( array( 'Geheim Presenter', 'anna', array( 'Evening' ), 'Blue jacket', array( 1, 2 ) ), array( $member['name'], $member['voice'], $member['duties'], $member['appearance'], $member['weekdays'] ) );
		$member = $this->ok( 'POST', '/redaktion/mitarbeiter/{member}', array( 'voice' => 'berta' ) );
		$this->assertSame( array( 'berta', 'Blue jacket' ), array( $member['voice'], $member['appearance'] ) );
	}

	public function test_the_visual_style_of_a_presenter(): void {
		$url    = '/redaktion/mitarbeiter/{member}';
		$look   = fn( array $member ): array => array( $member['style'], $member['style_text'], $member['style_name'] );
		$this->chief();
		$before = $this->ok(
			'POST',
			$url,
			array(
				'appearance'     => 'Blue jacket',
				'speaking_style' => 'lively',
				'motion_prompt'  => 'Calm nods',
				'weekdays'       => array( 1, 2 ),
			)
		);
		$this->assertSame( array( '', '', '' ), $look( $before ) );

		// Alone it changes nothing else, and other fields do not touch it.
		$styled = $this->ok( 'POST', $url, array( 'style' => 'flat-graphic', 'style_text' => 'left over' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( 'flat-graphic', '', 'Flat graphic' ), $look( $styled ) );
		$same = array_flip( array( 'style', 'style_name' ) );
		$this->assertSame( array_diff_key( $before, $same ), array_diff_key( $styled, $same ) );
		$this->assertSame( 'flat-graphic', $this->ok( 'POST', $url, array( 'appearance' => 'Red jacket' ) )['style'] );
		$this->assertSame( 'flat-graphic', $this->ok( 'POST', $url, array( 'name' => 'Geheim Presenter', 'voice' => 'berta' ) )['style'] ); // phpcs:ignore WordPress.Arrays

		foreach ( array( array( 'style' => 'nonsense' ), array( 'style' => 'own' ), array( 'style' => 'own', 'style_text' => ' ' ), array( 'style' => 'own', 'style_text' => 'In the style of Jane Example' ) ) as $wrong ) { // phpcs:ignore WordPress.Arrays
			$this->refused( 400, 'POST', $url, $wrong + array( 'name' => 'Other' ) );
		}
		$after = $this->ok( 'GET', $url );
		$this->assertSame( array( 'Geheim Presenter', 'flat-graphic' ), array( $after['name'], $after['style'] ), 'A refused style changes nothing.' );

		$this->assertSame( array( 'own', 'Paper collage', '' ), $look( $this->ok( 'POST', $url, array( 'style' => 'own', 'style_text' => '<b>Paper</b> collage' ) ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 'Clay', $this->ok( 'POST', $url, array( 'style_text' => 'Clay' ) )['style_text'] );

		// Who may only look sees it and cannot change it.
		self::login( 'anh_observer', $this->ids['home'] );
		$this->assertSame( array( 'own', 'Clay', '' ), $look( $this->ok( 'GET', $url ) ) );
		$this->refused( 403, 'POST', $url, array( 'style' => '' ) );
		self::login( 'anh_chief', $this->ids['general'] );
		$this->refused( 403, 'POST', $url, array( 'style' => '' ) );

		$this->chief();
		$this->assertSame( array( '', '', '' ), $look( $this->ok( 'POST', $url, array( 'style' => '' ) ) ) );
		$new = $this->ok( 'POST', '/redaktion/mitarbeiter', array( 'newsroom_id' => '{home}', 'name' => 'Neu', 'role' => 'presenter', 'style' => 'cinema' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 'cinema', $new['style'] );
	}

	public function test_the_look_in_videos_keeps_what_was_left_out(): void {
		$this->chief();
		$url   = '/redaktion/mitarbeiter/{member}/aussehen';
		$mouth = array(
			'x'      => 0.4,
			'y'      => 0.7,
			'width'  => 0.2,
			'height' => 0.05,
		);
		$this->ok(
			'POST',
			$url,
			array(
				'look'  => 'picture',
				'mouth' => $mouth,
			)
		);
		$member = $this->ok( 'POST', $url, array( 'look' => 'kim' ) );
		$this->assertSame(
			array(
				'look'  => 'kim',
				'mouth' => $mouth,
				'why'   => '',
			),
			$member['avatar']
		);
		$this->refused( 400, 'POST', $url, array( 'look' => 'nobody' ) );
		$this->assertSame( 'kim', $this->ok( 'GET', '/redaktion/mitarbeiter/{member}' )['avatar']['look'] );
	}

	public function test_a_picture_is_added_and_anything_else_refused(): void {
		$this->chief();
		$url    = '/redaktion/mitarbeiter/{member}/bild';
		$before = wp_count_attachments()->{'image/png'} ?? 0;
		foreach ( array(
			self::picture( 'ada.png', '<?php echo 1;' ),
			self::picture( 'ada.php' ),
			self::picture( 'ada.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>' ),
			array(),
		) as $files ) {
			$this->assertSame( 400, $this->call( 'POST', $url, null, $files )->get_status() );
		}
		$this->assertEquals( $before, wp_count_attachments()->{'image/png'} ?? 0 );

		$first  = $this->call( 'POST', $url, null, self::picture() )->get_data()['images'];
		$member = $this->call( 'POST', $url, null, self::picture() )->get_data();
		$this->assertCount( 2, $member['images'] );
		$this->assertSame( $first[0], $member['images'][0] );
		$this->assertCount( 2, $member['image_urls'] );
		$this->assertSame( 'anna', $member['voice'] );
		$this->assertSame( array( $member['images'][1] ), $this->ok( 'POST', '/redaktion/mitarbeiter/{member}', array( 'images' => array( $member['images'][1] ) ) )['images'] );
	}

	public function test_people_are_added_and_only_administrators_hand_out_roles(): void {
		$this->chief();
		$roles = array(
			'user_id' => '{colleague}',
			'roles'   => array( 'approver' ),
		);
		$this->refused( 403, 'POST', '/redaktion/{home}/personen', $roles );
		self::login( 'administrator' );
		$data = $this->ok( 'POST', '/redaktion/{home}/personen', array( 'login' => '{stranger_login}' ) + $roles );
		$this->assertSame( array( 'approver' ), array_column( $data['people'], 'roles', 'id' )[ $this->ids['colleague'] ] );
		$this->assertSame( array( 'approver' ), Access::roles( $this->ids['colleague'], $this->ids['home'] ) );
		$this->ok( 'DELETE', '/redaktion/{home}/personen/{colleague}' );
		$this->assertFalse( Membership::has( $this->ids['colleague'], $this->ids['home'] ) );
	}

	public function test_an_address_has_one_source(): void {
		$this->chief();
		$new    = array(
			'newsroom_id' => '{general}',
			'feed_url'    => 'https://new.example.org/feed',
			'title'       => 'New',
			'country'     => 'at',
		);
		$source = $this->ok( 'POST', '/redaktion/quellen', $new );
		$this->assertSame( array( 'New', 'AT', true, 'new' ), array( $source['title'], $source['country'], $source['active'], $source['state'] ) );
		$this->refused( 409, 'POST', '/redaktion/quellen', $new );
		$this->refused( 409, 'POST', '/redaktion/quellen/{source}', array( 'feed_url' => 'http://www.new.example.org/feed/' ) );
		$this->refused( 400, 'POST', '/redaktion/quellen', array( 'feed_url' => 'http://localhost/feed' ) + $new );
		$this->refused( 400, 'POST', '/redaktion/quellen', array( 'feed_url' => 'https://no.example.org/feed' ) );
	}

	public function test_a_refused_source_leaves_nothing_behind(): void {
		$this->chief();
		$this->refused(
			403,
			'POST',
			'/redaktion/quellen',
			array(
				'newsroom_id' => '{home}',
				'feed_url'    => 'https://new.example.org/feed',
				'reliability' => 'secured',
			)
		);
		$this->assertNull( Feeds::owner( 'https://new.example.org/feed' ) );
	}

	public function test_sources_are_filtered(): void {
		$this->chief();
		$this->ok( 'POST', '/redaktion/quellen/{source}', array( 'country' => 'at' ) );
		$this->assertSame( array( $this->ids['source'] ), array_column( $this->ok( 'GET', '/redaktion/quellen?country=at&state=active&search=Paper' ), 'id' ) );
		foreach ( array( 'country=de', 'state=inactive', 'search=Nothing', 'newsroom={general}', 'genre=blog' ) as $filter ) {
			$this->assertSame( array(), $this->ok( 'GET', '/redaktion/quellen?' . $filter ), $filter );
		}
	}

	public function test_all_filtered_sources_are_moved_and_no_others(): void {
		$this->chief();
		$new = array(
			'newsroom_id' => '{home}',
			'feed_url'    => 'https://new.example.org/feed',
			'title'       => 'New',
			'language'    => 'fr',
			'genre'       => 'agency',
			'section'     => 'Wirtschaft',
		);
		$id  = $this->ok( 'POST', '/redaktion/quellen', $new )['id'];
		$this->assertSame( array( 'de', 'fr' ), $this->ok( 'GET', '/redaktion/quellen/auswahl?newsroom={home}' )['languages'] );
		$filter = array(
			'newsroom' => '{home}',
			'language' => 'fr',
			'genre'    => 'agency',
		);
		$this->assertSame( array( $id ), array_column( $this->ok( 'GET', '/redaktion/quellen?newsroom={home}&language=fr&genre=agency' ), 'id' ) );
		$this->assertSame( array( $this->ids['source'] ), array_column( $this->ok( 'GET', '/redaktion/quellen?language=de&type=rss' ), 'id' ) );
		$move = array( 'newsroom_id' => '{general}' );
		$this->refused( 400, 'POST', '/redaktion/quellen/verschieben', $move + array( 'filter' => array( 'langauge' => 'fr' ) + $filter ) );
		$this->assertSame( 1, $this->ok( 'POST', '/redaktion/quellen/verschieben', $move + array( 'filter' => $filter ) )['moved'] );
		$this->assertSame( array( $this->ids['general'], $this->ids['home'] ), array( Feeds::newsroom_of( $id ), Feeds::newsroom_of( $this->ids['source'] ) ) );
		$this->assertSame( array(), $this->ok( 'GET', '/redaktion/quellen/auswahl?newsroom={home}' )['countries'] );
		$this->refused( 400, 'POST', '/redaktion/quellen/verschieben', $move + array( 'filter' => $filter ) );
	}

	public function test_choices_of_another_newsroom_are_refused(): void {
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->refused( 403, 'GET', '/redaktion/quellen/auswahl?newsroom={home}' );
		$this->refused(
			403,
			'POST',
			'/redaktion/quellen/verschieben',
			array(
				'newsroom_id' => '{general}',
				'filter'      => array( 'newsroom' => '{home}' ),
			)
		);
	}

	public function test_a_source_is_fetched_and_imported(): void {
		$this->chief();
		$result = $this->ok( 'POST', '/redaktion/quellen/{source}/abrufen' );
		$this->assertSame( 1, $result['new'] );
		$this->assertSame( '', $result['source']['last_error'] );
		$import = array(
			'newsroom_id' => '{home}',
			'urls'        => "https://new.example.org/feed\nhttps://nothing.example.org/",
		);
		$result = $this->ok( 'POST', '/redaktion/quellen/import', $import );
		$this->assertSame( array( 1, array( 'https://nothing.example.org/' ) ), array( $result['created'], $result['failed'] ) );
		$this->assertSame( array( 'https://new.example.org/feed' ), $this->ok( 'POST', '/redaktion/quellen/import', $import )['taken'] );
	}

	public function test_exported_sources_can_be_imported_again(): void {
		$this->chief();
		$this->ok(
			'POST',
			'/redaktion/quellen/{source}',
			array(
				'country'      => 'at',
				'filter_rules' => "keyword: Brücke\n-keyword: Horoskop",
				'active'       => false,
			)
		);
		foreach ( array( 'json', 'opml' ) as $format ) {
			$file = $this->ok( 'GET', '/redaktion/quellen/export?newsroom={home}&format=' . $format );
			$this->assertSame( array( 1, 0 ), array( $file['sources'], $file['cleaned'] ) );
			$this->assertStringEndsWith( '.' . $format, $file['name'] );

			wp_delete_post( $this->ids['source'], true );
			$result = $this->ok(
				'POST',
				'/redaktion/quellen/import',
				array(
					'newsroom_id' => '{home}',
					'file'        => $file['content'],
				)
			);
			$this->assertSame( 1, $result['created'], $format );
			$this->ids['source'] = Feeds::owner( 'https://geheim.example.org/feed' )['source_id'];
			$source              = $this->ok( 'GET', '/redaktion/quellen/{source}' );
			$this->assertSame(
				array( 'Geheim Paper', 'AT', "keyword: Brücke\n-keyword: Horoskop", false, $this->ids['home'] ),
				array( $source['title'], $source['country'], $source['filter_rules'], $source['active'], $source['newsroom_id'] ),
				$format
			);
		}
	}

	public function test_an_export_has_no_credentials_and_no_other_sources(): void {
		$this->chief();
		foreach ( array(
			'home'    => 'https://paid.example.org/feed?token=klartext&page=2',
			'general' => 'https://general.example.org/feed',
		) as $newsroom => $address ) {
			$this->ok(
				'POST',
				'/redaktion/quellen',
				array(
					'newsroom_id' => '{' . $newsroom . '}',
					'feed_url'    => $address,
					'title'       => 'Paid ' . $newsroom,
					'language'    => 'fr',
				)
			);
		}
		update_post_meta( $this->ids['source'], 'anh_nd_site_url', 'https://someone:klartext@geheim.example.org/' );
		$url = '/redaktion/quellen/export?newsroom={home}&format=';
		foreach ( array( 'json', 'opml' ) as $format ) {
			$file = $this->ok( 'GET', $url . $format );
			$this->assertSame( array( 2, 2 ), array( $file['sources'], $file['cleaned'] ) );
			$this->assertStringContainsString( 'https://paid.example.org/feed?page=2', $file['content'] );
			$this->assertStringNotContainsString( 'klartext', $file['content'] );
			$this->assertStringNotContainsString( 'general.example.org', $file['content'] );
		}
		$this->assertSame( 1, $this->ok( 'GET', $url . 'json&language=fr' )['sources'] );
		$this->assertSame( 0, $this->ok( 'GET', $url . 'json&language=it' )['sources'] );

		$this->refused( 400, 'GET', $url . 'csv' );
		$this->refused( 400, 'GET', '/redaktion/quellen/export?format=json' );
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->refused( 403, 'GET', $url . 'json' );
	}

	public function test_only_editors_of_sources_see_credentials_in_an_address(): void {
		$url = 'https://me:klartext@paid.example.org/feed?token=klartext&page=2';
		update_post_meta( $this->ids['source'], 'anh_nd_feed_url', $url );
		update_post_meta( $this->ids['source'], 'anh_nd_site_url', 'https://me:klartext@paid.example.org/' );
		update_post_meta( $this->ids['source'], 'anh_nd_last_error', 'A feed could not be found at `' . $url . '`; status 403' );
		$this->chief();
		$this->assertSame( $url, $this->ok( 'GET', '/redaktion/quellen/{source}' )['feed_url'] );

		self::login( 'anh_observer', $this->ids['home'] );
		foreach ( array( '/redaktion/quellen/{source}', '/redaktion/quellen?newsroom={home}' ) as $path ) {
			$answer = (string) wp_json_encode( $this->ok( 'GET', $path ), JSON_UNESCAPED_SLASHES );
			$this->assertStringContainsString( 'https://paid.example.org/feed?page=2', $answer );
			$this->assertStringContainsString( 'status 403', $answer );
			$this->assertStringNotContainsString( 'klartext', $answer );
		}
	}

	public function test_sources_of_others_are_not_moved(): void {
		$move = array(
			'newsroom_id' => '{general}',
			'ids'         => array( '{source}' ),
		);
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->assertSame(
			array(
				'moved'  => 0,
				'denied' => 1,
			),
			$this->ok( 'POST', '/redaktion/quellen/verschieben', $move )
		);
		$this->refused( 400, 'POST', '/redaktion/quellen/verschieben', array( 'newsroom_id' => '{general}' ) );
		$this->chief();
		unset( $move['ids'] );
		$this->assertSame( 1, $this->ok( 'POST', '/redaktion/quellen/verschieben', $move + array( 'filter' => array( 'newsroom' => '{home}' ) ) )['moved'] );
		$this->assertSame( $this->ids['general'], Feeds::newsroom_of( $this->ids['source'] ) );
	}

	public function test_costs_are_the_sums_of_the_pages(): void {
		global $wpdb;
		foreach ( array(
			'show'  => 1500000,
			'other' => 700000,
		) as $show => $cost ) {
			$wpdb->insert(
				Tables::table( 'usage' ),
				array(
					'show_id'    => $this->ids[ $show ],
					'episode_id' => 0,
					'purpose'    => 'script_story',
					'currency'   => 'USD',
					'cost_micro' => $cost,
					'created_at' => time(),
				)
			);
		}
		self::login( 'administrator' );
		$costs = $this->ok( 'GET', '/auswertung/kosten?period=today' );
		$this->assertSame( 'today', $costs['period'] );
		$this->assertSame( array( 2, 2200000 ), array( $costs['total'][0]['calls'], $costs['total'][0]['cost_micro'] ) );
		$this->assertSame( Report::usage( 'show_id', $costs['since'] ), $costs['by_show'] );
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->assertSame( 700000, $this->ok( 'GET', '/auswertung/kosten' )['total'][0]['cost_micro'] );
	}

	public function test_costs_without_a_show_belong_to_their_newsroom(): void {
		foreach ( array(
			'home'    => 20,
			'general' => 3,
		) as $room => $cost ) {
			Usage::add(
				'ai',
				array(
					'purpose'     => 'writing_help',
					'newsroom_id' => $this->ids[ $room ],
					'cost_micro'  => $cost,
					'currency'    => 'USD',
				)
			);
		}
		$total = fn( string $query = '' ): int => (int) array_sum( array_column( $this->ok( 'GET', '/auswertung/kosten' . $query )['total'], 'cost_micro' ) );
		self::login( 'administrator' );
		$this->assertSame( array( 23, 20 ), array( $total(), $total( '?newsroom=' . $this->ids['home'] ) ) );
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->assertSame( 3, $total() );
		self::login( 'anh_editor_in_chief', $this->ids['general'], $this->ids['home'] );
		$this->assertSame( array( 23, 3 ), array( $total(), $total( '?newsroom=' . $this->ids['general'] ) ) );
	}

	public function test_today_lists_what_waits(): void {
		$this->chief();
		$today = $this->ok( 'GET', '/heute' );
		$this->assertSame( array( $this->ids['story'] ), array_column( $today['stories']['waiting']['items'], 'id' ) );
		$this->assertSame( array( $this->ids['episode'] ), array_column( $today['episodes']['waiting']['items'], 'id' ) );
		$this->assertSame( $this->ids['show'], $today['next'][0]['show_id'] );
		$this->assertSame( array(), $today['problems'] );
		self::login( 'anh_approver', $this->ids['home'] );
		$this->assertNull( $this->ok( 'GET', '/heute' )['problems'] );
	}

	public function test_a_service_account_has_no_access(): void {
		wp_set_current_user( self::service_account( $this->ids['home'] ) );
		$this->refused( 403, 'GET', '/sendungen' );
	}

	private static function service_account( int $newsroom ): int {
		$user = (int) ServiceAccount::ensure( $newsroom );
		self::assertTrue( ServiceAccount::is_service_account( $user ) );
		get_userdata( $user )->add_role( 'anh_editor_in_chief' );
		update_user_meta( $user, Membership::META, array( $newsroom ) );
		return $user;
	}

	public function test_the_station_name_comes_from_the_studio(): void {
		$this->chief();
		$newsroom = array( 'id' => $this->ids['home'] );
		Repository::save_newsroom( $newsroom + array( 'style' => array( 'station_name' => 'Old Radio' ) ) );
		$this->assertSame( 'Old Radio', $this->ok( 'GET', '/sendungen/{show}' )['station_name'] );

		// The newsroom form no longer has the name; saving it must not silence the greeting.
		Repository::save_newsroom( $newsroom + array( 'style' => array( 'tone' => 'calm' ) ) );
		$this->assertSame( 'Old Radio', Station::name( Template::get( $this->ids['show'] ) ) );

		$this->ok( 'POST', '/sendungen/studios/{studio}', array( 'station_name' => 'Blue TV' ) );
		$this->assertSame( 'Blue TV', $this->ok( 'GET', '/sendungen/{show}' )['station_name'] );
		$this->ok( 'POST', '/sendungen/{show}/studio', array( 'studio_id' => 0 ) );
		$this->assertSame( 'Old Radio', $this->ok( 'GET', '/sendungen/{show}' )['station_name'] );
	}

	public function test_a_studio_takes_only_files_it_can_use(): void {
		$this->chief();
		$this->assertFalse( current_user_can( 'upload_files' ) );
		$file = $this->call( 'POST', '/sendungen/studios/dateien', array( 'slot' => 'logo' ), self::picture() )->get_data();
		$this->assertSame( 'image/png', get_post_mime_type( $file['id'] ) );
		$studio = $this->ok(
			'POST',
			'/sendungen/studios/{studio}',
			array(
				'logo_mode' => 'own',
				'media'     => array(
					'logo' => array(
						'id'     => $file['id'],
						'source' => 'Own work',
						'rights' => 'Own',
					),
				),
			)
		);
		$this->assertSame( $file, $studio['files']['logo'] );
		wp_delete_attachment( $file['id'], true );

		foreach ( array(
			array( 'logo', self::picture( 'logo.php', '<?php // This is no picture.' ) ),
			array( 'logo', self::picture( 'logo.png', '<?php // This is no picture.' ) ),
			array( 'jingle', self::picture() ),
			array( 'unknown', self::picture() ),
		) as list( $slot, $files ) ) {
			$this->assertSame( 400, $this->call( 'POST', '/sendungen/studios/dateien', array( 'slot' => $slot ), $files )->get_status(), $slot . ' ' . $files['file']['name'] );
		}
		$this->refused( 400, 'POST', '/sendungen/studios/dateien', array( 'slot' => 'logo' ) );
	}

	public function test_a_topic_show_takes_a_topic_that_exists(): void {
		wp_insert_term( 'Verkehr & Bahn', 'anh_focus', array( 'slug' => 'verkehr' ) );
		$this->chief();
		$this->assertContains(
			array(
				'slug' => 'verkehr',
				'name' => 'Verkehr & Bahn',
			),
			$this->ok( 'GET', '/sendungen/schwerpunkte' )
		);
		$types = array_column( $this->ok( 'GET', '/sendungen/formate' ), null, 'id' );
		$this->assertSame( array( true, array( 'known', 'open', 'outlook' ) ), array( $types['theme']['focus'], $types['theme']['roles'] ) );
		$this->assertSame( array( false, array() ), array( $types['main']['focus'], $types['main']['roles'] ) );
		$this->assertSame( '', $this->ok( 'POST', '/sendungen/{show}', array( 'format' => 'theme' ) )['focus'] );
		$this->refused( 400, 'POST', '/sendungen/{show}', array( 'focus' => 'gibt-es-nicht' ) );
		$this->assertSame( 'verkehr', $this->ok( 'POST', '/sendungen/{show}', array( 'focus' => 'verkehr' ) )['focus'] );
		// A topic that was deleted later does not block other changes.
		wp_delete_term( get_term_by( 'slug', 'verkehr', 'anh_focus' )->term_id, 'anh_focus' );
		$this->assertSame( 'verkehr', $this->ok( 'POST', '/sendungen/{show}', array( 'max_items' => 2 ) )['focus'] );
	}

	public function test_a_new_discussion_starts_with_the_defaults_of_its_type(): void {
		// An editor may not change release rules, but takes over what the type has.
		self::login( 'anh_editor', $this->ids['home'] );
		$new  = array(
			'title'       => 'Streitfrage',
			'format'      => 'discussion',
			'newsroom_id' => '{home}',
		);
		$show = $this->ok( 'POST', '/sendungen', $new );
		$this->assertSame( array( 'human_required', true ), array( $show['approval'], $show['include_contradictory'] ) );
		$this->refused( 403, 'POST', '/sendungen', array( 'approval' => 'auto' ) + $new );
		$this->refused( 403, 'POST', '/sendungen', array( 'include_contradictory' => false ) + $new );
		$show = $this->ok( 'POST', '/sendungen', array( 'format' => 'main' ) + $new );
		$this->assertSame( array( 'auto_rules', false ), array( $show['approval'], $show['include_contradictory'] ) );

		// The other levels can be chosen.
		$this->chief();
		$this->assertSame( 'auto_rules', $this->ok( 'POST', '/sendungen', array( 'approval' => 'auto_rules' ) + $new )['approval'] );

		$type = array_column( $this->ok( 'GET', '/sendungen/formate' ), null, 'id' )['discussion'];
		$this->assertSame(
			array( false, true, 2, array( 'facts', 'round', 'position', 'summary' ), array( 'min' => 3, 'max' => 4 ) ), // phpcs:ignore WordPress.Arrays
			array( $type['focus'], $type['focus_optional'], $type['positions'], $type['roles'], $type['presenters'] )
		);
	}

	public function test_a_show_names_the_chat_it_falls_back_to(): void {
		self::login( 'administrator' );
		$default = fn(): string => $this->ok( 'GET', '/sendungen/{show}' )['telegram']['default'];
		$this->assertSame( '', $default() );
		Telegram::set_chat( '@alle' );
		$this->assertSame( 'general', $default() );
		$this->ok( 'POST', '/redaktion/{home}/telegram', array( 'chat' => '@redaktion' ) );
		$this->assertSame( 'newsroom', $default() );
	}

	public function test_only_distribution_sees_the_chat_of_a_show(): void {
		self::login( 'anh_operator', $this->ids['home'] );
		$this->assertSame( '@evening', $this->ok( 'POST', '/sendungen/{show}/telegram', array( 'chat' => '@evening' ) )['telegram']['chat'] );
		$this->refused( 400, 'POST', '/sendungen/{show}/telegram', array( 'chat' => 'not a chat' ) );
		$this->refused( 400, 'POST', '/sendungen/{show}/telegram', array() );
		$this->assertSame( '@evening', $this->ok( 'GET', '/sendungen/{show}' )['telegram']['chat'] );
		$this->chief();
		$this->assertNull( $this->ok( 'GET', '/sendungen/{show}' )['telegram'] );
	}

	public function test_a_newsroom_shows_its_telegram_connection_without_credentials(): void {
		$token = '123456789:' . str_repeat( 'Ab', 15 );
		$own   = Connections::save( new Connection( '', 'telegram', 'Geheimbot', true, array( 'channel' ), array( 'token' => $token ), newsrooms: array( $this->ids['home'] ) ) );
		Telegram::set_token( '987654321:' . str_repeat( 'Cd', 15 ) );
		Telegram::set_chat( '@alle' );
		StatusStore::put( $own->id, new Status( Status::ERROR, error: 'Unauthorized ' . $token ) );

		self::login( 'anh_operator', $this->ids['home'] );
		$room = $this->ok( 'POST', '/redaktion/{home}/telegram', array( 'chat' => '@geheim_kanal' ) );
		$this->assertSame(
			array(
				'connection' => array(
					'name'        => 'Geheimbot',
					'own'         => true,
					'state'       => 'error',
					'state_label' => 'Error',
				),
				'problem'    => 'Unauthorized ***',
				'chat'       => '@geheim_kanal',
				'default'    => false,
				'can_edit'   => true,
			),
			$room['telegram']
		);
		$this->refused( 400, 'POST', '/redaktion/{home}/telegram', array( 'chat' => 'not a chat' ) );
		$this->refused( 400, 'POST', '/redaktion/{home}/telegram', array() );
		$list = $this->ok( 'GET', '/redaktion' );
		$this->assertStringNotContainsString( $token, (string) wp_json_encode( $list ) );
		$this->assertStringNotContainsString( 'fcv1:', (string) wp_json_encode( $list ) );

		$this->chief();
		$this->assertFalse( $this->ok( 'GET', '/redaktion/{home}' )['telegram']['can_edit'] );
		self::login( 'anh_observer', $this->ids['home'] );
		$this->assertNull( $this->ok( 'GET', '/redaktion/{home}' )['telegram'] );
		Connections::save( $own->with_newsrooms( array() ) );
		self::login( 'administrator' );
		$telegram = $this->ok( 'GET', '/redaktion/{home}' )['telegram'];
		$this->assertSame( array( 'Telegram', false, true, '' ), array( $telegram['connection']['name'], $telegram['connection']['own'], $telegram['default'], $telegram['problem'] ) );
	}

	public function test_an_episode_tells_what_it_waits_for(): void {
		$this->chief();
		$id  = $this->ok( 'POST', '/sendungen/{show}/folge' )['episode_id'];
		$url = '/sendungen/folgen/' . $id;
		$this->assertNull( $this->ok( 'GET', $url )['work'] );
		$job = Jobs::claim( array( Schedule::JOB ) );
		Jobs::defer( $job['id'], $job['claim_token'], time() + 60, 'limit: cost' );
		$this->assertSame(
			array(
				'status' => 'queued',
				'error'  => 'limit: cost',
			),
			$this->ok( 'GET', $url )['work']
		);
		self::login( 'anh_approver', $this->ids['home'] );
		$this->assertNull( $this->ok( 'GET', $url )['work'] );
	}

	public function test_an_approved_episode_shows_its_video(): void {
		$this->chief();
		$url     = '/sendungen/folgen/{episode}';
		$episode = $this->ok( 'POST', $url . '/freigeben', array( 'hash' => '{hash}' ) );
		$this->assertNull( $episode['media'] );
		$file = self::factory()->attachment->create_object( 'episode.mp4', 0, array( 'post_mime_type' => 'video/mp4' ) );
		State::reset(
			$this->ids['episode'],
			array(
				'key'    => State::key( $this->ids['hash'], $episode['approved_at'] ),
				'status' => State::DONE,
				'media'  => array(
					'attachment_id' => $file,
					'mime'          => 'video/mp4',
				),
			)
		);
		$episode = $this->ok( 'GET', $url );
		$this->assertSame( array( wp_get_attachment_url( $file ), 'done' ), array( $episode['media']['url'], $episode['work']['status'] ) );
		$this->assertSame( self::STATEMENT, $this->ok( 'GET', $url . '/reels' )[0]['title'] );
		$this->assertNull( $this->ok( 'POST', $url . '/zuruecknehmen', array( 'hash' => '{hash}' ) )['media'] );
	}

	/**
	 * Until the takeover, changes would get lost or stand in its way.
	 */
	public function test_the_newsdesk_refuses_while_the_takeover_is_open(): void {
		$this->chief();
		$this->ok( 'GET', '/meldungen/{story}' );
		update_option( Names::DB_VERSION, '13' );
		update_option( Takeover::OPTION, array( 'status' => Takeover::OFFERED ) );
		$this->assertTrue( Takeover::waiting() );
		$this->assertSame( 'anh_unavailable', $this->refused( 503, 'GET', '/meldungen/{story}' )['code'] );
		$this->refused( 503, 'POST', '/meldungen/{story}/freigabe', array() );
		$this->refused( 503, 'POST', '/redaktion/quellen/{source}', array( 'title' => 'New' ) );
		$this->ok( 'GET', '/sendungen/{show}' );
	}

	public function test_decisions_need_the_current_script(): void {
		$this->chief();
		$this->refused( 409, 'POST', '/sendungen/folgen/{episode}/freigeben', array( 'hash' => 'old' ) );
		$this->assertSame( 'approved', $this->ok( 'POST', '/sendungen/folgen/{episode}/freigeben', array( 'hash' => '{hash}' ) )['status'] );
		$this->assertSame( 'draft', $this->ok( 'POST', '/sendungen/folgen/{episode}/zuruecknehmen', array( 'hash' => '{hash}' ) )['status'] );
	}
}
