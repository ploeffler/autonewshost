<?php
/**
 * The show type "saying of the day" inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Approval\Check;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Store as ApprovalStore;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Redaktion\Areas;
use Autonewshost\Roles\Installer;
use Autonewshost\Saying\Checks;
use Autonewshost\Saying\Import;
use Autonewshost\Saying\Material;
use Autonewshost\Saying\Model;
use Autonewshost\Saying\Pick;
use Autonewshost\Saying\PostType;
use Autonewshost\Saying\Saying;
use Autonewshost\Saying\Settings;
use Autonewshost\Saying\Speech;
use Autonewshost\Saying\Store;
use Autonewshost\Saying\Used;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Show\PostType as ShowPostType;
use Autonewshost\Show\Template;

/**
 * The whole path: the settings of a show, the source, the collection, the choice, the release and
 * the rules of the approval.
 */
class SayingTest extends WP_UnitTestCase {

	private int $newsroom;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		ShowPostType::register_post_type();
		DataInstaller::maybe_upgrade();
		PostType::register();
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
		delete_option( Used::OPTION );
		Actor::reset();
		parent::tear_down();
	}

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
	 * A source that answers with one farm rule, without any network.
	 *
	 * @param string $text Saying the source answers.
	 */
	private function endpoints( string $text = 'Regnet es im März, wird es nass.' ): callable {
		return static fn(): array => array(
			Saying::from_array(
				array(
					'text'     => $text,
					'kind'     => Saying::KIND_BAUERNREGEL,
					'language' => 'de',
					'origin'   => 'Bauernregeln-API',
					'rights'   => 'Einbindung erlaubt',
					'source'   => 'bauernregeln',
					'day'      => '03-01',
				)
			),
		);
	}

	/**
	 * A saying of the collection, named fields only.
	 *
	 * @param array<string,mixed> $fields Fields.
	 */
	private function saying( array $fields ): Saying {
		return Saying::from_array( $fields + array( 'language' => 'de' ) );
	}

	private function material( ?Saying $written = null, ?callable $endpoints = null, ?\DateTimeImmutable $now = null ): Material {
		$ai = static function () use ( $written ) {
			return $written ?? new \WP_Error( 'anh_saying_ai_off', 'kein Modell' );
		};
		return new Material(
			$endpoints ?? $this->endpoints(),
			$ai,
			static fn(): \DateTimeImmutable => $now ?? new \DateTimeImmutable( '2027-03-01 06:00:00', new \DateTimeZone( 'Europe/Berlin' ) )
		);
	}

	/**
	 * An episode with a script that speaks the given blocks.
	 *
	 * @param string[] $texts Spoken blocks of the type "saying".
	 */
	private function episode( int $show, array $texts = array() ): Episode {
		$id  = Episodes::create( $show, time() );
		$all = array( new Segment( 'intro', 'Willkommen.' ) );
		foreach ( $texts as $text ) {
			$all[] = new Segment( 'saying', $text );
		}
		$all[]  = new Segment( 'outro', 'Bis morgen.' );
		$script = new Script( Script::READY, 'de', false, $all );
		ApprovalStore::write( $id, array( 'script' => $script->to_array() ) );
		Episodes::set_script( $id, $script->hash() );
		return Episode::load( $id );
	}

	public function test_a_show_of_this_type_offers_the_farm_rule_of_the_day(): void {
		$show    = $this->show();
		$segment = ( $this->material() )( Template::get( $show ), array( 'source' => 'saying' ) );

		$this->assertIsArray( $segment );
		$this->assertSame( 'saying', $segment[0]->type );
		$this->assertStringContainsString( 'Regnet es im März, wird es nass.', $segment[0]->text );
		$this->assertStringContainsString( 'keine Wettervorhersage', $segment[0]->text );
	}

	public function test_the_saying_goes_on_air_only_once_within_the_repeat_rule(): void {
		$show    = $this->show();
		$showget = Template::get( $show );
		$this->assertIsArray( ( $this->material() )( $showget, array( 'source' => 'saying' ) ) );

		$saying = Store::by_text( 'Regnet es im März, wird es nass.' );
		$this->assertNotNull( $saying );
		$this->assertGreaterThan( 0, $saying->used_at );

		$this->assertInstanceOf( \WP_Error::class, ( $this->material() )( $showget, array( 'source' => 'saying' ) ) );
	}

	public function test_a_saying_comes_again_when_the_repeat_rule_allows_it(): void {
		$show = $this->show();
		Settings::save( $show, array( 'repeat_days' => 1 ) );
		$showget = Template::get( $show );
		$this->assertIsArray( ( $this->material() )( $showget, array( 'source' => 'saying' ) ) );

		$next = new \DateTimeImmutable( '2027-03-02 06:00:00', new \DateTimeZone( 'Europe/Berlin' ) );
		$this->assertIsArray( ( $this->material( null, null, $next ) )( $showget, array( 'source' => 'saying' ) ) );
	}

	public function test_a_failing_source_leaves_a_saying_of_the_own_collection(): void {
		$show = $this->show();
		Settings::save( $show, array( 'sources' => array( 'bauernregeln', 'list' ) ) );
		$broken = static fn() => new \WP_Error( 'anh_saying_offline', 'nicht erreichbar' );
		Store::add(
			$this->saying(
				array(
					'text'   => 'Der frühe Vogel fängt den Wurm.',
					'origin' => 'Eigene Sammlung',
					'rights' => 'Eigene Sprüche',
					'source' => 'list',
				)
			),
			true
		);

		$segment = ( $this->material( null, $broken ) )( Template::get( $show ), array( 'source' => 'saying' ) );
		$this->assertIsArray( $segment );
		$this->assertStringContainsString( 'Der frühe Vogel fängt den Wurm.', $segment[0]->text );
	}

	public function test_a_show_that_speaks_another_language_gets_no_german_saying(): void {
		$show = $this->show( array( 'language' => 'ru' ) );
		$this->assertInstanceOf( \WP_Error::class, ( $this->material() )( Template::get( $show ), array( 'source' => 'saying' ) ) );
	}

	public function test_a_saying_of_the_model_waits_for_a_person(): void {
		$show = $this->show();
		Settings::save(
			$show,
			array(
				'sources' => array( 'ai' ),
				'ai'      => true,
			)
		);
		$written = $this->saying(
			array(
				'text'   => 'Wer heute schweigt, hört morgen zu.',
				'kind'   => Saying::KIND_AI,
				'source' => 'ai',
			)
		);
		$refused = ( $this->material( $written ) )( Template::get( $show ), array( 'source' => 'saying' ) );
		$this->assertInstanceOf( \WP_Error::class, $refused );
		$this->assertSame( 1, Store::waiting() );

		$saying = Store::by_text( 'Wer heute schweigt, hört morgen zu.' );
		$this->assertNotNull( $saying );
		Store::approve( $saying->id );
		$segment = ( $this->material( $written ) )( Template::get( $show ), array( 'source' => 'saying' ) );
		$this->assertIsArray( $segment );
		$this->assertStringContainsString( 'Von einer KI geschrieben:', $segment[0]->text );
	}

	public function test_the_model_may_not_hang_a_saying_on_a_person(): void {
		$gateway = new FakeAi( static fn(): array => array( 'saying' => 'Konfuzius sagte: Der Weg ist das Ziel.' ) );
		$written = ( new Model( $gateway ) )->write( 0, 'de' );
		$this->assertInstanceOf( \WP_Error::class, $written );
		$this->assertSame( 0, Store::count() );
	}

	public function test_a_written_saying_waits_for_a_person(): void {
		$gateway = new FakeAi( static fn(): array => array( 'saying' => 'Wer heute schweigt, hört morgen zu.' ) );
		$written = ( new Model( $gateway ) )->write( 0, 'de' );
		$this->assertInstanceOf( Saying::class, $written );
		$this->assertSame( 'ai', $written->source );
		$this->assertFalse( $written->approved );
		$this->assertGreaterThan( 0, $written->id );
	}

	public function test_an_import_without_rights_is_refused(): void {
		$this->assertInstanceOf(
			\WP_Error::class,
			Import::store(
				array(
					array(
						'text' => 'Der frühe Vogel fängt den Wurm.',
						'day'  => '',
						'note' => '',
					),
				),
				array(
					'source'   => 'list',
					'kind'     => Saying::KIND_PROVERB,
					'rights'   => '',
					'approved' => true,
				)
			)
		);
		$this->assertSame( 0, Store::count() );
	}

	public function test_an_import_with_rights_is_kept(): void {
		$written = Import::store(
			array(
				array(
					'text' => 'Der frühe Vogel fängt den Wurm.',
					'day'  => '',
					'note' => '',
				),
				array(
					'text' => 'Morgenstund hat Gold im Mund.',
					'day'  => '01-02',
					'note' => '',
				),
				array(
					'text' => 'der frühe vogel fängt den wurm.',
					'day'  => '',
					'note' => '',
				),
			),
			array(
				'source'   => 'list',
				'kind'     => Saying::KIND_PROVERB,
				'rights'   => 'Eigene Sammlung, alle Rechte beim Verlag',
				'approved' => true,
			)
		);
		$this->assertSame( 2, $written['added'] );
		$this->assertSame( 1, $written['known'] );
		$this->assertSame( 2, Store::count() );
	}

	public function test_the_rules_refuse_a_saying_of_a_model_that_is_not_released(): void {
		$show    = $this->show();
		$id      = Store::add(
			$this->saying(
				array(
					'text'   => 'Wer heute schweigt, hört morgen zu.',
					'kind'   => Saying::KIND_AI,
					'source' => 'ai',
				)
			)
		);
		$text    = Speech::block( Store::find( $id ), false );
		$episode = $this->episode( $show, array( $text ) );
		Used::remember( $show, Store::find( $id ), $text, time() );

		$checks = Checks::of( $episode, Template::get( $show ), 'saying' );
		$rules  = array_column( $checks, 'rule' );
		$this->assertContains( 'say_ai', $rules );
		foreach ( $checks as $check ) {
			$this->assertTrue( $check->hard, $check->rule );
			if ( 'say_ai' === $check->rule ) {
				$this->assertFalse( $check->ok );
			}
		}

		Store::approve( $id );
		foreach ( Checks::of( $episode, Template::get( $show ), 'saying' ) as $check ) {
			$this->assertTrue( $check->ok, $check->rule );
		}
	}

	public function test_the_rules_pass_a_farm_rule_with_its_origin(): void {
		$show    = $this->show();
		$id      = Store::add(
			$this->saying(
				array(
					'text'   => 'Regnet es im März, wird es nass.',
					'kind'   => Saying::KIND_BAUERNREGEL,
					'origin' => 'Bauernregeln-API',
					'rights' => 'Einbindung erlaubt',
					'source' => 'bauernregeln',
				)
			),
			true
		);
		$text    = Speech::block( Store::find( $id ), false );
		$episode = $this->episode( $show, array( $text ) );
		Used::remember( $show, Store::find( $id ), $text, time() );

		foreach ( Checks::of( $episode, Template::get( $show ), 'saying' ) as $check ) {
			$this->assertInstanceOf( Check::class, $check );
			$this->assertTrue( $check->ok, $check->rule );
		}
	}

	public function test_a_script_without_a_saying_fails_the_rule(): void {
		$show   = $this->show();
		$checks = Checks::of( $this->episode( $show ), Template::get( $show ), 'saying' );
		$this->assertSame( 'say_saying', $checks[0]->rule );
		$this->assertFalse( $checks[0]->ok );
	}

	public function test_a_saying_without_its_announcement_fails_the_rule(): void {
		$show    = $this->show();
		$id      = Store::add(
			$this->saying(
				array(
					'text'   => 'Regnet es im März, wird es nass.',
					'kind'   => Saying::KIND_BAUERNREGEL,
					'origin' => 'Bauernregeln-API',
					'rights' => 'Einbindung erlaubt',
					'source' => 'bauernregeln',
				)
			),
			true
		);
		$episode = $this->episode( $show, array( 'Regnet es im März, wird es nass.' ) );
		Used::remember( $show, Store::find( $id ), 'Regnet es im März, wird es nass.', time() );

		$failed = array_filter(
			Checks::of( $episode, Template::get( $show ), 'saying' ),
			static fn( Check $check ): bool => ! $check->ok
		);
		$this->assertSame( array( 'say_origin' ), array_column( $failed, 'rule' ) );
	}

	public function test_a_saying_with_words_changed_by_hand_fails_the_rule(): void {
		$show    = $this->show();
		$id      = Store::add(
			$this->saying(
				array(
					'text'   => 'Regnet es im März, wird es nass.',
					'kind'   => Saying::KIND_BAUERNREGEL,
					'origin' => 'Bauernregeln-API',
					'rights' => 'Einbindung erlaubt',
					'source' => 'bauernregeln',
				)
			),
			true
		);
		$text    = Speech::block( Store::find( $id ), false );
		$episode = $this->episode( $show, array( $text . ' Und noch etwas.' ) );
		Used::remember( $show, Store::find( $id ), $text, time() );

		$failed = array_filter(
			Checks::of( $episode, Template::get( $show ), 'saying' ),
			static fn( Check $check ): bool => ! $check->ok
		);
		$this->assertContains( 'say_rights', array_column( $failed, 'rule' ) );
	}

	public function test_the_rough_style_needs_a_second_word(): void {
		$show = $this->show();
		$this->assertInstanceOf(
			\WP_Error::class,
			Settings::save(
				$show,
				array(
					'sources' => array( 'insult' ),
					'style'   => 'derb',
				)
			)
		);
		$saved = Settings::save(
			$show,
			array(
				'sources'        => array( 'insult' ),
				'style'          => 'derb',
				'derb_confirmed' => true,
			)
		);
		$this->assertSame( 'derb', $saved['style'] );
	}

	public function test_a_saying_is_found_again_by_its_spoken_block(): void {
		$id   = Store::add(
			$this->saying(
				array(
					'text'   => 'Konfuzius: Der Weg ist das Ziel.',
					'rights' => 'Eigene',
					'source' => 'list',
				)
			),
			true
		);
		$text = Speech::block( Store::find( $id ), false );
		$this->assertSame( $id, Store::by_text( $text )?->id );
	}

	public function test_the_choice_prefers_the_saying_for_todays_date(): void {
		$dated = Store::add(
			$this->saying(
				array(
					'text'   => 'Regnet es im März, wird es nass.',
					'kind'   => Saying::KIND_BAUERNREGEL,
					'source' => 'bauernregeln',
					'day'    => '03-01',
				)
			),
			true
		);
		Store::add(
			$this->saying(
				array(
					'text'   => 'Der frühe Vogel fängt den Wurm.',
					'source' => 'list',
				)
			),
			true
		);
		$all    = Store::sayings( array( 'language' => 'de' ) );
		$picked = Pick::choose( $all, Pick::BY_DATE, 365, new \DateTimeImmutable( '2027-03-01 06:00:00', new \DateTimeZone( 'Europe/Berlin' ) ), 'de' );
		$this->assertSame( $dated, $picked?->id );
	}

        public function test_the_workspace_offers_the_sayings_of_the_day(): void {
                $areas = Areas::all();
                $this->assertArrayHasKey( \Autonewshost\Saying\Module::AREA, $areas );
                $this->assertTrue( $areas[ \Autonewshost\Saying\Module::AREA ]['nav'] );
        }
}
