<?php
/**
 * The commentary section of other shows inside a real WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Producer;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Jobs;
use Autonewshost\Episode\Module;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Core\JobFactory;
use Autonewshost\Render\Core\Module as RenderModule;
use Autonewshost\Roles\Installer;
use Autonewshost\Schedule\Schedule;
use Autonewshost\Script\Commentary;
use Autonewshost\Script\Segment;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

require_once dirname( __DIR__ ) . '/Render/MockRenderer.php';

/**
 * A show of type "main edition" with an analysis after its stories.
 */
class CommentarySectionTest extends WP_UnitTestCase {

	private int $newsroom;

	private int $post;

	/**
	 * What the AI says as analysis.
	 */
	private string $analysis = 'Damit ist die Brücke in Salzburg wieder offen.';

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
		$this->post     = self::factory()->post->create( array( 'post_title' => 'Die Brücke in Salzburg ist wieder offen' ) );
		add_filter( 'anh_renderers', static fn(): array => array( new MockRenderer() ) );
		RenderModule::register();
		Module::register();
	}

	public function tear_down(): void {
		Actor::reset();
		parent::tear_down();
	}

	private function source(): ArrayEventSource {
		$title    = 'Die Brücke in Salzburg ist wieder offen';
		$evidence = static fn( int $source, string $stance, string $quote ): array => array(
			'source_id' => $source,
			'stance'    => $stance,
			'quote'     => $quote,
		);
		return new ArrayEventSource(
			array( new Event( 1, title: $title, summary: $title . '.', status: 'checked', rating: 'multiple', last_at: time() - 600, publisher_count: 2, post_id: $this->post, language: 'de' ) ),
			array(
				1 => array(
					new Claim( 1, 1, text: $title . '.', rating: 'multiple', evidence: array( $evidence( 1, 'stuetzt', $title . '.' ) ) ),
					new Claim( 2, 1, text: 'Die Brücke ist vollständig saniert.', rating: 'contradictory', evidence: array( $evidence( 1, 'stuetzt', 'Alles ist saniert.' ), $evidence( 2, 'widerspricht', 'Die Pfeiler sind noch nicht saniert.' ) ) ),
				),
			),
			array(
				1 => array(
					new SourceRef( 1, publisher: 'Stadtblatt', url: 'https://example.org/1' ),
					new SourceRef( 2, publisher: 'Landesfunk', url: 'https://example.net/2' ),
				),
			)
		);
	}

	private function ai(): FakeAi {
		return new FakeAi( fn( Request $r ): array => array( 'text' => str_contains( $r->system, 'analysis of one news item' ) ? $this->analysis : '' ) );
	}

	private function show( array $change = array() ): int {
		$id = Template::save(
			$change + array(
				'title'              => 'Am Abend',
				'newsroom_id'        => $this->newsroom,
				'format'             => 'main',
				'language'           => 'de',
				'commentary_section' => true,
			) + Template::defaults_for( 'main' )
		);
		$this->assertIsInt( $id );
		return $id;
	}

	private function produce( int $show ): Episode {
		$id = Episodes::create( $show, time() );
		Jobs::enqueue( Schedule::JOB, array( 'show_id' => $show ), array( 'episode_id' => $id ) );
		( new Producer( $this->source(), $this->ai() ) )->run();
		return Episode::load( $id );
	}

	public function test_the_section_runs_through_a_real_episode(): void {
		$show    = $this->show();
		$episode = $this->produce( $show );
		$this->assertNotNull( $episode->script );

		$section = array_values( array_filter( $episode->script->segments, static fn( Segment $s ): bool => $s->section ) );
		$this->assertSame( array( 'known', 'open', 'analysis', 'counter' ), array_column( $section, 'role' ) );
		$this->assertStringStartsWith( 'Es folgt eine Analyse.', $section[0]->text );
		$this->assertSame( '', Commentary::kind( $episode->script ), 'The episode stays a show, not an analysis.' );

		$place = (int) array_key_first( array_filter( $episode->script->segments, static fn( Segment $s ): bool => $s->section ) );
		$job   = ( new JobFactory( $this->source() ) )->build( 1, Episode::load( $episode->id ), Template::get( $show ), false )->to_array();
		$this->assertSame( 'total', $job['segments'][ $place ]['insert'], 'The section starts with the picture of the whole studio.' );
		$this->assertArrayNotHasKey( 'insert', $job['segments'][ $place + 1 ] );
		$this->assertNotSame( 'Analyse', $job['breaking'] ?? '', 'The insert of an analysis does not stand over the whole show.' );
	}

	public function test_a_commentary_section_needs_a_person_and_people_approve_it(): void {
		$base = array(
			'title'              => 'Meinung',
			'newsroom_id'        => $this->newsroom,
			'format'             => 'main',
			'commentary_section' => true,
			'commentary'         => 'comment',
		) + Template::defaults_for( 'main' );

		$this->assertWPError( Template::save( $base ), 'A commentary needs a name.' );
		$this->assertWPError(
			Template::save(
				array(
					'comment_author' => 'Eva Muster',
					'approval'       => 'auto_rules',
				) + $base
			),
			'Nobody else releases it.'
		);
		$this->assertNotWPError(
			Template::save(
				array(
					'comment_author' => 'Eva Muster',
					'approval'       => 'human_required',
				) + $base
			)
		);
	}

	public function test_a_short_update_and_a_breaking_news_edition_have_no_section(): void {
		foreach ( array( 'short', 'breaking' ) as $format ) {
			$saved = Template::save(
				array(
					'title'              => 'Kurz',
					'newsroom_id'        => $this->newsroom,
					'format'             => $format,
					'commentary_section' => true,
				) + Template::defaults_for( $format )
			);
			$this->assertWPError( $saved, $format );
		}
	}
}
