<?php
/**
 * Studios inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\Menu;
use Autonewshost\Admin\StudioActions;
use Autonewshost\Admin\StudioPages;
use Autonewshost\Data\Schema;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\OpenHands\Renderer;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType as ShowPostType;
use Autonewshost\Show\Template;
use Autonewshost\Studio\Module;
use Autonewshost\Studio\PostType;
use Autonewshost\Studio\RenderData;
use Autonewshost\Studio\Repository;

/**
 * Standard studio, wizard input, media rights and assignment to shows.
 */
class StudioTest extends WP_UnitTestCase {

	private int $newsroom;

	private int $other;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		ShowPostType::register_post_type();
		PostType::register_post_type();
		// The plugin does not wire itself without Cross-Source Fact Check.
		Module::register();
		Schema::create_tables();
		update_option( Schema::OPTION, (string) Schema::VERSION );
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Newsrooms::find( 'allgemein' )->id;
		$this->other    = Newsrooms::save_newsroom( array( 'name' => 'Other' ) );
	}

	public function tear_down(): void {
		Actor::reset();
		$_GET = array();
		parent::tear_down();
	}

	private function person( string $role ): Actor {
		$user_id = self::factory()->user->create( array( 'role' => "anh_$role" ) );
		Membership::set( $user_id, array( $this->newsroom ) );
		wp_set_current_user( $user_id );
		return Actor::real( $user_id );
	}

	private function show( int $newsroom ): int {
		return Template::save(
			array(
				'title'       => 'Evening',
				'newsroom_id' => $newsroom,
			)
		);
	}

	private function picture( string $name = 'studio.png', string $type = 'image/png' ): int {
		$dir  = wp_upload_dir();
		$path = $dir['path'] . '/' . wp_unique_filename( $dir['path'], $name );
		file_put_contents( $path, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- test file.
		return self::factory()->attachment->create_object(
			$path,
			0,
			array(
				'post_mime_type' => $type,
				'post_type'      => 'attachment',
			)
		);
	}

	private function media( int $id, string $source = 'own photo', string $rights = 'all rights' ): array {
		return array(
			'id'     => $id,
			'source' => $source,
			'rights' => $rights,
		);
	}

	public function test_standard_studio_needs_no_settings(): void {
		$data = apply_filters( 'anh_render_studio', array(), Template::get( $this->show( $this->newsroom ) ) );
		$this->assertSame( 0, $data['id'] );
		$this->assertSame( '#13243a', $data['background_color'] );

		list( $job, $files ) = RenderData::bundle( array( 'studio' => (object) $data ) );
		$this->assertSame( 'studio-logo.png', $job['station']->logo );
		$this->assertSame( array( 'studio-logo.png' ), array_column( $files, 'name' ) );
		$this->assertFileIsReadable( $files[0]['path'] );
		$this->assertArrayNotHasKey( 'background', $job['studio'] );
	}

	public function test_openhands_takes_the_pictures_along(): void {
		require_once dirname( __DIR__ ) . '/Render/FakeOpenHands.php';
		$server = new FakeOpenHands();
		$job    = new RenderJob(
			1,
			2,
			3,
			'hash',
			1,
			'de',
			'video',
			'Show',
			array(),
			array(
				'name'  => '',
				'voice' => '',
			),
			RenderData::data( 0 ),
			array(),
			true,
			array()
		);
		( new Renderer( $server ) )->submit( $job );

		$inputs = $server->requests[0]['inputs'];
		$this->assertSame( array( 'job.json', 'studio-logo.png' ), array_column( $inputs, 'name' ) );
		$this->assertFileIsReadable( $inputs[1]['path'] );
		$this->assertSame( 'studio-logo.png', $server->input()['station']['logo'] );
	}

	public function test_intro_outro_and_jingle_travel_along(): void {
		$data          = RenderData::data( 0 );
		$data['media'] = array(
			'intro'  => array( 'attachment_id' => $this->picture( 'intro.mp4', 'video/mp4' ) ),
			'outro'  => array( 'attachment_id' => $this->picture( 'outro.webm', 'video/webm' ) ),
			'jingle' => array( 'attachment_id' => $this->picture( 'jingle.mp3', 'audio/mpeg' ) ),
		);
		$bundle        = static fn( string $format, string $kind ): array => RenderData::bundle(
			array(
				'studio'     => (object) $data,
				'format'     => $format,
				'disclosure' => array( 'kind' => $kind ),
			)
		);

		list( $job, $files ) = $bundle( 'video', 'episode' );
		$this->assertSame( array( 'studio-logo.png', 'studio-intro.mp4', 'studio-outro.webm', 'studio-jingle.mp3' ), array_column( $files, 'name' ) );
		$this->assertSame( 'studio-intro.mp4', $job['studio']['intro'] );
		$this->assertSame( 'studio-jingle.mp3', $job['studio']['jingle'] );

		list( $job, $files ) = $bundle( 'audio', 'episode' );
		$this->assertSame( array( 'studio-logo.png', 'studio-jingle.mp3' ), array_column( $files, 'name' ) );
		$this->assertArrayNotHasKey( 'intro', $job['studio'] );

		list( , $files ) = $bundle( 'video', 'reel' );
		$this->assertSame( array( 'studio-logo.png' ), array_column( $files, 'name' ) );
	}

	public function test_studio_data_of_others_stays(): void {
		$this->assertSame( array( 'x' => 1 ), apply_filters( 'anh_render_studio', array( 'x' => 1 ), array() ) );
		$job = array( 'studio' => (object) array( 'background' => 'mine.png' ) );
		$this->assertSame( array( $job, array() ), RenderData::bundle( $job ) );
	}

	public function test_wizard_saves_valid_data_and_assigns_shows(): void {
		$actor = $this->person( 'producer' );
		$show  = $this->show( $this->newsroom );
		$back  = $this->picture();
		$logo  = $this->picture( 'logo.webp', 'image/webp' );
		$id    = StudioActions::save(
			$actor,
			array(
				'title'            => 'Blue <b>room</b>',
				'station_name'     => 'Station',
				'background_color' => '#AA0000',
				'logo_mode'        => 'own',
				'media'            => array(
					'background' => $this->media( $back ),
					'logo'       => $this->media( $logo ),
				),
				'shows'            => array( (string) $show ),
			)
		);
		$this->assertIsInt( $id );
		$studio = Repository::get( $id );
		$this->assertSame( 'Blue room', $studio['title'] );
		$this->assertSame( '#aa0000', $studio['background_color'] );
		$this->assertSame( 'own photo', $studio['media']['background']['source'] );
		$this->assertSame( $id, Template::get( $show )['studio_id'] );

		list( $job, $files ) = RenderData::bundle( array( 'studio' => (object) RenderData::data( $id ) ) );
		$this->assertSame( 'studio-background.png', $job['studio']['background'] );
		$this->assertSame( 'studio-logo.webp', $job['station']->logo );
		$this->assertSame( 'Station', $job['station']->name );
		$this->assertCount( 2, $files );

		// Unticked again: the show goes back to the standard studio.
		StudioActions::save( $actor, array( 'title' => 'Blue room' ), $id );
		$this->assertSame( 0, Template::get( $show )['studio_id'] );
	}

	public function test_source_and_rights_are_required_for_every_file(): void {
		$actor = $this->person( 'producer' );
		foreach ( array( array( '', 'all rights' ), array( 'own photo', '' ) ) as list( $source, $rights ) ) {
			$result = StudioActions::save(
				$actor,
				array(
					'title' => 'Room',
					'media' => array( 'background' => $this->media( $this->picture(), $source, $rights ) ),
				)
			);
			$this->assertWPError( $result );
			$this->assertStringContainsString( 'rights of use', $result->get_error_message() );
		}
		$this->assertSame( array(), Repository::all() );
	}

	public function test_invalid_input_is_refused(): void {
		$actor = $this->person( 'producer' );
		$cases = array(
			array( 'title' => '' ),
			array(
				'title'        => 'Room',
				'accent_color' => 'red',
			),
			array(
				'title'     => 'Room',
				'logo_mode' => 'own',
			),
			array(
				'title'           => 'Room',
				'source_position' => 'bottom_right',
			),
			array(
				'title' => 'Room',
				'media' => array( 'jingle' => $this->media( $this->picture() ) ),
			),
		);
		foreach ( $cases as $input ) {
			$this->assertWPError( StudioActions::save( $actor, $input ) );
		}
		$this->assertSame( array(), Repository::all() );
	}

	public function test_rights(): void {
		$observer = $this->person( 'observer' );
		$this->assertWPError( StudioActions::save( $observer, array( 'title' => 'Room' ) ) );

		$admin = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_set_current_user( $admin->id );
		$foreign = $this->show( $this->other );
		$id      = StudioActions::save(
			$admin,
			array(
				'title' => 'Shared',
				'shows' => array( $foreign ),
			)
		);

		// Used by a newsroom the producer does not work for.
		$producer = $this->person( 'producer' );
		$this->assertWPError( StudioActions::save( $producer, array( 'title' => 'Mine' ), $id ) );
		$this->assertWPError( StudioActions::trash( $producer, $id ) );
		// Nor can a show of that newsroom be taken over.
		$own = StudioActions::save(
			$producer,
			array(
				'title' => 'Own',
				'shows' => array( $foreign ),
			)
		);
		$this->assertSame( $id, Template::get( $foreign )['studio_id'] );
		$this->assertIsInt( $own );
	}

	public function test_trash_returns_shows_to_the_standard_studio(): void {
		$actor = $this->person( 'producer' );
		$show  = $this->show( $this->newsroom );
		$id    = StudioActions::save(
			$actor,
			array(
				'title' => 'Room',
				'shows' => array( $show ),
			)
		);
		$this->assertSame( $id, StudioActions::trash( $actor, $id ) );
		$this->assertSame( 0, Template::get( $show )['studio_id'] );
		$this->assertSame( 0, RenderData::data( $id )['id'] );
	}

	public function test_menu_and_screens(): void {
		$this->assertArrayHasKey( StudioPages::SLUG, Menu::pages() );
		$this->person( 'producer' );
		ob_start();
		StudioPages::render();
		$this->assertStringContainsString( 'Standard studio', ob_get_clean() );

		$_GET['studio'] = 'new';
		ob_start();
		StudioPages::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'name="media[background][rights]"', $html );
		$this->assertStringContainsString( 'anh-pv-disclosure', $html );
		$this->assertStringContainsString( 'value="anh_save_studio"', $html );
	}

	public function test_observer_sees_read_only(): void {
		$this->person( 'producer' );
		$id = StudioActions::save( Actor::current(), array( 'title' => 'Room' ) );
		Actor::reset();
		$this->person( 'observer' );
		$_GET['studio'] = (string) $id;
		ob_start();
		StudioPages::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( '<fieldset disabled>', $html );
		$this->assertStringNotContainsString( 'value="anh_save_studio"', $html );
	}
}
