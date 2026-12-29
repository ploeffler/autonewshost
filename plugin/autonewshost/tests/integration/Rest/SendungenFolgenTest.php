<?php
/**
 * Changing the spoken text by hand and looking after the distribution of an episode.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema as Tables;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Publish\Telegram\Ledger as Telegram;
use Autonewshost\Script\Editor;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Core\Ledger as Social;
use Autonewshost\Social\Core\Post;
use Autonewshost\Social\Core\Publisher;

require_once __DIR__ . '/RestCase.php';
require_once dirname( __DIR__ ) . '/Social/Core/MockChannel.php';

/**
 * A changed text is a new version for a person; nothing is sent twice.
 */
class SendungenFolgenTest extends RestCase {

	private const URL = '/sendungen/folgen/{episode}';

	/**
	 * Sends a request and checks the status.
	 *
	 * @param array<string,mixed>|null $body Body.
	 * @return array<string|int,mixed>
	 */
	private function answers( int $status, string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, self::URL . $path, $body );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	/**
	 * Position of the first block of a type.
	 *
	 * @param array<string,mixed> $episode Answer of the route.
	 */
	private static function position( array $episode, string $type ): int {
		return (int) array_search( $type, array_column( $episode['script']['segments'], 'type' ), true );
	}

	/**
	 * Body for a changed block.
	 *
	 * @param array<string,mixed> $episode Answer of the route.
	 * @return array<string,mixed>
	 */
	private static function body( array $episode, int $segment, string $text ): array {
		return array(
			'hash'    => $episode['hash'],
			'segment' => $segment,
			'text'    => $text,
		);
	}

	/**
	 * Result of one check rule.
	 *
	 * @param array<string,mixed> $episode Answer of the route.
	 * @return array<string,mixed>
	 */
	private static function rule( array $episode, string $rule ): array {
		return array_column( $episode['rules'], null, 'rule' )[ $rule ];
	}

	private function approve_in_table(): void {
		$GLOBALS['wpdb']->update(
			Tables::table( 'episodes' ),
			array(
				'status'      => 'approved',
				'approved_at' => time(),
			),
			array( 'id' => $this->ids['episode'] )
		);
	}

	public function test_a_changed_text_is_a_new_version_and_the_old_release_is_refused(): void {
		self::login( 'administrator' );
		$old    = $this->answers( 200, 'GET', '' );
		$story  = self::position( $old, 'story' );
		$ending = $old['script']['segments'][ $story ]['fixed'][0];
		$this->assertStringContainsString( 'Stadtblatt', $ending );
		$this->assertStringContainsString( 'Mehrere voneinander unabhängige Quellen', $ending );

		$new = $this->answers( 200, 'POST', '/sprechtext', self::body( $old, $story, "Geheim: Die Brücke in\nSalzburg ist offen, sagt die Stadt.  $ending" ) );
		$this->assertSame( "Geheim: Die Brücke in Salzburg ist offen, sagt die Stadt. $ending", $new['script']['segments'][ $story ]['text'] );
		$this->assertSame( 'person', $new['script']['segments'][ $story ]['origin'] );
		$this->assertNotSame( $old['hash'], $new['hash'] );
		$this->assertSame( 'pending', $new['status'] );
		$this->assertTrue( self::rule( $new, 'guard' )['ok'], self::rule( $new, 'guard' )['detail'] );
		$this->assertTrue( self::rule( $new, 'script' )['ok'] );
		$this->assertSame( 2, Episodes::get( $this->ids['episode'] )['version'] );
		$log = array_values( array_filter( Log::of( 'episode', $this->ids['episode'] ), static fn( array $row ): bool => 'edited' === $row['action'] ) );
		$this->assertCount( 1, $log );
		$this->assertSame( array( 'real', get_current_user_id(), 2 ), array( $log[0]['actor_type'], (int) $log[0]['actor_id'], $log[0]['details']['version'] ) );

		$this->answers( 409, 'POST', '/freigeben', array( 'hash' => $old['hash'] ) );
		$this->answers( 409, 'POST', '/sprechtext', self::body( $old, $story, "Etwas anderes. $ending" ) );
		$this->assertSame( 'approved', $this->answers( 200, 'POST', '/freigeben', array( 'hash' => $new['hash'] ) )['status'] );
	}

	public function test_two_presenters_from_the_setting_to_the_changed_text(): void {
		self::login( 'administrator' );
		$second = Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'presenter',
				'name'        => 'Zweite Stimme',
			)
		);
		$show   = '/sendungen/{show}';
		$cast   = array(
			'presenters' => array( $this->ids['member'], $second ),
			'count'      => 2,
		);
		$this->assertSame( 400, $this->call( 'POST', "$show/moderation", $cast )->get_status(), 'A short update has one presenter.' );
		$this->call( 'POST', $show, array( 'format' => 'main' ) );
		$saved = $this->call( 'POST', "$show/moderation", $cast );
		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( 2, $saved->get_data()['presenters']['count'] );
		// A field that is left out stays.
		$this->assertSame( 2, $this->call( 'POST', "$show/moderation", array( 'mode' => 'rotate' ) )->get_data()['presenters']['count'] );
		$formats = array_column( $this->call( 'GET', '/sendungen/formate' )->get_data(), 'presenters', 'id' );
		$this->assertSame( array( 2, 1 ), array( $formats['main']['max'], $formats['short']['max'] ) );

		$usual = $this->answers( 200, 'GET', '' );
		$this->assertSame( array( '' ), array_values( array_unique( array_column( $usual['script']['segments'], 'speaker_name' ) ) ) );
		$stored   = Store::read( $this->ids['episode'] );
		$script   = Script::from_array( $stored['script'] );
		$story    = self::position( $usual, 'story' );
		$segments = array_map( fn( Segment $s ): Segment => $s->spoken_by( 'story' === $s->type ? $second : $this->ids['member'] ), $script->segments );
		$script   = $script->with_segments( $segments );
		Store::write( $this->ids['episode'], array( 'script' => $script->to_array() ) + $stored );
		$GLOBALS['wpdb']->update( Tables::table( 'episodes' ), array( 'script_hash' => $script->hash() ), array( 'id' => $this->ids['episode'] ) );

		$old = $this->answers( 200, 'GET', '' );
		$this->assertSame( array( 'Geheim Presenter', 'Zweite Stimme' ), array( $old['script']['segments'][0]['speaker_name'], $old['script']['segments'][ $story ]['speaker_name'] ) );
		$text = 'Geheim: Die Brücke in Salzburg ist offen. ' . $old['script']['segments'][ $story ]['fixed'][0];
		$new  = $this->answers( 200, 'POST', '/sprechtext', self::body( $old, $story, $text ) );
		$this->assertSame( $text, $new['script']['segments'][ $story ]['text'] );
		$this->assertSame( $second, $new['script']['segments'][ $story ]['speaker'] );

		$this->answers( 409, 'POST', '/freigeben', array( 'hash' => $old['hash'] ) );
		Repository::set_active( $second, false );
		$this->answers( 409, 'POST', '/freigeben', array( 'hash' => $new['hash'] ) );
		$last = $this->answers( 200, 'GET', '' );
		$this->assertSame( array( 'Geheim Presenter' ), array_values( array_unique( array_column( $last['script']['segments'], 'speaker_name' ) ) ) );
		$this->assertSame( 'approved', $this->answers( 200, 'POST', '/freigeben', array( 'hash' => $last['hash'] ) )['status'] );
	}

	public function test_an_approved_text_cannot_be_changed(): void {
		self::login( 'administrator' );
		$this->approve_in_table();
		$old = $this->answers( 200, 'GET', '' );
		$this->assertFalse( $old['can']['edit'] );
		$this->answers( 409, 'POST', '/sprechtext', self::body( $old, 0, 'Guten Abend. Automatisch erstellt mit KI-Unterstützung.' ) );
		$this->assertSame( $old['hash'], $this->answers( 200, 'GET', '' )['hash'] );

		$draft = $this->answers( 200, 'POST', '/zuruecknehmen', array( 'hash' => $old['hash'] ) );
		$this->assertTrue( $draft['can']['edit'] );
		$GLOBALS['wpdb']->update( Tables::table( 'episodes' ), array( 'status' => 'planned' ), array( 'id' => $this->ids['episode'] ) );
		$this->answers( 409, 'POST', '/sprechtext', self::body( $draft, 0, 'Guten Abend. Automatisch erstellt mit KI-Unterstützung.' ) );
	}

	public function test_disclosure_sources_and_rating_stay(): void {
		self::login( 'administrator' );
		$old   = $this->answers( 200, 'GET', '' );
		$story = self::position( $old, 'story' );
		$this->answers( 400, 'POST', '/sprechtext', self::body( $old, 0, 'Guten Abend.' ) );
		$this->answers( 400, 'POST', '/sprechtext', self::body( $old, count( $old['script']['segments'] ) - 1, 'Auf Wiederhören.' ) );
		$this->answers( 400, 'POST', '/sprechtext', self::body( $old, $story, 'Die Brücke in Salzburg ist offen.' ) );
		$this->answers( 400, 'POST', '/sprechtext', self::body( $old, $story, 'Die Brücke ist offen. Berichtet wird das laut Stadtblatt.' ) );
		$this->answers( 400, 'POST', '/sprechtext', self::body( $old, $story, $old['script']['segments'][ $story ]['fixed'][0] ) );
		$this->answers( 400, 'POST', '/sprechtext', self::body( $old, 99, 'Text' ) );
		$this->answers( 400, 'POST', '/sprechtext', array( 'hash' => $old['hash'] ) );
		$this->assertSame( $old['hash'], $this->answers( 200, 'GET', '' )['hash'] );

		$new = $this->answers( 200, 'POST', '/sprechtext', self::body( $old, 0, 'Guten Abend. Automatisch erstellt mit KI-Unterstützung. Schön, dass Sie da sind' ) );
		$this->assertSame( 'Guten Abend. Automatisch erstellt mit KI-Unterstützung. Schön, dass Sie da sind.', $new['script']['segments'][0]['text'] );
		$this->assertTrue( self::rule( $new, 'disclosure' )['ok'] );
	}

	public function test_the_rule_names_what_the_material_does_not_have(): void {
		self::login( 'administrator' );
		$old    = $this->answers( 200, 'GET', '' );
		$story  = self::position( $old, 'story' );
		$ending = $old['script']['segments'][ $story ]['fixed'][0];
		$new    = $this->answers( 200, 'POST', '/sprechtext', self::body( $old, $story, "Die Brücke in Hallein ist seit 17 Tagen offen. $ending" ) );
		$rule   = self::rule( $new, 'guard' );
		$this->assertFalse( $rule['ok'] );
		$this->assertStringContainsString( 'Hallein', $rule['detail'] );
		$this->assertStringContainsString( 'siebzehn', $rule['detail'] );
		// Repeating the change does not make it part of the material.
		$again = $this->answers( 200, 'POST', '/sprechtext', self::body( $new, $story, "Die Brücke in Hallein ist seit 17 Tagen wieder offen. $ending" ) );
		$this->assertStringContainsString( 'Hallein', self::rule( $again, 'guard' )['detail'] );
	}

	/**
	 * The comparison must not complain about what the plugin has written itself.
	 */
	public function test_the_own_texts_of_the_plugin_are_supported(): void {
		$episode  = Episode::load( $this->ids['episode'] );
		$segments = array_map( static fn( Segment $s ): Segment => new Segment( $s->type, $s->text, $s->event_id, Segment::ORIGIN_PERSON ), $episode->script->segments );
		$script   = new Script( Script::READY, 'de', false, $segments );
		$this->assertSame( array(), Editor::unsupported( $script, Template::get( $this->ids['show'] ), self::events() ) );
	}

	public function test_the_automatic_never_approves_a_text_changed_by_hand(): void {
		self::login( 'administrator' );
		$old = $this->answers( 200, 'GET', '' );
		$this->answers( 200, 'POST', '/sprechtext', self::body( $old, 0, 'Guten Abend. Automatisch erstellt mit KI-Unterstützung.' ) );
		Template::save( array( 'approval' => 'auto' ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		$GLOBALS['wpdb']->update( Tables::table( 'episodes' ), array( 'status' => 'planned' ), array( 'id' => $this->ids['episode'] ) );
		( new Engine( self::events(), new FakeAi( static fn(): array => array( 'ok' => true ) ) ) )->decide( Episode::load( $this->ids['episode'] ) );
		$this->assertSame( 'draft', Episodes::get( $this->ids['episode'] )['status'] );
	}

	public function test_a_rejected_text_waits_again_after_a_change(): void {
		self::login( 'administrator' );
		$old = $this->answers( 200, 'POST', '/ablehnen', array( 'hash' => '{hash}' ) );
		$new = $this->answers( 200, 'POST', '/sprechtext', self::body( $old, 0, 'Guten Abend. Automatisch erstellt mit KI-Unterstützung.' ) );
		$this->assertSame( 'draft', $new['status'] );
	}

	public function test_an_unclear_message_needs_a_confirmation(): void {
		self::login( 'administrator' );
		$this->approve_in_table();
		$this->failed_message( Telegram::UNKNOWN );
		$entry = $this->answers( 200, 'GET', '/versand' )[0];
		$this->assertSame( array( 'telegram', 'unknown', true, array( 'retry' ), 'Forbidden' ), array( $entry['id'], $entry['state'], $entry['unclear'], $entry['actions'], $entry['error'] ) );
		$order = array(
			'id'     => 'telegram',
			'action' => 'retry',
		);
		$this->assertSame( 'anh_send_unclear', $this->answers( 409, 'POST', '/versand', $order )['code'] );
		$entry = $this->answers( 200, 'POST', '/versand', $order + array( 'confirmed' => true ) )[0];
		$this->assertSame( array( '', array() ), array( $entry['state'], $entry['actions'] ) );
		$this->answers( 400, 'POST', '/versand', $order + array( 'confirmed' => true ) );
	}

	public function test_a_sent_message_has_its_address(): void {
		self::login( 'administrator' );
		$this->approve_in_table();
		$this->failed_message( Telegram::SENT );
		Telegram::save( $this->ids['episode'], array( 'message_id' => 77 ) + Telegram::get( $this->ids['episode'] ) );
		$entry = $this->answers( 200, 'GET', '/versand' )[0];
		$this->assertSame( array( 'https://t.me/geheim_kanal/77', array() ), array( $entry['url'], $entry['actions'] ) );
	}

	public function test_social_posts_are_released_sent_again_once_and_deleted(): void {
		self::login( 'administrator' );
		$channel = new MockChannel();
		add_filter( 'anh_social_channels', static fn(): array => array( $channel ) );
		Config::set( 'mock', true, Config::MANUAL );
		Config::set_field( $channel, 'server', 'https://social.example' );
		Config::set_field( $channel, 'token', 'token' );
		$this->approve_in_table();
		Template::save( array( 'channels' => array( 'social' ) ) + Template::get( $this->ids['show'] ), $this->ids['show'] );
		$publisher = new Publisher( self::events(), new FakeAi( static fn(): array => array() ) );
		$name      = $publisher->submit( new Post( $this->ids['episode'], 'mock', 'Neue Folge. Automatisch erstellt mit KI-Unterstützung.' ) );
		$this->assertIsString( $name );

		$entry = $this->answers( 200, 'GET', '/versand' )[0];
		$this->assertSame( array( $name, 'waiting', array( 'release', 'reject' ) ), array( $entry['id'], $entry['state'], $entry['actions'] ) );
		$this->answers( 400, 'POST', '/versand', array( 'id' => $name, 'action' => 'release', 'digest' => 'old' ) ); // phpcs:ignore WordPress.Arrays
		$this->answers( 200, 'POST', '/versand', array( 'id' => $name, 'action' => 'release', 'digest' => $entry['digest'] ) ); // phpcs:ignore WordPress.Arrays
		$channel->error = new RuntimeException( 'timeout' );
		$publisher->run();
		$this->assertSame( Social::UNKNOWN, Social::get( $name )['state'] );
		$channel->error = null;

		$order = array(
			'id'     => $name,
			'action' => 'retry',
		);
		$this->answers( 409, 'POST', '/versand', $order );
		$publisher->run();
		$this->assertCount( 1, $channel->published );
		$this->answers( 200, 'POST', '/versand', $order + array( 'confirmed' => true ) );
		$this->answers( 400, 'POST', '/versand', $order + array( 'confirmed' => true ) );
		$publisher->run();
		$publisher->run();
		$this->assertCount( 2, $channel->published );

		$entry = $this->answers( 200, 'GET', '/versand' )[0];
		$this->assertSame( array( 'published', 'https://social.example/1', array( 'withdraw' ) ), array( $entry['state'], $entry['url'], $entry['actions'] ) );
		$this->assertSame( 'withdrawn', $this->answers( 200, 'POST', '/versand', array( 'id' => $name, 'action' => 'withdraw' ) )[0]['state'] ); // phpcs:ignore WordPress.Arrays
	}

	public function test_a_post_of_another_episode_is_refused(): void {
		self::login( 'administrator' );
		$other = Social::name( $this->ids['episode'] + 1, 'mock' );
		Social::create(
			$other,
			array(
				'episode_id' => $this->ids['episode'] + 1,
				'channel'    => 'mock',
				'state'      => Social::PUBLISHED,
			)
		);
		$this->assertSame( array(), $this->answers( 200, 'GET', '/versand' ) );
		$this->answers( 400, 'POST', '/versand', array( 'id' => $other, 'action' => 'withdraw' ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( Social::PUBLISHED, Social::get( $other )['state'] );
	}

	public function test_a_show_has_its_feeds(): void {
		self::login( 'anh_observer', $this->ids['home'] );
		$this->assertNull( $this->call( 'GET', '/sendungen/{show}' )->get_data()['feeds'] );
		$this->failed_message();
		$feeds = $this->call( 'GET', '/sendungen/{show}' )->get_data()['feeds'];
		$this->assertStringContainsString( 'feed=anh-podcast', $feeds['podcast'] );
		$this->assertStringContainsString( 'anh_show_id=' . $this->ids['show'], $feeds['video'] );
	}
}
