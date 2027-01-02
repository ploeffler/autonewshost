<?php
/**
 * Clips that are no good, and the still picture in their place.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Clip;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Avatar\Quality;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\Status;

require_once __DIR__ . '/ClipsCase.php';

/**
 * What is replaced, what is not, and that nothing is ordered twice for it.
 */
class ClipsCheckTest extends ClipsCase {

	public function set_up(): void {
		parent::set_up();
		touch( $this->dir . '/rhythm' );
	}

	/** @return string[] Results of a clip by feature. */
	private function results( int $clip ): array {
		return array_map( static fn( array $feature ): string => $feature['result'], $this->pieces()[ $clip ]['verdict'] );
	}

	/** Loudness in dB of a part of a video. */
	private static function volume( string $video, float $start, float $seconds ): float {
		preg_match( '/mean_volume: (-?[\d.]+) dB/', (string) shell_exec( sprintf( 'ffmpeg -hide_banner -ss %F -t %F -i %s -vn -af volumedetect -f null - 2>&1', $start, $seconds, escapeshellarg( $video ) ) ), $found );
		return (float) ( $found[1] ?? -99 );
	}

	public static function faults(): array {
		return array(
			'black'       => array( 'black', 'black' ),
			'frozen'      => array( 'frozen', 'frozen' ),
			'flickering'  => array( 'flicker', 'flicker' ),
			'too short'   => array( 'short', 'missing' ),
			'other sound' => array( 'other', 'sound' ),
			'shifted'     => array( 'late', 'offset' ),
		);
	}

	/**
	 * @dataProvider faults
	 */
	public function test_a_faulty_clip_is_replaced_and_the_good_ones_are_not( string $fault, string $feature ): void {
		$this->real();
		$this->service->faults = array( 'video-2' => $fault );
		$job                   = $this->job( array( self::LONG, self::LONG ) );
		$remote                = ( new TalkRenderer() )->submit( $job );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array( '', 'check', '' ), $this->column( 'still' ), (string) wp_json_encode( $this->column( 'values' ) ) );
		$this->assertSame( array( $feature ), Quality::failed( $this->pieces()[1]['verdict'] ) );
		$this->assertCount( 3, $this->service->videos, 'A substitute costs nothing.' );
		$this->assertCount( 3, self::costs() );
		$this->assertSame( array( 'done', 'done', 'done' ), $this->column( 'state' ) );

		$result                  = ( new TalkRenderer() )->fetch( $remote );
		list( $first, $second, ) = $this->column( 'length' );
		$this->assertEqualsWithDelta( array_sum( $this->column( 'length' ) ), (float) self::probe( $result->path, 'stream=duration' ), 0.05 );
		$this->assertColor( self::RED, $result->path, $first + $second / 2 );
		$this->assertColor( self::RED, $result->path, $first + $second - 0.2 );
		$this->assertGreaterThan( -35, self::volume( $result->path, $first, $second ), 'The sound goes on.' );
		$this->assertSame( $job->disclosure, $result->disclosure );
		// Name and disclosure are in the substitute as in the clips around it.
		$bright = static fn( float $second ): float => (float) shell_exec( sprintf( 'ffprobe -v error -f lavfi -i "movie=%s:sp=%F,crop=iw:ih/3:0:ih*2/3,signalstats" -read_intervals %%+#1 -show_entries frame_tags=lavfi.signalstats.YMAX -of csv=p=0', $result->path, $second ) );
		$this->assertGreaterThan( 180, $bright( $first + $second / 2 ) );
		$this->assertStringContainsString( 'Am Abend spielte eine Kapelle.', $result->subtitles );
		unlink( $result->path );
	}

	public function test_a_clip_without_sound_track_is_only_conspicuous(): void {
		$this->service->faults = array( 'video-2' => 'silent' );
		$remote                = ( new TalkRenderer() )->submit( $this->job() );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array( '', '' ), $this->column( 'still' ) );
		$this->assertSame( Quality::CONSPICUOUS, $this->results( 1 )['sound'] );
		$this->assertCount( 4, $this->pieces()[1]['frames'] );
	}

	public function test_more_than_half_wait_for_a_click(): void {
		$this->service->faults = array(
			'video-2' => 'black',
			'video-3' => 'frozen',
		);
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$status                = $this->follow( $remote );
		$this->assertSame( Status::WAITING, $status->state );
		$this->assertStringContainsString( 'Clip 2: The clip has not passed the check', $status->message );
		$this->assertSame( array( '', '', '' ), $this->column( 'still' ) );
		$this->follow( $remote );
		$this->assertCount( 3, $this->service->videos, 'It was ordered again without a click.' );

		// One made again is enough: a single substitute is left.
		Production::ask_again( self::EPISODE, 1, 0, 10000000 );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array( '', '', 'check' ), $this->column( 'still' ) );
		$this->assertCount( 4, $this->service->videos );
		$this->assertSame( array( 'done', 'done', 'done' ), $this->column( 'state' ) );
	}

	public function test_without_a_click_the_next_renderer_takes_over(): void {
		$this->service->faults = array(
			'video-2' => 'black',
			'video-3' => 'black',
		);
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertSame( Status::WAITING, $this->follow( $remote )->state );
		$this->hours_later( 4 );
		$this->assertSame( Status::FAILED, $this->follow( $remote )->state );
		$this->assertCount( 3, $this->service->videos );
	}

	public function test_a_feature_that_is_only_shown_replaces_nothing(): void {
		$this->service->faults = array(
			'video-2' => 'black',
			'video-3' => 'black',
		);
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertSame( Status::WAITING, $this->follow( $remote )->state );
		$quality                    = Quality::settings();
		$quality['black']['mode']   = Quality::SHOW;
		$quality['frozen']['limit'] = 20.0;
		update_option( Config::OPTION, compact( 'quality' ) + (array) get_option( Config::OPTION ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array( '', '', '' ), $this->column( 'still' ) );
		$this->assertSame( Quality::CONSPICUOUS, $this->results( 1 )['black'] );
		$this->assertCount( 3, $this->service->videos );
	}

	public function test_what_cannot_be_measured_is_not_checked_and_not_replaced(): void {
		$this->real();
		$real = ( new Autonewshost\Render\Local\Host() )->ffmpeg();
		file_put_contents( $this->dir . '/ffmpeg', "#!/bin/sh\ncase \"\$*\" in *signalstats*|*mjpeg*) exit 1;; esac\nexec " . $real . " \"\$@\"\n" );
		chmod( $this->dir . '/ffmpeg', 0755 );
		add_filter( 'anh_ffmpeg_path', fn(): string => $this->dir . '/ffmpeg' );
		$this->service->faults = array( 'video-2' => 'black' );
		$remote                = ( new TalkRenderer() )->submit( $this->job() );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array( '', '' ), $this->column( 'still' ) );
		$this->assertSame( array( Quality::UNCHECKED ), array_values( array_unique( $this->results( 1 ) ) ) );
		$this->assertSame( array(), $this->pieces()[1]['frames'] );
	}

	public function test_a_check_that_ends_with_the_server_does_not_stop_the_episode(): void {
		$option = AvatarRenderer::PREFIX . self::EPISODE;
		$seen   = null;
		add_action(
			'update_option_' . $option,
			static function ( $old, $value ) use ( &$seen ): void {
				$seen ??= 1 === ( $value['pieces'][0]['checks'] ?? 0 ) && ! isset( $value['pieces'][0]['values'] ) ? $value : null;
			},
			10,
			2
		);
		$remote = ( new TalkRenderer() )->submit( $this->job() );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		// It ended there once: the second attempt succeeds.
		update_option( $option, $seen, false );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( Quality::PASSED, $this->results( 0 )['black'] );
		// It ended there twice: the clip is used without a check.
		$seen['pieces'][0]['checks'] = 2;
		update_option( $option, $seen, false );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( Quality::UNCHECKED, $this->results( 0 )['black'] );
		$this->assertCount( 2, $this->service->videos );
	}

	public function test_with_the_limit_reached_the_episode_is_made_with_the_substitute(): void {
		$this->service->faults = array( 'video-3' => 'frozen' );
		$this->service->busy   = array( 'video-3' );
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->follow( $remote, most: 4 );
		$this->assertCount( 3, $this->service->videos );
		$this->on( AvatarRenderer::spent() / 1000000 );
		$this->service->busy = array();
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array( '', '', 'check' ), $this->column( 'still' ) );
		$this->assertCount( 3, $this->service->videos );
	}

	public function test_a_clip_without_its_sound_gets_no_substitute(): void {
		$this->without_piper();
		$this->other->ok       = false;
		$this->service->broken = array( 'sound-2' => 'broken' );
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertSame( Status::WAITING, $this->follow( $remote )->state );
		$this->assertSame( array(), array_filter( $this->column( 'still' ) ) );
		$this->assertSame( 'failed', $this->pieces()[1]['state'] );
	}

	public function test_a_new_approval_keeps_the_substitute_without_a_new_order(): void {
		$this->service->faults = array( 'video-2' => 'black' );
		$blocks                = array( self::LONG, 'Etwas ganz anderes steht hier in diesem Block, lang genug für einen eigenen Clip.' );
		$remote                = ( new TalkRenderer() )->submit( $this->job( $blocks ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$remote = ( new TalkRenderer() )->submit( $this->job( $blocks, 9 ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 3, $this->service->videos );
		$this->assertSame( array( '', 'check', '' ), $this->column( 'still' ) );
		// Finished with a substitute, so the files are still there for a later approval as well.
		Production::finish( self::EPISODE );
		$this->assertArrayHasKey( self::EPISODE, Production::kept() );
		$remote = ( new TalkRenderer() )->submit( $this->job( $blocks, 10 ) );
		$this->assertSame( array(), Production::kept() );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 3, $this->service->videos );
	}

	public function test_an_episode_in_work_during_the_update_is_finished(): void {
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		( new TalkRenderer() )->poll( $remote );
		// Version before the check: none of its fields.
		$option = AvatarRenderer::PREFIX . self::EPISODE;
		$state  = get_option( $option );
		foreach ( $state['pieces'] as $i => $piece ) {
			$state['pieces'][ $i ] = array_diff_key( $piece, array_flip( array( 'values', 'verdict', 'checks', 'frames', 'still', 'picture' ) ) );
		}
		$this->assertContains( 'done', array_column( $state['pieces'], 'state' ) );
		update_option( $option, $state, false );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 3, $this->service->videos );
		$this->assertSame( Quality::PASSED, $this->results( 0 )['black'] );
		$this->assertSame( Clip::FILMING, $this->pieces()[0]['clip']['step'] );
		Production::finish( self::EPISODE );
		$this->assertSame( array(), $this->folders() );
	}
}
