<?php
/**
 * The routes of the events of the day: settings, the events, the fetch and the release.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles as StaffRoles;
use Autonewshost\Newsroom\StaffId;
use Autonewshost\OnThisDay\Api;
use Autonewshost\OnThisDay\Event;
use Autonewshost\OnThisDay\Settings;
use Autonewshost\OnThisDay\Store;
use Autonewshost\Show\Template;

require_once __DIR__ . '/RestCase.php';

/**
 * Every route asks for a person with rights in the newsroom of the show, only a person releases an
 * event, and a day that cannot be read is a reason instead of a clip.
 */
final class HeuteVorTest extends RestCase {

	public function set_up(): void {
			parent::set_up();
			$this->ids['otd_show'] = (int) Template::save(
				array(
					'title'       => 'Geheim Heute vor Jahren',
					'newsroom_id' => $this->ids['home'],
					'format'      => 'on_this_day',
					'language'    => 'de',
					'approval'    => 'auto_rules',
				)
			);
	}

	public function tear_down(): void {
		foreach ( Store::events() as $event ) {
				wp_delete_post( (int) $event->id, true );
		}
			delete_option( 'anh_on_this_day_used' );
			parent::tear_down();
	}

		/**
		 * An event of today in the collection, released or not.
		 *
		 * @param bool $approved Whether a person released it.
		 * @param int  $year     Year it happened.
		 */
	private function event( bool $approved = false, int $year = 1438 ): int {
			$id = Store::add(
				new Event(
					0,
					gmdate( 'm-d' ),
					$year,
					false,
					'Albrecht II. wird in Stuhlweißenburg zum König gewählt.',
					'Albrecht II. nimmt die ungarische Krone an, ohne dass das Reich geeint war.',
					'Albrecht II. (HRR)',
					'https://de.wikipedia.org/wiki/Albrecht_II._%28HRR%29',
					'Politik',
					false,
					false,
					false,
					0,
					'de',
					'Tagesartikel',
					'Wikipedia, CC BY-SA 4.0'
				)
			);
		if ( $approved ) {
				Store::approve( $id );
		}
			return $id;
	}

	public function test_the_settings_of_a_show_come_with_the_offer_and_the_day(): void {
			self::login( 'anh_editor_in_chief', $this->ids['home'] );
			$answer = $this->call( 'GET', '/heute-vor/{otd_show}' );

			$this->assertSame( 200, $answer->get_status() );
			$data = $answer->get_data();
			$this->assertSame(
				array(
					'tone'         => 'sober',
					'repeat_years' => 10,
					'ai'           => true,
				),
				$data['settings']
			);
			$this->assertTrue( $data['can']['edit'] );
			$this->assertSame( array( 'sober', 'skip' ), array_column( $data['offer']['tones'], 'id' ) );
			$this->assertStringContainsString( 'wikipedia.org/wiki/', $data['offer']['source']['url'] );
			$this->assertStringContainsString( 'CC BY-SA 4.0', $data['offer']['source']['rights'] );
			$this->assertSame( gmdate( 'm-d' ), $data['day']['day'] );
	}

	public function test_nobody_without_a_login_sees_the_settings(): void {
			$this->assertSame( 401, $this->call( 'GET', '/heute-vor/{otd_show}' )->get_status() );
	}

	public function test_a_person_of_another_newsroom_does_not_see_the_settings(): void {
			self::login( 'anh_editor_in_chief', $this->ids['general'] );
			$this->assertSame( 403, $this->call( 'GET', '/heute-vor/{otd_show}' )->get_status() );
	}

	public function test_the_settings_are_saved_and_nothing_else_is_taken(): void {
			self::login( 'anh_editor_in_chief', $this->ids['home'] );
			$answer = $this->call(
				'POST',
				'/heute-vor/{otd_show}',
				array(
					'tone'         => 'skip',
					'repeat_years' => 5,
					'ai'           => false,
					'unbekannt'    => 'weg',
				)
			);

			$this->assertSame( 200, $answer->get_status() );
			$this->assertSame(
				array(
					'tone'         => 'skip',
					'repeat_years' => 5,
					'ai'           => false,
				),
				Settings::get( (int) $this->ids['otd_show'] )
			);
	}

	public function test_an_unknown_tone_falls_back_to_the_sober_one(): void {
			self::login( 'anh_editor_in_chief', $this->ids['home'] );
			$this->call(
				'POST',
				'/heute-vor/{otd_show}',
				array(
					'tone'         => 'lustig',
					'repeat_years' => 500,
				)
			);

			$settings = Settings::get( (int) $this->ids['otd_show'] );
			$this->assertSame( 'sober', $settings['tone'] );
			$this->assertSame( 100, $settings['repeat_years'], 'Hundert Jahre ist die Grenze.' );
	}

	public function test_an_event_is_released_and_taken_back_by_a_person(): void {
			self::login( 'anh_editor_in_chief', $this->ids['home'] );
			$id = $this->event();

			$released = $this->call( 'POST', '/heute-vor/ereignis/' . $id, array( 'approved' => true ) );
			$this->assertSame( 200, $released->get_status() );
			$this->assertTrue( $released->get_data()['approved'] );
			$this->assertTrue( Store::find( $id )->approved );

			$taken = $this->call( 'POST', '/heute-vor/ereignis/' . $id, array( 'approved' => false ) );
			$this->assertFalse( $taken->get_data()['approved'] );
			$this->assertFalse( Store::find( $id )->approved );
	}

	public function test_an_event_without_a_wording_of_its_own_is_not_released(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$id = $this->event();
		Store::set_text( $id, '' );

		$answer = $this->call( 'POST', '/heute-vor/ereignis/' . $id, array( 'approved' => true ) );

		$this->assertSame( 400, $answer->get_status() );
		$this->assertSame( 'anh_otd_text', $answer->get_data()['code'] );
		$this->assertFalse( Store::find( $id )->approved, 'Ohne eigenen Wortlaut wird nichts freigegeben.' );
	}

	public function test_a_wording_and_the_release_in_one_request_are_taken(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$id = $this->event();
		Store::set_text( $id, '' );

		$answer = $this->call(
			'POST',
			'/heute-vor/ereignis/' . $id,
			array(
				'text'     => 'Ein Habsburger nimmt die Krone eines Nachbarlandes an, ohne dass das Reich geeint war. Der Schritt bindet beide Länder enger aneinander.',
				'approved' => true,
			)
		);

		$this->assertSame( 200, $answer->get_status() );
		$this->assertTrue( Store::find( $id )->approved );
	}

	public function test_a_virtual_account_releases_nothing(): void {
			$member  = (int) Repository::save_staff(
				array(
					'newsroom_id' => $this->ids['home'],
					'role'        => StaffRoles::EDITOR,
					'name'        => 'Geheim Virtuell',
				)
			);
			$id      = $this->event();
			$request = new WP_REST_Request( 'POST', '/autonewshost/v1/heute-vor/ereignis/' . $id );
			$request->set_body_params( array( 'approved' => true ) );

			$answer = Api::release( Actor::acting_as( new StaffId( $member ) ), $request );

			$this->assertWPError( $answer );
			$this->assertFalse( Store::find( $id )->approved, 'Ein virtuelles Konto gibt nichts frei.' );
	}

	public function test_the_wording_of_an_event_is_refused_when_it_names_a_year(): void {
			self::login( 'anh_editor_in_chief', $this->ids['home'] );
			$id     = $this->event();
			$answer = $this->call( 'POST', '/heute-vor/ereignis/' . $id, array( 'text' => 'Im Jahr 1438 nahm ein Habsburger die Krone eines Nachbarlandes an, ohne dass das Reich geeint war.' ) );

			$this->assertSame( 400, $answer->get_status() );
			$this->assertSame(
				'Albrecht II. nimmt die ungarische Krone an, ohne dass das Reich geeint war.',
				Store::find( $id )->text,
				'Ein Text mit einer Jahreszahl wird nicht übernommen.'
			);
	}

	public function test_the_events_of_the_day_come_with_link_rights_and_years(): void {
			self::login( 'anh_editor_in_chief', $this->ids['home'] );
			$this->event( true );

			$answer = $this->call( 'GET', '/heute-vor/{otd_show}/vorrat' );
			$this->assertSame( 200, $answer->get_status() );
			$rows = $answer->get_data()['events'];

			$this->assertCount( 1, $rows );
			$this->assertSame( 'https://de.wikipedia.org/wiki/Albrecht_II._%28HRR%29', $rows[0]['url'] );
			$this->assertStringContainsString( 'CC BY-SA 4.0', $rows[0]['rights'] );
			$this->assertGreaterThan( 500, $rows[0]['years'] );
			$this->assertTrue( $rows[0]['approved'] );
			$this->assertTrue( $rows[0]['usable'] );
	}

	public function test_a_day_that_cannot_be_read_is_a_reason_and_no_clip(): void {
			self::login( 'anh_editor_in_chief', $this->ids['home'] );
			$answer = $this->call( 'POST', '/heute-vor/{otd_show}/tag' );

			$this->assertSame( 400, $answer->get_status() );
			$this->assertStringContainsString( 'Wikipedia', $answer->get_data()['message'] );
			$this->assertCount( 0, Store::events(), 'Ohne Quelle kommt kein Ereignis in die Sammlung.' );
	}
}
