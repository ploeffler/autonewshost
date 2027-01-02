<?php
/**
 * Ways to a video per newsroom and per show, without WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Renderer;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\Result;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\Core\Ways;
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
final class WaysTest extends TestCase {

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
	 * Renderers added by the filter.
	 *
	 * @var Renderer[]
	 */
	private array $renderers = array();

	/**
	 * Answer of get_option().
	 *
	 * @var mixed
	 */
	private $order = array( 'openhands', 'local' );

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Ways::forget();
		$this->meta      = array();
		$this->posts     = array();
		$this->staff     = array();
		$this->renderers = array( new WaysTestRenderer( 'openhands' ), new WaysTestRenderer( 'local' ), new WaysTestRenderer( 'avatar' ) );
		$meta            = &$this->meta;
		$posts           = &$this->posts;
		$staff           = &$this->staff;
		$renderers       = &$this->renderers;
		$order           = &$this->order;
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
		Functions\when( 'get_option' )->alias(
			static function () use ( &$order ) {
				return $order;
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
		Functions\when( 'apply_filters' )->alias(
			static function ( $tag, $value ) use ( &$renderers ) {
				return 'anh_renderers' === $tag ? $renderers : $value;
			}
		);
	}

	protected function tearDown(): void {
		Ways::forget();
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

	public function test_a_choice_of_a_show_brings_the_hint_too(): void {
		$this->producing( 7, false );
		$this->meta[ '9:' . Ways::SHOW_META ] = array( 'local' );

		$this->assertSame( '', Ways::hint( 7 ), 'The newsroom alone has no choice of its own.' );
		$this->assertNotSame( '', Ways::hint( 7, 9 ), 'A show with a choice of its own needs the hint as well.' );
		$this->assertSame( '', Ways::hint( 7, 10 ), 'A show without a choice needs none.' );
	}

	public function test_the_member_that_sets_the_ways_is_named(): void {
		$this->producing( 7 );
		$this->assertSame( 107, Ways::member_id( 7 ), 'The active member "Producer" of the newsroom.' );

		$this->producing( 7, false );
		Ways::forget();
		$this->assertSame( 0, Ways::member_id( 7 ), 'A deactivated member sets nothing.' );
	}

	public function test_without_a_choice_the_website_order_stays(): void {
		$this->assertSame( array( 'openhands', 'local', 'avatar' ), array_keys( Renderers::all() ) );
		$this->assertSame(
			array( 'openhands', 'local', 'avatar' ),
			array_keys(
				Renderers::all(
					array(
						'id'          => 4,
						'newsroom_id' => 7,
					)
				)
			)
		);
	}

	public function test_a_newsroom_chooses_its_ways_and_their_order(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . Ways::NEWSROOM_META ] = array( 'avatar', 'local' );
		$show                                     = array(
			'id'          => 4,
			'newsroom_id' => 7,
		);
		$this->assertSame( array( 'avatar', 'local' ), array_keys( Renderers::all( $show ) ) );
		$this->assertSame( array( 'openhands', 'local', 'avatar' ), array_keys( Renderers::all() ), 'Without a show every way stays, as tracking a running job needs it.' );
	}

	public function test_a_way_that_is_not_chosen_is_not_used(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . Ways::NEWSROOM_META ] = array( 'local' );
		$this->assertSame( array( 'local' ), array_keys( Renderers::all( array( 'newsroom_id' => 7 ) ) ) );
	}

	public function test_a_show_may_deviate_from_its_newsroom(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . Ways::NEWSROOM_META ] = array( 'avatar' );
		$this->meta[ '4:' . Ways::SHOW_META ]     = array( 'local', 'openhands' );
		$this->assertSame(
			array( 'local', 'openhands' ),
			array_keys(
				Renderers::all(
					array(
						'id'          => 4,
						'newsroom_id' => 7,
					)
				)
			)
		);
		$this->assertSame(
			array( 'avatar' ),
			array_keys(
				Renderers::all(
					array(
						'id'          => 5,
						'newsroom_id' => 7,
					)
				)
			)
		);
	}

	public function test_without_an_active_producer_the_website_choice_counts(): void {
		$this->producing( 7, false );
		$this->meta[ '7:' . Ways::NEWSROOM_META ] = array( 'avatar' );
		$show                                     = array( 'newsroom_id' => 7 );
		$this->assertSame( array(), Ways::chosen( $show ) );
		$this->assertSame( array( 'openhands', 'local', 'avatar' ), array_keys( Renderers::all( $show ) ) );
		$this->assertNotSame( '', Ways::hint( 7 ) );
		$this->assertSame( '', Ways::hint( 8 ), 'A newsroom without a choice needs no hint.' );
	}

	public function test_a_way_that_no_longer_exists_is_left_out(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . Ways::NEWSROOM_META ] = array( 'gone', 'local' );
		$this->assertSame( array( 'local' ), array_keys( Renderers::all( array( 'newsroom_id' => 7 ) ) ) );
	}

	public function test_this_server_costs_nothing_and_the_others_do(): void {
		$this->assertSame( Ways::FREE, Ways::cost( 'local' ) );
		$this->assertSame( Ways::PAID, Ways::cost( 'avatar' ) );
		$this->assertSame( Ways::PAID, Ways::cost( 'openhands' ) );
	}

	public function test_an_unknown_way_is_refused(): void {
		$this->producing( 7 );
		$saved = Ways::save_newsroom( 7, array( 'local', 'nope' ), true );
		$this->assertInstanceOf( WP_Error::class, $saved );
		$this->assertSame( 'anh_invalid', $saved->get_error_code() );
		$this->assertSame( array(), Ways::of_newsroom( 7 ) );
	}

	public function test_a_way_that_costs_money_needs_the_administration(): void {
		$this->producing( 7 );
		$this->assertTrue( Ways::save_newsroom( 7, array( 'local' ), false ), 'Abwählen darf jeder.' );
		$refused = Ways::save_newsroom( 7, array( 'local', 'avatar' ), false );
		$this->assertInstanceOf( WP_Error::class, $refused );
		$this->assertStringContainsString( 'administrator', $refused->get_error_message() );
		$this->assertTrue( Ways::save_newsroom( 7, array( 'local', 'avatar' ), true ) );
		$this->assertSame( array( 'local', 'avatar' ), Ways::of_newsroom( 7 ) );
	}

	public function test_a_paid_way_that_is_already_allowed_may_be_reordered_and_dropped(): void {
		$this->producing( 7 );
		$this->meta[ '7:' . Ways::NEWSROOM_META ] = array( 'avatar', 'local' );
		$this->assertTrue( Ways::save_newsroom( 7, array( 'local', 'avatar' ), false ), 'Umsortieren.' );
		$this->assertTrue( Ways::save_newsroom( 7, array( 'local' ), false ), 'Abwählen.' );
		$this->assertSame( array( 'local' ), Ways::of_newsroom( 7 ) );
	}

	public function test_a_reset_that_brings_a_paid_way_back_needs_the_administration(): void {
		$this->producing( 7 );
		$this->assertTrue( Ways::save_newsroom( 7, array( 'local' ), false ) );
		$refused = Ways::save_newsroom( 7, array(), false );
		$this->assertInstanceOf( WP_Error::class, $refused, 'Die Website erlaubt bezahlte Wege wieder.' );
		$this->assertSame( array( 'local' ), Ways::of_newsroom( 7 ) );
		$this->assertTrue( Ways::save_newsroom( 7, array(), true ) );
		$this->assertSame( array(), Ways::of_newsroom( 7 ) );
	}

	public function test_an_empty_list_removes_the_choice(): void {
		$this->producing( 7 );
		$this->assertTrue( Ways::save_newsroom( 7, array( 'local' ), false ) );
		$this->assertTrue( Ways::save_newsroom( 7, array(), true ) );
		$this->assertSame( array(), Ways::of_newsroom( 7 ) );
		$this->assertArrayNotHasKey( '7:' . Ways::NEWSROOM_META, $this->meta );
	}
}

/**
 * A renderer that does nothing and says whether it can.
 */
// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class WaysTestRenderer implements Renderer {

	/**
	 * Constructor.
	 *
	 * @param string $id     Id.
	 * @param bool   $ok     Whether it can take jobs.
	 * @param string $reason Why not.
	 */
	public function __construct( private readonly string $id, private readonly bool $ok = true, private readonly string $reason = '' ) {}

	public function id(): string {
		return $this->id;
	}

	public function available(): Availability {
		return new Availability( $this->ok, $this->reason );
	}

	public function submit( RenderJob $job ): string {
		throw new \LogicException( 'Not used.' );
	}

	public function poll( string $remote ): Status {
		throw new \LogicException( 'Not used.' );
	}

	public function fetch( string $remote ): Result {
		throw new \LogicException( 'Not used.' );
	}

	public function cancel( string $remote ): void {
		throw new \LogicException( 'Not used.' );
	}
}
