<?php
/**
 * Speed, pitch and mood of a voice, and who speaks, inside a real WordPress. No request leaves the test.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\PersonVoice;
use Autonewshost\Render\Avatar\Pieces;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Roles\Installer;
use Autonewshost\Staff\Speaker;

require_once __DIR__ . '/ClipsCase.php';
require_once __DIR__ . '/MockExpressiveDriver.php';

/**
 * The voice of the service with its settings, from the option to the order.
 */
class PersonVoiceTest extends ClipsCase {

	private const CHANGED = array(
		'speed'   => 1.25,
		'pitch'   => -3,
		'emotion' => 'happy',
	);

	public function set_up(): void {
		parent::set_up();
		$this->service = new MockExpressiveDriver();
	}

	/** Stores settings of people as the page does. */
	private function set( array $settings, array $more = array() ): void {
		$config = Config::all();
		Config::save_use( true, $config['driver'], $config['max_day_usd'], 1.0, array( 'voice_settings' => $settings ) + $more );
	}

	/** Makes the episode and returns the orders of sounds. */
	private function sounds( RenderJob $job ): array {
		$this->assertSame( Status::DONE, $this->follow( ( new TalkRenderer() )->submit( $job ) )->state );
		return array_values( $this->service->sounds );
	}

	/** @return array<int,array<string,mixed>> Clips as they would be ordered. */
	private function clips( RenderJob $job ): array {
		return array_column( Pieces::of( $job, $this->service, new Host(), new Process() ), 'clip' );
	}

	/** Two people with voices on this server and at the service. */
	private function talk( int $job = 3 ): RenderJob {
		update_option(
			Speaker::PREFIX . self::EPISODE,
			array(
				'id'       => 71,
				'speakers' => array(
					71 => 'Alex',
					72 => 'Bea',
				),
			)
		);
		$blocks = array();
		foreach ( array( 1, 0 ) as $person ) {
			$blocks[] = array(
				'text'      => self::LONG,
				'presenter' => $person,
			);
		}
		$bea = array(
			'name'             => 'Bea',
			'voice'            => 'de_DE-kerstin-low',
			'image_attachment' => $this->picture( self::GREEN ),
		);
		return $this->job( $blocks, $job, array( array(), $bea ) );
	}

	public function test_a_clip_without_settings_is_the_one_of_version_1_3(): void {
		$clip  = $this->clips( $this->job() )[0];
		$known = array( 'sentences', 'language', 'model', 'title', 'overlay', 'person', 'presenter', 'picture', 'attachment', 'motion', 'voice', 'paid_voice', 'local', 'step', 'order', 'file', 'seconds', 'times', 'misses' );
		$this->assertSame( $known, array_keys( $clip ) );
		$old = array();
		foreach ( array( 'sentences', 'language', 'model', 'overlay', 'presenter', 'picture', 'motion', 'voice', 'paid_voice', 'local' ) as $name ) {
			$old[ $name ] = $clip[ $name ];
		}
		$this->assertSame( md5( (string) wp_json_encode( $old ) ), Pieces::mark( $clip ) );

		$this->set( array( 71 => array( 'speed' => 1.0, 'pitch' => 0, 'emotion' => 'neutral', 'prefer' => false ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( $clip, $this->clips( $this->job() )[0], 'The usual values are no settings.' );
		$this->set( array( 71 => self::CHANGED ) );
		$this->assertNotSame( Pieces::mark( $clip ), Pieces::mark( $this->clips( $this->job() )[0] ) );
		$this->set( array( 71 => array( 'prefer' => true ) ) );
		$this->assertNotSame( Pieces::mark( $clip ), Pieces::mark( $this->clips( $this->job() )[0] ) );
	}

	public function test_the_settings_arrive_in_the_order(): void {
		$this->without_piper();
		$this->set( array( 71 => self::CHANGED ) );
		$sounds = $this->sounds( $this->job() );
		$this->assertSame( array( 'Paid_A', self::CHANGED ), array_slice( $sounds[0], 1 ) );
		$this->assertCount( 1, array_unique( array_map( 'wp_json_encode', array_column( $sounds, 2 ) ) ) );
	}

	public function test_a_service_without_settings_speaks_as_before(): void {
		$this->service = new MockSoundDriver();
		$this->without_piper();
		$this->set( array( 71 => self::CHANGED ) );
		$this->assertArrayNotHasKey( 'voice_settings', $this->clips( $this->job() )[0] );
		$this->assertCount( 2, $this->sounds( $this->job() )[0] );
	}

	public function test_values_the_service_does_not_take_are_not_sent(): void {
		$this->set( array( 71 => array( 'speed' => 3.0, 'pitch' => 2, 'emotion' => 'sad' ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( 'pitch' => 2 ), $this->clips( $this->job() )[0]['voice_settings'] );
	}

	public function test_this_server_speaks_unless_the_switch_is_on(): void {
		$this->set( array( 71 => self::CHANGED ) );
		$this->assertSame( array(), $this->sounds( $this->job() ) );
		$this->assertFileExists( $this->dir . '/calls.log' );
		wp_delete_file( $this->dir . '/calls.log' );

		// Another approval of the same words sounds different now, so it is made again and paid.
		$this->set( array( 71 => self::CHANGED + array( 'prefer' => true ) ) );
		$sounds = $this->sounds( $this->job( job: 4 ) );
		$this->assertNotSame( array(), $sounds );
		$this->assertSame( self::CHANGED, $sounds[0][2] );
		$this->assertFileDoesNotExist( $this->dir . '/calls.log' );
		$this->assertContains( 'speech', array_column( self::costs(), 0 ) );
	}

	public function test_if_this_server_fails_the_service_still_steps_in(): void {
		file_put_contents( $this->dir . '/piper', "#!/bin/sh\nexit 1\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->set( array( 71 => self::CHANGED ) );
		$this->assertSame( self::CHANGED, $this->sounds( $this->job() )[0][2] );
	}

	public function test_the_switch_without_voice_or_price_stops_everything_before_an_order(): void {
		$this->set( array( 71 => array( 'prefer' => true ) ), array( 'voices' => array() ) );
		$this->assertStringContainsString( 'No voice of the avatar service', $this->refused( $this->job() ) );
		$this->on();
		$this->set( array( 71 => array( 'prefer' => true ) ), array( 'usd_per_1000' => 0.0 ) );
		$this->assertStringContainsString( 'price of the speech', $this->refused( $this->job( job: 4 ) ) );
		$this->assertSame( array( array(), array() ), array( $this->service->videos, $this->service->sounds ) );
		$this->assertFileDoesNotExist( $this->dir . '/calls.log' );
	}

	public function test_the_limit_counts_for_the_preferred_voice(): void {
		$this->on( 0.5 );
		$this->set( array( 71 => array( 'prefer' => true ) ) );
		$this->refused( $this->job( array( self::LONG, self::LONG ) ) );
		$this->assertSame( array( array(), array() ), array( $this->service->videos, $this->service->sounds ) );
	}

	public function test_in_a_talk_one_speaks_here_and_one_at_the_service(): void {
		$this->on( 50.0, array( 71 => 'Paid_A', 72 => 'Paid_B' ) ); // phpcs:ignore WordPress.Arrays
		$this->set( array( 72 => array( 'prefer' => true ) ) );
		$sounds = $this->sounds( $this->talk() );
		$this->assertSame( array( 'Paid_B' ), array_values( array_unique( array_column( $sounds, 1 ) ) ) );
		$voices = array_map( static fn( string $line ): string => basename( json_decode( $line, true )[0][1], '.onnx' ), file( $this->dir . '/calls.log' ) );
		$this->assertSame( array( 'de_DE-thorsten-medium' ), array_values( array_unique( $voices ) ) );
	}

	public function test_nobody_in_a_talk_gets_the_voice_of_somebody_else(): void {
		$both = array( 71 => 'Paid_A', 72 => 'Paid_A' ); // phpcs:ignore WordPress.Arrays
		$this->on( 50.0, $both );
		$this->assertSame( array( 'Paid_A', 'Paid_A', 'Paid_A' ), array_column( $this->clips( $this->talk() ), 'paid_voice' ), 'As in version 1.3.' );
		$this->set( array( 72 => array( 'prefer' => true ) ) );
		$clips = $this->clips( $this->talk() );
		$this->assertSame( array( '', 'Paid_A', '' ), array_column( $clips, 'paid_voice' ), 'Should this server fail, Alex does not speak as Bea.' );
		$this->set( array_fill_keys( array( 71, 72 ), array( 'prefer' => true ) ) );
		$this->assertStringContainsString( 'chosen for Bea', $this->refused( $this->talk() ) );
	}

	public function test_a_change_does_not_touch_an_episode_that_has_begun(): void {
		$this->set( array( 71 => self::CHANGED + array( 'prefer' => true ) ) );
		$this->service->all_busy = true;
		$remote                  = ( new TalkRenderer() )->submit( $this->job( array( self::LONG, self::LONG, self::LONG ) ) );
		$this->assertLessThan( 4, count( $this->service->sounds ) );
		$this->set( array(), array( 'voices' => array( 71 => 'Paid_B' ) ) );
		$this->service->all_busy = false;
		$this->assertSame( Status::DONE, $this->follow( $remote )->state );
		$this->assertSame( array( 'Paid_A' ), array_values( array_unique( array_column( $this->service->sounds, 1 ) ) ) );
		foreach ( $this->service->sounds as $sound ) {
			$this->assertSame( self::CHANGED, $sound[2] ?? null );
		}
		$this->assertFileDoesNotExist( $this->dir . '/calls.log' );
	}

	public function test_slow_speech_makes_shorter_pieces_before_anything_is_paid(): void {
		$prefer = array( 'prefer' => true );
		$text   = self::LONG;
		$this->set( array( 71 => $prefer ) );
		$usual = $this->clips( $this->job( array( $text ) ) );
		$this->set( array( 71 => $prefer + array( 'speed' => 0.5 ) ) );
		$slow = $this->clips( $this->job( array( $text ) ) );
		$this->assertGreaterThan( count( $usual ), count( $slow ) );
		$this->assertEqualsWithDelta( 2 * array_sum( array_map( array( Pieces::class, 'estimate' ), $usual ) ), array_sum( array_map( array( Pieces::class, 'estimate' ), $slow ) ), 0.5 );
	}

	/** The first presenter of the standard newsroom, as administrator or editor. */
	private function member( string $role = 'administrator' ): int {
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		wp_set_current_user( self::factory()->user->create( compact( 'role' ) ) );
		Actor::reset();
		return Repository::staff( Repository::find( 'allgemein' )->id, Roles::PRESENTER )[0]->id;
	}

	public function test_reading_and_storing_a_voice(): void {
		$id    = $this->member();
		$actor = Actor::current();
		$this->assertSame( array( 'voice' => '' ) + PersonVoice::DEFAULTS, PersonVoice::of( $id ) );
		$voice = array( 'voice' => 'Paid_B', 'speed' => '1,25', 'pitch' => '-3', 'emotion' => 'happy' ); // phpcs:ignore WordPress.Arrays
		$this->assertTrue( PersonVoice::save( $actor, $id, $voice ) );
		$stored = array( 'voice' => 'Paid_B' ) + self::CHANGED + array( 'prefer' => false );
		$this->assertSame( $stored, PersonVoice::of( $id ), 'Taking a voice over does not turn the switch on.' );

		foreach ( array( array( 'voice' => 'Nobody' ), array( 'speed' => 0.4 ), array( 'speed' => '2.01' ), array( 'speed' => 'x' ), array( 'pitch' => 13 ), array( 'pitch' => '1.5' ), array( 'emotion' => 'bored' ), array( 'emotion' => array() ) ) as $wrong ) {
			$this->assertWPError( PersonVoice::save( $actor, $id, $wrong + array( 'prefer' => true ) ), (string) wp_json_encode( $wrong ) );
		}
		$this->assertWPError( PersonVoice::save( $actor, 99999, $voice ) );
		$this->assertSame( $stored, PersonVoice::of( $id ) );

		$this->assertTrue( PersonVoice::save( $actor, $id, array( 'prefer' => true ) ) );
		$this->assertSame( array_merge( $stored, array( 'prefer' => true ) ), PersonVoice::of( $id ) );
		$this->assertEquals( array( 71 => 'Paid_A', $id => 'Paid_B' ), Config::all()['voices'], 'Others stay.' ); // phpcs:ignore WordPress.Arrays
		$this->assertTrue( Config::all()['enabled'] );
		$this->assertTrue( PersonVoice::save( $actor, $id, array( 'speed' => 1, 'pitch' => 0, 'emotion' => 'neutral', 'prefer' => false ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( array(), Config::all()['voice_settings'] );
	}

	public function test_only_those_who_manage_settings_store_a_voice(): void {
		$id = $this->member( 'editor' );
		$this->assertWPError( PersonVoice::save( Actor::current(), $id, array( 'prefer' => true ) ) );
		$this->assertFalse( PersonVoice::of( $id )['prefer'] );
	}

	public function test_who_speaks(): void {
		$ask = fn( bool $server ): string => PersonVoice::speaker( 71, $this->service, $server );
		$this->assertSame( array( 'server', 'service' ), array( $ask( true ), $ask( false ) ) );
		$this->set( array( 71 => array( 'prefer' => true ) ) );
		$this->assertSame( 'service', $ask( true ) );
		$this->set( array( 71 => array( 'prefer' => true ) ), array( 'voices' => array() ) );
		$this->assertSame( array( 'nobody', 'nobody' ), array( $ask( true ), $ask( false ) ) );
	}
}
