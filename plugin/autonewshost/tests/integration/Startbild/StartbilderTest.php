<?php
/**
 * The list of start pictures: what is needed, ordering, taking, and what makes one outdated.
 *
 * @package Autonewshost
 */

use Autonewshost\Anchor\Outfits;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Show\Template;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Startbild\Settings;
use Autonewshost\Style\Store;

require_once __DIR__ . '/StartbilderCase.php';

class StartbilderTest extends StartbilderCase {

	private const A = '11111111-2222-4333-8444-555555555555';
	private const B = '22222222-2222-4333-8444-555555555555';
	private const C = '33333333-2222-4333-8444-555555555555';

	public function set_up(): void {
		parent::set_up();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
	}

	private function fal( string $day = '1' ): void {
		$this->connect_fal();
		ImageMaker::save_limits( $day, '10' );
	}

	private function key( string $scene, string $format = 'landscape' ): string {
		return Needs::key( $this->ids['member'], $scene, $format );
	}

	/** @param array<string,string> $orders Number by scene. */
	private function order( array $orders, float $usd, int $status = 200, array $more = array() ): array {
		return $this->ask(
			'POST',
			'/startbilder/{show}/bilder',
			$more + array(
				'orders' => array_combine( array_map( array( $this, 'key' ), array_keys( $orders ) ), $orders ),
				'usd'    => $usd,
			),
			$status
		);
	}

	private function cell( string $scene, array $body, int $status = 200, string $format = 'landscape' ): array {
		return $this->ask( 'POST', '/startbilder/{show}/bilder/' . $this->key( $scene, $format ), $body, $status );
	}

	public function test_old_shows_are_off_and_the_list_names_every_picture(): void {
		$data = $this->ask( 'GET', '/startbilder/{show}' );
		$this->assertSame( array( false, true, false, Settings::LIMIT ), array( $data['settings']['on'], $data['settings']['landscape'], $data['settings']['portrait'], $data['settings']['limit'] ) );
		$this->assertSame(
			array(
				'desk-landscape'   => 'missing',
				'screen-landscape' => 'missing',
			),
			self::column( $data, 'state' )
		);
		$this->assertSame( array( 'Geheim Presenter' ), array_column( $data['people'], 'name' ) );
		$this->assertFalse( $data['fal'] );
		$data = $this->ask(
			'POST',
			'/startbilder/{show}',
			array(
				'on'       => true,
				'portrait' => true,
				'limit'    => '2,5',
			)
		);
		$this->assertCount( 4, $data['cells'] );
		$this->assertSame( array( true, 2.5 ), array( $data['settings']['on'], $data['settings']['limit'] ) );
		$this->ask(
			'POST',
			'/startbilder/{show}',
			array(
				'landscape' => false,
				'portrait'  => false,
			),
			400
		);
		$this->ask( 'POST', '/startbilder/{show}', array( 'limit' => '-1' ), 400 );
		$this->assertSame( 2.5, Settings::get( $this->ids['show'] )['limit'] );
	}

	public function test_a_new_show_starts_with_them_only_if_asked(): void {
		$this->assertFalse( $this->ask( 'GET', '/startbilder' )['suggested'], 'Without an avatar service.' );
		foreach ( array( true, false ) as $on ) {
			$show = $this->ask(
				'POST',
				'/sendungen',
				array(
					'title'       => 'New',
					'newsroom_id' => '{home}',
					'format'      => 'short',
				) + ( $on ? array( 'startbilder' => true ) : array() )
			);
			$this->assertSame( $on, Settings::get( $show['id'] )['on'] );
			$this->assertSame( array( $on, 0 ), array( $show['startbilder']['on'], $show['startbilder']['ready'] ) );
		}
	}

	public function test_all_missing_pictures_are_ordered_with_one_click_and_used_after_taking(): void {
		$this->fal();
		$price = $this->ask( 'POST', '/startbilder/{show}/preis', array( 'cells' => array( $this->key( 'desk' ), $this->key( 'screen' ) ) ) );
		$this->assertSame( array( 2, 0.08, '' ), array( $price['count'], $price['usd'], $price['refusal'] ) );
		$this->assertSame( array(), $this->orders );
		$orders = array(
			'desk'   => self::A,
			'screen' => self::B,
		);
		$data   = $this->order( $orders, 0.08 );
		$this->assertSame( array( 'working', 'working' ), array_column( $data['cells'], 'state' ) );
		$this->assertEqualsWithDelta( 0.08, $data['settings']['spent'], 0.0001 );
		$this->order( $orders, 0.08 );
		$this->order( array( 'desk' => self::C ), 0.04, 400 );
		$this->work( self::A, self::B );
		$this->order( $orders, 0.08 );
		$this->work( self::A, self::B );
		$this->assertCount( 2, $this->orders, 'The second click orders nothing.' );
		$sent = $this->orders[0];
		$this->assertSame( array( '16:9', 2 ), array( $sent['aspect_ratio'], count( $sent['image_urls'] ) ) );
		$this->assertStringContainsString( 'Place the person from image 1 in the studio from image 2.', $sent['prompt'] );
		$this->assertStringNotContainsString( 'Geheim', $sent['prompt'] );

		$data = $this->ask( 'GET', '/startbilder/{show}' );
		$this->assertSame( array( 'review', 'review' ), array_column( $data['cells'], 'state' ) );
		$this->assertSame( array( null, null ), array_column( $data['cells'], 'image' ) );
		$this->assertSame( 0, Pictures::picture( $this->ids['show'], $this->ids['member'], 'desk' ), 'Nobody has taken it yet.' );
		$new = $data['cells'][0]['next']['id'];
		$this->cell(
			'desk',
			array(
				'action' => 'take',
				'image'  => $new + 1000,
			),
			400
		);
		$data = $this->cell(
			'desk',
			array(
				'action' => 'take',
				'image'  => $new,
			)
		);
		$this->assertSame( array( 'present', 'review' ), array_column( $data['cells'], 'state' ) );
		$this->assertSame( $new, Pictures::picture( $this->ids['show'], $this->ids['member'], 'desk' ) );
		$found = Pictures::find( Template::get( $this->ids['show'] ), 'desk', 'landscape' );
		$this->assertSame( array( $this->ids['member'], $new, 'present' ), array_values( $found ) );
		$this->assertSame( 'missing', Pictures::find( Template::get( $this->ids['show'] ), 'desk', 'portrait' )['state'] );
		$data = $this->cell(
			'screen',
			array(
				'action' => 'drop',
				'image'  => $data['cells'][1]['next']['id'],
			)
		);
		$this->assertSame( 'missing', $data['cells'][1]['state'] );
	}

	public function test_a_higher_price_or_a_limit_that_is_too_low_for_all_orders_nothing(): void {
		$this->fal();
		$orders  = array(
			'desk'   => self::A,
			'screen' => self::B,
		);
		$refused = function ( string $text, float $usd = 0.08 ) use ( $orders ): void {
			$this->assertStringContainsString( $text, $this->order( $orders, $usd, 400 )['message'] );
			$this->assertNull( ImageMaker::poll( self::A ) );
			$this->assertSame( array(), Pictures::all( $this->ids['show'] )['spent'] );
		};
		$refused( 'price has changed', 0.07 );
		// Each limit has room for one of the two.
		ImageMaker::save_limits( '0.05', '10' );
		$refused( 'daily limit' );
		ImageMaker::save_limits( '1', '0.05' );
		$refused( 'monthly limit for pictures' );
		ImageMaker::save_limits( '1', '10' );
		$this->ask( 'POST', '/startbilder/{show}', array( 'limit' => 0.05 ) );
		$refused( 'start pictures of this show' );
		$this->ask( 'POST', '/startbilder/{show}', array( 'limit' => 5 ) );
		$this->studio( array( 'desk' => 0 ) );
		$refused( 'studio of this show has no picture' );
		$this->studio( array( 'desk' => $this->ids['room'] ) );
		$this->person( $this->ids['member'], array() );
		$refused( 'has no picture yet' );
		$this->assertSame( array(), $this->orders );
		$this->assertSame( array(), self::costs() );
	}

	public function test_unknown_building_blocks_are_named_and_never_ordered(): void {
		$this->fal();
		$path = '/startbilder/{show}/bilder/' . $this->key( 'desk' );
		$view = $this->ask( 'POST', "$path/vorschau", array( 'text' => 'Setze @Person in @studio, @szene. Mail an a@b.example' ) );
		$this->assertSame( array( '', 'person', '', 'studio', '', 'scene', '' ), array_column( $view['pieces'], 'block' ) );
		$this->assertSame( array(), $view['unknown'] );
		$this->assertStringContainsString( 'Setze the person from image 1 in the studio from image 2, seated at the desk', $view['prompt'] );
		$this->assertSame( array( '@raum' ), $this->ask( 'POST', "$path/vorschau", array( 'text' => 'In @raum' ) )['unknown'] );
		$this->cell( 'desk', array( 'text' => 'In @raum' ) );
		$this->assertStringContainsString( '@raum', $this->order( array( 'desk' => self::A ), 0.04, 400 )['message'] );
		$this->cell( 'desk', array( 'text' => str_repeat( 'x', 1001 ) ), 400 );
		$this->cell( 'desk', array( 'text' => 'Only @person' ) );
		Store::publish( array( 'bans' => 'Flags' ) );
		$this->order( array( 'desk' => self::A ), 0.04 );
		$this->work( self::A );
		$this->assertStringContainsString( 'Only the person from image 1', $this->orders[0]['prompt'] );
		$this->assertStringContainsString( 'Flags', $this->orders[0]['prompt'] );
	}

	public function test_a_correction_starts_from_the_picture_and_keeps_the_old_one(): void {
		$this->fal();
		$old = $this->image();
		$this->cell( 'desk', array( 'text' => 'In @raum' ) );
		$this->put( $this->ids['member'], 'desk', $old );
		$data = $this->order( array( 'desk' => self::A ), 0.04, 200, array( 'fix' => 'Put both hands on the "desk"' ) );
		$this->work( self::A );
		$this->assertStringContainsString( 'Change only this in image 1: "Put both hands on the \'desk\'"', $this->orders[0]['prompt'] );
		$data = $this->ask( 'GET', '/startbilder/{show}' );
		$this->assertSame( $old, $data['cells'][0]['image']['id'] );
		$this->assertNotSame( $old, $data['cells'][0]['next']['id'] );
		$this->order( array( 'screen' => self::B ), 0.04, 400, array( 'fix' => 'Smile' ) );
		$this->order( array( 'desk' => self::B ), 0.04, 400, array( 'fix' => ' ' ) );
	}

	public function test_a_change_marks_only_the_pictures_it_concerns(): void {
		$this->fal();
		$colleague = Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'presenter',
				'name'        => 'Geheim Second',
				'images'      => array( $this->image() ),
			)
		);
		$this->ask(
			'POST',
			'/sendungen/{show}/moderation',
			array(
				'mode'       => 'rotate',
				'presenters' => array( '{member}', $colleague ),
			)
		);
		foreach ( array( $this->ids['member'], $colleague ) as $person ) {
			foreach ( array( 'desk', 'screen' ) as $scene ) {
				$this->put( $person, $scene, $this->image() );
			}
		}
		$changed = function (): array {
			$found = array();
			foreach ( $this->ask( 'GET', '/startbilder/{show}' )['cells'] as $cell ) {
				$this->assertSame( $cell['changed'] ? 'stale' : 'present', $cell['state'] );
				if ( $cell['changed'] ) {
					$found[ ( $cell['person'] === $this->ids['member'] ? 'first ' : 'second ' ) . $cell['scene'] ] = $cell['changed'];
				}
			}
			return $found;
		};
		$this->assertSame( array(), $changed() );
		$this->studio(
			array(
				'desk'   => $this->ids['room'],
				'screen' => $this->image(),
			)
		);
		$this->assertSame(
			array(
				'first screen'  => array( 'scene' ),
				'second screen' => array( 'scene' ),
			),
			$changed()
		);
		$this->studio( array( 'desk' => $this->ids['room'] ) );
		$this->assertSame( array(), $changed() );
		Outfits::save( Repository::member( $colleague ), array( $this->ids['show'] => $this->image() ) );
		$this->assertSame(
			array(
				'second desk'   => array( 'outfit' ),
				'second screen' => array( 'outfit' ),
			),
			$changed()
		);
		Outfits::save( Repository::member( $colleague ), array() );
		$this->person( $this->ids['member'], array( $this->image() ) );
		$this->assertSame( array( array( 'picture' ), array( 'picture' ) ), array_values( $changed() ) );
		$this->assertNotSame( 0, Pictures::picture( $this->ids['show'], $this->ids['member'], 'desk' ), 'It can still be used.' );
		$this->person( $this->ids['member'], array( $this->ids['face'] ) );
		Store::publish( array( 'imagery' => 'Warm light' ) );
		$this->assertSame( array_fill( 0, 4, array( 'style' ) ), array_values( $changed() ) );
		$this->assertSame( array(), $this->orders, 'Nothing is ordered by itself.' );
	}

	public function test_own_pictures_work_without_fal(): void {
		$path = '/startbilder/{show}/bilder/' . $this->key( 'desk' );
		$this->ask( 'POST', "$path/datei", array(), 400, self::picture() );
		$this->ask( 'POST', "$path/datei", array( 'confirmed' => true ), 400, self::picture( 'x.png', str_repeat( 'no picture ', 20 ) ) );
		$this->ask( 'POST', '/startbilder/{show}', array( 'portrait' => true ) );
		$this->ask( 'POST', '/startbilder/{show}/bilder/' . $this->key( 'desk', 'portrait' ) . '/datei', array( 'confirmed' => true ), 400, self::picture() );
		$data = $this->ask( 'POST', "$path/datei", array( 'confirmed' => true ), 200, self::picture() );
		$this->assertSame( 'review', self::column( $data, 'state' )['desk-landscape'] );
		$data = $this->cell(
			'desk',
			array(
				'action' => 'take',
				'image'  => self::column( $data, 'next' )['desk-landscape']['id'],
			)
		);
		$this->assertSame( 'present', self::column( $data, 'state' )['desk-landscape'] );
		$this->assertStringContainsString( 'no fal connection', $this->order( array( 'desk' => self::A ), 0.04, 400 )['message'] );
	}

	public function test_an_order_fal_refuses_is_free_and_a_lost_picture_is_fetched_again(): void {
		$this->fal();
		$this->answers = array( 'new.png' => array( 500, '' ) );
		$this->order( array( 'desk' => self::A ), 0.04 );
		$this->work( self::A );
		$cell = $this->ask( 'GET', '/startbilder/{show}' )['cells'][0];
		$this->assertSame( array( 'failed', true ), array( $cell['state'], $cell['order']['again'] ) );
		$this->answers = array();
		$this->assertSame( 'working', $this->cell( 'desk', array( 'action' => 'again' ) )['cells'][0]['state'] );
		$this->work( self::A );
		$this->assertSame( 'review', $this->ask( 'GET', '/startbilder/{show}' )['cells'][0]['state'] );
		$this->assertCount( 1, $this->orders );

		$this->answers = array( 'queue.fal.run' => array( 422, array( 'detail' => 'no' ) ) );
		$this->order( array( 'screen' => self::B ), 0.04 );
		$this->work( self::B );
		$data = $this->ask( 'GET', '/startbilder/{show}' );
		$this->assertSame( 'failed', $data['cells'][1]['state'] );
		$this->assertEqualsWithDelta( 0.04, $data['settings']['spent'], 0.0001 );
	}

	public function test_pictures_of_other_shows_and_people_are_not_found(): void {
		$this->ask( 'POST', '/startbilder/{show}/bilder/999999-desk-landscape', array( 'text' => 'x' ), 404 );
		$this->ask( 'POST', '/startbilder/{show}/preis', array( 'cells' => array( '999999-desk-landscape' ) ), 400 );
		$this->ask( 'GET', '/startbilder/{other}', null, 403 );
		$this->ask( 'GET', '/startbilder/999999', null, 404 );
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->ask( 'GET', '/startbilder/{show}', null, 403 );
		$this->ask( 'POST', '/startbilder/{show}', array( 'on' => true ), 403 );
		$this->assertFalse( Settings::get( $this->ids['show'] )['on'] );
	}
}
