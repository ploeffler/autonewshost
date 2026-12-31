<?php
/**
 * The weekly newsletter: content, release, page and feed.
 *
 * @package Autonewshost
 */

use Autonewshost\Maintenance\Export;
use Autonewshost\Maintenance\Import;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsletter\Editions;
use Autonewshost\Newsletter\Feed;
use Autonewshost\Newsletter\Handover;
use Autonewshost\Newsletter\Handover\Outcome;
use Autonewshost\Newsletter\Handover\Target;
use Autonewshost\Newsletter\Module;
use Autonewshost\Newsletter\Settings;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;

require_once __DIR__ . '/ProbeTarget.php';
require_once dirname( __DIR__ ) . '/Rest/RestCase.php';

/**
 * The newsroom "home" of RestCase with published stories of the last days.
 */
final class NewsletterTest extends RestCase {

	private const PATH = '/redaktion/{home}/newsletter';

	/**
	 * A checked story of the source of "home" with a post.
	 *
	 * @param string $title  Title.
	 * @param int    $media  Number of media.
	 * @param int    $age    Days since the post was published.
	 * @param string $status Post status.
	 * @return array{event:int,post:int}
	 */
	private function published( string $title, int $media = 2, int $age = 1, string $status = 'publish' ): array {
		global $wpdb;
		$time = time() - $age * DAY_IN_SECONDS;
		$post = self::factory()->post->create(
			array(
				'post_status'   => $status,
				'post_title'    => $title,
				'post_excerpt'  => 'Summary of ' . $title,
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $time ),
				'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $time ) ),
			)
		);
		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'headline'        => $title,
				'title'           => $title,
				'summary'         => $title,
				'first_at'        => $time,
				'last_at'         => $time,
				'article_count'   => $media,
				'publisher_count' => $media,
				'status'          => 'checked',
				'rating'          => 'multiple',
				'post_id'         => $post,
			)
		);
		$event = (int) $wpdb->insert_id;
		$wpdb->insert(
			Schema::table( 'articles' ),
			array(
				'uid'       => 'n' . $event,
				'source_id' => $this->ids['source'],
				'publisher' => 'Paper <' . $event . '>',
				'url'       => 'https://example.org/' . $event,
				'title'     => $title,
				'rss_text'  => $title,
				'text'      => $title,
				'event_id'  => $event,
			)
		);
		return compact( 'event', 'post' );
	}

	private function enable( array $more = array() ): void {
		// Due: the slot is the minute before now, and it counts although switched on just now.
		$slot = ( new DateTimeImmutable( '-1 minute' ) )->setTimezone( wp_timezone() );
		Settings::save(
			$this->ids['home'],
			$more + array(
				'enabled'     => true,
				'weekday'     => (int) $slot->format( 'N' ),
				'time'        => $slot->format( 'H:i' ),
				'min_stories' => 2,
			)
		);
		$stored          = Settings::get( $this->ids['home'] );
		$stored['since'] = time() - HOUR_IN_SECONDS;
		update_post_meta( $this->ids['home'], Settings::META, $stored );
	}

	/**
	 * Releases an edition through the route, as an editor of the newsroom does.
	 *
	 * @param int $id Edition id.
	 */
	private function release( int $id ): void {
		$version = Editions::data( get_post( $id ) )['version'];
		self::login( 'anh_editor', $this->ids['home'] );
		$this->assertSame( 200, $this->call( 'POST', self::PATH . "/$id/freigeben", array( 'version' => $version ) )->get_status() );
	}

	private function make(): int {
		$id = Editions::make( $this->ids['home'] );
		$this->assertGreaterThan( 0, $id );
		return $id;
	}

	public function test_nothing_happens_without_the_switch(): void {
		$this->published( 'One' );
		$this->published( 'Two' );
		$this->published( 'Three' );
		$this->assertFalse( Settings::get( $this->ids['home'] )['enabled'] );
		Module::run();
		$this->assertSame( array(), Editions::recent( $this->ids['home'] ) );
		$this->assertNull( Editions::skipped( $this->ids['home'] ) );
	}

	public function test_no_edition_for_a_time_before_the_switch(): void {
		$this->published( 'One' );
		$this->published( 'Two' );
		$slot = ( new DateTimeImmutable( '-2 minutes' ) )->setTimezone( wp_timezone() );
		Settings::save(
			$this->ids['home'],
			array(
				'enabled'     => true,
				'weekday'     => (int) $slot->format( 'N' ),
				'time'        => $slot->format( 'H:i' ),
				'min_stories' => 1,
			)
		);
		$this->assertSame( 0, Editions::make( $this->ids['home'] ) );
	}

	public function test_edition_tells_only_published_stories_of_the_week(): void {
		$this->published( 'Small story', 2 );
		$big = $this->published( 'Big story', 5 );
		$this->published( 'Old story', 9, 8 );
		$this->published( 'Draft story', 9, 1, 'pending' );
		$this->enable();
		Module::run();
		Module::run();
		$editions = Editions::recent( $this->ids['home'] );
		$this->assertCount( 1, $editions, 'One edition per week, also after a second run.' );
		$edition = Editions::data( $editions[0] );
		$this->assertSame( Editions::WAITING, $edition['state'] );
		$this->assertSame( 'draft', $editions[0]->post_status );
		$html = $edition['html'];
		$this->assertLessThan( strpos( $html, 'Small story' ), strpos( $html, 'Big story' ) );
		$this->assertStringNotContainsString( 'Old story', $html );
		$this->assertStringNotContainsString( 'Draft story', $html );
		$this->assertStringContainsString( 'Summary of Big story', $html );
		$this->assertStringContainsString( get_permalink( $big['post'] ), $html );
		$this->assertStringContainsString( 'https://example.org/' . $big['event'], $html );
		$this->assertStringContainsString( 'Paper &lt;' . $big['event'] . '&gt;', $html );
		$this->assertStringContainsString( 'mit KI-Unterstützung', $html );
		$this->assertNull( Editions::output( $edition['id'] ), 'Nothing goes out before the release.' );
		$this->assertStringNotContainsString( '<item>', Feed::render( $this->ids['home'] ) );
	}

	public function test_too_few_stories_give_a_note_and_no_edition(): void {
		$this->published( 'Only one' );
		$this->enable();
		$this->assertSame( 0, Editions::make( $this->ids['home'] ) );
		$this->assertSame( 1, Editions::skipped( $this->ids['home'] )['stories'] );
		$this->published( 'Late' );
		$this->assertSame( 0, Editions::make( $this->ids['home'] ), 'The week stays without an edition.' );
	}

	public function test_release_makes_page_and_feed(): void {
		$this->published( 'One' );
		$this->published( 'Two' );
		$this->enable();
		$id       = $this->make();
		$released = array();
		add_action(
			'anh_newsletter_released',
			static function ( $edition ) use ( &$released ): void {
				$released[] = $edition;
			}
		);
		self::login( 'anh_editor', $this->ids['home'] );
		$version = Editions::data( get_post( $id ) )['version'];
		$this->assertSame( 400, $this->call( 'POST', self::PATH . "/$id/freigeben", array() )->get_status() );
		$this->assertSame( 409, $this->call( 'POST', self::PATH . "/$id/freigeben", array( 'version' => 'other' ) )->get_status() );
		$response = $this->call( 'POST', self::PATH . "/$id/freigeben", array( 'version' => $version ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $id ), $released );
		$output = Editions::output( $id );
		$this->assertStringContainsString( 'Der Inhalt wurde von Software erzeugt', $output['html'] );
		$this->assertStringContainsString( '<h2><a href=', $output['html'] );
		$this->assertStringContainsString( 'newsletter-' . $this->ids['home'], get_post( $id )->post_name );
		$this->assertStringContainsString( '<item>', Feed::render( $this->ids['home'] ) );
		$this->assertSame( 409, $this->call( 'POST', self::PATH . "/$id/freigeben", array( 'version' => $version ) )->get_status() );
		$this->go_to( $output['url'] );
		$this->assertTrue( is_singular( Editions::POST_TYPE ) );
	}

	public function test_withdrawn_story_is_taken_out_before_the_release(): void {
		global $wpdb;
		$this->published( 'One' );
		$this->published( 'Two' );
		$gone = $this->published( 'Gone' );
		$this->enable();
		$id    = $this->make();
		$actor = Actor::real( self::login( 'anh_editor', $this->ids['home'] ) );
		wp_update_post(
			array(
				'ID'          => $gone['post'],
				'post_status' => 'draft',
			)
		);
		$this->assertInstanceOf( WP_Error::class, Editions::release( $id, $actor ) );
		$this->assertStringNotContainsString( 'Gone', get_post( $id )->post_content );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertTrue( Editions::release( $id, $actor ) );
	}

	public function test_discarded_week_gets_no_other_edition(): void {
		$this->published( 'One' );
		$this->published( 'Two' );
		$this->enable();
		$id = $this->make();
		self::login( 'anh_editor', $this->ids['home'] );
		$this->assertSame( 200, $this->call( 'POST', self::PATH . "/$id/verwerfen", array() )->get_status() );
		$this->assertSame( 0, Editions::make( $this->ids['home'] ) );
		$this->assertNull( Editions::output( $id ) );
	}

	public function test_virtual_staff_releases_only_if_the_newsroom_allows_it(): void {
		$this->published( 'One' );
		$this->published( 'Two' );
		Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'editor',
				'name'        => 'Geheim Editor',
			)
		);
		$this->enable( array( 'virtual' => true ) );
		$id = $this->make();
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertStringContainsString( 'Automatisch erstellt und freigegeben', Editions::output( $id )['html'] );
	}

	public function test_only_the_right_may_read_set_and_release(): void {
		$this->published( 'One' );
		$this->published( 'Two' );
		$this->enable();
		$id = $this->make();
		foreach ( array( 'anh_approver', 'anh_script_editor', 'anh_operator' ) as $role ) {
			self::login( $role, $this->ids['home'] );
			$this->assertSame( 403, $this->call( 'GET', self::PATH )->get_status(), $role );
			$this->assertSame( 403, $this->call( 'POST', self::PATH, array( 'enabled' => false ) )->get_status(), $role );
			$this->assertSame( 403, $this->call( 'POST', self::PATH . "/$id/freigeben", array( 'version' => 'x' ) )->get_status(), $role );
		}
		self::login( 'anh_editor', $this->ids['general'] );
		$this->assertSame( 403, $this->call( 'GET', self::PATH )->get_status() );
		$this->assertSame( 404, $this->call( 'POST', "/redaktion/{general}/newsletter/$id/freigeben", array( 'version' => 'x' ) )->get_status() );
		self::login( 'anh_editor', $this->ids['home'] );
		$data = $this->call( 'GET', self::PATH )->get_data();
		$this->assertTrue( $data['settings']['enabled'] );
		$this->assertCount( 1, $data['editions'] );
	}

	public function test_wrong_values_are_replaced(): void {
		self::login( 'anh_editor', $this->ids['home'] );
		$settings = $this->call(
			'POST',
			self::PATH,
			array(
				'weekday'     => 9,
				'time'        => '25:00',
				'language'    => '<b>',
				'max_stories' => 500,
				'min_stories' => 99,
			)
		)->get_data()['settings'];
		$this->assertSame( array( 7, '16:00', '', 30, 30 ), array( $settings['weekday'], $settings['time'], $settings['language'], $settings['max_stories'], $settings['min_stories'] ) );
		$this->assertArrayNotHasKey( 'since', $settings );
	}

	public function test_settings_travel_with_export_and_import(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->enable( array( 'max_stories' => 7 ) );
		$json = wp_json_encode( Export::data() );
		delete_post_meta( $this->ids['home'], Settings::META );
		$this->assertIsArray( Import::from_json( $json ) );
		$settings = Settings::get( $this->ids['home'] );
		$this->assertTrue( $settings['enabled'] );
		$this->assertSame( 7, $settings['max_stories'] );
		$this->assertGreaterThanOrEqual( time() - 60, $settings['since'] );
	}

	public function test_nothing_is_handed_over_without_a_chosen_plugin(): void {
		$this->published( 'One' );
		$this->published( 'Two' );
		$probe = $this->probe();
		$this->enable();
		$id = $this->make();
		$this->release( $id );
		$this->assertSame( 0, $probe->calls );
		$this->assertNull( Handover::state( $id ) );
	}

	public function test_a_released_edition_goes_to_the_chosen_plugin_once(): void {
		$probe = $this->probe();
		$this->published( 'One' );
		$this->published( 'Two' );
		$this->enable(
			array(
				'plugin' => 'probe',
				'list'   => '7',
				'send'   => true,
			)
		);
		$id = $this->make();
		$this->release( $id );
		$this->assertSame( 1, $probe->calls );
		$this->assertSame( '7', $probe->list );
		$this->assertTrue( $probe->send );
		$this->assertStringContainsString( 'Der Inhalt wurde von Software erzeugt', $probe->html );
		$state = Handover::state( $id );
		$this->assertTrue( $state['ok'] );
		$this->assertSame( 'probe', $state['plugin'] );
		$this->assertSame( 'Newsletter of the probe', $state['label'] );
		$this->assertSame( 'List 7', $state['list_name'] );
		$this->assertSame( 'remote-1', $state['remote_id'] );
		do_action( 'anh_newsletter_released', $id, $this->ids['home'] );
		$this->assertSame( 1, $probe->calls, 'An edition is handed over at most once.' );
	}

	public function test_a_refusal_is_kept_and_does_not_stop_the_release(): void {
		$probe = $this->probe( false );
		$this->published( 'One' );
		$this->published( 'Two' );
		$this->enable(
			array(
				'plugin' => 'probe',
				'list'   => '7',
			)
		);
		$id = $this->make();
		$this->release( $id );
		$this->assertSame( Editions::RELEASED, Editions::data( get_post( $id ) )['state'] );
		$this->assertSame( 1, $probe->calls, 'The failed attempt is not repeated.' );
		$state = Handover::state( $id );
		$this->assertFalse( $state['ok'] );
		$this->assertStringContainsString( 'nicht aktiv', $state['error'] );
		do_action( 'anh_newsletter_released', $id, $this->ids['home'] );
		$this->assertSame( 1, $probe->calls );
	}

	public function test_settings_take_only_known_plugins_and_forget_the_list_without_one(): void {
		$this->probe();
		Settings::save(
			$this->ids['home'],
			array(
				'plugin' => 'unknown',
				'list'   => '7',
				'send'   => true,
			)
		);
		$settings = Settings::get( $this->ids['home'] );
		$this->assertSame( '', $settings['plugin'] );
		$this->assertSame( '', $settings['list'] );
		$this->assertFalse( $settings['send'] );
		Settings::save(
			$this->ids['home'],
			array(
				'plugin' => 'probe',
				'list'   => 'a b;7',
				'send'   => 'true',
			)
		);
		$settings = Settings::get( $this->ids['home'] );
		$this->assertSame( 'probe', $settings['plugin'] );
		$this->assertSame( 'ab7', $settings['list'] );
		$this->assertTrue( $settings['send'] );
	}

	public function test_workspace_offers_only_active_plugins(): void {
		$this->probe();
		$quiet = $this->probe( true, false, 'quiet' );
		self::login( 'anh_editor', $this->ids['home'] );
		$data = $this->call( 'GET', self::PATH )->get_data();
		$this->assertSame( array( 'probe' => 'Newsletter of the probe' ), $data['plugins'] );
		$this->assertSame(
			array(
				'probe' => array(
					array(
						'id'   => '7',
						'name' => 'List 7',
					),
				),
			),
			$data['lists']
		);
		$this->assertSame( 0, $quiet->calls );
	}

	/**
	 * A target that only counts, active and with one list unless told otherwise.
	 *
	 * @param bool   $ok        Whether it takes the edition.
	 * @param bool   $installed Whether its plugin is active.
	 * @param string $id        Key of the target.
	 */
	private function probe( bool $ok = true, bool $installed = true, string $id = 'probe' ): ProbeTarget {
		$probe = new ProbeTarget( $ok, $installed, $id );
		add_filter(
			'anh_newsletter_handover_targets',
			static function ( array $targets ) use ( $probe ): array {
				$targets[ $probe->id() ] = $probe;
				return $targets;
			}
		);
		return $probe;
	}
}
