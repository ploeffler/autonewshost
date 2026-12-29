<?php
/**
 * Telegram distribution against a mocked Bot API. Nothing leaves the test process.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, Generic.CodeAnalysis.UnusedFunctionParameter -- test files.

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Status as EpisodeStatus;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Log;
use Autonewshost\Disclosure\Label;
use Autonewshost\Episode\Module as EpisodeModule;
use Autonewshost\Episode\Publisher;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Publish\Distribution;
use Autonewshost\Publish\Telegram\Actions;
use Autonewshost\Publish\Telegram\Config;
use Autonewshost\Publish\Telegram\Ledger;
use Autonewshost\Publish\Telegram\Module;
use Autonewshost\Publish\Telegram\Page;
use Autonewshost\Publish\Telegram\Sender;
use Autonewshost\Render\Core\Module as RenderModule;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Render\Core\State;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once dirname( __DIR__ ) . '/Render/MockRenderer.php';

/**
 * Sending, protection against doubles, disclosure, deletion and rights.
 */
class TelegramTest extends WP_UnitTestCase {

	private const TOKEN = '123456789:AAbbCCddEEffGGhhIIjjKKllMMnnOOppQQr';

	private int $newsroom;

	private MockRenderer $renderer;

	private string $verdict = '';

	/**
	 * Requests the mock has seen.
	 *
	 * @var array<int,array{bot:string,method:string,body:mixed}>
	 */
	private array $calls = array();

	/**
	 * Answer of the mock: array( status, body ) or a WP_Error.
	 *
	 * @var mixed
	 */
	private mixed $answer = null;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->renderer = new MockRenderer();
		$this->verdict  = '';
		$this->calls    = array();
		$this->answer   = array( 200, array( 'ok' => true, 'result' => array( 'message_id' => 77 ) ) ); // phpcs:ignore WordPress.Arrays
		add_filter( 'anh_renderers', fn(): array => array( $this->renderer ) );
		// Every request is answered here; none reaches Telegram.
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->calls[] = array(
					'bot'    => (string) preg_replace( '~^.*/bot(\d+):.*$~', '$1', $url ),
					'method' => basename( (string) $url ),
					'body'   => $args['body'],
				);
				if ( $this->answer instanceof WP_Error ) {
					return $this->answer;
				}
				return array(
					'response' => array( 'code' => $this->answer[0] ),
					'body'     => wp_json_encode( $this->answer[1] ),
					'headers'  => array(),
				);
			},
			10,
			3
		);
		RenderModule::register();
		EpisodeModule::register();
		Config::set_token( self::TOKEN );
		Config::set_chat( '@testkanal' );
	}

	public function tear_down(): void {
		Actor::reset();
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) { // phpcs:ignore WordPress.Arrays
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	private function source(): ArrayEventSource {
		$title = 'Die Brücke in Salzburg ist wieder offen';
		return new ArrayEventSource(
			array(
				new Event(
					1,
					title: $title,
					summary: $title . '. Das teilte die Stadt am Vormittag mit und nannte weitere Einzelheiten zur Lage.',
					status: 'checked',
					rating: 'multiple',
					last_at: time() - 600,
					publisher_count: 2,
					post_id: 101,
					language: 'de',
					url: 'https://example.org/event-1'
				),
			),
			array(
				1 => array(
					new Claim(
						1,
						1,
						text: $title,
						rating: 'multiple',
						evidence: array(
							array(
								'source_id' => 1,
								'stance'    => 'supports',
								'quote'     => $title,
							),
						),
						editorial_verdict: $this->verdict
					),
				),
			),
			array(
				1 => array(
					new SourceRef( 1, publisher: 'Stadtblatt', title: 'Brücke offen', url: 'https://example.org/1' ),
					new SourceRef( 2, publisher: 'Landesfunk', url: 'https://example.net/2' ),
					new SourceRef( 3, publisher: 'Gesperrt', url: 'https://blocked.example/3' ),
				),
			)
		);
	}

	private function ai(): FakeAi {
		return new FakeAi( static fn(): array => array( 'text' => '' ) );
	}

	/**
	 * A written, approved and rendered episode.
	 *
	 * @param array<string,mixed> $show_fields Fields of the show.
	 */
	private function rendered( array $show_fields = array() ): Episode {
		$show_id = (int) Template::save(
			$show_fields + array(
				'title'           => 'Kurz',
				'newsroom_id'     => $this->newsroom,
				'format'          => 'short',
				'language'        => 'de',
				'blocked_sources' => array( 'blocked.example' ),
			)
		);
		$source  = $this->source();
		$show    = Template::get( $show_id );
		$id      = Episodes::create( $show_id );
		$chosen  = ( new Selector( $source ) )->select( $show, new DateTimeImmutable() );
		$script  = ( new Writer( $source, $this->ai() ) )->write( $chosen, array( 'approval' => Policy::level( $show, false ) ) + $show );
		$prints  = array();
		foreach ( $chosen->items as $item ) {
			$prints[ $item->event->id ] = Rules::fingerprint( $item->event, $source->claims( $item->event->id ) );
		}
		Store::write(
			$id,
			array(
				'script'   => $script->to_array(),
				'seconds'  => 60,
				'material' => $prints,
			)
		);
		Episodes::set_script( $id, $script->hash() );
		$decision = ( new Engine( $source, $this->ai() ) )->decide( Episode::load( $id ) );
		$this->assertSame( EpisodeStatus::APPROVED, $decision->status, implode( ',', $decision->reasons ) );
		( new Runner( $source, $this->ai() ) )->run();
		return Episode::load( $id );
	}

	private function sender(): Sender {
		return new Sender( $this->source(), $this->ai() );
	}

	/**
	 * A rendered episode of a show with the channel "telegram".
	 *
	 * @param string[] $channels Channels.
	 */
	private function episode( array $channels = array( 'telegram' ) ): Episode {
		return $this->rendered( array( 'channels' => $channels ) );
	}

	private function sent_to( string $method ): int {
		return count( array_filter( $this->calls, static fn( array $c ): bool => $c['method'] === $method ) );
	}

	private function age_record( int $id, int $seconds ): void {
		$record             = Ledger::get( $id );
		$record['sent_at'] -= $seconds;
		Ledger::save( $id, $record );
	}

	public function test_sends_the_file_once_with_disclosure_and_sources(): void {
		$e = $this->episode();
		$this->sender()->run();
		$this->sender()->run();
		$this->assertSame( array( 'sendDocument' ), array_column( $this->calls, 'method' ) );
		$body  = $this->calls[0]['body'];
		$label = Label::for( Label::KIND_EPISODE, array( 'language' => 'de', 'auto_approved' => true ) ); // phpcs:ignore WordPress.Arrays
		$this->assertStringContainsString( $label['description'], $body );
		$this->assertStringContainsString( '@testkanal', $body );
		$this->assertStringContainsString( 'name="document"; filename="anh-episode-', $body );
		$this->assertStringContainsString( '(Stadtblatt, Landesfunk)', $body );
		$this->assertStringNotContainsString( 'Gesperrt', $body );
		$record = Ledger::get( $e->id );
		$this->assertSame( Ledger::SENT, $record['state'] );
		$this->assertSame( 77, $record['message_id'] );
		$this->assertContains( 'telegram_sent', array_column( Log::of( 'episode', $e->id ), 'action' ) );
	}

	public function test_links_to_the_page_of_a_website_show_and_waits_for_it(): void {
		$e = $this->episode( array( 'website', 'telegram' ) );
		$this->sender()->run();
		$this->assertSame( array(), $this->calls );
		$post = ( new Publisher( $this->source(), $this->ai() ) )->publish( $e->id );
		$this->sender()->run();
		$this->assertSame( 1, $this->sent_to( 'sendDocument' ) );
		$this->assertStringContainsString( (string) get_permalink( $post ), $this->calls[0]['body'] );
	}

	public function test_needs_the_channel_a_chat_and_a_token(): void {
		$this->episode( array( 'feed' ) );
		$this->sender()->run();
		Config::set_chat( '' );
		$e = $this->episode();
		$this->sender()->run();
		$this->assertSame( array(), $this->calls );
		Config::set_chat( '-100123', $e->show_id );
		$this->sender()->run();
		$this->assertSame( 1, $this->sent_to( 'sendDocument' ) );
		Config::set_token( '' );
		$this->assertNull( Sender::create() );
	}

	public function test_a_restart_between_attempt_and_answer_never_sends_twice(): void {
		$e   = $this->episode();
		$row = Episodes::get( $e->id );
		$key = State::key( $row['script_hash'], $row['approved_at'] );
		// The attempt is stored, then the process dies.
		$this->assertNotNull( Ledger::claim( $e->id, $key, '@testkanal', 'telegram-1' ) );
		$this->assertNull( Ledger::claim( $e->id, $key, '@testkanal', 'telegram-1' ) );
		$this->sender()->run();
		$record       = Ledger::get( $e->id );
		$record['at'] = time() - HOUR_IN_SECONDS;
		Ledger::save( $e->id, $record );
		$this->sender()->run();
		$this->assertSame( array(), $this->calls );
		$this->assertSame( Ledger::UNKNOWN, Ledger::get( $e->id )['state'] );
	}

	public function test_an_unclear_outcome_is_not_repeated_and_hides_the_token(): void {
		$e            = $this->episode();
		$this->answer = new WP_Error( 'http', 'cURL error 28 for https://api.telegram.org/bot' . self::TOKEN . '/sendAudio' );
		$this->sender()->run();
		$this->sender()->run();
		$this->assertCount( 1, $this->calls );
		$record = Ledger::get( $e->id );
		$this->assertSame( Ledger::UNKNOWN, $record['state'] );
		$this->assertStringNotContainsString( self::TOKEN, $record['error'] . wp_json_encode( Log::of( 'episode', $e->id ) ) );
	}

	public function test_a_refusal_is_repeated_later_and_only_three_times(): void {
		$e            = $this->episode();
		$this->answer = array( 429, array( 'ok' => false, 'description' => 'Too Many Requests', 'parameters' => array( 'retry_after' => 5 ) ) ); // phpcs:ignore WordPress.Arrays
		for ( $i = 0; $i < 5; $i++ ) {
			$this->sender()->run();
			$this->sender()->run();
			$record             = Ledger::get( $e->id );
			$record['next_try'] = 0;
			Ledger::save( $e->id, $record );
		}
		$this->assertCount( Sender::MAX_ATTEMPTS, $this->calls );
		$this->assertSame( Ledger::FAILED, Ledger::get( $e->id )['state'] );
	}

	public function test_deletes_after_the_retention_time_and_does_not_send_again(): void {
		Config::set_hours( 2 );
		$e = $this->episode();
		$this->sender()->run();
		$this->age_record( $e->id, HOUR_IN_SECONDS );
		$this->sender()->run();
		$this->assertSame( 0, $this->sent_to( 'deleteMessage' ) );
		$this->age_record( $e->id, HOUR_IN_SECONDS );
		$this->sender()->run();
		$this->sender()->run();
		$this->assertSame( 1, $this->sent_to( 'deleteMessage' ) );
		$this->assertSame( 1, $this->sent_to( 'sendDocument' ) );
		$this->assertSame( Ledger::EXPIRED, Ledger::get( $e->id )['state'] );
	}

	public function test_deletes_a_message_whose_episode_is_taken_back(): void {
		$e = $this->episode();
		$this->sender()->run();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertNotWPError( ( new Engine( $this->source(), $this->ai() ) )->withdraw( Actor::real( $admin ), $e->id, $e->script_hash ) );
		$this->sender()->run();
		$this->assertSame( 1, $this->sent_to( 'deleteMessage' ) );
		$this->assertSame( Ledger::WITHDRAWN, Ledger::get( $e->id )['state'] );
	}

	public function test_deletes_after_a_false_verdict_and_gives_up_after_two_days(): void {
		$e = $this->episode();
		$this->sender()->run();
		$this->verdict = 'falsch';
		$this->answer  = array( 400, array( 'ok' => false, 'description' => "Bad Request: message can't be deleted" ) ); // phpcs:ignore WordPress.Arrays
		$this->sender()->run();
		$this->assertSame( Ledger::SENT, Ledger::get( $e->id )['state'] );
		$this->age_record( $e->id, 2 * DAY_IN_SECONDS );
		$this->sender()->run();
		$this->assertSame( Ledger::KEPT, Ledger::get( $e->id )['state'] );
		$this->assertSame( 2, $this->sent_to( 'deleteMessage' ) );
	}

	public function test_old_approvals_are_not_caught_up(): void {
		global $wpdb;
		$e = $this->episode();
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}anh_episodes SET approved_at = approved_at - %d WHERE id = %d", 2 * DAY_IN_SECONDS, $e->id ) ); // phpcs:ignore WordPress.DB
		$this->sender()->run();
		$this->assertSame( array(), $this->calls );
	}

	public function test_token_is_stored_encrypted_and_checked(): void {
		$this->assertStringNotContainsString( 'AAbbCC', wp_json_encode( get_option( Config::OPTION ) ) );
		$this->assertSame( self::TOKEN, Config::token() );
		$this->assertFalse( Config::set_token( 'not a token' ) );
		$this->assertFalse( Config::set_chat( 'https://t.me/x' ) );
		$this->assertFalse( Config::set_hours( 48 ) );
		$this->assertSame( self::TOKEN, Config::token() );
	}

	public function test_rights_of_the_page_actions(): void {
		$e     = $this->episode();
		$none  = Actor::real( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$admin = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertWPError( Actions::save( $none, array( 'chat' => '@fremd' ) ) );
		$this->assertWPError( Actions::save( $none, array( 'show_chats' => array( $e->show_id => '@fremd' ) ) ) );
		$this->assertWPError( Actions::retry( $none, $e->id ) );
		$this->assertSame( '@testkanal', Config::chat( $e->show_id ) );
		$this->assertTrue( Actions::save( $admin, array( 'show_chats' => array( $e->show_id => '@eigener' ) ) ) );
		$this->assertSame( '@eigener', Config::chat( $e->show_id ) );
		$this->assertWPError( Actions::retry( $admin, $e->id ) );
		$this->answer = new WP_Error( 'http', 'timeout' );
		$this->sender()->run();
		$this->assertTrue( Actions::retry( $admin, $e->id ) );
		$this->assertSame( Ledger::QUEUED, Ledger::get( $e->id )['state'] );
	}

	public function test_an_order_to_send_again_sends_exactly_once(): void {
		$e            = $this->episode();
		$admin        = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$good         = $this->answer;
		$this->answer = new WP_Error( 'http', 'timeout' );
		$this->sender()->run();
		$this->assertSame( Ledger::UNKNOWN, Ledger::get( $e->id )['state'] );
		$this->assertSame( Actions::UNCLEAR, Actions::retry( $admin, $e->id, false )->get_error_code() );
		$this->sender()->run();
		$this->assertCount( 1, $this->calls, 'Without a confirmation nothing is sent again' );

		$this->answer = $good;
		$this->assertTrue( Actions::retry( $admin, $e->id ) );
		$this->assertWPError( Actions::retry( $admin, $e->id ), 'The second click finds nothing to repeat' );
		$this->sender()->run();
		$this->sender()->run();
		$this->assertCount( 2, $this->calls );
		$this->assertFalse( Ledger::release( $e->id, array( Ledger::FAILED, Ledger::UNKNOWN ) ), 'A late order does not drop the sent message' );
		$this->assertWPError( Actions::retry( $admin, $e->id ) );
	}

	public function test_page_never_prints_the_token(): void {
		$this->episode();
		$this->sender()->run();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Page::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'A token is stored.', $html );
		$this->assertStringContainsString( 'tab=connections', $html, 'The token is entered under Connections' );
		$this->assertStringNotContainsString( 'name="token"', $html );
		$this->assertStringNotContainsString( 'AAbbCC', $html );
	}

	/**
	 * A second newsroom.
	 *
	 * @param string $name Name.
	 */
	private function newsroom( string $name = 'Sport' ): int {
		$id = Repository::save_newsroom(
			array(
				'name'     => $name,
				'language' => 'de',
			)
		);
		foreach ( array_keys( Roles::all() ) as $role ) {
			Repository::save_staff(
				array(
					'newsroom_id' => $id,
					'name'        => $role,
					'role'        => $role,
				)
			);
		}
		return $id;
	}

	/**
	 * A bot for some newsrooms.
	 *
	 * @param int        $number    Number in front of the token.
	 * @param int[]|null $newsrooms Newsrooms, null for all.
	 */
	private function bot( int $number, ?array $newsrooms ): Connection {
		return Connections::save( new Connection( '', Services::TELEGRAM, "Bot $number", true, array( 'channel' ), array( 'token' => $number . substr( self::TOKEN, 9 ) ), newsrooms: $newsrooms ) );
	}

	/**
	 * An episode of a newsroom, to be sent to Telegram.
	 *
	 * @param int $newsroom Newsroom.
	 */
	private function episode_of( int $newsroom ): Episode {
		return $this->rendered(
			array(
				'newsroom_id' => $newsroom,
				'channels'    => array( 'telegram' ),
			)
		);
	}

	private function withdraw( Episode $e ): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertNotWPError( ( new Engine( $this->source(), $this->ai() ) )->withdraw( Actor::real( $admin ), $e->id, $e->script_hash ) );
	}

	/**
	 * Numbers of the bots that were called with a method, in order.
	 *
	 * @param string $method Method.
	 * @return string[]
	 */
	private function bots( string $method ): array {
		return array_column( array_filter( $this->calls, static fn( array $c ): bool => $c['method'] === $method ), 'bot' );
	}

	public function test_two_newsrooms_send_through_two_bots_in_one_run(): void {
		$sport = $this->newsroom();
		$this->bot( 222, array( $sport ) );
		Config::set_newsroom_chat( '@sportkanal', $sport );
		$general = $this->episode();
		$own     = $this->episode_of( $sport );
		$this->sender()->run();
		$this->assertCount( 2, $this->calls );
		$chats = array();
		foreach ( $this->calls as $call ) {
			preg_match( '/name="chat_id"\s+(\S+)/', $call['body'], $m );
			$chats[ $call['bot'] ] = $m[1];
		}
		$this->assertEquals(
			array(
				'123456789' => '@testkanal',
				'222'       => '@sportkanal',
			),
			$chats
		);
		$this->assertSame( array( 'telegram-1', 'telegram-2' ), array( Ledger::get( $general->id )['connection'], Ledger::get( $own->id )['connection'] ) );
	}

	public function test_order_of_the_chats(): void {
		$sport = $this->newsroom();
		$e     = $this->episode_of( $sport );
		$chat  = static fn(): string => Autonewshost\Publish\Telegram\Route::of( Template::get( $e->show_id ) )->chat;
		$this->assertSame( '@testkanal', $chat(), 'Common bot, common chat' );
		$this->bot( 222, array( $sport ) );
		$this->assertSame( '', $chat(), 'The common chat is not for the own bot' );
		$this->sender()->run();
		$this->assertSame( array(), $this->calls );
		$this->assertSame( 'No chat is set for this show', Distribution::of( $e->id )[0]['state_label'] );
		Config::set_newsroom_chat( '@sportkanal', $sport );
		$this->assertSame( '@sportkanal', $chat() );
		Config::set_chat( '@sendung', $e->show_id );
		$this->assertSame( '@sendung', $chat() );
	}

	public function test_a_message_is_deleted_by_the_bot_that_sent_it(): void {
		$sport = $this->newsroom();
		$own   = $this->bot( 222, array( $sport ) );
		Config::set_newsroom_chat( '@sportkanal', $sport );
		$new = $this->episode_of( $sport );
		$old = $this->episode();
		$this->sender()->run();
		$this->assertSame( array( 1, 1 ), array( Services::deletable_posts( $own ), Services::deletable_posts( Services::find( Services::TELEGRAM ) ) ) );

		// As stored by version 1.1, before connections had newsrooms.
		$record = Ledger::get( $old->id );
		unset( $record['connection'] );
		Ledger::save( $old->id, $record );

		// Both bots change their newsrooms, and a third one is now the common one.
		$general = Services::find( Services::TELEGRAM );
		Connections::save( $general->with_newsrooms( array( $sport ) ) );
		Connections::save( $own->with_newsrooms( array( $this->newsroom ) ) );
		$this->bot( 333, null );
		$this->withdraw( $new );
		$this->withdraw( $old );
		$this->calls = array();
		$this->sender()->run();
		$bots = $this->bots( 'deleteMessage' );
		sort( $bots, SORT_STRING );
		$this->assertSame( array( '123456789', '222' ), $bots );
		foreach ( $this->calls as $call ) {
			$this->assertSame( '222' === $call['bot'] ? '@sportkanal' : '@testkanal', $call['body']['chat_id'] );
		}
		$this->assertSame( array( Ledger::WITHDRAWN, Ledger::WITHDRAWN ), array( Ledger::get( $new->id )['state'], Ledger::get( $old->id )['state'] ) );
	}

	public function test_an_own_bot_that_is_off_is_not_replaced_by_the_common_one(): void {
		$sport = $this->newsroom();
		$own   = $this->bot( 222, array( $sport ) );
		$e     = $this->episode_of( $sport );
		Config::set_chat( '@sendung', $e->show_id );
		Connections::save( $own->with_enabled( false ) );
		$this->sender()->run();
		$this->assertSame( array(), $this->calls );
		$this->assertSame( 'The connection "Bot 222" is switched off.', Distribution::of( $e->id )[0]['state_label'] );
		Connections::save( $own->with_settings( array() ) );
		$this->sender()->run();
		$this->assertSame( array(), $this->calls );
		$this->assertStringContainsString( 'no usable bot token', Distribution::of( $e->id )[0]['state_label'] );
		Connections::save( $own );
		$this->sender()->run();
		$this->assertSame( array( '222' ), $this->bots( 'sendDocument' ) );

		// Neither does another bot delete, and the reason is shown.
		Connections::save( $own->with_enabled( false ) );
		$this->withdraw( $e );
		$this->sender()->run();
		$this->assertSame( array(), $this->bots( 'deleteMessage' ) );
		$this->assertSame( 'The connection "Bot 222" is switched off.', Distribution::of( $e->id )[0]['error'] );
		Connections::save( $own );
		$this->sender()->run();
		$this->assertSame( array( '222' ), $this->bots( 'deleteMessage' ) );
		$this->assertArrayNotHasKey( 'error', Ledger::get( $e->id ) );
	}

	public function test_a_newsroom_never_reaches_the_bot_of_another_one(): void {
		$sport = $this->newsroom();
		Connections::save( Services::find( Services::TELEGRAM )->with_newsrooms( array( $sport ) ) );
		$e = $this->episode();
		Config::set_chat( '@eigener', $e->show_id );
		$this->sender()->run();
		$this->assertSame( array(), $this->calls );
		$this->assertSame( 'No Telegram connection applies to this newsroom.', Distribution::of( $e->id )[0]['state_label'] );
		$this->assertNull( Services::for_newsroom( Services::TELEGRAM, $this->newsroom ) );
		$this->assertSame( array(), Services::settings( Services::TELEGRAM ) );
	}

	public function test_a_repeated_attempt_uses_the_first_bot_while_it_may(): void {
		$sport        = $this->newsroom();
		$e            = $this->episode_of( $sport );
		$admin        = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$good         = $this->answer;
		$this->answer = new WP_Error( 'http', 'timeout' );
		$this->sender()->run();
		$this->bot( 222, array( $sport ) );
		$this->assertTrue( Actions::retry( $admin, $e->id ) );
		$this->assertSame( 'Not sent yet', Distribution::of( $e->id )[0]['state_label'] );
		$this->sender()->run();
		$this->assertSame( array( '123456789', '123456789' ), $this->bots( 'sendDocument' ) );

		// The first bot now belongs to another newsroom only.
		Config::set_newsroom_chat( '@sportkanal', $sport );
		Connections::save( Services::find( Services::TELEGRAM )->with_newsrooms( array( $this->newsroom ) ) );
		$this->answer = $good;
		$this->assertTrue( Actions::retry( $admin, $e->id ) );
		$this->sender()->run();
		$this->assertSame( '222', $this->bots( 'sendDocument' )[2] );
		$this->assertSame( array( Ledger::SENT, '@sportkanal', 'telegram-2' ), array_values( array_intersect_key( Ledger::get( $e->id ), array_flip( array( 'state', 'chat', 'connection' ) ) ) ) );
	}

	public function test_the_number_of_a_removed_connection_is_not_used_again(): void {
		$sport = $this->newsroom();
		$own   = $this->bot( 222, array( $sport ) );
		Config::set_newsroom_chat( '@sportkanal', $sport );
		$e = $this->episode_of( $sport );
		$this->sender()->run();
		Connections::delete( $own->id );
		$this->assertSame( 'telegram-3', $this->bot( 333, array( $sport ) )->id );
		$this->withdraw( $e );
		$this->sender()->run();
		$this->assertSame( array(), $this->bots( 'deleteMessage' ) );
		$this->assertSame( Ledger::KEPT, Ledger::get( $e->id )['state'] );
		$this->assertStringContainsString( 'has been removed', Ledger::get( $e->id )['error'] );
	}

	public function test_a_deleted_newsroom_leaves_a_connection_for_nobody(): void {
		Module::register();
		$sport = $this->newsroom();
		$own   = $this->bot( 222, array( $sport ) );
		Config::set_newsroom_chat( '@sportkanal', $sport );
		$this->assertTrue( Repository::delete_newsroom( $sport ) );
		$this->assertSame( array(), Connections::get( $own->id )->newsrooms );
		$this->assertSame( array(), Config::all()['newsroom_chats'] );
		$this->assertSame( 'telegram-1', Services::for_newsroom( Services::TELEGRAM, $sport )->id );
	}
}
