<?php
/**
 * Clips with two presenters in one picture inside a real WordPress. No request leaves the test.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB, WordPress.PHP.DiscouragedPHPFunctions -- local test files and tables.

use Autonewshost\Approval\Store;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Label;
use Autonewshost\Render\Avatar\Clips;
use Autonewshost\Render\Avatar\TalkRenderer;
use Autonewshost\Render\Avatar\Production;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\State;
use Autonewshost\Render\Core\Status;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Show\Together;
use Autonewshost\Staff\Speaker;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Startbild\Settings;

require_once __DIR__ . '/ClipsCase.php';

class PairClipsTest extends ClipsCase {

	private const LEFT  = 71;
	private const RIGHT = 72;

	private const GREETING = 'Guten Abend und herzlich willkommen bei uns.';
	private const HOUSE    = 'Sie hören die Nachrichten aus dem Haus.';
	private const CLOSING  = 'Das waren unsere Meldungen für heute Abend.';
	private const BYE      = 'Auf Wiedersehen und eine gute Nacht.';

	public function set_up(): void {
		parent::set_up();
		update_option(
			Speaker::PREFIX . self::EPISODE,
			array(
				'speakers' => array(
					self::LEFT  => array(),
					self::RIGHT => array(),
				),
			)
		);
	}

	/** Show, episode with script, and the start pictures; the job that fits them. */
	private function episode( string $together, bool $pair = true ): RenderJob {
		global $wpdb;
		$this->assertSame(
			self::SHOW,
			wp_insert_post(
				array(
					'import_id'   => self::SHOW,
					'post_type'   => PostType::NAME,
					'post_title'  => 'Paar',
					'post_status' => 'publish',
				)
			)
		);
		update_post_meta(
			self::SHOW,
			Template::META,
			array(
				'format'   => 'main',
				'language' => 'de',
				'together' => $together,
			)
		);
		Settings::save( self::SHOW, array( 'on' => true ) );

		$label  = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		$blocks = array(
			array( 'intro', self::GREETING . ' ' . $label['spoken'], 0 ),
			array( 'intro', self::HOUSE, 1 ),
			array( 'story', self::LONG, 1 ),
			array( 'outro', self::CLOSING, 0 ),
			array( 'outro', self::BYE, 1 ),
		);
		$id     = Episodes::create( self::SHOW );
		$wpdb->update( Schema::table( 'episodes' ), array( 'id' => self::EPISODE ), array( 'id' => $id ) );
		$script = new Script( Script::READY, 'de', false, array_map( static fn( array $b ): Segment => new Segment( $b[0], $b[1], 'story' === $b[0] ? self::EVENT : 0 ), $blocks ) );
		Store::write( self::EPISODE, array( 'script' => $script->to_array() ) );

		$cells = array();
		foreach ( array( self::LEFT, self::RIGHT ) as $person ) {
			foreach ( array( 'pair', 'desk' ) as $scene ) {
				$cells[ Needs::key( $person, $scene, 'landscape' ) ] = array( 'image' => $this->picture( self::LEFT === $person ? self::RED : self::BLUE ) );
			}
		}
		if ( $pair ) {
			foreach ( array( 'pair', 'desk' ) as $scene ) {
				$cells[ Needs::pair_key( self::RIGHT, self::LEFT, $scene, 'landscape' ) ] = array( 'image' => $this->both() );
			}
		}
		Pictures::change( self::SHOW, static fn( array $all ): array => array( 'cells' => $cells ) + $all );

		$segments = array();
		foreach ( $blocks as list( $type, $text, $presenter ) ) {
			$segments[] = array(
				'type'      => $type,
				'text'      => $text,
				'event_id'  => 'story' === $type ? self::EVENT : 0,
				'scene'     => 'story' === $type ? 'desk' : 'pair',
				'presenter' => $presenter,
			);
		}
		return new RenderJob(
			3,
			self::EPISODE,
			self::SHOW,
			'hash3',
			1,
			'de',
			Availability::VIDEO,
			'Paar',
			$segments,
			array(
				'name'  => 'Alex',
				'voice' => 'de_DE-thorsten-medium',
			),
			array(),
			array(),
			true,
			$label,
			'',
			'',
			array(
				array(
					'name'  => 'Kim',
					'voice' => 'de_DE-kerstin-low',
				),
			)
		);
	}

	/** A picture with red on the left and blue on the right. */
	private function both(): int {
		if ( ! isset( $this->pictures['both'] ) ) {
			$image = imagecreatetruecolor( 320, 180 );
			imagefilledrectangle( $image, 0, 0, 159, 179, imagecolorallocate( $image, ...self::RED ) );
			imagefilledrectangle( $image, 160, 0, 319, 179, imagecolorallocate( $image, ...self::BLUE ) );
			imagepng( $image, $this->dir . '/both.png' );
			$this->pictures['both'] = (int) self::factory()->attachment->create_upload_object( $this->dir . '/both.png' );
		}
		return $this->pictures['both'];
	}

	private function follow_all( string $remote ): Status {
		return $this->follow( $remote, null, 60 );
	}

	public function test_in_turns_nothing_changes(): void {
		$job = $this->episode( Together::ALTERNATE );
		( new TalkRenderer() )->submit( $job );
		foreach ( $this->pieces() as $piece ) {
			$this->assertArrayNotHasKey( 'turns', $piece['clip'] );
			$this->assertArrayNotHasKey( 'names', $piece );
		}
		$this->assertCount( 5, $this->pieces() );
	}

	public function test_without_the_picture_with_both_the_episode_runs_in_turns(): void {
		$job = $this->episode( Together::ALWAYS, false );
		( new TalkRenderer() )->submit( $job );
		$this->assertCount( 5, $this->pieces() );
		$this->assertArrayNotHasKey( 'turns', $this->pieces()[0]['clip'] );
	}

	public function test_greeting_and_sign_off_are_one_clip_each_with_both_voices(): void {
		$job    = $this->episode( Together::ENDS );
		$remote = ( new TalkRenderer() )->submit( $job );
		$status = $this->follow_all( $remote );
		$this->assertSame( Status::DONE, $status->state, $status->message );

		$pieces = $this->pieces();
		$this->assertCount( 3, $pieces, 'Two blocks each at the beginning and at the end are one clip.' );
		$this->assertSame( array( 0, 1 ), array_column( $pieces[0]['clip']['turns'], 'side' ) );
		$this->assertSame( array( 'Alex', 'Kim' ), $pieces[0]['names'] );
		$this->assertArrayNotHasKey( 'turns', $pieces[1]['clip'], 'A story is one person next to the screen or at the desk.' );

		$requests = array_values( $this->service->videos );
		$this->assertCount( 3, $requests );
		$joint = $requests[0];
		$this->assertStringContainsString( 'First the person on the left, then the person on the right speaks', $joint->motion );
		$this->assertStringContainsString( self::HOUSE, $joint->text );
		$this->assertStringContainsString( 'both', basename( $joint->start_picture ) );
		$this->assertSame( 0, $joint->person );
		$this->assertStringNotContainsString( 'both', basename( $requests[1]->start_picture ) );

		// One price for the pair, as for one person.
		$this->assertSame( 3, count( array_filter( self::costs(), static fn( array $c ): bool => 'episode' === $c[0] ) ) );

		$result = ( new TalkRenderer() )->fetch( $remote );
		$vtt    = $result->subtitles;
		$this->assertMatchesRegularExpression( '/Alex: Guten Abend.*Kim: Sie hören/s', $vtt );
		unlink( $result->path );
	}

	public function test_two_voices_of_the_service_are_ordered_one_after_the_other(): void {
		$this->without_piper();
		$this->voiced(
			array(
				self::LEFT  => 'Paid_A',
				self::RIGHT => 'Paid_B',
			)
		);
		$job    = $this->episode( Together::ENDS );
		$remote = ( new TalkRenderer() )->submit( $job );
		$this->assertSame( Status::DONE, $this->follow_all( $remote )->state );
		$voices = array_column( array_values( $this->service->sounds ), 1 );
		$this->assertSame( array( 'Paid_A', 'Paid_B' ), array_slice( $voices, 0, 2 ) );
		$this->assertCount( 5, $voices, 'Every turn and the story, each once.' );
		$this->assertCount( 3, $this->service->videos );
	}

	public function test_a_clip_ordered_again_is_made_in_two_halves_and_costs_two(): void {
		$this->real();
		$job    = $this->episode( Together::ENDS );
		$remote = ( new TalkRenderer() )->submit( $job );
		// Both greeting and sign-off of the first order are held back so that the episode stays open.
		$this->service->busy = array( 'video-2', 'video-3' );
		$this->follow( $remote, null, 6 );
		$this->assertSame( 'done', $this->pieces()[0]['state'] );

		State::update(
			self::EPISODE,
			array(
				'job_id' => 3,
				'status' => State::RUNNING,
			)
		);
		$clip = Clips::of( self::EPISODE )['clips'][0];
		$this->assertEqualsWithDelta( 2 * $this->pieces()[0]['paid'] / 1000000, $clip['price'], 0.000001 );
		$this->assertTrue( Clips::again( self::EPISODE, 1, $clip['round'], $clip['price'] ) );
		$this->service->busy = array();
		$status              = $this->follow_all( $remote );
		$this->assertSame( Status::DONE, $status->state, $status->message );

		$requests = array_values( $this->service->videos );
		$this->assertCount( 5, $requests, 'One for each side.' );
		list( $left, $right ) = array_slice( $requests, 3 );
		$this->assertSame( self::GREETING . ' ' . Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) )['spoken'], $left->text );
		$this->assertSame( self::HOUSE, $right->text );
		$this->assertSame( array( 160, 180 ), array_slice( (array) getimagesize( $left->start_picture ) ?: array( 0, 0 ), 0, 2 ), 'Half of the picture.' );

		$piece = $this->pieces()[0];
		$this->assertTrue( $piece['clip']['split'] );
		$this->assertCount( 2, $piece['clip']['orders'] );
		$video = Autonewshost\Render\Avatar\Folder::root() . '/' . Production::read( self::EPISODE )['folder'] . '/' . $piece['video'];
		$this->assertSame( '320,180', self::probe( $video, 'stream=width,height' ) );
		$this->assertSame( self::RED, self::nearest( $video, 'iw/8' ) );
		$this->assertSame( self::BLUE, self::nearest( $video, 'iw*3/4' ) );
		unlink( ( new TalkRenderer() )->fetch( $remote )->path );
	}

	/** Which of the two colours is at a place of the first second of a video. */
	private static function nearest( string $video, string $x ): array {
		$bytes = (string) shell_exec( sprintf( 'ffmpeg -v error -ss 0.5 -i %s -frames:v 1 -vf "crop=iw/8:ih/4:%s:ih/8,scale=1:1" -f rawvideo -pix_fmt rgb24 -', escapeshellarg( $video ), $x ) );
		return unpack( 'C', $bytes )[1] > 100 ? self::RED : self::BLUE;
	}
}
