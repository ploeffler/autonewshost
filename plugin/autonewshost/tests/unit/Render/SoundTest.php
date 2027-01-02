<?php
/**
 * Which voice speaks an episode: the speech service or Piper, per newsroom and per show, without WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Core\Sound;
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
final class SoundTest extends TestCase {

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

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Sound::forget();
		$this->meta  = array();
		$this->posts = array();
		$this->staff = array();
		$meta        = &$this->meta;
		$posts       = &$this->posts;
		$staff       = &$this->staff;
		Functions\when( '__' )->returnArg();
		Functions\when( 'sanitize_key' )->alias( static fn( $value ): string => (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) );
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
		Sound::forget();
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

	/**
	 * A show of that newsroom.
	 *
	 * @param int $show     Show id.
	 * @param int $newsroom Newsroom id.
	 */
	private function show( int $show, int $newsroom ): array {
		return array(
			'id'          => $show,
			'newsroom_id' => $newsroom,
		);
	}

	public function test_without_a_choice_the_website_speaks(): void {
		$this->producing( 7 );
		$this->assertSame( '', Sound::chosen( $this->show( 9, 7 ) ), 'Nothing chosen anywhere: the website counts, as before.' );
	}

	public function test_the_show_goes_first(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . Sound::NEWSROOM_META ] = Sound::SERVICE;
		$this->meta[ '9:' . Sound::SHOW_META ]     = Sound::SERVER;

		$this->assertSame( Sound::SERVER, Sound::chosen( $this->show( 9, 7 ) ), 'The choice of the show wins.' );
		$this->assertSame( Sound::SERVICE, Sound::chosen( $this->show( 10, 7 ) ), 'A show without a choice takes the newsroom\'s.' );
	}

	public function test_the_newsroom_counts_with_an_active_producer(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . Sound::NEWSROOM_META ] = Sound::SERVER;

		$this->assertSame( Sound::SERVER, Sound::chosen( $this->show( 9, 7 ) ) );
		$this->assertSame( '', Sound::hint( 7 ), 'With an active producer there is nothing to warn about.' );
	}

	public function test_without_an_active_producer_the_website_counts(): void {
		$this->producing( 7, false );
		$this->meta[ '7:' . Sound::NEWSROOM_META ] = Sound::SERVER;

		$this->assertSame( '', Sound::chosen( $this->show( 9, 7 ) ), 'A deactivated producer keeps no episode from being made.' );
		$this->assertNotSame( '', Sound::hint( 7 ), 'The page says why the choice does not count.' );
	}

	public function test_a_choice_of_a_show_counts_without_a_producer(): void {
		$this->producing( 7, false );
		$this->meta[ '9:' . Sound::SHOW_META ] = Sound::SERVER;

		$this->assertSame( Sound::SERVER, Sound::chosen( $this->show( 9, 7 ) ) );
	}

	public function test_an_unknown_value_counts_as_no_choice(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . Sound::NEWSROOM_META ] = 'elevenlabs';

		$this->assertSame( '', Sound::of_newsroom( 7 ) );
		$this->assertSame( '', Sound::chosen( $this->show( 9, 7 ) ) );
	}

	public function test_piper_on_this_server_is_free_for_anyone(): void {
		$this->producing( 7 );

		$this->assertTrue( Sound::save_newsroom( 7, Sound::SERVER, false ) );
		$this->assertSame( Sound::SERVER, Sound::of_newsroom( 7 ), 'Switching to Piper costs nothing and needs no administrator.' );
		$this->assertFalse( Sound::costs( Sound::SERVER ) );
	}

	public function test_the_speech_service_needs_an_administrator(): void {
		$this->producing( 7 );

		$denied = Sound::save_newsroom( 7, Sound::SERVICE, false );
		$this->assertInstanceOf( WP_Error::class, $denied, 'The speech service costs money for every episode.' );
		$this->assertSame( '', Sound::of_newsroom( 7 ) );
		$this->assertTrue( Sound::save_newsroom( 7, Sound::SERVICE, true ) );
		$this->assertSame( Sound::SERVICE, Sound::of_newsroom( 7 ) );
		$this->assertTrue( Sound::costs( Sound::SERVICE ) );
	}

	public function test_an_empty_choice_takes_the_newsroom_back_to_the_website(): void {
		$this->producing( 7 );
		Sound::save_newsroom( 7, Sound::SERVER, true );

		$this->assertTrue( Sound::save_newsroom( 7, '', true ) );
		$this->assertSame( '', Sound::of_newsroom( 7 ), 'An empty choice removes the entry.' );
	}

	public function test_a_newsroom_that_does_not_exist_is_refused(): void {
		$this->assertInstanceOf( WP_Error::class, Sound::save_newsroom( 77, Sound::SERVER, true ) );
	}

	public function test_the_card_names_the_choice_that_counts(): void {
		$this->producing( 7 );
		Sound::save_newsroom( 7, Sound::SERVER, true );

		$card = Sound::card( 7, 0, true, true );
		$this->assertSame( Sound::SERVER, $card['chosen'] );
		$this->assertSame( Sound::SERVER, $card['effective'] );
		$this->assertSame( 'newsroom', $card['from'] );

		$show = Sound::card( 7, 9, true, true );
		$this->assertSame( '', $show['chosen'], 'A show without a choice of its own has none.' );
		$this->assertSame( Sound::SERVER, $show['effective'], 'It takes the newsroom\'s choice.' );
		$this->assertSame( 'newsroom', $show['from'] );
	}
}
