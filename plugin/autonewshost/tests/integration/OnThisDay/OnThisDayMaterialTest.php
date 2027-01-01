<?php
/**
 * The show type "on this day" inside a real WordPress: the source, the collection, the choice and
 * what a released event hands to the script.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\OnThisDay\Event;
use Autonewshost\OnThisDay\Material;
use Autonewshost\OnThisDay\PostType;
use Autonewshost\OnThisDay\Store;
use Autonewshost\OnThisDay\Used;
use Autonewshost\Roles\Installer;
use Autonewshost\Script\Segment;
use Autonewshost\Show\PostType as ShowPostType;
use Autonewshost\Show\Template;

/**
 * What a show of this type gets for its episode, and what it says when nothing passes.
 */
final class OnThisDayMaterialTest extends WP_UnitTestCase {

	private int $newsroom;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		ShowPostType::register_post_type();
		DataInstaller::maybe_upgrade();
		PostType::register_post_type();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		if ( ! taxonomy_exists( Focus::TAXONOMY ) ) {
			Focus::init();
		}
		$this->newsroom = Repository::find( 'allgemein' )->id;
		Actor::reset();
	}

	public function tear_down(): void {
		foreach ( Store::events() as $event ) {
			wp_delete_post( (int) $event->id, true );
		}
		delete_option( Used::OPTION );
		Actor::reset();
		parent::tear_down();
	}

	private function show( array $change = array() ): int {
		return (int) Template::save(
			$change + array(
				'title'       => 'Heute vor Jahren',
				'newsroom_id' => $this->newsroom,
				'format'      => 'on_this_day',
				'language'    => 'de',
			)
		);
	}

	/**
	 * An event of the first of January, released or not.
	 *
	 * @param bool $approved Whether a person released it.
	 */
	private function event( bool $approved = false ): Event {
		$id = Store::add(
			new Event(
				0,
				'01-01',
				153,
				true,
				'Die Konsuln der römischen Republik beginnen ihre Amtszeit am 1. Januar.',
				'Die beiden Konsuln treten ihr Amt erstmals am ersten Tag des Jahres an. Damit wird dieser Tag zum Jahresanfang.',
				'Consulat',
				'https://de.wikipedia.org/wiki/Consulat',
				'Politik und Weltgeschehen',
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

		return Store::find( $id );
	}

	/**
	 * The material of a show, with the day article faked and the article check passed.
	 *
	 * @param Event|null $read Event the day article offers.
	 */
	private function material( ?Event $read = null ): Material {
		return new Material(
			static fn(): array => array( 'events' => $read ? array( $read ) : array() ),
			static fn(): \WP_Error => new \WP_Error( 'anh_otd_ai_off', 'kein Modell' ),
			static fn(): array => array( 'ok' => true ),
			static fn(): \DateTimeImmutable => new \DateTimeImmutable( '2027-01-01 06:00:00', new \DateTimeZone( 'Europe/Berlin' ) )
		);
	}

	public function test_a_released_event_goes_into_the_script_with_its_years(): void {
		$show   = $this->show();
		$event  = $this->event( true );
		$blocks = ( $this->material( $event ) )( Template::get( $show ), array( 'source' => 'on_this_day' ) );

		$this->assertIsArray( $blocks );
		$this->assertCount( 1, $blocks );
		$this->assertInstanceOf( Segment::class, $blocks[0] );
		$this->assertSame( 'on_this_day', $blocks[0]->type );
		// Vor Christus wird auf Hunderter abgerundet gesprochen, die Zahl selbst rechnet Years.
		$this->assertStringContainsString( 'Vor mehr als 2100 Jahren', $blocks[0]->text );
		$this->assertStringContainsString( 'Wikipedia', $blocks[0]->text );
	}

	public function test_the_event_of_the_episode_is_remembered_for_the_repeat_rule(): void {
		$show  = $this->show();
		$event = $this->event( true );

		( $this->material( $event ) )( Template::get( $show ), array( 'source' => 'on_this_day' ) );

		$last = Used::last( $show );
		$this->assertSame( (int) $event->id, $last['id'] );
		$this->assertSame( 2179, $last['years'] );
		$this->assertFalse( $last['ai'], 'Der Wortlaut kommt von einer Person, nicht vom Modell.' );
		$this->assertGreaterThan( 0, $last['at'] );
		$this->assertGreaterThan( 0, Store::find( (int) $event->id )->used_at );
	}

	public function test_an_event_nobody_released_leaves_a_reason(): void {
		$show   = $this->show();
		$event  = $this->event();
		$answer = ( $this->material( $event ) )( Template::get( $show ), array( 'source' => 'on_this_day' ) );

		$this->assertWPError( $answer );
		$this->assertSame( 'anh_otd_none', $answer->get_error_code() );
		$this->assertStringContainsString( 'none of them released', $answer->get_error_message() );
	}

	public function test_a_show_that_speaks_another_language_gets_no_event(): void {
		$show   = $this->show( array( 'language' => 'en' ) );
		$event  = $this->event( true );
		$answer = ( $this->material( $event ) )( Template::get( $show ), array( 'source' => 'on_this_day' ) );

		$this->assertWPError( $answer );
		$this->assertSame( 'anh_otd_language', $answer->get_error_code() );
	}

	public function test_a_day_article_without_events_leaves_a_reason(): void {
		$show   = $this->show();
		$answer = ( $this->material() )( Template::get( $show ), array( 'source' => 'on_this_day' ) );

		$this->assertWPError( $answer );
		$this->assertSame( 'anh_otd_empty', $answer->get_error_code() );
	}
}
