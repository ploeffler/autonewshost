<?php
/**
 * The moderation in the picture: own pictures next to job.json, and the hint who a video cannot show.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Data\Log;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Staff\Speaker;

/**
 * #529: the way of this server hands the picture of the moderation with the job. #535: who a video
 * cannot show stands in the history of the episode, and nobody appears under a foreign name.
 */
class ModerationTest extends WP_UnitTestCase {

	private const EPISODE = 52;

	/** @var string[] */
	private array $files = array();

	private int $member = 0;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		$newsroom     = Repository::find( 'allgemein' )->id;
		$this->member = Repository::staff( $newsroom, Roles::PRESENTER )[0]->id;
		// Everything of this episode belongs to this person, as the render core stores it.
		update_option( Speaker::PREFIX . self::EPISODE, array( 'id' => $this->member ) );
	}

	public function tear_down(): void {
		delete_option( Speaker::PREFIX . self::EPISODE );
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}
		parent::tear_down();
	}

	/**
	 * Puts a picture in the media library and makes it the first picture of the member.
	 */
	private function picture(): int {
		$image         = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->files[] = (string) get_attached_file( $image );
		update_post_meta( $this->member, Repository::META_IMAGES, array( $image ) );
		return $image;
	}

	/**
	 * A job of this episode with one presenter and, if given, further people.
	 *
	 * @param array<string,mixed>            $presenter Fields of the presenter.
	 * @param array<int,array<string,mixed>> $others    Fields of the further people.
	 * @return array<string,mixed>
	 */
	private function job( array $presenter, array $others = array() ): array {
		return array(
			'episode_id'    => self::EPISODE,
			'presenter'     => $presenter,
			'co_presenters' => $others,
		);
	}

	public function test_the_reason_says_why_a_video_shows_nobody(): void {
		$this->assertSame( Looks::WHY_NONE, Looks::get( $this->member )['why'], 'Nothing chosen.' );
		update_post_meta( $this->member, Looks::META, array( 'look' => Looks::PICTURE ) );
		$this->assertSame( Looks::WHY_MISSING, Looks::get( $this->member )['why'], 'Own picture chosen, none there.' );
		$this->picture();
		$this->assertSame( '', Looks::get( $this->member )['why'], 'The picture is there.' );
		$this->assertTrue( Looks::save( $this->member, 'kim' ) );
		$this->assertSame( '', Looks::get( $this->member )['why'], 'A figure is always in the picture.' );
	}

	public function test_an_unreadable_picture_is_told_apart(): void {
		$this->picture();
		update_post_meta( $this->member, Looks::META, array( 'look' => Looks::PICTURE ) );
		wp_delete_file( (string) get_attached_file( Repository::member( $this->member )->images[0] ) );
		$this->assertSame( Looks::WHY_UNREADABLE, Looks::get( $this->member )['why'] );
	}

	public function test_the_pictures_go_next_to_the_job_as_the_scripts_read_them(): void {
		$image = $this->picture();
		$job   = $this->job(
			array(
				'name'             => 'Anna',
				'voice'            => '',
				'image_attachment' => $image,
				'mouth'            => Looks::MOUTH,
			),
			array( array( 'name' => 'Kim' ) )
		);
		$made  = Looks::attach( $job, array() );
		$sent  = $made[0];
		$files = $made[1];
		$path  = (string) get_attached_file( $image );
		$this->assertSame( 'presenter.jpg', $sent['presenter']['image'] );
		$this->assertArrayNotHasKey( 'image_attachment', $sent['presenter'], 'The scripts know no attachments.' );
		$this->assertSame(
			array(
				'name' => 'presenter.jpg',
				'path' => $path,
			),
			$files[0]
		);
		$this->assertArrayNotHasKey( 'image', $sent['co_presenters'][0], 'Who has no picture stays without one.' );
	}

	public function test_a_picture_that_is_gone_leaves_no_picture_at_all(): void {
		$image = $this->picture();
		$job   = $this->job(
			array(
				'name'             => 'Anna',
				'image_attachment' => $image,
				'mouth'            => Looks::MOUTH,
			)
		);
		wp_delete_file( (string) get_attached_file( $image ) );
		$made = Looks::attach( $job, array() );
		$this->assertSame( array( 'name' => 'Anna' ), $made[0]['presenter'], 'No picture, no mouth, no file.' );
		$this->assertSame( array(), $made[1] );
	}

	public function test_the_hint_names_the_person_and_the_reason(): void {
		$job = $this->job( array( 'name' => 'Anna' ) );
		$this->assertSame(
			array(
				array(
					'name' => 'Anna',
					'why'  => Looks::WHY_NONE,
				),
			),
			Looks::hidden( $job )
		);

		Looks::note( self::EPISODE, Looks::hidden( $job ) );
		$this->assertSame(
			array(
				array(
					'name' => 'Anna',
					'why'  => Looks::WHY_NONE,
				),
			),
			Looks::noted( self::EPISODE )
		);
		$this->assertCount( 1, $this->logged() );
		$this->assertSame(
			array(
				array(
					'name' => 'Anna',
					'why'  => 'none',
				),
			),
			$this->logged()[0]['details']['people']
		);

		// The same again says nothing new.
		Looks::note( self::EPISODE, Looks::hidden( $job ) );
		$this->assertCount( 1, $this->logged() );
	}

	public function test_a_figure_or_a_picture_is_no_hint_and_clears_the_old_one(): void {
		Looks::note(
			self::EPISODE,
			array(
				array(
					'name' => 'Anna',
					'why'  => Looks::WHY_NONE,
				),
			)
		);
		$this->assertNotSame( array(), Looks::noted( self::EPISODE ) );

		$visible = $this->job(
			array(
				'name'   => 'Anna',
				'figure' => 'kim',
			)
		);
		$this->assertSame( array(), Looks::hidden( $visible ) );
		Looks::note( self::EPISODE, Looks::hidden( $visible ) );
		$this->assertSame( array(), Looks::noted( self::EPISODE ), 'The hint goes away with the appearance.' );
	}

	public function test_a_way_without_a_presenter_names_everybody(): void {
		$job = $this->job(
			array(
				'name'   => 'Anna',
				'figure' => 'kim',
			),
			array( array( 'name' => 'Kim' ) )
		);
		$this->assertSame(
			array(
				array(
					'name' => 'Anna',
					'why'  => Looks::WHY_WAY,
				),
				array(
					'name' => 'Kim',
					'why'  => Looks::WHY_WAY,
				),
			),
			Looks::hidden( $job, false ),
			'This way draws no presenter at all.'
		);
	}

	public function test_the_request_to_openhands_still_carries_the_picture(): void {
		$image = $this->picture();
		$job   = $this->job(
			array(
				'name'             => 'Anna',
				'image_attachment' => $image,
			)
		) + array( 'studio' => (object) array() );
		$made  = Looks::openhands(
			array(
				'inputs' => array(
					array(
						'name' => 'job.json',
						'text' => (string) wp_json_encode( $job ),
					),
				),
			)
		);
		$sent  = json_decode( (string) $made['inputs'][0]['text'], true );
		$this->assertSame( 'presenter.jpg', $sent['presenter']['image'] );
		$this->assertSame( get_attached_file( $image ), $made['inputs'][1]['path'] );
		$this->assertSame( array(), Looks::noted( self::EPISODE ), 'A picture is no reason for a hint.' );
	}

	/**
	 * The entries about the moderation that the history of the episode holds.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function logged(): array {
		return array_values(
			array_filter(
				Log::of( 'episode', self::EPISODE ),
				static fn( array $entry ): bool => Looks::LOG === $entry['action']
			)
		);
	}
}
