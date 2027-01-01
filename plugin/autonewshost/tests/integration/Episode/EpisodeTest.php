<?php
/**
 * Episode pages inside a real WordPress.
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
use Autonewshost\Episode\Module;
use Autonewshost\Episode\PostType as EpisodePostType;
use Autonewshost\Episode\Publisher;
use Autonewshost\Episode\Record;
use Autonewshost\Episode\StructuredData;
use Autonewshost\Episode\View;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Core\Module as RenderModule;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\Runner;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selector;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Autonewshost\Staff\Module as StaffModule;

require_once dirname( __DIR__ ) . '/Render/MockRenderer.php';

/**
 * Publication, the disclosure lock, sources, chapters, archive and withdrawal.
 */
class EpisodeTest extends WP_UnitTestCase {

	private int $newsroom;

	private MockRenderer $renderer;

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
		$this->renderer = new MockRenderer();
		$this->verdict  = '';
		add_filter( 'anh_renderers', fn(): array => array( $this->renderer ) );
		// Tests of single parts may run without the boot of the plugin.
		RenderModule::register();
		Module::register();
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
					// A post that never exists, so the sources list falls back to the page of the event.
					post_id: 999999,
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

	/**
	 * A written, approved and rendered episode.
	 *
	 * @param array<string,mixed> $show_fields Fields of the show.
	 * @param int[]               $speakers    Presenters who share the episode.
	 */
	private function rendered( array $show_fields = array(), array $speakers = array() ): Episode {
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
		$script  = ( new Writer( $source, $this->ai() ) )->write( $chosen, array( 'approval' => Policy::level( $show, false ), 'speakers' => $speakers ) + $show ); // phpcs:ignore WordPress.Arrays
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

	private function post_of( Episode $e ): int {
		return (int) Episodes::get( $e->id )['post_id'];
	}

	public function test_rendered_episode_is_published_with_disclosure_sources_and_chapters(): void {
		$e  = $this->rendered();
		$id = $this->publisher()->publish( $e->id );
		$this->assertSame( $id, $this->post_of( $e ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$label = Label::for( Label::KIND_EPISODE, array( 'language' => 'de', 'auto_approved' => true ) ); // phpcs:ignore WordPress.Arrays
		$this->assertStringContainsString( $label['short'], get_post( $id )->post_excerpt );
		$this->assertSame( 'true', get_post_meta( $id, 'anh_ai_generated', true ) );
		$this->assertContains( 'published', array_column( Log::of( 'episode', $e->id ), 'action' ) );

		$this->go_to( get_permalink( $id ) );
		$this->assertTrue( is_singular( EpisodePostType::NAME ) );
		$GLOBALS['post'] = get_post( $id );
		$html            = apply_filters( 'the_content', get_post( $id )->post_content );
		$this->assertStringContainsString( $label['description'], $html );
		$this->assertStringContainsString( '<audio class="anh-media" controls', $html );
		$this->assertStringContainsString( '<track kind="captions" default srclang="de"', $html );
		$this->assertStringContainsString( 'Open the audio file', $html );
		$this->assertStringContainsString( 'href="https://example.org/event-1"', $html );
		$this->assertStringContainsString( 'Confirmed by several sources', $html );
		$this->assertStringContainsString( 'Stadtblatt: Brücke offen', $html );
		$this->assertStringContainsString( 'href="https://example.net/2"', $html );
		$this->assertStringNotContainsString( 'blocked.example', $html );
		$this->assertMatchesRegularExpression( '/class="anh-chapter"[^>]*data-anh-start="\d/', $html );

		$data = StructuredData::of( $id );
		$this->assertSame( 'AudioObject', $data['@type'] );
		$this->assertSame( $label['description'], $data['description'] );
		$this->assertStringStartsWith( home_url(), $data['contentUrl'] );
		ob_start();
		StructuredData::output();
		$this->assertStringContainsString( '<script type="application/ld+json">', ob_get_clean() );

		// Once per approval, also when the tick comes again.
		$this->publisher()->sync();
		$this->assertCount( 1, get_posts( array( 'post_type' => EpisodePostType::NAME, 'post_status' => 'any' ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 0, $this->publisher()->publish( $e->id ) );
	}

	public function test_two_presenters_are_named_where_they_change(): void {
		StaffModule::register();
		$first  = Repository::staff( $this->newsroom, Roles::PRESENTER )[0];
		$second = Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::PRESENTER,
				'name'        => 'Zweite & Stimme',
			)
		);
		// One cue for each block, like the render scripts: none spans two speakers.
		$this->renderer->result = static function ( RenderJob $job ): Result {
			$vtt = "WEBVTT\n";
			foreach ( $job->segments as $i => $segment ) {
				$vtt .= sprintf( "\n00:00:%02d.000 --> 00:00:%02d.900\n%s\n", $i, $i, $segment['text'] );
			}
			return Result::file( MockRenderer::wav(), 'episode.wav', $vtt, $job->disclosure );
		};
		// The story comes from the second one, greeting and sign-off from the first.
		$e = $this->rendered( array(), array( $first->id, $second ) );
		$this->assertSame( array( $first->id ), $e->script->speakers() );
		$data        = Store::read( $e->id );
		$segments    = $e->script->segments;
		$segments[1] = $segments[1]->spoken_by( $second );
		$script      = $e->script->with_segments( $segments );
		Store::write( $e->id, array( 'script' => $script->to_array() ) + $data );
		Episodes::set_script( $e->id, $script->hash() );
		( new Engine( $this->source(), $this->ai() ) )->decide( Episode::load( $e->id ) );
		( new Runner( $this->source(), $this->ai() ) )->run();
		$this->publisher()->publish( $e->id );

		$html = View::episode( $this->post_of( $e ) );
		$name = esc_html( $first->name );
		$this->assertStringContainsString( "Presenters: $name (virtual), Zweite &amp; Stimme (virtual). Newsroom: ", $html );
		$this->assertSame( 2, substr_count( $html, "<p><strong>$name (virtual):</strong> " ) );
		$this->assertSame( 1, substr_count( $html, '<p><strong>Zweite &amp; Stimme (virtual):</strong> ' ) );
		$this->assertSame( 1, preg_match( '/src="data:text\/vtt;charset=utf-8;base64,([^"]+)"/', $html, $track ) );
		$vtt = base64_decode( html_entity_decode( $track[1] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$this->assertStringContainsString( "00:00:01.000 --> 00:00:01.900\nZweite &amp; Stimme (virtual): Die Brücke", $vtt );
		$this->assertSame( 3, substr_count( $vtt, '(virtual): ' ) );
	}

	public function test_episode_without_featured_image_shows_the_default(): void {
		$id      = $this->publisher()->publish( $this->rendered()->id );
		$default = plugins_url( 'assets/branding/beitragsbild-default.webp', ANH_FILE );
		$this->assertFileExists( ANH_DIR . 'assets/branding/beitragsbild-default.webp' );
		$this->assertSame( $default, StructuredData::of( $id )['thumbnailUrl'] );
		$this->assertTrue( has_post_thumbnail( $id ) );
		$this->assertStringContainsString( $default, get_the_post_thumbnail( $id ) );

		$page = self::factory()->post->create();
		$this->assertFalse( has_post_thumbnail( $page ) );
		$this->assertSame( '', get_the_post_thumbnail( $page ) );

		$own = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		set_post_thumbnail( $id, $own );
		$this->assertStringContainsString( 'canola', StructuredData::of( $id )['thumbnailUrl'] );
		$this->assertStringNotContainsString( $default, get_the_post_thumbnail( $id ) );
	}

	public function test_nothing_without_disclosure_can_be_published(): void {
		$e  = $this->rendered();
		$id = $this->publisher()->publish( $e->id );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'draft',
			)
		);
		delete_post_meta( $id, 'anh_ai_label' );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( 'draft', get_post_status( $id ) );
		wp_publish_post( $id );
		$this->assertSame( 'draft', get_post_status( $id ) );

		// A post made by hand has no episode behind it.
		$manual = wp_insert_post(
			array(
				'post_type'    => EpisodePostType::NAME,
				'post_status'  => 'publish',
				'post_title'   => 'Von Hand',
				'post_content' => 'Text',
			)
		);
		$this->assertSame( 'draft', get_post_status( $manual ) );
		$later = wp_insert_post(
			array(
				'post_type'   => EpisodePostType::NAME,
				'post_status' => 'future',
				'post_title'  => 'Später',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		$this->assertSame( 'draft', get_post_status( $later ) );
	}

	public function test_without_website_channel_the_post_stays_a_draft(): void {
		$e  = $this->rendered( array( 'channels' => array( 'feed' ) ) );
		$id = $this->publisher()->publish( $e->id );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertSame( 0, $this->publisher()->publish( $e->id ) );
	}

	public function test_withdrawal_takes_the_episode_off_the_site(): void {
		$e     = $this->rendered();
		$id    = $this->publisher()->publish( $e->id );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertNotWPError( ( new Engine( $this->source(), $this->ai() ) )->withdraw( Actor::real( $admin ), $e->id, $e->script_hash ) );

		// At once: no player, not listed, no data.
		$this->assertStringContainsString( 'anh-unavailable', View::episode( $id ) );
		$this->assertStringNotContainsString( '<audio', View::episode( $id ) );
		$this->assertStringNotContainsString( get_permalink( $id ), View::archive() );
		$this->assertSame( array(), StructuredData::of( $id ) );

		$this->publisher()->sync();
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_a_later_false_verdict_takes_the_episode_off_the_site(): void {
		$e             = $this->rendered();
		$id            = $this->publisher()->publish( $e->id );
		$this->verdict = 'falsch';
		$this->publisher()->sync();
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->publisher()->sync();
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	public function test_a_removed_post_is_not_brought_back(): void {
		$e  = $this->rendered();
		$id = $this->publisher()->publish( $e->id );
		wp_trash_post( $id );
		$this->publisher()->sync();
		$this->assertSame( 'trash', get_post_status( $id ) );
		wp_delete_post( $id, true );
		$this->publisher()->sync();
		$this->assertSame( array(), get_posts( array( 'post_type' => EpisodePostType::NAME, 'post_status' => 'any' ) ) ); // phpcs:ignore WordPress.Arrays
	}

	public function test_blocks_and_shortcodes(): void {
		$e    = $this->rendered();
		$id   = $this->publisher()->publish( $e->id );
		$show = $e->show_id;
		$list = do_shortcode( '[anh_episodes show="' . $show . '"]' );
		$this->assertStringContainsString( (string) get_permalink( $id ), $list );
		$this->assertStringContainsString( Record::disclosure( Record::get( $id ) )['short'], $list );
		$this->assertStringContainsString( 'No episodes found', do_shortcode( '[anh_episodes show="999999"]' ) );
		$this->assertStringContainsString( (string) get_permalink( $id ), do_blocks( '<!-- wp:autonewshost/episodes /-->' ) );
		$this->assertStringContainsString( 'anh-disclosure', do_blocks( '<!-- wp:autonewshost/episode {"id":' . $id . '} /-->' ) );
		$this->assertStringContainsString( 'anh-disclosure', do_shortcode( '[anh_episode id="' . $id . '"]' ) );
	}

	public function test_editing_is_limited_to_the_newsroom(): void {
		$e     = $this->rendered();
		$id    = $this->publisher()->publish( $e->id );
		$chief = self::factory()->user->create( array( 'role' => 'anh_editor_in_chief' ) );
		$this->assertFalse( user_can( $chief, 'edit_post', $id ) );
		Membership::set( $chief, array( $this->newsroom ) );
		$this->assertTrue( user_can( $chief, 'edit_post', $id ) );
		$this->assertTrue( user_can( $chief, 'delete_post', $id ) );
		$this->assertFalse( user_can( self::factory()->user->create( array( 'role' => 'editor' ) ), 'edit_post', $id ) );
		$this->assertTrue( user_can( self::factory()->user->create( array( 'role' => 'administrator' ) ), 'edit_post', $id ) );
	}
}
