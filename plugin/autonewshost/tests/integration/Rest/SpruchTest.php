<?php
/**
 * The routes of the sayings: settings, collection, import and release.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles as StaffRoles;
use Autonewshost\Newsroom\StaffId;
use Autonewshost\Saying\Saying;
use Autonewshost\Saying\Settings;
use Autonewshost\Saying\Store;
use Autonewshost\Saying\Used;
use Autonewshost\Show\Template;

require_once __DIR__ . '/RestCase.php';

/**
 * Every route asks for a person with rights in the newsroom of the show, and only a person
 * releases a saying.
 */
final class SpruchTest extends RestCase {

	public function set_up(): void {
		parent::set_up();
		$this->ids['chief'] = (int) Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => StaffRoles::EDITOR,
				'name'        => 'Geheim Editor',
			)
		);
		$this->ids['saying'] = (int) Template::save(
			array(
				'title'       => 'Geheim Sprüche',
				'newsroom_id' => $this->ids['home'],
				'format'      => 'saying',
				'language'    => 'de',
				'approval'    => 'auto_rules',
			)
		);
	}

	public function tear_down(): void {
		delete_option( Used::OPTION );
		parent::tear_down();
	}

	/**
	 * A saying in the collection, released or not.
	 *
	 * @param bool   $approved Whether a person released it.
	 * @param string $text     Words of the saying.
	 */
	private function saying( bool $approved = false, string $text = 'Regnet es im März, wird es nass.' ): int {
		return Store::add(
			Saying::from_array(
				array(
					'text'     => $text,
					'kind'     => Saying::KIND_BAUERNREGEL,
					'language' => 'de',
					'origin'   => 'Bauernregeln-API',
					'rights'   => 'Einbindung erlaubt',
					'source'   => 'bauernregeln',
				)
			),
			$approved
		);
	}

	public function test_the_settings_of_a_show_come_with_what_the_sources_offer(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$answer = $this->call( 'GET', '/sprueche/{saying}' );

		$this->assertSame( 200, $answer->get_status() );
		$data = $answer->get_data();
		$this->assertSame( array( 'bauernregeln', 'list' ), $data['settings']['sources'] );
		$this->assertTrue( $data['can']['edit'] );
		$this->assertSame( array( 'bauernregeln', 'list', 'fortune', 'insult', 'ai' ), array_column( $data['offer']['sources'], 'id' ) );
	}

	public function test_nobody_without_a_login_sees_the_settings(): void {
		$this->assertSame( 401, $this->call( 'GET', '/sprueche/{saying}' )->get_status() );
	}

	public function test_a_person_of_another_newsroom_does_not_see_the_settings(): void {
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->assertSame( 403, $this->call( 'GET', '/sprueche/{saying}' )->get_status() );
	}

	public function test_the_settings_are_saved_and_nothing_else_of_the_offer_is_taken(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$answer = $this->call(
			'POST',
			'/sprueche/{saying}',
			array(
				'sources'     => array( 'list', 'unbekannt' ),
				'selection'   => 'random',
				'repeat_days' => 30,
				'ai'          => true,
			)
		);

		$this->assertSame( 200, $answer->get_status() );
		$settings = Settings::get( (int) $this->ids['saying'] );
		$this->assertSame( array( 'list' ), $settings['sources'] );
		$this->assertSame( 'random', $settings['selection'] );
		$this->assertSame( 30, $settings['repeat_days'] );
		$this->assertTrue( $settings['ai'] );
	}

	public function test_the_rough_style_needs_its_own_word(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$refused = $this->call(
			'POST',
			'/sprueche/{saying}',
			array(
				'sources' => array( 'insult' ),
				'style'   => 'derb',
			)
		);
		$this->assertSame( 400, $refused->get_status() );

		$saved = $this->call(
			'POST',
			'/sprueche/{saying}',
			array(
				'sources'        => array( 'insult' ),
				'style'          => 'derb',
				'derb_confirmed' => true,
			)
		);
		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( 'derb', Settings::get( (int) $this->ids['saying'] )['style'] );
	}

	public function test_an_import_needs_the_rights_and_then_keeps_the_sayings(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$refused = $this->call(
			'POST',
			'/sprueche/{saying}/import',
			array(
				'file'   => "Der frühe Vogel fängt den Wurm.\nMorgenstund hat Gold im Mund.",
				'format' => 'text',
				'rights' => '',
			)
		);
		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( 0, Store::count() );

		$answer = $this->call(
			'POST',
			'/sprueche/{saying}/import',
			array(
				'file'     => "Der frühe Vogel fängt den Wurm.\nMorgenstund hat Gold im Mund.",
				'format'   => 'text',
				'kind'     => 'proverb',
				'origin'   => 'Eigene Sammlung',
				'rights'   => 'Eigene Sammlung, alle Rechte beim Verlag',
				'approved' => false,
			)
		);
		$this->assertSame( 200, $answer->get_status() );
		$data = $answer->get_data();
		$this->assertSame( 2, $data['added'] );
		$this->assertSame( 2, $data['waiting'] );
	}

	public function test_a_saying_is_released_and_taken_out_of_use_by_a_person(): void {
		$this->ids['saying_id'] = $this->saying();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );

		$released = $this->call( 'POST', '/sprueche/sammlung/{saying_id}', array( 'approved' => true ) );
		$this->assertSame( 200, $released->get_status() );
		$this->assertTrue( $released->get_data()['approved'] );
		$this->assertTrue( (bool) Store::find( (int) $this->ids['saying_id'] )->approved );

		$blocked = $this->call( 'POST', '/sprueche/sammlung/{saying_id}', array( 'blocked' => true ) );
		$this->assertSame( 200, $blocked->get_status() );
		$this->assertTrue( $blocked->get_data()['blocked'] );
	}

		public function test_a_virtual_account_releases_nothing(): void {
		$this->ids['saying_id'] = $this->saying( true );
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		Actor::acting_as( new StaffId( (int) $this->ids['chief'] ) );

		$request = new WP_REST_Request( 'POST', '/autonewshost/v1/sprueche/sammlung/' . $this->ids['saying_id'] );
		$request->set_url_params( array( 'id' => (int) $this->ids['saying_id'] ) );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'approved' => false ) ) );
		$actor   = Actor::current();
		$refused = $actor ? Autonewshost\Saying\Api::release( $actor, $request ) : null;

		$this->assertWPError( $refused );
		$this->assertSame( 'anh_forbidden', $refused->get_error_code() );
		$this->assertTrue( (bool) Store::find( (int) $this->ids['saying_id'] )->approved );
	}

	public function test_the_collection_lists_what_is_there(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->saying( true );
		$this->saying( false, 'Der frühe Vogel fängt den Wurm.' );

		$answer = $this->call( 'GET', '/sprueche/{saying}/vorrat' );
		$this->assertSame( 200, $answer->get_status() );
		$data = $answer->get_data();
		$this->assertSame( 2, $data['total'] );
		$this->assertSame( 1, $data['waiting'] );
		$this->assertTrue( $data['can']['edit'] );
	}
}
