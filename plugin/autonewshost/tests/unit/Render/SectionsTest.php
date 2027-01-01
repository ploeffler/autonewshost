<?php
/**
 * Cutting a long episode into sections, without WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Render;

use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\OpenHands\Sections;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

/**
 * #557, Umsetzung 3: which episodes are cut, into how many sections and where each one ends.
 */
final class SectionsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A job with the given number of spoken blocks.
	 *
	 * @param int    $blocks Blocks.
	 * @param string $format video or audio.
	 * @param string $kind   Disclosure kind.
	 */
	private function job( int $blocks, string $format = Availability::VIDEO, string $kind = 'episode' ): RenderJob {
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
			3,
			'hash',
			1,
			'de',
			$format,
			'Abendausgabe',
			$segments,
			array( 'name' => 'Anna' ),
			array(),
			array(),
			true,
			array(
				'kind'          => $kind,
				'language'      => 'de',
				'auto_approved' => true,
				'short'         => 'Mit KI erstellt.',
				'description'   => 'Mit KI erstellt. Alle Inhalte.',
				'subtitle'      => 'Mit KI erstellt.',
				'overlay'       => 'KI',
				'spoken'        => 'Mit KI erstellt.',
				'metadata'      => array( 'anh_ai_generated' => 'true' ),
			)
		);
	}

	public function test_a_long_episode_is_cut_into_four_sections(): void {
		$plan = ( new Sections() )->plan( $this->job( 20 ) );

		$this->assertCount( 4, $plan );
		$this->assertSame(
			array(
				array(
					'first' => 0,
					'last'  => 4,
				),
				array(
					'first' => 5,
					'last'  => 9,
				),
				array(
					'first' => 10,
					'last'  => 14,
				),
				array(
					'first' => 15,
					'last'  => 19,
				),
			),
			$plan
		);
	}

	public function test_the_sections_cover_every_block_without_a_gap(): void {
		foreach ( array( 8, 9, 11, 17, 40, 200 ) as $blocks ) {
			$plan = ( new Sections() )->plan( $this->job( $blocks ) );
			$this->assertNotSame( array(), $plan, $blocks . ' blocks are cut' );
			$this->assertLessThanOrEqual( Sections::MAX, count( $plan ) );
			$this->assertSame( 0, $plan[0]['first'] );
			$this->assertSame( $blocks - 1, $plan[ count( $plan ) - 1 ]['last'] );
			foreach ( $plan as $index => $range ) {
				$this->assertLessThanOrEqual( $range['last'], $range['first'] );
				if ( $index > 0 ) {
					$this->assertSame( $plan[ $index - 1 ]['last'] + 1, $range['first'], 'no gap before section ' . $index );
				}
			}
		}
	}

	public function test_a_short_episode_is_rendered_in_one_go(): void {
		$sections = new Sections();
		$this->assertSame( array(), $sections->plan( $this->job( 7 ) ) );
		$this->assertSame( array(), $sections->plan( $this->job( 0 ) ) );
	}

	public function test_a_job_that_is_no_plain_video_is_rendered_in_one_go(): void {
		$sections = new Sections();
		$this->assertSame( array(), $sections->plan( $this->job( 20, Availability::AUDIO ) ), 'a job of sound only' );
		$this->assertSame( array(), $sections->plan( $this->job( 20, Availability::VIDEO, 'reel' ) ), 'a reel' );

		$own_video   = $this->job( 20 );
		$segments    = $own_video->segments;
		$segments[3] = array(
			'type'  => 'video',
			'text'  => '',
			'video' => array( 'file' => 'clip.mp4' ),
		);
		$with_video  = new RenderJob(
			$own_video->job_id,
			$own_video->episode_id,
			$own_video->show_id,
			$own_video->script_hash,
			$own_video->script_version,
			$own_video->language,
			$own_video->format,
			$own_video->title,
			$segments,
			$own_video->presenter,
			$own_video->studio,
			$own_video->sources,
			$own_video->subtitles,
			$own_video->disclosure
		);
		$this->assertSame( array(), $sections->plan( $with_video ), 'an episode with a video of its own' );
	}

	public function test_the_scene_names_the_episode_and_the_section(): void {
		$this->assertSame(
			array(
				'episode' => 42,
				'part'    => 2,
				'of'      => 3,
			),
			Sections::scene( $this->job( 20 ), 2, 3 )
		);
	}

	public function test_the_state_of_an_episode_has_a_name_of_its_own(): void {
		$this->assertSame( 'anh_ep_ohsections_42_7', Sections::name( $this->job( 20 ) ) );
		$this->assertStringStartsWith( 'sections:', Sections::MARK . 'anh_ep_ohsections_42_7' );
	}
}
