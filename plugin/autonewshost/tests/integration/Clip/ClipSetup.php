<?php
/**
 * What a test of clips needs on top of RestCase: a limit, an AI and somebody who makes videos.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\FakeAi;
use Autonewshost\Clip\Actions;
use Autonewshost\Clip\Files;
use Autonewshost\Clip\Record;
use Autonewshost\Clip\Release;
use Autonewshost\Clip\Settings;
use Autonewshost\Newsroom\Actor;

require_once dirname( __DIR__ ) . '/Render/MockRenderer.php';

/**
 * The story of RestCase has the id 1 in its source.
 */
trait ClipSetup {

	protected MockRenderer $renderer;

	/** Requests to the AI. */
	protected int $written = 0;

	/** What the AI writes. */
	protected string $core = 'Die Brücke in Salzburg ist wieder offen.';

	/**
	 * A daily limit, the AI, and a renderer in place of OpenHands.
	 *
	 * @param float $limit Daily limit of the newsroom.
	 */
	protected function clip_newsroom( float $limit = 5.0 ): void {
		$this->assertTrue( Settings::save( $this->ids['home'], array( 'daily_usd' => $limit ) ) );
		add_filter(
			'anh_ai_gateway',
			fn(): FakeAi => new FakeAi(
				function (): array {
					++$this->written;
					return array( 'text' => $this->core );
				}
			)
		);
		$this->renderer = new MockRenderer();
		add_filter( 'anh_renderers', fn(): array => array( $this->renderer ) );
		add_filter( 'anh_clip_renderers', fn(): array => array( 'mock' ) );
	}

	/**
	 * A clip whose text is written; {quote} is the id of the offer.
	 */
	protected function clip_written(): void {
		$actor   = Actor::real( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$actions = Actions::create();
		$state   = $actions->write( $actor, $this->ids['home'], 1, array() );
		$this->assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		$this->ids['quote'] = $state['clip']['quote']['id'];
	}

	/**
	 * A finished clip with files.
	 */
	protected function clip_finished(): void {
		$folder = Files::name();
		$dir    = Files::path( $folder );
		file_put_contents( $dir . '/' . Files::VIDEO, 'video' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( $dir . '/' . Files::SUBTITLES, "WEBVTT\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		Record::update(
			$this->ids['home'],
			1,
			array(
				'media' => array(
					'folder'   => $folder,
					'basis'    => 'x',
					'done_at'  => time(),
					'duration' => 12.0,
				),
			)
		);
	}

	/**
	 * A finished clip of the present story with a post; {video} is the id of the video.
	 *
	 * @return int The post.
	 */
	protected function clip_releasable(): int {
		$this->clip_written();
		$this->clip_finished();
		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $post, '_anh_nd_event_id', 1 );
		$record             = Record::update( $this->ids['home'], 1, array( 'status' => Record::DONE ) );
		$record             = Record::update( $this->ids['home'], 1, array( 'media' => array( 'basis' => $record['basis'] ) + $record['media'] ) );
		$this->ids['video'] = Release::version( $record['media']['folder'] );
		return $post;
	}

	/**
	 * Removes what clips have left in the uploads.
	 */
	protected function remove_clip_files(): void {
		foreach ( (array) glob( Files::root() . '/*', GLOB_ONLYDIR ) as $folder ) {
			Files::remove( basename( $folder ) );
		}
	}
}
