<?php
/**
 * Which image service makes the pictures: per newsroom and per show, exactly one, without WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Publish\Image\Fal;
use Autonewshost\Newsdesk\Publish\ImageService;
use Autonewshost\Newsroom\Repository;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * What NewsroomGuard::invalid() returns; the unit tests run without WordPress.
	 */
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Generic.Classes.DuplicateClassName.Found
	class WP_Error {

		/**
		 * Constructor.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 * @param mixed  $data    Data.
		 */
		public function __construct( private readonly string $code = '', private readonly string $message = '', private readonly mixed $data = null ) {}

		public function get_error_code(): string {
			return $this->code;
		}

		public function get_error_message(): string {
			return $this->message;
		}

		public function get_error_data(): mixed {
			return $this->data;
		}
	}
}

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class PictureChoiceTest extends TestCase {

	/**
	 * Post meta of this test, by "post id: key".
	 *
	 * @var array<string,mixed>
	 */
	private array $meta = array();

	/**
	 * Posts of this test, by id.
	 *
	 * @var array<int,object>
	 */
	private array $posts = array();

	/**
	 * Staff posts that get_posts() finds.
	 *
	 * @var object[]
	 */
	private array $staff = array();

	/**
	 * Options of this test, by name.
	 *
	 * @var array<string,mixed>
	 */
	private array $options = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		ImageService::forget();
		$this->meta    = array();
		$this->posts   = array();
		$this->staff   = array();
		$this->options = array(
			Connections::OPTION => array(
				array(
					'id'       => 'fal',
					'driver'   => 'fal',
					'label'    => 'fal',
					'enabled'  => true,
					'purposes' => array( 'image' ),
					'settings' => array(),
					'order'    => 0,
				),
			),
		);
		$meta          = &$this->meta;
		$posts         = &$this->posts;
		$staff         = &$this->staff;
		$options       = &$this->options;
		Functions\when( '__' )->returnArg();
		Functions\when( 'sanitize_key' )->alias( static fn( $value ): string => (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) );
		Functions\when( 'get_option' )->alias(
			static function ( $name, $otherwise = false ) use ( &$options ) {
				return $options[ $name ] ?? $otherwise;
			}
		);
		Functions\when( 'update_option' )->alias(
			static function ( $name, $value ) use ( &$options ): bool {
				$options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'apply_filters' )->alias(
			static function ( $tag, $value ) {
				return 'anh_nd_connection_drivers' === $tag ? array( 'fal' => Fal::class ) : $value;
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			static function ( $post, $key ) use ( &$meta ) {
				return $meta[ $post . ':' . $key ] ?? '';
			}
		);
		Functions\when( 'update_post_meta' )->alias(
			static function ( $post, $key, $value ) use ( &$meta ): bool {
				$meta[ $post . ':' . $key ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_post_meta' )->alias(
			static function ( $post, $key ) use ( &$meta ): bool {
				unset( $meta[ $post . ':' . $key ] );
				return true;
			}
		);
		Functions\when( 'get_post' )->alias(
			static function ( $id ) use ( &$posts ) {
				return $posts[ (int) $id ] ?? null;
			}
		);
		Functions\when( 'get_posts' )->alias(
			static function () use ( &$staff ) {
				return $staff;
			}
		);
	}

	protected function tearDown(): void {
		ImageService::forget();
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A newsroom with - or without - an active member "Producer".
	 *
	 * @param int  $newsroom Newsroom id.
	 * @param bool $active   Whether the member is active.
	 */
	private function producing( int $newsroom, bool $active = true ): void {
		$this->posts[ $newsroom ] = (object) array(
			'ID'           => $newsroom,
			'post_type'    => 'anh_newsroom',
			'post_status'  => 'publish',
			'post_title'   => 'Newsroom',
			'post_content' => '',
		);
		$this->staff              = array(
			(object) array(
				'ID'           => 100 + $newsroom,
				'post_parent'  => $newsroom,
				'post_title'   => 'Produktion',
				'post_content' => '',
			),
		);
		$this->meta[ ( 100 + $newsroom ) . ':' . Repository::META_ROLE ]   = 'producer';
		$this->meta[ ( 100 + $newsroom ) . ':' . Repository::META_ACTIVE ] = $active ? '1' : '';
	}

	public function test_without_a_choice_the_website_counts(): void {
		$this->producing( 7 );

		$this->assertSame( '', ImageService::choice( array( 7 ) ), 'Nothing chosen: the service under "Connections" makes the pictures, as before.' );
		$this->assertSame( '', ImageService::choice( array( 7 ), 9 ) );
	}

	public function test_the_show_goes_first(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . ImageService::NEWSROOM_META ] = 'openai';
		$this->meta[ '9:' . ImageService::SHOW_META ]     = 'elevenlabs';

		$this->assertSame( 'elevenlabs', ImageService::choice( array( 7 ), 9 ) );
		$this->assertSame( 'openai', ImageService::choice( array( 7 ), 10 ), 'A show without a choice takes the newsroom\'s.' );
	}

	public function test_the_newsroom_counts_with_an_active_producer(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . ImageService::NEWSROOM_META ] = 'openai';

		$this->assertSame( 'openai', ImageService::choice( array( 7 ) ) );
		$this->assertSame( '', ImageService::hint( 7 ) );
	}

	public function test_without_an_active_producer_the_website_counts(): void {
		$this->producing( 7, false );
		$this->meta[ '7:' . ImageService::NEWSROOM_META ] = 'openai';

		$this->assertSame( '', ImageService::choice( array( 7 ) ), 'A deactivated producer keeps no picture from being made.' );
		$this->assertNotSame( '', ImageService::hint( 7 ) );
	}

	public function test_no_image_service_means_no_picture(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . ImageService::NEWSROOM_META ] = ImageService::NONE;

		$this->assertSame( ImageService::NONE, ImageService::choice( array( 7 ) ), 'A newsroom that wants no picture says so.' );
		$this->assertStringContainsString( 'no picture', (string) ImageService::blocker_for( array( 7 ) ) );
		$this->assertNull( ImageService::chosen_for( array( 7 ) ), 'No picture, and no other service in its place.' );
	}

	public function test_two_newsrooms_with_different_choices_leave_it_to_the_website(): void {
		$this->producing( 7 );
		$this->producing( 8 );
		$this->meta[ '7:' . ImageService::NEWSROOM_META ] = 'openai';
		$this->meta[ '8:' . ImageService::NEWSROOM_META ] = 'elevenlabs';

		$this->assertSame( '', ImageService::choice( array( 7, 8 ) ), 'One picture cannot go to two services.' );
		$this->assertSame( 'openai', ImageService::choice( array( 7, 7 ) ), 'The same choice twice stays one choice.' );
	}

	public function test_a_choice_that_costs_money_needs_an_administrator(): void {
		$this->producing( 7 );
		$this->assertCount( 1, ImageService::choices(), 'the fal connection of this test' );

		$denied = ImageService::save_newsroom_choice( 7, 'fal', false );
		$this->assertInstanceOf( WP_Error::class, $denied );
		$this->assertSame( '', ImageService::of_newsroom( 7 ) );

		$this->assertTrue( ImageService::save_newsroom_choice( 7, 'fal', true ) );
		$this->assertSame( 'fal', ImageService::of_newsroom( 7 ) );
	}

	public function test_no_image_service_is_free_for_anyone(): void {
		$this->producing( 7 );

		$this->assertTrue( ImageService::save_newsroom_choice( 7, ImageService::NONE, false ) );
		$this->assertSame( ImageService::NONE, ImageService::of_newsroom( 7 ) );
	}

	public function test_a_service_that_does_not_exist_is_refused(): void {
		$this->producing( 7 );

		$this->assertInstanceOf( WP_Error::class, ImageService::save_newsroom_choice( 7, 'unknown', true ) );
		$this->assertSame( '', ImageService::of_newsroom( 7 ) );
	}

	public function test_an_empty_choice_takes_the_newsroom_back_to_the_website(): void {
		$this->producing( 7 );
		ImageService::save_newsroom_choice( 7, 'fal', true );

		$this->assertTrue( ImageService::save_newsroom_choice( 7, '', true ) );
		$this->assertSame( '', ImageService::of_newsroom( 7 ) );
	}

	public function test_a_newsroom_that_does_not_exist_is_refused(): void {
		$this->assertInstanceOf( WP_Error::class, ImageService::save_newsroom_choice( 77, 'fal', true ) );
	}

	public function test_the_card_names_the_choice_that_counts(): void {
		$this->producing( 7 );
		ImageService::save_newsroom_choice( 7, 'fal', true );

		$room = ImageService::card( 7, 0, true, true );
		$this->assertSame( 'fal', $room['chosen'] );
		$this->assertSame( 'fal', $room['effective'] );
		$this->assertSame( 'newsroom', $room['from'] );
		$this->assertSame( ImageService::NONE, $room['options'][1]['id'], 'The second choice is "no image service".' );

		$show = ImageService::card( 7, 9, true, true );
		$this->assertSame( '', $show['chosen'] );
		$this->assertSame( 'fal', $show['effective'] );
		$this->assertSame( 'newsroom', $show['from'] );
	}
}
