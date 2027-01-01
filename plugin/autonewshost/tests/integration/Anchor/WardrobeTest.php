<?php
/**
 * Wardrobe and outfit assistant: a picture of clothes becomes an outfit of the person.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Anchor\OutfitAssistant;
use Autonewshost\Anchor\Wardrobe;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsroom\Repository;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/AnchorAnswers.php';
require_once __DIR__ . '/WardrobeAi.php';

/**
 * From the picture of a piece of clothing to an outfit in the wardrobe.
 */
class WardrobeTest extends RestCase {

	use AnchorAnswers;

	private const BASE = '/redaktion/anchor/garderobe/{member}';

	private const CLOTHES = array(
		'pieces'      => 'a linen blazer over a white blouse and dark trousers',
		'cut'         => 'straight, single breasted',
		'colours'     => 'sand and white',
		'material'    => 'linen',
		'pattern'     => 'plain',
		'jewellery'   => '',
		'description' => 'a sand coloured linen blazer over a white blouse, with a lapel for the microphone',
		'hints'       => array( 'Plain linen does not flicker in the video.' ),
	);

	private const DESCRIPTION = 'The person wears a sand coloured linen blazer over a white blouse and dark trousers.';

	public function set_up(): void {
		parent::set_up();
		$this->connect_services();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
	}

	// Helpers.

	private function ask( string $method, string $path = '', ?array $body = null, int $status = 200, array $files = array() ): array {
		$response = $this->call( $method, self::BASE . $path, $body, $files );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return (array) $response->get_data();
	}

	/** A picture of the person, as the assistant "Create anchor" leaves it. */
	private function with_person(): int {
		$image = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		Repository::save_staff(
			array(
				'id'     => $this->ids['member'],
				'images' => array( $image ),
			)
		);
		return $image;
	}

	/** Uploads a picture of clothes and returns it. */
	private function clothes( string $name = 'kleidung.png' ): int {
		$state = $this->ask( 'POST', '/hochladen', array( 'confirmed' => true ), 200, self::picture( $name ) );
		return (int) $state['templates'][0]['id'];
	}

	/** A person with a picture and one picture of clothes. */
	private function ready(): array {
		$person = $this->with_person();
		return array( $person, $this->clothes() );
	}

	/** Asks for the price and orders one outfit. */
	private function order( int $person, int $template, string $id = '' ): array {
		$price = $this->ask(
			'POST',
			'/preis',
			array(
				'template'    => $template,
				'description' => self::DESCRIPTION,
			)
		);
		$this->assertGreaterThan( 0, $price['usd'] );
		return $this->ask(
			'POST',
			'/bild',
			array(
				'id'          => '' === $id ? wp_generate_uuid4() : $id,
				'template'    => $template,
				'description' => self::DESCRIPTION,
				'usd'         => $price['usd'],
			)
		);
	}

	/** Lets the background work of the pictures run. */
	private function work( array $state ): void {
		foreach ( $state['orders'] as $order ) {
			for ( $i = 0; $i < 4; $i++ ) {
				ImageMaker::run( $order['id'] );
			}
		}
	}

	// The wardrobe.

	public function test_the_wardrobe_of_a_person_starts_empty(): void {
		$state = $this->ask( 'GET' );
		$this->assertSame( array( 'Geheim Presenter', array(), array() ), array( $state['member']['name'], $state['entries'], $state['templates'] ) );
		$this->assertSame( Wardrobe::OCCASIONS, $state['occasions'] );
		$this->assertSame( Wardrobe::WAYS, $state['ways'] );
		$this->assertTrue( $state['connected'] );
	}

	public function test_the_rules_and_the_way_of_a_person_are_stored(): void {
		$state = $this->ask(
			'POST',
			'/regeln',
			array(
				'rules' => '  not too much glitter ',
				'way'   => Wardrobe::RANDOM,
			)
		);
		$this->assertSame( array( 'not too much glitter', Wardrobe::RANDOM ), array( $state['rules'], $state['way'] ) );
		$this->assertSame( array( 'not too much glitter', Wardrobe::RANDOM ), array( Wardrobe::rules( $this->ids['member'] ), Wardrobe::way( $this->ids['member'] ) ) );

		// An unknown way counts as one after the other.
		$state = $this->ask( 'POST', '/regeln', array( 'way' => 'irgendwas' ) );
		$this->assertSame( Wardrobe::ORDER, $state['way'] );
	}

	public function test_the_next_outfit_follows_the_way_of_the_person(): void {
		$member = Repository::member( $this->ids['member'] );
		$this->assertNotNull( $member );
		$image = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$entry = static fn( string $name, string $occasion ): array => array(
			'name'        => $name,
			'description' => $name,
			'occasion'    => $occasion,
			'shows'       => array(),
			'image'       => $image,
			'source'      => 0,
		);
		$first = Wardrobe::add( $member, $entry( 'Leinen', 'alltag' ) );
		$last  = Wardrobe::add( $member, $entry( 'Wolle', 'winter' ) );
		$this->assertIsArray( $first );
		$this->assertIsArray( $last );

		// One after the other, and from the start again after the last one.
		$this->assertSame(
			array( $first['id'], $last['id'], $first['id'] ),
			array(
				Wardrobe::next( $member->id, Wardrobe::ORDER )['id'],
				Wardrobe::next( $member->id, Wardrobe::ORDER )['id'],
				Wardrobe::next( $member->id, Wardrobe::ORDER )['id'],
			)
		);

		// At random, but never the same twice in a row.
		$seen = Wardrobe::next( $member->id, Wardrobe::RANDOM )['id'];
		for ( $i = 0; $i < 10; $i++ ) {
			$next = Wardrobe::next( $member->id, Wardrobe::RANDOM )['id'];
			$this->assertNotSame( $seen, $next );
			$seen = $next;
		}

		// By the occasion: a serious episode never gets the summer outfit.
		$this->assertSame( $last['id'], Wardrobe::next( $member->id, Wardrobe::BY_OCCASION, 'winter' )['id'] );
		$this->assertNull( Wardrobe::next( $member->id, Wardrobe::BY_OCCASION, 'ernst' ) );
	}

	public function test_an_outfit_of_another_newsroom_is_not_kept(): void {
		$member = Repository::member( $this->ids['member'] );
		$this->assertNotNull( $member );
		$image = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$entry = Wardrobe::add(
			$member,
			array(
				'name'        => 'Leinen',
				'description' => 'linen',
				'occasion'    => 'alltag',
				'shows'       => array( $this->ids['other'] ),
				'image'       => $image,
				'source'      => 0,
			)
		);
		$this->assertIsArray( $entry );
		$this->assertSame( array(), $entry['shows'] );
	}

	// The assistant.

	public function test_a_picture_of_clothes_needs_the_rights_and_stays_a_template(): void {
		$this->with_person();
		$refused = $this->ask( 'POST', '/hochladen', array( 'confirmed' => false ), 400, self::picture() );
		$this->assertStringContainsString( 'rights', $refused['message'] );
		$this->assertSame( array(), $this->ask( 'GET' )['templates'] );

		$template = $this->clothes();
		$this->assertGreaterThan( 0, $template );
		$this->assertSame( array( $template ), array_column( $this->ask( 'GET' )['templates'], 'id' ) );

		// A template is no picture of the person and never appears in a show.
		$this->assertSame( array(), Wardrobe::pictures( $this->ids['member'] ) );
		$this->assertNotContains( $template, Repository::member( $this->ids['member'] )->images );

		// It can be deleted once the outfit is in the wardrobe.
		$this->assertSame( array(), $this->ask( 'DELETE', '/vorlage/' . $template )['templates'] );
	}

	public function test_the_ai_describes_the_clothes_and_the_fields_stay_changeable(): void {
		$person   = $this->with_person();
		$template = $this->clothes();
		$ai       = new WardrobeAi( self::CLOTHES );
		add_filter( 'anh_ai_gateway', static fn(): WardrobeAi => $ai );

		$state = $this->ask( 'POST', '/beschreiben', array( 'template' => $template ) );
		$this->assertTrue( $state['read'] );
		$this->assertSame( self::CLOTHES['description'], $state['fields']['description'] );
		$this->assertSame( self::CLOTHES['hints'], $state['fields']['hints'] );
		$this->assertSame( '', $state['note'] );

		$this->assertCount( 1, $ai->requests );
		$this->assertSame( OutfitAssistant::PURPOSE, $ai->requests[0]->purpose );
		$this->assertCount( 1, $ai->requests[0]->images );

		// The description is changed before anything is paid.
		$own = $this->ask(
			'POST',
			'/preis',
			array(
				'template'    => $template,
				'description' => 'Without sequins.',
			)
		);
		$this->assertGreaterThan( 0, $own['usd'] );
		$this->assertSame( array(), $this->ask( 'GET' )['orders'] );
		$this->assertSame( $person, Repository::member( $this->ids['member'] )->images[0] );
	}

	public function test_without_an_ai_that_reads_pictures_the_description_comes_by_hand(): void {
		$this->with_person();
		$template = $this->clothes();
		$this->writing_ai();

		$state = $this->ask( 'POST', '/beschreiben', array( 'template' => $template ) );
		$this->assertFalse( $state['read'] );
		$this->assertSame( '', $state['fields']['description'] );
		$this->assertNotSame( '', $state['note'] );

		// The assistant still works: the price is asked for the own description.
		$price = $this->ask(
			'POST',
			'/preis',
			array(
				'template'    => $template,
				'description' => self::DESCRIPTION,
			)
		);
		$this->assertGreaterThan( 0, $price['usd'] );
	}

	public function test_an_outfit_costs_once_and_comes_from_the_person_and_the_clothes(): void {
		list( $person, $template ) = $this->ready();
		$id                        = wp_generate_uuid4();
		$state                     = $this->order( $person, $template, $id );
		$this->assertCount( 1, $state['orders'] );
		$this->assertTrue( $state['orders'][0]['open'] );

		// A second click with the same number pays nothing again.
		$again = $this->order( $person, $template, $id );
		$this->assertCount( 1, $again['orders'] );
		$this->assertSame( $state['orders'][0]['at'], $again['orders'][0]['at'] );

		// A second outfit waits until the first one is done.
		$refused = $this->ask(
			'POST',
			'/bild',
			array(
				'id'          => wp_generate_uuid4(),
				'template'    => $template,
				'description' => self::DESCRIPTION,
				'usd'         => $state['orders'][0]['usd'],
			),
			400
		);
		$this->assertStringContainsString( 'Wait until it is ready', $refused['message'] );

		$this->work( $state );
		$state = $this->ask( 'GET' );
		$this->assertGreaterThan( 0, $state['orders'][0]['image'] );

		// The person first, the clothes second; only the clothes change.
		$this->assertCount( 1, $this->orders );
		$this->assertCount( 2, $this->orders[0]['image_urls'] );
		$this->assertStringContainsString( 'outfit to ' . self::DESCRIPTION, $this->orders[0]['prompt'] );
		$this->assertStringContainsString( 'No logos, no writing, no emblems.', $this->orders[0]['prompt'] );
	}

	public function test_a_person_without_a_picture_is_not_dressed(): void {
		$template = $this->clothes();
		$refused  = $this->ask(
			'POST',
			'/preis',
			array(
				'template'    => $template,
				'description' => self::DESCRIPTION,
			),
			400
		);
		$this->assertStringContainsString( 'needs a picture of their own', $refused['message'] );
	}

	public function test_only_the_click_into_the_wardrobe_changes_the_person(): void {
		list( $person, $template ) = $this->ready();
		$this->work( $this->order( $person, $template ) );
		$state = $this->ask( 'GET' );
		$image = $state['orders'][0]['image'];
		$this->assertGreaterThan( 0, $image );

		// Ordered, but nothing changed at the person yet.
		$this->assertSame( array(), $state['entries'] );
		$this->assertSame( array( $person ), Repository::member( $this->ids['member'] )->images );

		$refused = $this->ask(
			'POST',
			'/speichern',
			array(
				'image'       => $image,
				'description' => self::DESCRIPTION,
			),
			400
		);
		$this->assertStringContainsString( 'name', $refused['message'] );

		$saved = $this->ask(
			'POST',
			'/speichern',
			array(
				'name'        => 'Leinen am Nachmittag',
				'description' => self::DESCRIPTION,
				'occasion'    => 'festlich',
				'shows'       => array( $this->ids['show'] ),
				'image'       => $image,
				'source'      => $template,
			)
		);
		$this->assertCount( 1, $saved['entries'] );
		$this->assertSame(
			array( 'Leinen am Nachmittag', 'festlich', array( $this->ids['show'] ), $image, $template ),
			array( $saved['entries'][0]['name'], $saved['entries'][0]['occasion'], $saved['entries'][0]['shows'], $saved['entries'][0]['image'], $saved['entries'][0]['source'] )
		);
		$this->assertSame( array( $image => 'wardrobe' ), Wardrobe::pictures( $this->ids['member'] ) );
		$this->assertSame( array( $person ), Repository::member( $this->ids['member'] )->images );

		// Out of the wardrobe again; the picture stays in the media library.
		$empty = $this->ask( 'DELETE', '/eintrag/' . $saved['entries'][0]['id'] );
		$this->assertSame( array(), $empty['entries'] );
		$this->assertGreaterThan( 0, get_post( $image )->ID );
	}

	public function test_a_picture_that_is_not_an_outfit_does_not_come_into_the_wardrobe(): void {
		list( $person, $template ) = $this->ready();
		$foreign                   = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$refused                   = $this->ask(
			'POST',
			'/speichern',
			array(
				'name'        => 'Leinen',
				'description' => self::DESCRIPTION,
				'occasion'    => 'alltag',
				'shows'       => array(),
				'image'       => $foreign,
				'source'      => $template,
			),
			400
		);
		$this->assertStringContainsString( 'outfit', $refused['message'] );
		$this->assertSame( array(), $this->ask( 'GET' )['entries'] );
		$this->assertSame( array( $person ), Repository::member( $this->ids['member'] )->images );
	}

	public function test_the_wardrobe_needs_the_right_of_the_newsroom(): void {
		self::login( 'anh_editor', $this->ids['general'] );
		$this->ask( 'GET', '', null, 403 );
		$this->ask( 'POST', '/regeln', array( 'rules' => 'not too much glitter' ), 403 );
		$this->ask( 'POST', '/hochladen', array( 'confirmed' => true ), 403, self::picture() );
	}
}
