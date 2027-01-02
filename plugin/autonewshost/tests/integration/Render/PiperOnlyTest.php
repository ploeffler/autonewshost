<?php
/**
 * A newsroom or a show that lets Piper speak orders no speech, in every way to a video. No
 * request leaves the test.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Avatar\Pieces;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Sound;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Show\Template;

require_once __DIR__ . '/ClipsCase.php';

/**
 * The choice of issue #563, part B, where it counts: no way orders speech when Piper speaks.
 */
class PiperOnlyTest extends ClipsCase {

	/**
	 * A show of the standard newsroom, with a choice of its own if one is given.
	 *
	 * @param string $choice '' or Sound::SERVER, Sound::SERVICE.
	 */
	private function show( string $choice = '' ): int {
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		$newsroom = Repository::find( 'allgemein' )->id;
		$this->assertNotSame( array(), Repository::staff( $newsroom, Roles::PRODUCER ), 'The newsroom has a member "Producer", so that its choice counts.' );
		$show = Template::save(
			array(
				'title'       => 'Kurz',
				'newsroom_id' => $newsroom,
				'format'      => 'saying',
				'language'    => 'de',
			)
		);
		$this->assertIsInt( $show, 'The show is stored.' );
		if ( '' !== $choice ) {
			update_post_meta( $show, Sound::SHOW_META, $choice );
		}
		Sound::forget();
		return $show;
	}

	/**
	 * The choice of the newsroom of a show.
	 *
	 * @param int    $show   Show id.
	 * @param string $choice Sound::SERVER or Sound::SERVICE.
	 */
	private function choose_in_newsroom( int $show, string $choice ): void {
		update_post_meta( (int) Template::get( $show )['newsroom_id'], Sound::NEWSROOM_META, $choice );
		Sound::forget();
	}

	/**
	 * A job of that show.
	 *
	 * @param int $show Show id.
	 */
	private function job_of( int $show ): RenderJob {
		return $this->job( array( self::LONG ), 3, array( array() ), array(), 'de', $show );
	}

	public function test_a_show_that_lets_piper_speak_orders_no_speech(): void {
		$this->on( 50.0, array( 71 => 'Paid_A' ) );
		$job   = $this->job_of( $this->show( Sound::SERVER ) );
		$local = array_column( array_column( Pieces::of( $job, $this->service, new Host(), new Process() ), 'clip' ), 'local' );
		$this->assertSame( array( true ), array_values( array_unique( $local ) ), 'Every clip is spoken on this server.' );

		$this->assertSame( Status::DONE, $this->follow( ( new TalkRenderer() )->submit( $job ) )->state );
		$this->assertSame( array(), $this->service->sounds, 'No speech is ordered.' );
	}

	public function test_a_show_that_lets_piper_speak_fails_with_a_reason_without_piper(): void {
		$this->on( 50.0, array( 71 => 'Paid_A' ) );
		$job = $this->job_of( $this->show( Sound::SERVER ) );
		$this->without_piper();

		$reasons = '';
		try {
			$this->follow( ( new TalkRenderer() )->submit( $job ) );
		} catch ( RenderException $error ) {
			$reasons = $error->getMessage();
		}
		$reasons .= ' ' . implode( ' ', array_filter( array_column( $this->pieces(), 'error' ) ) );
		$this->assertStringContainsString( 'Piper', $reasons, 'The reason names what is missing.' );
		$this->assertSame( array(), $this->service->sounds, 'No speech is ordered, not even after the error.' );
	}

	public function test_a_newsroom_that_lets_piper_speak_orders_no_speech(): void {
		$this->on( 50.0, array( 71 => 'Paid_A' ) );
		$show = $this->show();
		$this->choose_in_newsroom( $show, Sound::SERVER );

		$this->assertSame( Status::DONE, $this->follow( ( new TalkRenderer() )->submit( $this->job_of( $show ) ) )->state );
		$this->assertSame( array(), $this->service->sounds, 'No speech is ordered.' );
	}

	public function test_the_choice_of_the_show_counts_before_that_of_its_newsroom(): void {
		$this->on( 50.0, array( 71 => 'Paid_A' ) );
		$show = $this->show( Sound::SERVICE );
		$this->choose_in_newsroom( $show, Sound::SERVER );

		$this->assertSame( Status::DONE, $this->follow( ( new TalkRenderer() )->submit( $this->job_of( $show ) ) )->state );
		$this->assertNotSame( array(), $this->service->sounds, 'The show wants the service, so it is asked.' );
	}
}
