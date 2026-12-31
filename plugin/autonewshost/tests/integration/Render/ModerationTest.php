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
use Autonewshost\Render\Core\State;
use Autonewshost\Staff\Speaker;

/**
 * #529: the way of this server hands the picture of the moderation with the job. #535: who a video
 * cannot show stands in the history of the episode, and no figure of another person stands there.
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

	private function picture(): int {
		$image         = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->files[] = (string) get_attached_file( $image );
		update_post_meta( $this->member, Repository::META_IMAGES, array( $image ) );
		return $image;
	}

	public function test_the_reason_says_why_a_video_shows_nobody(): void {
		$this->assertSame( Looks::WHY_NONE, Looks::get( $this->member )['why'], 'Nothing chosen.' );
		update_post_meta( $this->member, Looks::META, array( 'look' => Looks::PICTURE ) );
		$this->assertSame( Looks::WHY_MISSING, Looks::get( $this->member )['why'], 'Own picture chosen, none there.' );
		$this->picture();
		$this->assertSame( '', Looks::get( $this->member )['why'], 'The picture is there.' );
		$this->assertTrue( Looks::save( $this->member, 'kim', null ) );
		$this->assertSame( '', Looks::get( $this->member )['why'], 'A figure is always in the picture.' );
	}

	public function test_an_unreadable_picture_is_told_apart(): void {
		$this->picture();
		update_post_meta( $this->member, Looks::META, array( 'look' => Looks::PICTURE ) );
		wp_delete_file( (string) get_attached_file( (int) ( Repository::member( $this->member )->images[0] ) ) );
		$this->assertSame( Looks::WHY_UNREADABLE, Looks::get( $this->member )['why'] );
	}

	public function test_the_pictures_go_next_to_the_job_as_the_scripts_read_them(): void {
		$image = $this->picture();
		$job   = array(
			'episode_id' => self::EPISODE,
			'presenter'  => array(
				'name'             => 'Anna',
				'voice'            => '',
				'image_attachment' => $image,
				'mouth'            => Looks::MOUTH,
			),
			'co_presenters' => array( array( 'name' => 'Kim' ) ),
		);
		list( $sent, $files ) = Looks::attach( $job, array() );
		$path = (string) get_attached_file( $image );
		$this->assertSame( 'presenter.jpg', $sent['presenter']['image'] );
		$this->assertArrayNotHasKey( 'image_attachment', $sent['presenter'], 'The scripts know no attachments.' );
		$this->assertSame( array( 'name' => 'presenter.jpg', 'path' => $path ), $files[0] );
		$this->assertArrayNotHasKey( 'image', $sent['co_presenters'][0], 'Who has no picture stays without one.' );
	}

	public function test_a_picture_that_is_gone_leaves_no_picture_at_all(): void {
		$image = $this->picture();
		$job   = array( 'presenter' => array( 'name' => 'Anna', 'image_attachment' => $image, 'mouth' => Looks::MOUTH ) );
		wp_delete_file( (string) get_attached_file( $image ) );
		list( $sent, $files ) = Looks::attach( $job, array() );
		$this->assertSame( array( 'name' => 'Anna' ), $sent['presenter'], 'No picture, no mouth, no file.' );
		$this->assertSame( array(), $files );
	}

	public function test_the_hint_names_the_person_and_the_reason(): void {
		$job = array(
			'episode_id' => self::EPISODE,
			'presenter'  => array( 'name' => 'Anna' ),
		);
		$this->assertSame( array( array( 'name' => 'Anna', 'why' => Looks::WHY_NONE ) ), Looks::hidden( $job ) );

		Looks::note( self::EPISODE, Looks::hidden( $job ) );
		$this->assertSame( array( array( 'name' => 'Anna', 'why' => Looks::WHY_NONE ) ), Looks::noted( self::EPISODE ) );
		$this->assertSame( 'render_moderation', Log::of( 'episode', self::EPISODE )[0]['action'] );
		$this->assertSame( array( 'name' => 'Anna', 'why' => 'none' ), Log::of( 'episode', self::EPISODE )[0]['details']['people'][0] );

		// The same again says nothing new.
		Looks::note( self::EPISODE, Looks::hidden( $job ) );
		$this->assertCount( 1, Log::of( 'episode', self::EPISODE ) );
	}

	public function test_a_figure_or_a_picture_is_no_hint_and_clears_the_old_one(): void {
		Looks::note( self::EPISODE, array( array( 'name' => 'Anna', 'why' => Looks::WHY_NONE ) ) );
		$this->assertNotSame( array(), Looks::noted( self::EPISODE ) );

		$visible = array(
			'episode_id' => self::EPISODE,
			'presenter'  => array( 'name' => 'Anna', 'figure' => 'kim' ),
		);
		$this->assertSame( array(), Looks::hidden( $visible ) );
		Looks::note( self::EPISODE, Looks::hidden( $visible ) );
		$this->assertSame( array(), Looks::noted( self::EPISODE ), 'The hint goes away with the appearance.' );
	}

	public function test_a_way_without_a_presenter_names_everybody(): void {
		$job = array(
			'episode_id'    => self::EPISODE,
			'presenter'     => array( 'name' => 'Anna', 'figure' => 'kim' ),
			'co_presenters' => array( array( 'name' => 'Kim' ) ),
		);
		$this->assertSame(
			array(
				array( 'name' => 'Anna', 'why' => Looks::WHY_WAY ),
				array( 'name' => 'Kim', 'why' => Looks::WHY_WAY ),
			),
			Looks::hidden( $job, false ),
			'This way draws no presenter at all.'
		);
	}

	public function test_the_request_to_openhands_still_carries_the_picture(): void {
		$image = $this->picture();
		$job   = array(
			'episode_id' => self::EPISODE,
			'presenter'  => array( 'name' => 'Anna', 'image_attachment' => $image ),
			'studio'     => (object) array(),
		);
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
		$sent  = json_decode( $made['inputs'][0]['text'], true );
		$this->assertSame( 'presenter.jpg', $sent['presenter']['image'] );
		$this->assertSame( get_attached_file( $image ), $made['inputs'][1]['path'] );
		$this->assertSame( array(), Looks::noted( self::EPISODE ), 'A picture is no reason for a hint.' );
	}
}
