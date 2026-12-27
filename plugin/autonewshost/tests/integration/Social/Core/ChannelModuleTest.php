<?php
/**
 * Channel module against a mock channel. Nothing leaves the test process.
 *
 * @package Autonewshost
 */

// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- test files.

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
use Autonewshost\Maintenance\Export;
use Autonewshost\Maintenance\Uninstall;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Actions;
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Core\Ledger;
use Autonewshost\Social\Core\Page;
use Autonewshost\Social\Core\Post;
use Autonewshost\Social\Core\Publisher;
use Autonewshost\Social\Core\Result;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once __DIR__ . '/MockChannel.php';

/**
 * Approval, disclosure, single sending, withdrawal, secrets and rights.
 */
class ChannelModuleTest extends WP_UnitTestCase {

	private const TOKEN = 'SECRET-channel-token-4711';

	private int $newsroom;

	private MockChannel $channel;

	private string $verdict = '';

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
		$this->channel  = new MockChannel();
		$this->verdict  = '';
		add_filter( 'anh_social_channels', fn(): array => array( $this->channel ) );
		$this->configure( Config::AUTO );
	}

	public function tear_down(): void {
		Actor::reset();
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

	private function publisher(): Publisher {
		return new Publisher( $this->source(), $this->ai() );
	}

	private function configure( string $level ): void {
		Config::set( 'mock', true, $level );
		Config::set_field( $this->channel, 'server', 'https://social.example' );
		Config::set_field( $this->channel, 'token', self::TOKEN );
	}

	/**
	 * A written episode; approved by the rules unless the show wants a person.
	 *
	 * @param array<string,mixed> $show_fields Fields of the show.
	 */
	private function episode( array $show_fields = array() ): Episode {
		$show_id = (int) Template::save(
			$show_fields + array(
				'title'       => 'Kurz',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
				'channels'    => array( 'social' ),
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
		( new Engine( $source, $this->ai() ) )->decide( Episode::load( $id ) );
		return Episode::load( $id );
	}

	private function text( bool $auto = true ): string {
		$facts = array(
			'language'      => 'de',
			'auto_approved' => $auto,
		);
		return "Die Br\u{fc}cke ist offen. https://example.org/a%20b\n" . Label::for( Label::KIND_POST, $facts )['short'];
	}

	private function submit( Episode $e, ?string $text = null, array $more = array() ): string {
		$name = $this->publisher()->submit( new Post( $e->id, 'mock', $text ?? $this->text(), ...$more ) );
		$this->assertIsString( $name, is_wp_error( $name ) ? $name->get_error_message() : '' );
		return $name;
	}

	private function state( string $name ): string {
		return (string) ( Ledger::get( $name )['state'] ?? '' );
	}

	private function actions_of( int $episode_id ): array {
		return array_column( Log::of( 'episode', $episode_id, 500 ), 'action' );
	}

	private function admin(): Actor {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Actor::reset();
		return Actor::current();
	}

	private function approve( Episode $e ): void {
		$this->assertSame( EpisodeStatus::APPROVED, Episodes::get( $e->id )['status'] );
	}

	public function test_publishes_an_approved_post_once_and_logs_it(): void {
		$e = $this->episode();
		$this->approve( $e );
		$name = $this->submit( $e );
		$this->publisher()->run();
		$this->publisher()->run();
		$this->assertCount( 1, $this->channel->published );
		$this->assertSame( self::TOKEN, $this->channel->seen_token );
		$this->assertSame( $this->text(), $this->channel->published[0]->text );
		$record = Ledger::get( $name );
		$this->assertSame( Ledger::PUBLISHED, $record['state'] );
		$this->assertSame( 'remote-1', $record['remote_id'] );
		$this->assertSame( array( 'social_submitted', 'social_published' ), array_values( preg_grep( '/^social/', $this->actions_of( $e->id ) ) ) );
		// Nothing replaces what is online.
		$this->assertWPError( $this->publisher()->submit( new Post( $e->id, 'mock', 'Neu. ' . $this->text() ) ) );
	}

	public function test_refuses_without_approval_disclosure_channel_or_own_media(): void {
		$waiting = $this->episode( array( 'approval' => 'human_required' ) );
		$this->assertWPError( $this->publisher()->submit( new Post( $waiting->id, 'mock', $this->text() ) ) );
		$e = $this->episode();
		$this->assertWPError( $this->publisher()->submit( new Post( $e->id, 'mock', 'Ohne Kennzeichnung' ) ) );
		$this->assertWPError( $this->publisher()->submit( new Post( $e->id, 'mock', '<!-- ' . $this->text() . ' -->Ohne' ) ) );
		$this->assertWPError( $this->publisher()->submit( new Post( $e->id, 'other', $this->text() ) ) );
		$foreign = self::factory()->attachment->create();
		$this->assertWPError( $this->publisher()->submit( new Post( $e->id, 'mock', $this->text(), '', $foreign ) ) );
		$this->publisher()->run();
		$this->assertSame( array(), $this->channel->published );
	}

	public function test_manual_level_waits_for_a_release_of_the_shown_content(): void {
		$this->configure( Config::MANUAL );
		$e    = $this->episode();
		$name = $this->submit( $e );
		$this->publisher()->run();
		$this->assertSame( array(), $this->channel->published );
		$this->assertSame( Ledger::WAITING, $this->state( $name ) );

		$shown = Publisher::digest( Ledger::get( $name ) );
		$this->submit( $e, 'Anderer Text. ' . $this->text() );
		$actor = $this->admin();
		$this->assertWPError( Actions::decide( $actor, 'release', $name, $shown, $this->publisher() ) );
		$this->assertSame( Ledger::WAITING, $this->state( $name ) );

		$this->assertTrue( Actions::decide( $actor, 'release', $name, Publisher::digest( Ledger::get( $name ) ), $this->publisher() ) );
		$this->publisher()->run();
		$this->assertCount( 1, $this->channel->published );
		$this->assertContains( 'social_released', $this->actions_of( $e->id ) );
	}

	public function test_level_for_episodes_a_person_approved(): void {
		$this->configure( Config::PERSON_APPROVED );
		$this->assertSame( Ledger::WAITING, $this->state( $this->submit( $this->episode() ) ) );

		$e      = $this->episode( array( 'approval' => 'human_required' ) );
		$actor  = $this->admin();
		$result = ( new Engine( $this->source(), $this->ai() ) )->approve( $actor, $e->id, $e->script_hash );
		$this->assertNotWPError( $result );
		$this->assertSame( Ledger::QUEUED, $this->state( $this->submit( $e, $this->text( false ) ) ) );
	}

	public function test_a_stricter_level_holds_back_what_is_queued(): void {
		$name = $this->submit( $this->episode() );
		$this->configure( Config::MANUAL );
		$this->publisher()->run();
		$this->assertSame( array(), $this->channel->published );
		$this->assertSame( Ledger::WAITING, $this->state( $name ) );
	}

	public function test_waits_for_switch_settings_and_planned_time(): void {
		$name = $this->submit( $this->episode(), null, array( 'not_before' => time() + HOUR_IN_SECONDS ) );
		$this->publisher()->run();
		$this->assertSame( array(), $this->channel->published );
		$later = $this->submit( $this->episode() );
		Config::set( 'mock', false, Config::AUTO );
		$this->publisher()->run();
		Config::set( 'mock', true, Config::AUTO );
		Config::set_field( $this->channel, 'token', '' );
		$this->publisher()->run();
		$this->assertSame( array(), $this->channel->published );
		$this->assertSame( Ledger::QUEUED, $this->state( $later ) );
		$this->assertSame( Ledger::QUEUED, $this->state( $name ) );
		// Far too late: dropped instead of sent.
		Ledger::change( $later, array( Ledger::QUEUED ), array( 'due' => time() - 2 * DAY_IN_SECONDS ) );
		$this->publisher()->run();
		$this->assertSame( Ledger::CANCELLED, $this->state( $later ) );
	}

	public function test_drops_and_deletes_when_the_approval_is_gone(): void {
		$e      = $this->episode();
		$online = $this->submit( $e );
		$this->publisher()->run();
		$held          = $this->submit(
			$e,
			null,
			array(
				'part'       => 'r2',
				'not_before' => time() + HOUR_IN_SECONDS,
			)
		);
		$this->verdict = 'falsch';
		$this->publisher()->run();
		$this->assertSame( array( 'remote-1' ), $this->channel->deleted );
		$this->assertSame( Ledger::WITHDRAWN, $this->state( $online ) );
		$this->assertSame( Ledger::CANCELLED, $this->state( $held ) );
		$this->assertContains( 'social_withdrawn', $this->actions_of( $e->id ) );
	}

	public function test_a_person_deletes_and_is_told_when_the_channel_cannot(): void {
		$e    = $this->episode();
		$name = $this->submit( $e );
		$this->publisher()->run();
		$this->channel->delete_answer = Result::unsupported();
		$this->assertWPError( Actions::decide( $this->admin(), 'withdraw', $name, '', $this->publisher() ) );
		$this->assertSame( Ledger::KEPT, $this->state( $name ) );
		$this->assertContains( 'social_kept', $this->actions_of( $e->id ) );
		$this->channel->delete_answer = null;
		$this->assertTrue( Actions::decide( $this->admin(), 'withdraw', $name, '', $this->publisher() ) );
		$this->assertSame( Ledger::WITHDRAWN, $this->state( $name ) );
	}

	public function test_unclear_outcomes_are_never_repeated_and_refusals_only_a_few_times(): void {
		$this->channel->error = new RuntimeException( 'Timeout with ' . self::TOKEN );
		$name                 = $this->submit( $this->episode() );
		$this->publisher()->run();
		$this->publisher()->run();
		$this->assertCount( 1, $this->channel->published );
		$this->assertSame( Ledger::UNKNOWN, $this->state( $name ) );
		$this->assertSame( 'Timeout with ***', Ledger::get( $name )['error'] );

		$this->channel->error  = null;
		$this->channel->answer = Result::failed( 'Quota' );
		$failing               = $this->submit( $this->episode() );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->publisher()->run();
			Ledger::change( $failing, array( Ledger::FAILED ), array( 'next_try' => 0 ) );
		}
		$this->assertCount( 1 + Publisher::MAX_ATTEMPTS, $this->channel->published );
		$this->channel->answer = null;
		$this->configure( Config::MANUAL );
		$this->assertTrue( Actions::decide( $this->admin(), 'retry', $failing, '', $this->publisher() ) );
		$this->publisher()->run();
		$this->assertSame( Ledger::PUBLISHED, $this->state( $failing ) );
	}

	public function test_secrets_stay_out_of_log_export_storage_and_page(): void {
		$this->channel->answer = Result::failed( 'Bad token ' . self::TOKEN . ' / ' . rawurlencode( self::TOKEN ) );
		$e                     = $this->episode();
		$this->submit( $e );
		$this->publisher()->run();
		$actor = $this->admin();
		$error = Actions::test( $actor, 'mock' );
		$this->assertWPError( $error );
		ob_start();
		Page::render();
		$page = ob_get_clean();
		global $wpdb;
		$stored = (string) wp_json_encode(
			array(
				$wpdb->get_results( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE 'anh%' OR option_name LIKE '_transient_anh%'" ),
				$wpdb->get_results( 'SELECT * FROM ' . $wpdb->prefix . 'anh_log' ),
				Export::data(),
				$error->get_error_message(),
				Config::credentials( $this->channel ),
			)
		);
		$this->assertStringNotContainsString( self::TOKEN, $stored . $page . print_r( Config::credentials( $this->channel ), true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		$this->assertStringContainsString( 'https://social.example', $page );
		$this->expectException( LogicException::class );
		serialize( Config::credentials( $this->channel ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public function test_only_distribution_managers_may_act(): void {
		$this->configure( Config::MANUAL );
		$name = $this->submit( $this->episode() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		Actor::reset();
		$actor = Actor::current();
		if ( $actor ) {
			$this->assertWPError( Actions::save( $actor, 'mock', array( 'level' => Config::AUTO ) ) );
			$this->assertWPError( Actions::test( $actor, 'mock' ) );
			$this->assertWPError( Actions::decide( $actor, 'release', $name, Publisher::digest( Ledger::get( $name ) ), $this->publisher() ) );
		}
		$this->assertSame( Config::MANUAL, Config::of( 'mock' )['level'] );
		$this->assertSame( Ledger::WAITING, $this->state( $name ) );

		$admin = $this->admin();
		$this->assertTrue( Actions::test( $admin, 'mock' ) );
		$this->assertTrue(
			Actions::save(
				$admin,
				'mock',
				array(
					'enabled' => '1',
					'level'   => Config::AUTO,
					'fields'  => array(
						'server' => 'https://other.example',
						'token'  => '',
					),
				)
			)
		);
		$this->assertSame( self::TOKEN, Config::credentials( $this->channel )->get( 'token' ) );
		$this->assertSame( 'https://other.example', Config::credentials( $this->channel )->get( 'server' ) );
		$this->assertWPError( Actions::save( $admin, 'mock', array( 'level' => 'never' ) ) );
	}

	public function test_a_show_with_a_page_waits_until_it_is_public(): void {
		$e    = $this->episode( array( 'channels' => array( 'website', 'social' ) ) );
		$name = $this->submit( $e );
		$this->publisher()->run();
		$this->assertSame( array(), $this->channel->published );
		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Episodes::update( $e->id, array( 'post_id' => $post ) );
		$this->publisher()->run();
		$this->assertSame( Ledger::PUBLISHED, $this->state( $name ) );
		wp_trash_post( $post );
		$this->publisher()->run();
		$this->assertSame( Ledger::WITHDRAWN, $this->state( $name ) );
	}

	public function test_uninstall_removes_settings_and_records(): void {
		$name = $this->submit( $this->episode() );
		Uninstall::run();
		wp_cache_flush();
		$this->assertFalse( get_option( Config::OPTION ) );
		$this->assertSame( array(), Ledger::get( $name ) );
	}
}
