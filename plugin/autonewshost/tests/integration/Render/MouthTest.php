<?php
/**
 * The place of the mouth while the avatar service is ready, and without it.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Module;
use Autonewshost\Render\Local\Host;

/**
 * What counts as marked, what is kept, and what goes into a render job.
 */
class MouthTest extends WP_UnitTestCase {

	private const SET = array(
		'x'      => 0.4,
		'y'      => 0.5,
		'width'  => 0.2,
		'height' => 0.07,
	);

	private int $member;

	/** @var int[] */
	private array $images;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		$this->images = array(
			(int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' ),
			(int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' ),
		);
		$this->member = Repository::save_staff(
			array(
				'newsroom_id' => (int) Repository::save_newsroom( array( 'name' => 'Studio' ) ),
				'name'        => 'Alex Beispiel',
				'role'        => Roles::PRESENTER,
				'images'      => $this->images,
			)
		);
	}

	private function service_on(): void {
		if ( ! ( new Host() )->features()['video'] ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		$this->assertTrue( Config::save( true, 'fal', 'key-id:secret', 5.0, 0.0, false, array( 'prices' => array( 'heygen/avatar-6/turbo/image-to-video' => 3.0 ) ) ) );
		$this->assertTrue( Module::ready() );
	}

	/** @return array<string,mixed> */
	private function presenter(): array {
		return Looks::co_presenters( array( array( 'id' => $this->member ) ) )[0];
	}

	public function test_without_the_service_everything_is_as_before(): void {
		$this->assertTrue( Looks::save( $this->member, Looks::PICTURE, Looks::MOUTH ) );
		$this->assertFalse( Module::ready() );
		$this->assertSame( Looks::MOUTH, $this->presenter()['mouth'] );
	}

	public function test_a_mouth_nobody_marked_gives_a_still_picture_and_no_check(): void {
		Looks::save( $this->member, Looks::PICTURE );
		$this->service_on();
		$this->assertNull( Looks::marked( $this->member ) );
		$this->assertArrayNotHasKey( 'mouth', $this->presenter() );
		$this->assertSame( $this->images[0], $this->presenter()['image_attachment'] );
		$this->assertNull( Looks::mouth_in( $this->member, Looks::picture( $this->images[0] ) ) );
	}

	public function test_a_marked_mouth_stays_until_the_first_picture_changes(): void {
		Looks::save( $this->member, Looks::PICTURE, self::SET );
		$this->service_on();
		$this->assertSame( self::SET, $this->presenter()['mouth'] );
		$this->assertSame( self::SET, Looks::mouth_in( $this->member, Looks::picture( $this->images[0] ) ) );
		Looks::save( $this->member, Looks::PICTURE );
		$this->assertSame( self::SET, Looks::get( $this->member )['mouth'], 'Saving without a mouth keeps it.' );
		Repository::save_staff(
			array(
				'id'     => $this->member,
				'images' => array_reverse( $this->images ),
			)
		);
		$this->assertNull( Looks::marked( $this->member ) );
		$this->assertArrayNotHasKey( 'mouth', $this->presenter() );
	}

	public function test_a_reached_daily_limit_changes_nothing_about_the_display(): void {
		Looks::save( $this->member, Looks::PICTURE );
		$this->service_on();
		$this->assertTrue( Config::save( true, 'fal', '', 0.000001, 0.0, false, array() ) );
		$this->assertTrue( Module::ready() );
		$this->assertArrayNotHasKey( 'mouth', $this->presenter() );
	}

	public function test_an_old_entry_belongs_to_the_picture_it_had(): void {
		update_post_meta(
			$this->member,
			Looks::META,
			array(
				'look'  => Looks::PICTURE,
				'mouth' => Looks::MOUTH,
			)
		);
		$this->assertNull( Looks::marked( $this->member ), 'The start value was never marked.' );
		update_post_meta(
			$this->member,
			Looks::META,
			array(
				'look'  => Looks::PICTURE,
				'mouth' => self::SET,
			)
		);
		$this->assertSame( self::SET, Looks::marked( $this->member ) );
		Repository::save_staff(
			array(
				'id'     => $this->member,
				'images' => array_reverse( $this->images ),
			)
		);
		$this->assertNull( Looks::marked( $this->member ) );
	}
}
