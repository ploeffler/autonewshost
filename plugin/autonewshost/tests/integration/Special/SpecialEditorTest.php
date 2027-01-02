<?php
/**
 * The role "Specialist editor": its logic, its settings and the shows that name it.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Roles\Installer;
use Autonewshost\Saying\Settings as SayingSettings;
use Autonewshost\Show\PostType as ShowPostType;
use Autonewshost\Show\Template;
use Autonewshost\Special\Link;
use Autonewshost\Special\Logics;
use Autonewshost\Special\Migration;
use Autonewshost\Special\Repository;

/**
 * A show of a type without news names a member who keeps its sources and its words; the logic of
 * that member is set once, and every show that names it lives from the same settings.
 */
class SpecialEditorTest extends WP_UnitTestCase {

	private int $newsroom;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		ShowPostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		if ( ! taxonomy_exists( Focus::TAXONOMY ) ) {
			Focus::init();
		}
		$this->newsroom = Newsrooms::find( 'allgemein' )->id;
		Actor::reset();
	}

	public function tear_down(): void {
		delete_option( Migration::OPTION );
		Actor::reset();
		parent::tear_down();
	}

	/**
	 * A show of the given format.
	 *
	 * @param array<string,mixed> $change Fields that differ.
	 */
	private function show( array $change = array() ): int {
		return (int) Template::save(
			$change + array(
				'title'       => 'Spruch des Tages',
				'newsroom_id' => $this->newsroom,
				'format'      => 'saying',
				'language'    => 'de',
			)
		);
	}

	/**
	 * The editor a show names.
	 *
	 * @param int $show Show id.
	 */
	private function editor_of( int $show ): int {
		return (int) ( Template::get( $show )[ Template::FIELD_EDITOR ] ?? 0 );
	}

	public function test_a_show_of_a_type_without_news_gets_its_editor_when_it_is_saved(): void {
		$show   = $this->show();
		$editor = $this->editor_of( $show );

		$this->assertGreaterThan( 0, $editor );
		$this->assertSame( 'saying', Repository::logic( $editor ) );
		$this->assertSame( $this->newsroom, (int) Repository::get( $editor )['newsroom_id'] );
		$this->assertSame( 'Spruch des Tages', Repository::get( $editor )['name'] );
		$this->assertSame( Roles::SPECIAL_EDITOR, Newsrooms::member( $editor )->role );
	}

	public function test_a_show_with_news_gets_no_editor(): void {
		$show = $this->show(
			array(
				'title'  => 'Nachrichten',
				'format' => 'main',
			)
		);

		$this->assertSame( 0, $this->editor_of( $show ) );
	}

	public function test_an_editor_brings_the_material_of_one_logic_only(): void {
		$saying  = $this->show();
		$weather = $this->show(
			array(
				'title'  => 'Wetter',
				'format' => 'weather',
			)
		);
		$editor  = $this->editor_of( $saying );

		$this->assertTrue( Link::fits( $editor, Template::get( $saying ) ) );
		$this->assertFalse( Link::fits( $editor, Template::get( $weather ) ) );
	}

	public function test_a_show_of_another_logic_is_refused(): void {
		$saying  = $this->show();
		$weather = $this->show(
			array(
				'title'  => 'Wetter',
				'format' => 'weather',
			)
		);
		$editor  = $this->editor_of( $saying );

		$result = Template::save( array( Template::FIELD_EDITOR => $editor ) + Template::get( $weather ), $weather );

		$this->assertWPError( $result );
		$this->assertNotSame( $editor, $this->editor_of( $weather ) );
	}

	public function test_an_editor_of_another_newsroom_is_refused(): void {
		$show   = $this->show();
		$editor = $this->editor_of( $show );
		$second = Newsrooms::save_newsroom(
			array(
				'name' => 'Zweite Redaktion',
				'key'  => 'zweite',
			)
		);
		$this->assertGreaterThan( 0, $second );
		$other = (int) Template::save(
			array(
				'title'       => 'Wetter der zweiten Redaktion',
				'newsroom_id' => $second,
				'format'      => 'weather',
				'language'    => 'de',
			)
		);

		$this->assertGreaterThan( 0, $other );
		$this->assertFalse( Link::fits( $editor, Template::get( $other ) ) );
		$this->assertWPError(
			Template::save( array( Template::FIELD_EDITOR => $editor ) + Template::get( $other ), $other )
		);
	}

	public function test_two_shows_that_name_the_same_editor_share_the_settings(): void {
		$one = $this->show( array( 'title' => 'Spruch am Morgen' ) );
		$two = $this->show( array( 'title' => 'Spruch am Abend' ) );
		Template::set_editor( $two, $this->editor_of( $one ) );

		SayingSettings::save( $one, array( 'sources' => array( 'bauernregeln' ) ) );

		$this->assertSame( array( 'bauernregeln' ), SayingSettings::get( $two )['sources'] );
		$this->assertSame( SayingSettings::get( $one ), SayingSettings::get( $two ) );
	}

	public function test_an_existing_show_gets_its_editor_with_the_settings_it_had(): void {
		$show = $this->show();
		update_post_meta( $show, SayingSettings::META, array( 'sources' => array( 'list', 'fortune' ) ) );
		$before = $this->editor_of( $show );
		Template::set_editor( $show, 0 );

		$after = Migration::for_show( $show );

		$this->assertGreaterThan( 0, $after );
		$this->assertNotSame( $before, $after );
		$this->assertSame( $after, $this->editor_of( $show ) );
		$this->assertSame( array( 'list', 'fortune' ), Repository::settings( $after )['sources'] );
	}

	public function test_the_logic_of_an_editor_is_set_once(): void {
		$id = (int) Repository::create(
			array(
				'newsroom_id' => $this->newsroom,
				'name'        => 'Wetterredakteur',
				'logic'       => 'weather',
			)
		);

		$this->assertSame( 'weather', Repository::logic( $id ) );
		$this->assertSame( 'weather', (string) get_post_meta( $id, Repository::META_LOGIC, true ) );
	}

	public function test_a_created_editor_needs_a_known_logic(): void {
		$this->assertWPError(
			Repository::create(
				array(
					'newsroom_id' => $this->newsroom,
					'name'        => 'Unbekannt',
					'logic'       => 'wetterbericht',
				)
			)
		);
	}

	public function test_the_logics_of_this_version_are_the_three_show_types_without_news(): void {
		$this->assertSame( array( 'saying', 'weather', 'on_this_day' ), Logics::ids() );
		foreach ( Logics::ids() as $id ) {
			$this->assertSame( $id, Logics::for_source( Logics::source( $id ) ) );
		}
	}

	public function test_a_deactivated_editor_stays_named_by_its_shows(): void {
		$show   = $this->show();
		$editor = $this->editor_of( $show );

		Repository::set_active( $editor, false );

		$this->assertSame( $editor, $this->editor_of( $show ) );
		$this->assertFalse( Repository::get( $editor )['active'] );
		$this->assertArrayNotHasKey( $editor, Repository::all( $this->newsroom, true ) );
		$this->assertArrayHasKey( $editor, Repository::all( $this->newsroom, false ) );
	}
}
