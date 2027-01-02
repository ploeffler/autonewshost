<?php
/**
 * Episodes made of several clips inside a real WordPress. No request leaves the test.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- local test files.

use Autonewshost\Data\Episodes;
use Autonewshost\Data\Schema;
use Autonewshost\Episode\Chapters;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Clip;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\Folder;
use Autonewshost\Render\Avatar\Module;
use Autonewshost\Render\Avatar\Motion;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Avatar\Rejected;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\SeveralSpeakers;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Text;
use Autonewshost\Staff\Speaker;

require_once __DIR__ . '/ClipsCase.php';

/**
 * Splitting, order of work, costs, failures and the cut.
 */
class ClipsTest extends ClipsCase {

	public function test_several_clips_become_one_video(): void {
		$this->real();
		$this->report_picture( self::BLUE );
		$this->service->sizes = array( '320x180', '640x360', '360x640' );

		$job    = $this->job(
			array(
				array(
					'text'   => self::LONG . ' ' . self::LONG,
					'insert' => 'total',
				),
				array(
					'text'     => 'Das war es für heute aus der Redaktion. Bis zum nächsten Mal.',
					'type'     => 'outro',
					'event_id' => 0,
				),
			),
			scenes: array( 'total' => $this->picture( self::GREEN, 'webp' ) )
		);
		$remote = ( new TalkRenderer() )->submit( $job );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 4, $this->service->videos );
		$this->assertSame( array( 0, 1, 1, 2 ), $this->column( 'block' ) );
		$words = implode( ' ', array_map( static fn( $r ): string => $r->text, $this->service->videos ) );
		$this->assertSame( implode( ' ', array_column( $job->segments, 'text' ) ), $words, 'Every word once and in order.' );

		$result = ( new TalkRenderer() )->fetch( $remote );
		$this->assertSame( $job->disclosure, $result->disclosure );
		$lengths = $this->column( 'length' );
		$total   = array_sum( $lengths );
		// The clips are 640 × 360 and are scaled up to 720 on the shorter side.
		$this->assertSame( '1280,720,25/1', self::probe( $result->path, 'stream=width,height,r_frame_rate' ) );
		$this->assertEqualsWithDelta( $total, (float) self::probe( $result->path, 'stream=duration' ), 0.05 );
		$this->assertEqualsWithDelta( $total, (float) self::probe( $result->path, 'stream=duration', 'a' ), 0.05 );
		$tags = (string) shell_exec( 'ffprobe -v error -show_entries format_tags -of default=nw=1 ' . escapeshellarg( $result->path ) );
		$this->assertStringContainsString( $job->disclosure['description'], $tags );
		$this->assertStringContainsString( 'anh_ai_generated=true', $tags );

		// Scene over the beginning of the block, report over the cut inside it, hard cuts elsewhere.
		list( $first, $second, $third ) = $lengths;
		$this->assertColor( self::RED, $result->path, $first - 0.2 );
		$this->assertColor( self::GREEN, $result->path, $first + 0.2 );
		$this->assertColor( self::GREEN, $result->path, $first + 2.2 );
		$this->assertColor( self::RED, $result->path, $first + 2.8 );
		$cut = $first + $second;
		$this->assertColor( self::BLUE, $result->path, $cut - 0.8 );
		$this->assertColor( self::BLUE, $result->path, $cut + 0.8 );
		$this->assertColor( self::RED, $result->path, $cut + 1.6 );
		$this->assertColor( self::RED, $result->path, $cut + $third - 0.2 );
		$this->assertColor( self::RED, $result->path, $cut + $third + 0.2 );

		// Subtitles follow the final video, a sentence of the last block included.
		$this->assertStringStartsWith( 'WEBVTT', $result->subtitles );
		preg_match( '/(\d\d):(\d\d):([\d.]+) --> [^\n]+\nDas war es für heute/', $result->subtitles, $time );
		$this->assertEqualsWithDelta( $cut + $third, 60 * (int) $time[2] + (float) $time[3], 0.01 );
		$this->assertStringNotContainsString( 'Alex:', $result->subtitles );
		$starts = Chapters::starts( Chapters::cues( $result->subtitles ), array( self::LONG, $job->segments[2]['text'] ) );
		$this->assertEqualsWithDelta( array( $first, $cut + $third ), $starts, 0.01 );
		unlink( $result->path );
	}

	public function test_disclosure_and_name_are_in_every_clip(): void {
		$this->real();
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->follow( $remote );
		$result = ( new TalkRenderer() )->fetch( $remote );
		$start  = 0.0;
		foreach ( $this->column( 'length' ) as $length ) {
			foreach ( array(
				'disclosure' => 'crop=iw/5:ih/12:iw*0.76:ih*0.87',
				'name'       => 'crop=iw/6:ih/14:iw*0.02:ih*0.8',
			) as $what => $crop ) {
				$bytes = (string) shell_exec( sprintf( 'ffmpeg -v error -ss %F -i %s -frames:v 1 -vf %s -f rawvideo -pix_fmt gray -', $start + $length / 2, escapeshellarg( $result->path ), escapeshellarg( $crop ) ) );
				$gray  = (array) unpack( 'C*', $bytes );
				$this->assertGreaterThan( 170, max( $gray ), "No white letters of the $what at $start s." );
				$this->assertLessThan( 50, min( $gray ), "No dark box of the $what at $start s." );
			}
			$start += $length;
		}
		unlink( $result->path );
	}

	public function test_blocks_are_split_between_sentences(): void {
		$text = implode( ' ', array_fill( 0, 5, self::LONG ) );
		( new TalkRenderer() )->submit( $this->job( array( $text ) ) );
		$said = array();
		foreach ( array_slice( $this->pieces(), 1 ) as $piece ) {
			$this->assertLessThanOrEqual( 15, $piece['length'] );
			$this->assertGreaterThan( 2, $piece['length'], 'No short rest.' );
			$said = array_merge( $said, $piece['clip']['sentences'] );
		}
		$this->assertGreaterThan( 4, count( $this->pieces() ) );
		$this->assertSame( Text::sentences( $text ), $said );
	}

	public function test_a_voice_that_is_slower_than_estimated_is_split_before_anything_is_paid(): void {
		add_filter(
			'anh_local_speech',
			fn(): Autonewshost\Render\Local\Speech => new class() implements Autonewshost\Render\Local\Speech {
				public function unavailable_reason(): string {
					return '';
				}

				public function synthesize( string $text, string $language, string $voice, string $target, int $timeout ): void {
					rename( MockRenderer::wav( 1000 * mb_strlen( $text ) ), $target ); // Eight characters in a second.
				}
			}
		);
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG ) ) );
		$pieces = array_slice( $this->pieces(), 1 );
		$this->assertCount( 2, $pieces );
		$this->assertSame( Text::sentences( self::LONG ), array_merge( ...array_map( static fn( array $p ): array => $p['clip']['sentences'], $pieces ) ) );
		foreach ( $this->service->videos as $request ) {
			$this->assertLessThanOrEqual( 15, $request->seconds );
		}
		$this->assertCount( 0, $this->service->sounds );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
	}

	public function test_a_sentence_that_is_too_long_is_refused_before_the_first_order(): void {
		$sentence = str_repeat( 'Die Stadt teilte das heute mit ', 14 ) . 'und schloss.';
		$this->assertStringContainsString( 'One sentence takes', $this->refused( $this->job( array( self::LONG, $sentence ) ) ) );
		// With a voice of the service the length is only known by estimate.
		$this->without_piper();
		$this->assertStringContainsString( 'One sentence takes', $this->refused( $this->job( array( self::LONG, str_repeat( 'Die Stadt teilte das heute mit ', 7 ) ), 4 ) ) );
		$this->assertSame( array( array(), array() ), array( $this->service->videos, $this->service->sounds ) );
		$this->assertSame( array(), self::costs() );
		$this->assertSame( array(), $this->folders() );
	}

	public function test_a_failed_clip_is_made_again_on_a_click_and_the_others_are_not_paid_twice(): void {
		$this->service->broken = array(
			'video-2' => 'out of memory secret-key',
			'video-3' => 'out of memory',
			'video-4' => 'out of memory',
		);
		$renderer              = new TalkRenderer();
		$remote                = $renderer->submit( $this->job( array( self::LONG, self::LONG, self::LONG, self::LONG ) ) );
		// Two of five would get the still picture, three are more than half.
		$status = $this->follow( $remote );
		$this->assertSame( Status::WAITING, $status->state );
		$this->assertStringContainsString( 'Clip 2: out of memory ***', $status->message );
		$ordered = count( $this->service->videos );
		$this->assertSame( 4, $ordered, 'Nothing new is ordered once too many have failed.' );
		$this->assertCount( $ordered, self::costs() );
		$this->follow( $remote );
		$this->assertCount( $ordered, $this->service->videos, 'It was ordered again without a click.' );

		$state = Production::read( self::EPISODE );
		$price = ( new Production( $state, $this->service, 'secret-key', new Host(), new Autonewshost\Render\Local\Process() ) )->price( 1 );
		$this->assertSame( (int) ( ceil( $state['pieces'][1]['clip']['seconds'] ) * 100000 ), $price );
		Production::ask_again( self::EPISODE, 1, 0, $price );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 6, $this->service->videos, 'Five clips and one again.' );
		$this->assertCount( 6, self::costs() );
		$texts = array_count_values( array_map( static fn( $r ): string => md5( $r->sound ), $this->service->videos ) );
		$this->assertSame( 2, max( $texts ), 'The same sound was used.' );
		$this->assertSame( array( 0, 1, 0, 0, 0 ), $this->column( 'round' ) );
		$this->assertSame( array( '', '', 'service', 'service', '' ), $this->column( 'still' ) );
	}

	public function test_without_a_click_the_next_renderer_takes_over_later(): void {
		$this->service->broken = array_fill_keys( array( 'video-2', 'video-3' ), 'broken' );
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertSame( Status::WAITING, $this->follow( $remote )->state );
		$this->hours_later( 2 );
		$this->assertSame( Status::WAITING, $this->follow( $remote )->state );
		$this->other->ok = false;
		$this->hours_later( 2 );
		$this->assertSame( Status::WAITING, $this->follow( $remote )->state, 'Nobody else could make it.' );
		$this->other->ok = true;
		$this->assertSame( Status::FAILED, $this->follow( $remote )->state );
		$this->assertStringContainsString( 'broken', $this->refused( $this->job( array( self::LONG, self::LONG ) ) ) );
		$this->assertCount( 3, $this->service->videos );
	}

	public function test_a_failure_of_the_only_paid_clip_hands_over_at_once(): void {
		$this->service->broken = array(
			'video-1' => 'broken',
			'video-2' => 'broken',
		);
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertSame( Status::FAILED, $this->follow( $remote )->state );
		$this->assertCount( 2, $this->service->videos );
	}

	public function test_what_costs_nothing_is_tried_again_by_itself(): void {
		$renderer              = new TalkRenderer();
		$this->service->before = function (): void {
			if ( 1 === count( $this->service->videos ) ) {
				$this->service->refuses = new Rejected( 'too many requests' );
				$this->service->before  = null;
			}
		};
		$remote                = $renderer->submit( $this->job( array( self::LONG ) ) );
		$this->assertSame( array( 'open', 'open' ), $this->column( 'state' ) );
		$this->assertSame( array( 0, 1 ), $this->column( 'tries' ) );
		$this->follow( $remote, most: 3 );
		$this->assertCount( 1, $this->service->videos, 'Not at once.' );
		$this->hours_later( 0 );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 2, self::costs() );
	}

	public function test_an_abort_while_ordering_and_a_restart_lose_nothing(): void {
		$seen = null;
		add_action(
			'update_option_' . AvatarRenderer::PREFIX . self::EPISODE,
			static function ( $old, $value ) use ( &$seen ): void {
				$seen = Clip::SENDING === $value['pieces'][1]['clip']['step'] && 'open' === $value['pieces'][1]['state'] ? $value : $seen;
			},
			10,
			2
		);
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertCount( 2, $this->service->videos );
		// The server stopped right after the second order had left.
		update_option( AvatarRenderer::PREFIX . self::EPISODE, $seen, false );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertStringContainsString( 'interrupted', $this->pieces()[1]['error'] );
		$this->assertSame( array( 'done', 'failed', 'done' ), $this->column( 'state' ) );
		$this->assertSame( array( '', 'service', '' ), $this->column( 'still' ) );
		$this->assertCount( 3, $this->service->videos, 'An order nobody knows about is not sent again.' );
		$this->assertCount( 4, self::costs(), 'It counts as paid, here in both lives.' );
		// Each poll above was a new object, as after a restart. A click goes on from here.
		$state = Production::read( self::EPISODE );
		Production::ask_again( self::EPISODE, 1, 0, 10000000 );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 4, $this->service->videos );
		$this->assertSame( array( '', '', '' ), $this->column( 'still' ) );
		$this->assertSame( $state['pieces'][0]['video'], $this->pieces()[0]['video'] );
	}

	public function test_a_click_for_another_price_or_state_is_ignored(): void {
		$this->service->broken = array_fill_keys( array( 'video-2', 'video-3' ), 'broken' );
		$remote                = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->follow( $remote );
		foreach ( array( array( 1, 0, 1 ), array( 1, 1, 10000000 ), array( 9, 0, 10000000 ) ) as list( $clip, $round, $price ) ) {
			Production::ask_again( self::EPISODE, $clip, $round, $price );
			$this->assertSame( Status::WAITING, $this->follow( $remote )->state );
			$this->assertSame( array(), Production::clicks( self::EPISODE ) );
		}
		$this->assertCount( 3, $this->service->videos );
	}

	public function test_the_whole_episode_has_to_fit_before_the_first_order(): void {
		$blocks = array( self::LONG, self::LONG, self::LONG );
		// Four clips of 5 seconds at 0.10 dollars: one would fit, all do not.
		$this->on( 1.0 );
		$this->assertStringContainsString( 'more than the daily limit', $this->refused( $this->job( $blocks ) ) );
		$this->assertSame( array(), $this->service->videos );
		// With paid voices already before the first sound.
		$this->without_piper();
		$this->assertStringContainsString( 'more than the daily limit', $this->refused( $this->job( $blocks, 4 ) ) );
		$this->assertSame( array(), $this->service->sounds );
	}

	public function test_a_limit_reached_midway_keeps_what_is_finished(): void {
		$renderer = new TalkRenderer();
		$remote   = $renderer->submit( $this->job( array( self::LONG, self::LONG, self::LONG ) ) );
		$this->assertCount( 2, $this->service->videos );
		$this->on( AvatarRenderer::spent() / 1000000 );
		$status = $this->follow( $remote );
		$this->assertSame( Status::WAITING, $status->state );
		$this->assertStringContainsString( 'daily limit', $status->message );
		$this->assertSame( array( 'done', 'done', 'open', 'open' ), $this->column( 'state' ) );
		$this->assertCount( 2, $this->service->videos );
		$this->on();
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 4, $this->service->videos );
		$this->assertSame( 4, $this->service->downloads );
	}

	public function test_paid_voices(): void {
		$this->without_piper();
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( 3, $this->service->sounds );
		$this->assertSame( array( 'Paid_A' ), array_values( array_unique( array_column( $this->service->sounds, 1 ) ) ) );
		$this->assertCount( 3, $this->service->videos );
		$this->assertSame( array_sum( array_column( self::costs(), 1 ) ), (int) array_sum( $this->column( 'paid' ) ) );
		$result = ( new TalkRenderer() )->fetch( $remote );
		$this->assertStringContainsString( 'Am Abend spielte eine Kapelle.', $result->subtitles );
		unlink( $result->path );
	}

	/** Three people of a talk, each with a picture of their own. */
	private function talk( array $change = array(), int $job = 3 ): RenderJob {
		update_option(
			Speaker::PREFIX . self::EPISODE,
			array(
				'id'       => 71,
				'speakers' => array(
					71 => 'Alex',
					72 => 'Bea',
					73 => 'Cem',
				),
			)
		);
		$people = array(
			array(),
			array(
				'name'             => 'Bea',
				'voice'            => 'de_DE-kerstin-low',
				'image_attachment' => $this->picture( self::GREEN ),
			),
			array(
				'name'             => 'Cem',
				'voice'            => 'de_DE-mls-medium#148',
				'image_attachment' => $this->picture( self::GOLD ),
			),
		);
		foreach ( $change as $number => $fields ) {
			$people[ $number ] = $fields + $people[ $number ];
		}
		$blocks = array();
		foreach ( array( 1, 2, 0, 2 ) as $person ) {
			$blocks[] = array(
				'text'      => self::LONG,
				'presenter' => $person,
			);
		}
		return $this->job( $blocks, $job, $people );
	}

	public function test_an_episode_with_three_people(): void {
		$this->real();
		$this->on( 50.0, array( 73 => 'Paid_C' ) );
		$this->report_picture( self::BLUE );
		$job    = $this->talk();
		$remote = ( new TalkRenderer() )->submit( $job );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$requests = array();
		foreach ( $this->pieces() as $piece ) {
			$requests[] = $this->service->videos[ $piece['clip']['order'] ];
		}
		$this->assertSame( array( 'Alex', 'Bea', 'Cem', 'Alex', 'Cem' ), array_map( static fn( $r ): string => $r->presenter, $requests ) );
		$paths = array_map( static fn( $r ): string => basename( $r->start_picture ), $requests );
		$this->assertSame( array( $paths[0], $paths[2] ), array( $paths[3], $paths[4] ) );
		$this->assertCount( 3, array_unique( $paths ) );
		// Two speak on this server with exactly their voice, the third one at the service.
		$calls  = array_map( static fn( string $line ): array => json_decode( $line, true ), file( $this->dir . '/calls.log' ) );
		$voices = array_count_values( array_map( static fn( array $call ): string => basename( $call[0][1], '.onnx' ), $calls ) );
		ksort( $voices );
		$this->assertSame( array( 'de_DE-kerstin-low', 'de_DE-thorsten-medium' ), array_keys( $voices ) );
		$this->assertSame( array( 'Paid_C', 'Paid_C' ), array_column( $this->service->sounds, 1 ) );

		$result = ( new TalkRenderer() )->fetch( $remote );
		$time   = 0.0;
		foreach ( array( self::RED, self::GREEN, self::GOLD, self::RED, self::GOLD ) as $i => $color ) {
			$length = $this->pieces()[ $i ]['length'];
			$this->assertColor( $color, $result->path, $time + 0.1 );
			$this->assertColor( $color, $result->path, $time + $length - 0.1 );
			$time += $length;
		}
		$this->assertMatchesRegularExpression( '/\nBea: Die Brücke/', $result->subtitles );
		$this->assertSame( 2, substr_count( $result->subtitles, 'Cem: ' ) );
		$starts = Chapters::starts( Chapters::cues( $result->subtitles ), array_column( $job->segments, 'text' ) );
		$this->assertNotContains( null, $starts, 'The names do not hide a chapter.' );
		unlink( $result->path );
	}

	public function test_somebody_without_picture_or_voice_stops_everything_before_an_order(): void {
		$this->assertStringContainsString( 'chosen for Cem', $this->refused( $this->talk() ) );
		$this->on( 50.0, array( 73 => 'Paid_C' ) );
		$this->assertStringContainsString( 'Bea has no picture', $this->refused( $this->talk( array( 1 => array( 'image_attachment' => 0 ) ), 4 ) ) );
		$this->assertStringContainsString( 'chosen for Bea', $this->refused( $this->talk( array( 1 => array( 'voice' => 'de_DE-thorsten-medium' ) ), 5 ) ), 'The voice of somebody else.' );
		$this->assertSame( array( array(), array() ), array( $this->service->videos, $this->service->sounds ) );
		$this->assertFileDoesNotExist( $this->dir . '/calls.log' );
	}

	/** Submits a job nobody else can take, and expects that it waits for a setting. */
	private function waits( RenderJob $job ): string {
		$this->other->ok = false;
		try {
			( new TalkRenderer() )->submit( $job );
		} catch ( RenderLimit $limit ) {
			return $limit->getMessage();
		}
		$this->fail( 'It does not wait.' );
	}

	public function test_a_voice_added_later_is_used_for_the_same_approval(): void {
		foreach ( array( 1, 2 ) as $ignored ) {
			$this->assertSame( 'missing: avatar service: No voice of the avatar service is chosen for Cem.', $this->waits( $this->talk() ) );
		}
		$this->on( 50.0, array( 73 => 'Paid_C' ) );
		$this->assertSame( 'missing: avatar service: Bea has no picture of their own.', $this->waits( $this->talk( array( 1 => array( 'image_attachment' => 0 ) ) ) ) );
		$this->assertSame( array( array(), array(), array() ), array( $this->service->videos, $this->service->sounds, $this->folders() ) );

		$remote = ( new TalkRenderer() )->submit( $this->talk() );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( count( $this->pieces() ), $this->service->videos );
		$this->assertCount( 1, $this->folders() );
	}

	public function test_paid_clips_survive_while_a_voice_is_missing(): void {
		$voices = array( 73 => 'Paid_C' );
		$this->on( 50.0, $voices );
		$remote = ( new TalkRenderer() )->submit( $this->talk() );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$ordered = array( count( $this->service->videos ), count( $this->service->sounds ) );
		( new TalkRenderer() )->cancel( $remote );

		// A new approval of the same words, at first without the voice.
		$this->on( 50.0, array() );
		$this->waits( $this->talk( array(), 9 ) );
		$this->waits( $this->talk( array(), 9 ) );
		$this->on( 50.0, $voices );
		$remote = ( new TalkRenderer() )->submit( $this->talk( array(), 9 ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( $ordered, array( count( $this->service->videos ), count( $this->service->sounds ) ), 'Something was paid twice.' );
	}

	public function test_a_refusal_after_an_order_is_final(): void {
		$renderer                = new TalkRenderer();
		$this->service->all_busy = true;
		$remote                  = $renderer->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$ordered                 = count( $this->service->videos );
		$this->assertGreaterThan( 0, $ordered );
		$renderer->cancel( $remote );
		$this->on( 40.0 );
		$this->refused( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertCount( $ordered, $this->service->videos );
	}

	public function test_only_a_service_with_its_own_sound_gets_talks(): void {
		$this->assertInstanceOf( SeveralSpeakers::class, Module::renderers( array() )[0] );
		$this->on( 50.0, array(), 'mock' );
		$this->assertCount( 1, Module::renderers( array() ) );
		$this->assertNotInstanceOf( SeveralSpeakers::class, Module::renderers( array() )[0] );
	}

	public static function inserts(): array {
		return array(
			'missing picture' => array( 'talk' ),
			'unknown scene'   => array( 'moon' ),
			'not for inserts' => array( 'desk' ),
		);
	}

	/**
	 * @dataProvider inserts
	 */
	public function test_an_insert_without_a_picture_is_left_out( string $insert ): void {
		$this->real();
		$job    = $this->job(
			array(
				array(
					'text'   => self::LONG,
					'insert' => $insert,
				),
			),
			scenes: array( 'desk' => $this->picture( self::GREEN ) )
		);
		$remote = ( new TalkRenderer() )->submit( $job );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array( array(), array() ), $this->column( 'pictures' ) );
		$result = ( new TalkRenderer() )->fetch( $remote );
		$this->assertColor( self::RED, $result->path, $this->pieces()[0]['length'] + 0.3 );
		unlink( $result->path );
	}

	public function test_a_very_short_sound(): void {
		$remote = ( new TalkRenderer() )->submit( $this->job( array( 'Guten Abend.' ) ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$piece = $this->pieces()[1];
		$this->assertLessThan( 1, $piece['length'] );
		$this->assertSame( 2.0, $this->service->videos['video-2']->seconds );
		$result = ( new TalkRenderer() )->fetch( $remote );
		$this->assertEqualsWithDelta( array_sum( $this->column( 'length' ) ), (float) self::probe( $result->path, 'stream=duration' ), 0.05 );
		unlink( $result->path );
	}

	public function test_a_cancelled_episode_keeps_its_clips_for_a_new_approval(): void {
		$renderer            = new TalkRenderer();
		$remote              = $renderer->submit( $this->job( array( self::LONG, self::LONG ) ) );
		$this->service->busy = array( 'video-2' );
		$renderer->poll( $remote );
		$this->assertSame( 'done', $this->pieces()[0]['state'] );
		$renderer->cancel( $remote );
		$this->assertContains( 'video-2', $this->service->cancelled );
		$this->assertNotContains( 'video-1', $this->service->cancelled );
		$this->refused( $this->job( array( self::LONG, self::LONG ) ) );
		do_action( 'anh_episode_render_failed', self::EPISODE, 'x' );
		$ordered = count( $this->service->videos );

		// The same words, one block changed, a new approval.
		$remote = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, 'Etwas ganz anderes steht jetzt hier in diesem Block, lang genug für einen Clip.' ), 9 ) );
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertCount( $ordered + 2, $this->service->videos, 'The finished first clip was paid again.' );
		$this->assertCount( 1, $this->folders() );
	}

	public function test_files_are_removed_when_the_episode_is_finished_or_discarded(): void {
		$remote = ( new TalkRenderer() )->submit( $this->job() );
		$this->follow( $remote );
		$this->assertCount( 1, $this->folders() );
		$this->assertFileExists( Folder::root() . '/.htaccess' );
		Module::finish( self::EPISODE );
		$this->assertSame( array(), $this->folders() );
		$this->assertSame( array( 'done', 'done' ), $this->column( 'state' ) );
		$this->assertStringNotContainsString( 'sound-', (string) wp_json_encode( Production::read( self::EPISODE ) ) );

		( new TalkRenderer() )->submit( $this->job( job: 4 ) );
		$this->assertCount( 1, $this->folders() );
		Module::discarded( self::EPISODE );
		$this->assertCount( 1, $this->folders(), 'Only withdrawn.' );
		$this->assertSame( array(), $this->service->cancelled );
		$id = Episodes::create( self::SHOW );
		$this->assertGreaterThan( 0, $id );
		$state = get_option( AvatarRenderer::PREFIX . self::EPISODE );
		update_option( AvatarRenderer::PREFIX . $id, array( 'remote' => $id . ':x' ) + $state, false );
		$GLOBALS['wpdb']->update( Schema::table( 'episodes' ), array( 'status' => 'discarded' ), array( 'id' => $id ) );
		Module::discarded( $id );
		$this->assertCount( 2, $this->service->cancelled );
		$this->assertSame( array(), $this->folders() );
		$this->assertFalse( get_option( AvatarRenderer::PREFIX . $id ) );
		Production::forget( self::EPISODE );
		$this->assertFalse( get_option( AvatarRenderer::PREFIX . self::EPISODE ) );
	}

	public function test_an_order_of_the_version_with_one_clip_is_finished(): void {
		$job = $this->job( array( self::LONG ) );
		foreach ( array( Clip::FILMING, Clip::SPOKEN ) as $step ) {
			$sound = get_temp_dir() . 'anh-avatar-sound-' . wp_generate_password( 20, false ) . '.wav';
			rename( MockRenderer::wav( 32000 ), $sound );
			$text = array_merge( ...array_map( static fn( array $s ): array => Text::sentences( $s['text'] ), $job->segments ) );
			$old  = array(
				'sentences'  => $text,
				'language'   => 'de',
				'model'      => MockSoundDriver::MODEL,
				'picture'    => (string) get_attached_file( $this->picture( self::RED ) ),
				'presenter'  => 'Alex',
				'voice'      => '',
				'paid_voice' => '',
				'title'      => 'Kurz',
				'overlay'    => $job->disclosure['overlay'],
				'step'       => $step,
				'order'      => '',
				'file'       => $sound,
				'seconds'    => 4.0,
				'times'      => array(),
				'misses'     => 0,
			);
			if ( Clip::FILMING === $step ) {
				unlink( $sound ); // It was removed after the order.
				$this->service->videos = array( 'video-1' => new Autonewshost\Render\Avatar\Request( '', 'de', '', '', '', '', '', '', 4.0, $old['picture'] ) );
				$old['order']          = 'video-1';
			}
			$remote = self::EPISODE . ':oldorder';
			update_option(
				AvatarRenderer::PREFIX . self::EPISODE,
				array(
					'once'       => $job->job_id . ':' . $job->script_hash,
					'remote'     => $remote,
					'driver'     => 'mock-sound',
					'show_id'    => self::SHOW,
					'job_id'     => $job->job_id,
					'refused'    => '',
					'disclosure' => $job->disclosure,
					'title'      => 'Kurz',
					'clip'       => $old,
				),
				false
			);
			$before = count( $this->service->videos );
			$this->assertSame( $remote, ( new TalkRenderer() )->submit( $job ) );
			$this->assertSame( Status::DONE, $this->follow( $remote )->state );
			$this->assertCount( Clip::FILMING === $step ? $before : $before + 1, $this->service->videos );
			$result = ( new TalkRenderer() )->fetch( $remote );
			$this->assertEqualsWithDelta( 4.0, (float) self::probe( $result->path, 'stream=duration' ), 0.05 );
			$this->assertStringContainsString( 'Am Abend spielte eine Kapelle.', $result->subtitles );
			unlink( $result->path );
			Production::forget( self::EPISODE );
		}
	}

	public function test_a_motion_text_replaces_expression_and_movement_only(): void {
		$usual = Motion::prompt( 'de' );
		$this->assertStringContainsString( 'small nods on emphasis', $usual );
		$member = self::factory()->post->create();
		update_post_meta( $member, Motion::META, " Lively eyes,\n quick <b>gestures</b> " );
		update_option( Speaker::PREFIX . self::EPISODE, array( 'id' => $member ) );
		( new TalkRenderer() )->submit( $this->job( array( self::LONG ) ) );
		$prompt = $this->service->videos['video-1']->motion;
		$this->assertStringContainsString( 'at all times. Lively eyes, quick gestures. Static locked-off camera', $prompt );
		$this->assertStringNotContainsString( 'small nods', $prompt );
		$this->assertStringContainsString( 'precise lip sync', $prompt );
		$this->assertStringContainsString( 'no on-screen text', $prompt );
		// The longest text leaves room for the fixed rules at every service.
		$longest = Motion::prompt( 'de', str_repeat( 'x', 900 ) );
		$this->assertStringContainsString( 'no on-screen text', mb_substr( $longest, 0, 1200 ) );
		$this->assertLessThan( 1200, mb_strlen( $longest ) );
		$this->assertInstanceOf( Autonewshost\Render\Avatar\SoundDriver::class, new FalDriver() );
	}

	public function test_breaking_news_gets_opener_and_insert_in_wide_and_upright_clips(): void {
		$this->real();
		foreach ( array( '640x360', '360x640' ) as $size ) {
			$this->service->sizes = array( $size );
			$plain                = $this->job();
			$job                  = new RenderJob( ...array_merge( get_object_vars( $plain ), array( 'job_id' => 3 + strlen( $size ) + (int) $size, 'breaking' => 'Eilmeldung' ) ) ); // phpcs:ignore WordPress.Arrays
			$orders               = count( $this->service->videos );
			$remote               = ( new TalkRenderer() )->submit( $job );
			$this->assertSame( Status::DONE, $this->follow( $remote )->state );
			$result = ( new TalkRenderer() )->fetch( $remote );
			$total  = array_sum( $this->column( 'length' ) );
			$this->assertSame( '640x360' === $size ? '1280,720' : '720,1280', self::probe( $result->path, 'stream=width,height' ) );
			foreach ( array( 'v', 'a' ) as $stream ) {
				$this->assertEqualsWithDelta( $total + 1.6, (float) self::probe( $result->path, 'stream=duration', $stream ), 0.06 );
			}
			list( $red, $green ) = self::color( $result->path, 0.5 );
			$this->assertGreaterThan( 160, $red );
			$this->assertLessThan( 90, $green );
			$this->assertColor( self::RED, $result->path, 2.0 );
			$this->assertStringStartsWith( "WEBVTT\n\n00:00:01.600 -->", $result->subtitles );
			// The insert is a cut of this server and costs no order of its own.
			$this->assertCount( $orders + count( $this->pieces() ), $this->service->videos );
			unlink( $result->path );
			( new TalkRenderer() )->cancel( $remote );
			Autonewshost\Render\Avatar\Production::forget( self::EPISODE );
		}
	}
}
