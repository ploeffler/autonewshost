<?php
/**
 * A long episode in sections, each rendered in a conversation of its own (#557, OH-B).
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- test files.

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\OpenHands\Renderer;
use Autonewshost\Render\OpenHands\Sections;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType;

require_once __DIR__ . '/FakeOpenHands.php';

/**
 * Cutting, ordering, joining, failing and cancelling the sections of one episode.
 */
final class OpenHandsSectionsTest extends WP_UnitTestCase {

	private int $newsroom;

	private FakeOpenHands $server;

	private Renderer $renderer;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		delete_transient( Renderer::UNAVAILABLE );
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->server   = new FakeOpenHands();
		$this->renderer = new Renderer( $this->server );
	}

	public function tear_down(): void {
		delete_option( Sections::name( $this->job( 8 ) ) );
		foreach ( $this->attachments() as $id ) {
			wp_delete_attachment( $id, true );
		}
		parent::tear_down();
	}

	/**
	 * A video job with the given number of spoken blocks.
	 *
	 * @param int $blocks Blocks.
	 */
	private function job( int $blocks ): RenderJob {
		$segments = array();
		for ( $index = 0; $index < $blocks; $index++ ) {
			$segments[] = array(
				'type'     => 0 === $index ? 'intro' : 'story',
				'text'     => 'Block ' . ( $index + 1 ) . '.',
				'event_id' => 1,
				'scene'    => 'total',
			);
		}
		return new RenderJob(
			7,
			42,
			$this->newsroom,
			str_repeat( 'a', 64 ),
			1,
			'de',
			Availability::VIDEO,
			'Abendausgabe',
			$segments,
			array( 'name' => 'Anna' ),
			array( 'subtitle_position' => 'top' ),
			array(),
			true,
			Label::for( 'episode', array( 'language' => 'de' ) )
		);
	}

	/**
	 * @return int[]
	 */
	private function attachments(): array {
		return get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
	}

	/**
	 * Ends every section with its own file, as the agent in the sandbox would.
	 *
	 * @param int $of Sections.
	 * @return int[] Attachment of each section.
	 */
	private function finish_sections( int $of ): array {
		$files = array();
		for ( $part = 1; $part <= $of; $part++ ) {
			$files[] = $this->server->finish( 'job' . $part );
		}
		return $files;
	}

	public function test_a_long_episode_runs_in_one_conversation_per_section(): void {
		$remote = $this->renderer->submit( $this->job( 8 ) );

		$this->assertStringStartsWith( 'sections:', $remote, 'nothing is ordered before the first look' );
		$this->assertSame( array(), $this->server->requests );

		$status = $this->renderer->poll( $remote );
		$this->assertSame( Status::RUNNING, $status->state );
		$this->assertCount( 2, $this->server->requests );

		$first = $this->server->requests[0];
		$this->assertSame( 'part-1.zip', $first['output']['filename'] );
		$this->assertSame(
			array(
				'episode' => 42,
				'part'    => 1,
				'of'      => 2,
			),
			$first['scene'],
			'a section is a scene of its own'
		);
		$this->assertStringContainsString( '--part 1/2 --first 0 --last 3', $first['task'] );
		$this->assertStringContainsString( 'out/part-1.zip', $first['task'] );

		$second = $this->server->requests[1];
		$this->assertSame( 'part-2.zip', $second['output']['filename'] );
		$this->assertSame( 2, $second['scene']['part'] );
		$this->assertStringContainsString( '--first 4 --last 7', $second['task'] );

		// job.json stays whole: the scripts cut it themselves.
		$this->assertCount( 8, $this->server->input( 0 )['segments'] );
		$this->assertSame( $this->server->input( 0 ), $this->server->input( 1 ) );
	}

	public function test_the_finished_sections_are_joined_in_the_conversation_video(): void {
		$remote = $this->renderer->submit( $this->job( 8 ) );
		$this->renderer->poll( $remote );
		$files = $this->finish_sections( 2 );

		$status = $this->renderer->poll( $remote );
		$this->assertSame( Status::RUNNING, $status->state );
		$this->assertCount( 3, $this->server->requests, 'the joining job is the third one' );

		$join = $this->server->requests[2];
		$this->assertArrayNotHasKey( 'scene', $join, 'joining runs in the fixed conversation "Video"' );
		$this->assertSame( 'episode.zip', $join['output']['filename'] );
		$this->assertStringContainsString( 'join in/job.json --parts in/part-1.zip in/part-2.zip', $join['task'] );
		$this->assertSame( array( 'job.json', 'part-1.zip', 'part-2.zip' ), array_column( $join['inputs'], 'name' ) );
		$this->assertSame( get_attached_file( $files[0] ), $join['inputs'][1]['path'] );
		$this->assertSame( get_attached_file( $files[1] ), $join['inputs'][2]['path'] );

		// Joining needs no pictures and no sound of the blocks.
		$data = json_decode( $join['inputs'][0]['text'], true );
		$this->assertCount( 8, $data['segments'] );
		foreach ( $data['segments'] as $segment ) {
			$this->assertArrayNotHasKey( 'audio', $segment );
			$this->assertArrayNotHasKey( 'image', $segment );
		}
		$this->assertSame( 'Automatisch erstellt mit KI-Unterstützung.', $data['disclosure']['spoken'] );
		$this->assertSame( 'top', $data['studio']['subtitle_position'], 'the place of the subtitles travels with the joining' );
	}

	public function test_the_joined_episode_is_the_result_and_the_sections_are_gone(): void {
		$remote = $this->renderer->submit( $this->job( 8 ) );
		$this->renderer->poll( $remote );
		$files = $this->finish_sections( 2 );
		$this->renderer->poll( $remote );

		$joined = $this->server->finish( 'job3' );
		$status = $this->renderer->poll( $remote );
		$this->assertSame( Status::DONE, $status->state );
		$this->assertSame( 100, $status->progress );

		$result = $this->renderer->fetch( $remote );
		$this->assertSame( $joined, $result->attachment_id );
		$this->assertNotNull( get_post( $joined ), 'the episode stays' );
		foreach ( $files as $file ) {
			$this->assertNull( get_post( $file ), 'the file of a section does not stay in the media library' );
		}
	}

	public function test_a_short_episode_is_ordered_in_one_go(): void {
		$remote = $this->renderer->submit( $this->job( 4 ) );

		$this->assertSame( 'job1', $remote );
		$this->assertCount( 1, $this->server->requests );
		$this->assertArrayNotHasKey( 'scene', $this->server->requests[0] );
		$this->assertSame( 'episode.zip', $this->server->requests[0]['output']['filename'] );
		$this->assertStringContainsString( 'in/job.json --out work --zip out/episode.zip', $this->server->requests[0]['task'] );
	}

	public function test_a_failed_section_stops_the_others_and_says_which_one(): void {
		$remote = $this->renderer->submit( $this->job( 8 ) );
		$this->renderer->poll( $remote );

		$this->server->change(
			'job2',
			array(
				'status' => 'failed',
				'error'  => 'The sandbox is out of memory.',
			)
		);
		$status = $this->renderer->poll( $remote );

		$this->assertSame( Status::FAILED, $status->state );
		$this->assertStringContainsString( 'Section 2 of 2', $status->message );
		$this->assertStringContainsString( 'out of memory', $status->message );
		$this->assertSame( 'cancelled', $this->server->jobs['job1']['status'], 'the other section is stopped' );
		$this->assertSame( array(), $this->attachments() );
	}

	public function test_cancelling_a_cut_episode_stops_every_section(): void {
		$remote = $this->renderer->submit( $this->job( 8 ) );
		$this->renderer->poll( $remote );

		$this->renderer->cancel( $remote );

		$this->assertSame( 'cancelled', $this->server->jobs['job1']['status'] );
		$this->assertSame( 'cancelled', $this->server->jobs['job2']['status'] );
		$this->assertFalse( get_option( Sections::name( $this->job( 8 ) ) ), 'the state of the sections is forgotten' );
		$this->assertSame( array(), $this->attachments() );
	}

	public function test_a_cut_episode_without_its_state_fails_instead_of_hanging(): void {
		$remote = $this->renderer->submit( $this->job( 8 ) );
		$this->renderer->poll( $remote );
		delete_option( Sections::name( $this->job( 8 ) ) );

		$status = $this->renderer->poll( $remote );
		$this->assertSame( Status::FAILED, $status->state );

		$this->expectException( RenderException::class );
		$this->renderer->fetch( $remote );
	}
}
