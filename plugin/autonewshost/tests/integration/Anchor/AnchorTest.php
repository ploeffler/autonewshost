<?php
/**
 * The assistant "Create anchor": from the description to the person, without paying twice.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- local test files.

use Autonewshost\Anchor\Draft;
use Autonewshost\Anchor\Module;
use Autonewshost\Anchor\Outfits;
use Autonewshost\Anchor\TestVideo;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Label;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\Importer;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Redaktion\Areas;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Local\Host;
use Autonewshost\Staff\Presenters;
use Autonewshost\Style\Store;
use Autonewshost\Style\Styles;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/AnchorAnswers.php';

class AnchorTest extends RestCase {

	use AnchorAnswers;

	private const MOTION = 'Warm smile, calm head movement, raises the eyebrows on emphasis';

	private string $draft = '';

	public function set_up(): void {
		parent::set_up();
		$this->connect_services();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
	}

	public function tear_down(): void {
		if ( '' !== $this->draft ) {
			$this->assertSame( array(), glob( get_temp_dir() . 'anh-a[nv][ca]*' ), 'A temporary file was left behind.' );
		}
		parent::tear_down();
	}

	// Helpers.

	private function ask( string $method, string $path = '', ?array $body = null, int $status = 200, array $files = array() ): array {
		$response = $this->call( $method, '/redaktion/anchor' . ( '' === $this->draft ? '' : '/' . $this->draft ) . $path, $body, $files );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return (array) $response->get_data();
	}

	private function start( array $input = array() ): array {
		$this->draft = '';
		$data        = $this->ask( 'POST', '', $input + array( 'newsroom_id' => '{home}' ) );
		$this->draft = $data['id'];
		return $data;
	}

	private function order( string $kind, int $template = 0, array $change = array(), int $status = 200 ): array {
		return $this->ask(
			'POST',
			'/bilder',
			$change + array(
				'id'       => wp_generate_uuid4(),
				'kind'     => $kind,
				'template' => $template,
				'usd'      => 0.04,
			),
			$status
		);
	}

	/** Lets the background work run. */
	private function work(): void {
		foreach ( Draft::get( $this->draft )['orders'] as $id => $order ) {
			for ( $i = 0; $i < 4; $i++ ) {
				ImageMaker::run( $id );
			}
		}
	}

	/** Orders a picture and returns its attachment. */
	private function made( string $kind, int $template = 0 ): int {
		$this->order( $kind, $template );
		$this->work();
		return $this->ask( 'GET' )['orders'][0]['image'];
	}

	private function cut( array $change = array(), int $status = 200 ): array {
		$orders = $this->ask( 'GET' )['orders'];
		return $this->ask(
			'POST',
			'/ausschnitt',
			$change + array(
				'order'  => end( $orders )['id'],
				'x'      => 0.5,
				'y'      => 0,
				'width'  => 0.5,
				'height' => 0.5,
			),
			$status
		);
	}

	/** A draft with a chosen picture, without fal. */
	private function with_picture(): array {
		$this->start();
		return $this->ask( 'POST', '/hochladen', array( 'confirmed' => true ), 200, self::picture() );
	}

	private function film( array $change = array(), int $status = 200 ): array {
		return $this->ask(
			'POST',
			'/video',
			$change + array(
				'id'  => wp_generate_uuid4(),
				'usd' => 0.5,
			),
			$status
		);
	}

	/** Costs of the avatar service: purpose and millionths of a US dollar. */
	private static function video_costs(): array {
		global $wpdb;
		$table = Schema::table( 'usage' );
		return array_map( static fn( array $row ): array => array( $row['purpose'], (int) $row['cost_micro'] ), $wpdb->get_results( "SELECT purpose, cost_micro FROM {$table} WHERE call_type = 'avatar' ORDER BY id", ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private static function color( int $attachment, float $x = 0.5, float $y = 0.5 ): array {
		$image = imagecreatefromstring( file_get_contents( get_attached_file( $attachment ) ) );
		$rgb   = imagecolorsforindex( $image, imagecolorat( $image, (int) ( $x * ( imagesx( $image ) - 1 ) ), (int) ( $y * ( imagesy( $image ) - 1 ) ) ) );
		return array( $rgb['red'], $rgb['green'], $rgb['blue'] );
	}

	private static function video_files(): array {
		return (array) glob( wp_upload_dir()['basedir'] . '/' . TestVideo::FOLDER . '/*.mp4' );
	}

	// From the description to the person.

	public function test_from_the_description_to_the_person(): void {
		Store::publish(
			array(
				'name'    => 'Blue TV',
				'imagery' => 'Clear lines',
				'bans'    => 'neon',
			) + Store::defaults()
		);
		$start = $this->start();
		$this->assertStringContainsString( '4 equal panels', $start['prompts']['overview']['text'] );
		$draft = $this->ask(
			'POST',
			'',
			array(
				'fields' => array(
					'name'     => 'Nora Fiktiv',
					'age'      => 'in their 40s',
					'hair'     => 'short dark hair',
					'clothing' => 'a navy blazer over a white shirt',
				),
			)
		);
		$text  = $draft['prompts']['overview']['text'];
		foreach ( array( 'fictional news anchor, in their 40s, short dark hair', 'navy blazer over a white shirt, small black lapel microphone', 'two rows of two', 'No text, no numbers' ) as $part ) {
			$this->assertStringContainsString( $part, $text );
		}
		$this->assertStringContainsString( 'Blue TV', $draft['prompts']['overview']['full'] );
		$this->assertStringEndsWith( 'Not resembling any real person.', $draft['prompts']['overview']['full'] );
		$this->assertStringNotContainsString( 'microphone', $this->ask( 'POST', '', array( 'fields' => array( 'clothing' => 'a grey sweater' ) ) )['prompts']['overview']['text'] );

		$this->assertSame( 0.04, $this->ask( 'POST', '/preis', array( 'kind' => 'overview' ) )['usd'] );
		$this->assertSame( array(), $this->orders );
		$overview = $this->made( 'overview' );
		$this->assertCount( 1, $this->orders );
		$this->assertSame( '16:9', $this->orders[0]['aspect_ratio'] );
		$style = get_post_meta( $overview, ImageMaker::STYLE, true );
		$this->assertSame( $this->orders[0]['prompt'], $style['text'] );
		$this->assertSame( Store::active_version(), $style['style_version'] );
		$this->ask( 'POST', '', array( 'picture' => $overview ), 400 );

		// The second proposal is green.
		$cut = $this->cut();
		$this->assertSame( array( 0, 200, 0 ), self::color( $cut['picture'] ) );
		$this->assertSame( 'cut', $cut['pictures'][0]['kind'] );
		$this->assertSame( 'generated', get_post_meta( $cut['picture'], Importer::META, true )['kind'] );
		$portrait = $this->made( 'portrait', $cut['picture'] );
		$this->assertStringStartsWith( 'data:image/png;base64,', $this->orders[1]['image_urls'][0] );
		$this->assertStringContainsString( 'same face', $this->orders[1]['prompt'] );
		$this->ask( 'POST', '', array( 'picture' => $portrait ) );

		$this->ask( 'POST', '', array( 'fields' => array( 'outfit' => 'a dark green dress' ) ) );
		$outfit = $this->made( 'outfit', $portrait );
		$this->assertStringContainsString( 'outfit to a dark green dress. Keep everything else', $this->orders[2]['prompt'] );
		$this->assertStringNotContainsString( 'Clear lines', $this->orders[2]['prompt'], 'Only the clothes change.' );
		$this->assertSame( array( 40000, 40000, 40000 ), self::costs() );

		$draft = $this->ask(
			'POST',
			'',
			array(
				'shows'         => array( $this->ids['show'] => $outfit ),
				'motion_prompt' => self::MOTION,
				'voice'         => 'de_DE-thorsten-medium',
			)
		);
		$this->assertTrue( $draft['sample'] );
		$this->assertSame( 'audio/wav', $this->ask( 'POST', '/hoerprobe' )['type'] );
		$this->film();
		TestVideo::run( $this->draft );
		$this->assertSame( array( 'done', true ), array_values( array_intersect_key( $this->ask( 'GET' )['video'], array_flip( array( 'state', 'current' ) ) ) ) );

		$staff = count( Repository::staff( $this->ids['home'], null, false ) );
		$saved = $this->ask( 'POST', '/uebernehmen' )['member_id'];
		$this->assertCount( $staff + 1, Repository::staff( $this->ids['home'], null, false ) );
		$member = Repository::member( $saved );
		$this->assertSame( array( 'Nora Fiktiv', 'presenter', 'de_DE-thorsten-medium', array( $portrait, $outfit ) ), array( $member->name, $member->role, $member->voice, $member->images ) );
		$this->assertSame( self::MOTION, get_post_meta( $saved, 'anh_motion_prompt', true ) );
		$this->assertSame( 'picture', Looks::get( $saved )['look'] );
		$this->assertSame( 'in their 40s, short dark hair, a grey sweater', Presenters::appearance( $saved ) );
		$this->assertSame( array( $this->ids['show'] => $outfit ), Outfits::of( $saved ) );
		$this->assertSame( array(), self::video_files() );
		$this->ask( 'POST', '/uebernehmen', null, 404 );
		$this->assertCount( $staff + 1, Repository::staff( $this->ids['home'], null, false ) );
	}

	public function test_an_existing_person_changes_only_with_the_last_click(): void {
		$member = $this->ids['member'];
		Repository::save_motion_prompt( $member, 'Old motion' );
		$before = array( Repository::member( $member ), get_post_meta( $member ) );
		$this->start( array( 'member_id' => $member ) );
		$first = $this->ask( 'POST', '/hochladen', array( 'confirmed' => true ), 200, self::picture() );
		$this->assertSame( array( 'Geheim Presenter', 'Old motion', 'anna' ), array( $first['member']['name'], $first['motion_prompt'], $first['voice'] ) );
		$this->ask(
			'POST',
			'',
			array(
				'motion_prompt' => self::MOTION,
				'voice'         => 'berta',
			)
		);
		$id = $this->draft;
		$this->assertEquals( $before, array( Repository::member( $member ), get_post_meta( $member ) ) );
		$this->assertSame( $id, $this->start( array( 'member_id' => $member ) )['id'], 'The same draft goes on.' );

		$this->assertSame( $member, $this->ask( 'POST', '/uebernehmen' )['member_id'] );
		$after = Repository::member( $member );
		$this->assertSame( array( 'berta', array( $first['picture'] ), array( 'Evening' ) ), array( $after->voice, $after->images, $after->duties ) );
		$this->assertSame( self::MOTION, Repository::motion_prompt( $member ) );
	}

	public function test_cut_out_views_become_the_digital_figure(): void {
		$picture = $this->with_picture()['picture'];
		$this->made( 'views', $picture );
		$draft = $this->cut( array( 'role' => 'side' ) );
		$side  = $draft['figure']->side;
		$this->assertGreaterThan( 0, $side );
		$this->assertSame( $picture, $draft['picture'], 'The start picture stays.' );
		$this->ask(
			'POST',
			'',
			array(
				'fields' => array( 'name' => 'Nora Fiktiv' ),
				'voice'  => 'de_DE-thorsten-medium',
			)
		);
		$saved = $this->ask( 'POST', '/uebernehmen' )['member_id'];
		$this->assertSame( array( 'side' => $side ), Figure::of( $saved ) );
		$this->assertContains( $side, Repository::member( $saved )->images );
		$this->assertSame( $picture, Repository::member( $saved )->images[0] );
	}

	public function test_without_fal_own_picture_and_voice_remain(): void {
		ImageMaker::save_limits( '', '' );
		foreach ( Autonewshost\Newsdesk\Connections\Repository::all() as $connection ) {
			Autonewshost\Newsdesk\Connections\Repository::delete( $connection->id );
		}
		$this->start();
		$this->ask( 'POST', '/hochladen', array(), 400, self::picture() );
		$this->ask( 'POST', '/hochladen', array( 'confirmed' => true ), 400, self::picture( 'a.png', 'No picture at all, only text.' ) );
		$draft = $this->ask( 'POST', '/hochladen', array( 'confirmed' => true ), 200, self::picture() );
		$this->assertFalse( $draft['connected'] );
		$this->ask( 'POST', '/preis', array( 'kind' => 'outfit', 'template' => $draft['picture'] ), 400 ); // phpcs:ignore WordPress.Arrays
		$this->assertNotSame( '', $this->ask( 'POST', '/preis', array( 'kind' => 'video' ) )['refusal'] );
		$this->ask( 'POST', '/uebernehmen', null, 400 ); // No name.
		$this->ask( 'POST', '', array( 'fields' => array( 'name' => 'Nora' ) ) );
		$this->assertSame( array( $draft['picture'] ), Repository::member( $this->ask( 'POST', '/uebernehmen' )['member_id'] )->images );
		$this->assertSame( array(), $this->orders );
	}

	// Going on after a break.

	public function test_nothing_is_paid_twice_after_a_break(): void {
		$this->start();
		$id    = wp_generate_uuid4();
		$order = array( 'id' => $id );
		$this->order( 'overview', 0, $order );
		$this->assertTrue( $this->order( 'overview', 0, $order )['orders'][0]['open'], 'The answer was lost and the click repeated.' );
		$this->order( 'overview', 0, array(), 400 ); // Another number while the first is open.
		$this->assertCount( 1, $this->ask( 'GET' )['orders'] );
		$this->work();
		$this->order( 'overview', 0, $order );
		$this->assertCount( 1, $this->orders );
		$this->assertSame( $this->draft, $this->call( 'GET', '/redaktion/anchor?newsroom={home}' )->get_data()[0]['id'] );

		// The order is forgotten after two weeks, its picture is not.
		$draft                           = Draft::get( $this->draft );
		$draft['orders'][ $id ]['image'] = 0;
		update_option( Draft::PREFIX . $this->draft, $draft );
		delete_option( 'anh_fal_job_' . $id );
		$image = $this->ask( 'GET' )['orders'][0]['image'];
		$this->assertGreaterThan( 0, $image );

		// An order that never left the site is forgotten.
		$draft                                  = Draft::get( $this->draft );
		$draft['orders'][ wp_generate_uuid4() ] = array( 'image' => 0, 'at' => time() - 600 ) + $draft['orders'][ $id ]; // phpcs:ignore WordPress.Arrays
		update_option( Draft::PREFIX . $this->draft, $draft );
		$this->assertCount( 1, $this->ask( 'GET' )['orders'] );

		$cut = $this->cut();
		$this->order( 'portrait', $cut['picture'], array( 'id' => '11111111-2222-4333-8444-555555555555' ) );
		$this->order( 'portrait', $cut['picture'], array( 'id' => '11111111-2222-4333-8444-555555555555' ) );
		$this->work();
		$this->assertSame( array( 40000, 40000 ), self::costs() );

		$film = array( 'id' => wp_generate_uuid4() );
		$this->film( $film );
		$this->film( $film );
		$this->film( array(), 400 );
		$this->ask( 'POST', '/uebernehmen', null, 400 );
		TestVideo::run( $this->draft );
		$this->film( $film );
		TestVideo::run( $this->draft );
		$this->assertCount( 1, self::video_costs() );
		$this->assertCount( 3, $this->orders );
	}

	public function test_an_unclear_order_counts_as_paid_and_is_not_repeated(): void {
		$this->start();
		$this->answers = array( 'queue.fal.run' => new WP_Error( 'http', 'Connection lost' ) ) + $this->answers;
		$this->order( 'overview' );
		$this->work();
		$order = $this->ask( 'GET' )['orders'][0];
		$this->assertSame( array( 'unclear', false, 0 ), array( $order['state'], $order['open'], $order['image'] ) );
		$this->work();
		$this->assertCount( 1, $this->orders );
		$this->assertSame( array( 40000 ), self::costs() );
	}

	public function test_a_picture_that_could_not_be_stored_is_fetched_free_of_charge(): void {
		$this->start();
		$picture                        = $this->answers['files/new.png'];
		$this->answers['files/new.png'] = array( 500, '' );
		$this->order( 'overview' );
		$this->work();
		$order = $this->ask( 'GET' )['orders'][0];
		$this->assertTrue( $order['again'] );
		$this->answers['files/new.png'] = $picture;
		$this->ask( 'POST', '/bilder/' . $order['id'] );
		$this->ask( 'POST', '/bilder/' . wp_generate_uuid4(), null, 404 );
		$this->work();
		$this->assertGreaterThan( 0, $this->ask( 'GET' )['orders'][0]['image'] );
		$this->assertCount( 1, $this->orders );
	}

	// The part of the overview.

	public function test_the_part_can_be_moved_and_stays_in_the_picture(): void {
		$this->start();
		$this->made( 'overview' );
		// Moved: half in the first and half in the second proposal.
		$moved = $this->cut( array( 'x' => 0.25 ) )['picture'];
		$this->assertSame( array( array( 200, 0, 0 ), array( 0, 200, 0 ) ), array( self::color( $moved, 0.1 ), self::color( $moved, 0.9 ) ) );
		// Beyond the edge it is moved back: the fourth proposal is yellow.
		$edge = $this->cut( array( 'x' => 0.9, 'y' => 7 ) )['picture']; // phpcs:ignore WordPress.Arrays
		$this->assertSame( array( 200, 200, 0 ), self::color( $edge, 0.01, 0.01 ) );
		$this->assertSame( array( 200, 120 ), array( wp_get_attachment_metadata( $edge )['width'], wp_get_attachment_metadata( $edge )['height'] ) );
		$this->assertSame( array( 200, 0, 0 ), self::color( $this->cut( array( 'x' => -3 ) )['picture'], 0.99, 0.99 ) );
		$this->cut( array( 'width' => 0, 'height' => 0 ), 400 ); // phpcs:ignore WordPress.Arrays
		$this->cut( array( 'x' => 'left' ), 400 );
		$this->cut( array( 'order' => wp_generate_uuid4() ), 400 );
	}

	public function test_three_proposals_stand_side_by_side(): void {
		$this->start();
		$draft = $this->ask( 'POST', '', array( 'fields' => array( 'panels' => '3', 'format' => 'portrait' ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertStringContainsString( '3 equal panels', $draft['prompts']['overview']['text'] );
		$this->order( 'overview' );
		$this->work();
		$this->assertSame( '16:9', $this->orders[0]['aspect_ratio'] );
		$this->assertSame( array( 3, 1 ), $this->ask( 'GET' )['orders'][0]['grid'] );
		$this->order( 'portrait', $this->cut()['picture'] );
		$this->work();
		$this->assertSame( '9:16', $this->orders[1]['aspect_ratio'] );
		$this->ask( 'POST', '', array( 'fields' => array( 'panels' => '9' ) ), 400 );
	}

	// Prices and limits.

	public function test_limits_and_prices_of_pictures(): void {
		$this->start();
		ImageMaker::save_limits( '', '' );
		$this->assertStringContainsString( 'limit first', $this->ask( 'POST', '/preis', array( 'kind' => 'overview' ) )['refusal'] );
		$this->order( 'overview', 0, array(), 400 );
		ImageMaker::save_limits( '0.03', '1' );
		$this->order( 'overview', 0, array(), 400 );
		ImageMaker::save_limits( '1', '1' );
		$this->order( 'overview', 0, array( 'usd' => 0.03 ), 400 );
		$this->answers['pricing/estimate'] = array( 200, array( 'status' => 'partial' ) );
		$this->assertNull( $this->ask( 'POST', '/preis', array( 'kind' => 'overview' ) )['usd'] );
		$this->order( 'overview', 0, array(), 400 );
		$this->assertSame( array(), $this->ask( 'GET' )['orders'], 'A refused order leaves nothing behind.' );
		unset( $this->answers['pricing/estimate'] );
		$this->order( 'portrait', $this->ids['post'], array(), 400 );
		$this->assertSame( array(), $this->orders );

		$this->answers = array( 'queue.fal.run' => array( 422, array( 'detail' => 'Not allowed' ) ) ) + $this->answers;
		$this->order( 'overview' );
		$this->work();
		$this->assertSame( 'failed', $this->ask( 'GET' )['orders'][0]['state'] );
		$this->assertSame( array(), self::costs() );
	}

	// Prompts and names.

	public function test_prompts_can_be_changed_but_name_nobody(): void {
		$this->start();
		$own = 'A fictional person in front of a map.';
		$this->assertTrue( $this->ask( 'POST', '', array( 'prompts' => array( 'overview' => $own ) ) )['prompts']['overview']['own'] );
		$this->order( 'overview' );
		$this->work();
		$this->assertStringStartsWith( $own, $this->orders[0]['prompt'] );
		$this->assertStringEndsWith( 'Not resembling any real person.', $this->orders[0]['prompt'] );
		$built = $this->ask( 'POST', '', array( 'prompts' => array( 'overview' => '' ) ) )['prompts']['overview'];
		$this->assertFalse( $built['own'] );
		$this->assertFalse( $this->ask( 'POST', '', array( 'prompts' => array( 'overview' => $built['text'] ) ) )['prompts']['overview']['own'] );
		foreach ( array(
			array( 'fields' => array( 'looks' => 'sieht aus wie Max Mustermann' ) ),
			array( 'fields' => array( 'hair' => 'hair in the style of Jane Example' ) ),
			array( 'prompts' => array( 'overview' => 'An anchor who looks like Jane Example' ) ),
			array( 'motion_prompt' => 'Smiles like Jane Example' ),
			array( 'appearance' => 'Doppelgänger von Max Mustermann' ),
			array( 'motion_prompt' => str_repeat( 'a', 601 ) ),
			array( 'fields' => array( 'age' => str_repeat( 'a', 201 ) ) ),
			array( 'text' => 'Zu kurz.' ),
		) as $wrong ) {
			$this->ask( 'POST', '', $wrong, 400 );
		}
		$this->ask( 'POST', '', array( 'motion_prompt' => str_repeat( 'a', 600 ) ) );
	}

	// The test video.

	public function test_the_test_video_uses_the_motion_prompt_and_carries_the_disclosure(): void {
		$this->with_picture();
		$this->ask( 'POST', '', array( 'motion_prompt' => self::MOTION ) );
		$price = $this->ask( 'POST', '/preis', array( 'kind' => 'video' ) );
		$this->assertSame( array( 0.5, '' ), array( $price['usd'], $price['refusal'] ) );
		$this->assertSame( array(), $this->orders );
		$this->film();
		$this->ask( 'GET', '/video', null, 404 );
		TestVideo::run( $this->draft );
		$prompt = $this->orders[0]['motion_prompt'];
		$this->assertStringContainsString( self::MOTION . '. Static locked-off camera', $prompt );
		$this->assertStringContainsString( 'lip sync', $prompt );
		$this->assertStringNotContainsString( 'trustworthy', $prompt );

		// Less than the highest price, because the sound is short; it counts for the avatar service.
		$costs = self::video_costs();
		$this->assertCount( 1, $costs );
		$this->assertSame( TestVideo::PURPOSE, $costs[0][0] );
		$this->assertLessThan( 500000, $costs[0][1] );
		$this->assertSame( $costs[0][1], AvatarRenderer::spent() );
		$this->assertEqualsWithDelta( $costs[0][1] / 1000000, Autonewshost\Newsdesk\Connections\Usage::today( Config::borrowed() )['usd'], 0.000001 );

		$this->assertSame( array( 'episode' => 'queue' ), $this->ask( 'GET' )['video']['via'], 'This server speaks: only the video is ordered.' );
		$video = $this->ask( 'GET', '/video' );
		$bytes = base64_decode( $video['data'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$label = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		$this->assertStringContainsString( "\n" . $label['overlay'] . "\n", $bytes );
		$this->assertStringContainsString( 'anh_ai_generated=true', $bytes );

		// Closed to visitors, without a trace in the media library or in public answers.
		$files = self::video_files();
		$this->assertCount( 1, $files );
		$this->assertFileExists( dirname( $files[0] ) . '/.htaccess' );
		$this->assertStringNotContainsString( basename( $files[0] ), (string) wp_json_encode( $this->ask( 'GET' ) ) );

		$this->assertFalse( $this->ask( 'POST', '', array( 'motion_prompt' => 'Serious' ) )['video']['current'] );
		$this->ask( 'DELETE' );
		$this->assertSame( array(), self::video_files() );
		$this->ask( 'GET', '', null, 404 );
	}

	public function test_the_disclosure_can_be_seen_in_the_test_video(): void {
		if ( ! self::real_ffmpeg() ) {
			$this->markTestSkipped( 'ffmpeg with drawtext is not installed.' );
		}
		$this->with_picture();
		$this->film();
		TestVideo::run( $this->draft );
		$video = $this->ask( 'GET', '/video' );
		$file  = get_temp_dir() . 'probe-' . wp_generate_password( 8, false ) . '.mp4';
		file_put_contents( $file, base64_decode( $video['data'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->assertStringContainsString( 'anh_ai_generated=true', (string) shell_exec( 'ffprobe -v error -show_entries format_tags -of default=nw=1 ' . escapeshellarg( $file ) ) );
		// The picture is black; only the disclosure in the corner is bright.
		$frame = (string) shell_exec( escapeshellarg( ( new Host() )->ffmpeg() ) . ' -loglevel error -i ' . escapeshellarg( $file ) . ' -frames:v 1 -vf crop=iw/2:ih/6:iw/2:ih*5/6 -f rawvideo -pix_fmt gray -' );
		$this->assertGreaterThan( 200, max( array_map( 'ord', str_split( $frame ) ) ) );
		unlink( $file );
	}

	public function test_without_ffmpeg_here_a_sandbox_labels_the_test_video(): void {
		require_once dirname( __DIR__ ) . '/Render/LocalSandboxDriver.php';
		if ( ! self::real_ffmpeg() || ! LocalSandboxDriver::possible() ) {
			$this->markTestSkipped( 'ffmpeg, python3 or GD is missing.' );
		}
		add_filter( 'anh_ffmpeg_path', '__return_empty_string', 20 );
		$this->with_picture();
		$price = $this->ask( 'POST', '/preis', array( 'kind' => 'video' ) );
		$this->assertNull( $price['usd'] );
		$this->assertStringContainsString( 'sandbox', $price['refusal'] );

		$box = new LocalSandboxDriver();
		add_filter( 'anh_sandbox_drivers', static fn(): array => array( $box ) );
		$price = $this->ask( 'POST', '/preis', array( 'kind' => 'video' ) );
		$this->assertSame( array( 0.9, '' ), array( $price['usd'], $price['refusal'] ) );
		$this->assertStringContainsString( 'untested', $price['note'] );
		$this->film( array(), 400 );
		$this->film( array( 'usd' => 0.9 ) );
		TestVideo::run( $this->draft );
		$this->assertSame( 'running', $this->ask( 'GET' )['video']['state'] );
		TestVideo::run( $this->draft );
		$this->assertSame( 'done', $this->ask( 'GET' )['video']['state'], (string) $this->ask( 'GET' )['video']['error'] );

		$bytes = base64_decode( $this->ask( 'GET', '/video' )['data'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->assertStringContainsString( 'anh_ai_generated', $bytes );
		$this->assertCount( 1, $this->orders );
		$this->assertSame( TestVideo::PURPOSE, $box->sessions['s1']['task']->purpose );
		$this->assertTrue( $box->sessions['s1']['removed'] );
		array_map( 'unlink', array_filter( $box->results, 'is_file' ) );
	}

	public function test_limits_and_prices_of_the_test_video(): void {
		$this->with_picture();
		$this->film_with( 0.49 );
		$this->assertStringContainsString( 'daily limit', $this->ask( 'POST', '/preis', array( 'kind' => 'video' ) )['refusal'] );
		$this->film( array(), 400 );
		$this->film_with( 5.0, 3.1 );
		$this->assertStringContainsString( 'price has changed', $this->film( array(), 400 )['message'] );
		$this->film_with( 5.0, 0.0 );
		$this->assertNull( $this->ask( 'POST', '/preis', array( 'kind' => 'video' ) )['usd'] );
		$this->film( array(), 400 );

		// The price rises after the click: the sound is free, the video is not ordered.
		$this->film_with( 100.0 );
		$this->film();
		$this->film_with( 100.0, 60.0 );
		TestVideo::run( $this->draft );
		$video = $this->ask( 'GET' )['video'];
		$this->assertSame( array( 'failed', false ), array( $video['state'], $video['again'] ) );
		$this->assertSame( array(), $this->orders );
		$this->assertSame( array(), self::video_costs() );
	}

	public function test_a_finished_video_that_does_not_arrive_is_fetched_again(): void {
		$this->with_picture();
		$film                         = $this->answers['files/v.mp4'];
		$this->answers['files/v.mp4'] = array( 500, '' );
		$this->film();
		for ( $i = 0; $i < 4; $i++ ) {
			TestVideo::run( $this->draft );
		}
		$this->assertTrue( $this->ask( 'GET' )['video']['again'] );
		$this->answers['files/v.mp4'] = $film;
		$this->ask( 'POST', '/video', array( 'again' => true ) );
		TestVideo::run( $this->draft );
		$this->assertSame( 'done', $this->ask( 'GET' )['video']['state'] );
		$this->assertCount( 1, $this->orders );
		$this->assertCount( 1, self::video_costs() );
	}

	public function test_an_interrupted_or_refused_video_is_not_sent_again(): void {
		$this->with_picture();
		$this->answers = array( 'heygen/avatar-6' => new WP_Error( 'http', 'Lost with fal-secret-123:abcdef' ) ) + $this->answers;
		$this->film();
		TestVideo::run( $this->draft );
		TestVideo::run( $this->draft );
		$video = $this->ask( 'GET' )['video'];
		$this->assertSame( 'failed', $video['state'] );
		$this->assertStringNotContainsString( 'fal-secret', $video['error'] );
		$this->assertGreaterThan( 0, $video['usd'] );
		$this->assertCount( 1, self::video_costs() );
		$this->assertCount( 1, $this->orders );
	}

	/** The result of an order that a content check has refused. */
	private static function flagged( array $categories ): array {
		return array(
			422,
			array(
				'detail' => array(
					array(
						'loc'        => array( 'body' ),
						'msg'        => 'The content could not be processed because it contained material flagged by a content checker.',
						'type'       => 'content_policy_violation',
						'categories' => $categories,
					),
				),
			),
		);
	}

	public function test_a_video_refused_by_the_content_check_is_final_and_said_plainly(): void {
		$this->with_picture();
		$this->answers['x/requests/video'] = self::flagged( array( 'model_moderated' ) );
		$this->film();
		TestVideo::run( $this->draft );
		$video = $this->ask( 'GET' )['video'];
		$this->assertSame( array( 'failed', false, true, true ), array( $video['state'], $video['again'], $video['refused'], $video['unchanged'] ) );
		$this->assertStringContainsString( 'HeyGen Avatar 6 Turbo refused the order at its content check. It gives no reason.', $video['error'] );
		$this->assertStringContainsString( 'Request number at fal: video', $video['error'] );
		$this->assertGreaterThan( 0, $video['usd'] );
		$asked = count( $this->requests );
		TestVideo::run( $this->draft );
		$this->assertCount( $asked, $this->requests );
		$this->assertCount( 1, $this->orders );
		$this->assertArrayNotHasKey( 'enable_safety_checker', $this->orders[0] );
		$this->assertCount( 1, self::video_costs() );
		$this->ask( 'POST', '/video', array( 'again' => true ), 400 );
	}

	public function test_a_refusal_that_is_not_of_the_model_names_fal_and_its_reasons(): void {
		$this->with_picture();
		$this->answers['x/requests/video']        = self::flagged( array( 'violence' ) );
		$this->answers['x/requests/video/status'] = array(
			200,
			array(
				'status' => 'COMPLETED',
				'error'  => 'Unexpected status code: 422',
			),
		);
		$this->film();
		TestVideo::run( $this->draft );
		$video = $this->ask( 'GET' )['video'];
		$this->assertSame( array( 'failed', false, true ), array( $video['state'], $video['again'], $video['refused'] ) );
		$this->assertStringContainsString( 'fal.ai refused the order at its content check. Reason given: violence.', $video['error'] );
	}

	public function test_a_discarded_draft_stops_its_video(): void {
		$this->with_picture();
		$this->answers['x/requests/video/status'] = array( 200, array( 'status' => 'IN_PROGRESS' ) );
		$this->film();
		TestVideo::run( $this->draft );
		$this->assertSame( 'running', $this->ask( 'GET' )['video']['state'] );
		$this->ask( 'DELETE' );
		TestVideo::run( $this->draft );
		$this->assertContains( 'PUT https://queue.fal.run/x/requests/video/cancel', $this->requests );
		$this->assertFalse( get_option( TestVideo::PREFIX . $this->draft ) );
	}

	public function test_the_voice_of_the_service_belongs_to_the_administration(): void {
		add_filter( 'anh_piper_path', '__return_empty_string', 20 );
		$this->with_picture();
		$this->assertStringContainsString( 'cannot speak', $this->ask( 'POST', '/preis', array( 'kind' => 'video' ) )['refusal'] );
		$this->assertNull( $this->ask( 'GET' )['service']['voices'] );
		$this->ask( 'POST', '', array( 'service_voice' => 'Calm_Woman' ), 400 );
		self::login( 'administrator' );
		$this->ask( 'POST', '', array( 'service_voice' => 'Nobody' ), 400 );
		$draft = $this->ask( 'POST', '', array( 'service_voice' => 'Calm_Woman', 'fields' => array( 'name' => 'Nora' ) ) ); // phpcs:ignore WordPress.Arrays
		$price = $this->ask( 'POST', '/preis', array( 'kind' => 'video' ) );
		$this->assertEqualsWithDelta( 0.5 + mb_strlen( $draft['text'] ) * 0.0001, $price['usd'], 0.000001 );
		$this->assertSame( array(), Config::all()['voices'] );
		$member = $this->ask( 'POST', '/uebernehmen' )['member_id'];
		$this->assertSame( array( $member => 'Calm_Woman' ), Config::all()['voices'] );
		$this->assertSame( 5.0, Config::all()['max_day_usd'] );
	}

	public function test_settings_and_switch_of_the_voice_count_in_the_test_video_and_survive_the_assistant(): void {
		$settings = array(
			'speed'   => 0.5,
			'pitch'   => -4,
			'emotion' => 'happy',
		);
		$member   = $this->ids['member'];
		$prefer   = array( $member => $settings + array( 'prefer' => true ) );
		$store    = static fn( array $settings ) => Config::save_use( true, 'fal', 5.0, 0.0, array( 'voice_settings' => $settings ) );
		$price    = fn(): array => $this->ask( 'POST', '/preis', array( 'kind' => 'video' ) );
		self::login( 'administrator' );
		$this->start( array( 'member_id' => $member ) );
		$this->ask( 'POST', '/hochladen', array( 'confirmed' => true ), 200, self::picture() );
		$this->assertSame( 0.5, $price()['usd'], 'This server speaks.' );
		$store( $prefer );
		$this->assertSame( 0.5, $price()['usd'], 'Without a voice of the service this server speaks.' );
		$text = $this->ask( 'POST', '', array( 'service_voice' => 'Calm_Woman' ) )['text'];
		$this->assertEqualsWithDelta( 1.0 + mb_strlen( $text ) * 0.0001, $price()['usd'], 0.000001, 'Half the speed, twice the length.' );

		$base                                    = 'https://queue.fal.run/x/requests/speech';
		$this->answers['fal-ai/minimax/speech']  = array(
			200,
			array(
				'status_url'   => "$base/status",
				'response_url' => $base,
				'cancel_url'   => "$base/cancel",
			),
		);
		$this->answers['requests/speech/status'] = array(
			200,
			array(
				'status' => 'COMPLETED',
				'error'  => 'no voice today',
			),
		);
		$this->film( array( 'usd' => 1.1 ) );
		TestVideo::run( $this->draft );
		$this->assertEquals( array( 'voice_id' => 'Calm_Woman' ) + $settings, $this->orders[0]['voice_setting'] );
		$this->assertCount( 1, self::video_costs() );
		$this->assertTrue( $this->ask( 'GET' )['video']['current'] );
		$this->assertSame( array( 'speech' => 'queue' ), $this->ask( 'GET' )['video']['via'] );
		TestVideo::run( $this->draft );
		$this->assertCount( 1, $this->orders, 'No video without a sound, and no other voice.' );
		$store( array( $member => array( 'prefer' => true ) ) );
		$this->assertFalse( $this->ask( 'GET' )['video']['current'], 'The person has another voice now.' );

		$store( $prefer );
		$this->assertSame( $member, $this->ask( 'POST', '/uebernehmen' )['member_id'] );
		$this->assertSame( $prefer, Config::all()['voice_settings'] );
		$this->assertSame( 'Calm_Woman', Config::all()['voices'][ $member ] );
	}

	// Rights.

	public function test_nobody_else_gets_near_a_draft(): void {
		$this->with_picture();
		foreach ( array( array( 'anh_editor_in_chief', $this->ids['general'] ), array( 'anh_observer', $this->ids['home'] ) ) as list( $role, $newsroom ) ) {
			self::login( $role, $newsroom );
			foreach ( array( array( 'GET', '' ), array( 'POST', '' ), array( 'DELETE', '' ), array( 'POST', '/bilder' ), array( 'POST', '/video' ), array( 'GET', '/video' ), array( 'POST', '/uebernehmen' ) ) as list( $method, $path ) ) {
				$this->ask( $method, $path, null, 403 );
			}
		}
		$this->draft = '';
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->ask( 'POST', '', array( 'member_id' => '{member}' ), 403 );
		$this->ask( 'POST', '', array( 'newsroom_id' => '{home}' ), 403 );
	}

	public function test_shows_and_pictures_must_belong_to_the_person(): void {
		$picture = $this->with_picture()['picture'];
		$foreign = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->ask( 'POST', '', array( 'picture' => $foreign ), 400 );
		$this->ask( 'POST', '', array( 'shows' => array( $this->ids['show'] => $foreign ) ), 400 );
		$this->ask( 'POST', '', array( 'shows' => array( $this->ids['other'] => $picture ) ), 400 );
	}

	public function test_the_area_is_for_those_who_manage_staff(): void {
		Module::register();
		$this->assertArrayHasKey( Module::AREA, Areas::of_user( self::login( 'anh_editor_in_chief', $this->ids['home'] ) ) );
		$this->assertArrayNotHasKey( Module::AREA, Areas::of_user( self::login( 'anh_observer', $this->ids['home'] ) ) );
	}

	// The visual style of the person.

	/** The four texts as they were before there were visual styles. */
	private const DESK  = 'Medium close-up portrait of a fictional news anchor, in their 40s. Wearing a grey sweater. Sitting at a modern news desk in a neutral blue newsroom, the background softly out of focus. Friendly, confident expression, mouth closed, looking directly into the camera, face fully visible and evenly lit. ';
	private const PHOTO = self::DESK . 'Soft studio broadcast lighting, 85mm lens, photorealistic, sharp focus. No text, no logos, no other people.';
	private const PLAIN = array(
		'overview' => 'One image divided into 4 equal panels in a clean grid with thin plain borders, two rows of two. Each panel shows a different proposal, a different person with: 1) a narrow face with fine features; 2) a round face with soft features; 3) an angular face with strong eyebrows; 4) an oval face with freckles. Same camera height and framing in every panel. No text, no numbers, no logos. In every panel: ' . self::PHOTO,
		'portrait' => 'Use the person in the attached picture: same face, facial features, hair and clothing. Make one new, complete picture of this person alone, without borders or panels. ' . self::PHOTO,
		'outfit'   => 'Change only this person\'s outfit to a dark blue blazer over a white shirt. Keep the lapel microphone if there is one. Keep everything else exactly as in the source photo: same face, facial features, hair, expression, gaze into the camera, pose, desk, background, framing and lighting. Photorealistic.',
		'lora'     => self::PHOTO,
		'views'    => 'One image divided into 3 equal panels side by side in one row with thin plain borders. Every panel shows exactly the same person as in the attached picture: same face, hair, clothes, build and visual style. 1) head and shoulders from the front; 2) head and shoulders from the side, in profile; 3) the whole figure standing, from head to feet, facing the camera. Plain neutral background, the same light in every panel, mouth closed. No text, no numbers, no logos, no other people.',
	);

	/** Whole prompts of the open draft by kind. */
	private function prompts( array $input = array() ): array {
		return array_column( array_map( null, array_keys( self::PLAIN ), array_column( $this->ask( 'POST', '', $input )['prompts'], 'full' ) ), 1, 0 );
	}

	public function test_without_a_style_every_prompt_is_the_one_from_before(): void {
		$this->start();
		$draft = $this->ask(
			'POST',
			'',
			array(
				'fields' => array(
					'age'      => 'in their 40s',
					'clothing' => 'a grey sweater',
				),
			)
		);
		$this->assertSame( self::PLAIN, array_map( static fn( array $prompt ): string => $prompt['text'], $draft['prompts'] ) );
		foreach ( $draft['prompts'] as $kind => $prompt ) {
			$this->assertStringStartsWith( self::PLAIN[ $kind ] . "\n", $prompt['full'] . "\n" );
			$this->assertStringNotContainsString( 'Visual style', $prompt['full'] );
		}
		$this->assertSame( array( '', '' ), array( $draft['style'], $draft['style_text'] ) );
		// Choosing one and taking it back leaves no trace.
		$this->ask( 'POST', '', array( 'style' => 'flat-graphic' ) );
		$this->assertSame( $draft['prompts'], $this->ask( 'POST', '', array( 'style' => '' ) )['prompts'] );
	}

	public function test_the_style_of_the_person_replaces_the_photo_in_every_prompt(): void {
		Store::publish( array( 'bans' => 'Flags' ) + Store::defaults() );
		$this->start();
		$plain = $this->prompts(
			array(
				'fields' => array(
					'age'      => 'in their 40s',
					'clothing' => 'a grey sweater',
				),
			)
		);
		$comic = Styles::all()['black-white-comic'];
		$looks = array(
			array( 'black-white-comic', '', 'black and white comic style', $comic['figure']['text'] ),
			array( Styles::OWN, 'Paper collage, 100% torn edges', 'custom style', 'Paper collage, 100% torn edges' ),
		);
		foreach ( $looks as list( $style, $text, $word, $figure ) ) {
			$prompts = $this->prompts(
				array(
					'style'      => $style,
					'style_text' => $text,
				)
			);
			foreach ( $prompts as $kind => $prompt ) {
				foreach ( array( 'hotorealistic', '85mm', 'studio broadcast', 'photo:' ) as $absent ) {
					$this->assertStringNotContainsString( $absent, $prompt, $kind );
				}
				$this->assertStringContainsString( '"Flags"', $prompt, $kind );
				$this->assertStringEndsWith( 'Not resembling any real person.', $prompt, $kind );
				$this->assertSame( in_array( $kind, array( 'outfit', 'views' ), true ) ? 0 : 1, substr_count( $prompt, 'Visual style of the person: "' . $figure . '"' ), $kind );
				$this->assertStringNotContainsString( 'Visual style of the scene', $prompt, $kind );
			}
			$this->assertStringStartsWith( self::DESK . ucfirst( $word ) . ', sharp focus. No text, no logos, no other people.' . "\n", $prompts['lora'] );
			$this->assertStringContainsString( 'even if the attached picture looks different', $prompts['portrait'] );
			$this->assertStringContainsString( 'exactly as in the source picture: same visual style, face', $prompts['outfit'] );
		}
		$this->assertStringNotContainsString( 'Paper collage', $prompts['outfit'], 'Only the clothes change.' );
		$this->assertStringNotContainsString( 'Paper collage', $prompts['views'], 'The views keep the style of the picture.' );
		// Light somebody has chosen stays, and so does a text of one's own.
		$this->assertStringContainsString( 'Soft studio broadcast lighting, custom style, sharp focus', $this->prompts( array( 'fields' => array( 'light' => 'soft studio broadcast lighting' ) ) )['lora'] );
		$own = $this->ask( 'POST', '', array( 'prompts' => array( 'portrait' => 'My photorealistic portrait' ) ) )['prompts']['portrait'];
		$this->assertSame( array( 'My photorealistic portrait', true ), array( $own['text'], $own['own'] ) );
		$this->assertStringContainsString( 'Visual style of the person: "Paper collage', $own['full'] );
		$this->ask(
			'POST',
			'',
			array(
				'prompts' => array( 'portrait' => '' ),
				'fields'  => array( 'light' => '' ),
				'style'   => '',
			)
		);
		$this->assertSame( $plain, $this->prompts() );
		$this->assertSame( array(), $this->orders, 'Choosing and saving orders nothing.' );
	}

	public function test_the_draft_keeps_the_style_and_hands_it_to_the_person(): void {
		$this->with_picture();
		foreach ( array( array( 'style' => 'nonsense' ), array( 'style' => Styles::OWN ), array( 'style' => Styles::OWN, 'style_text' => 'In the style of Jane Example' ) ) as $wrong ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short list.
			$this->ask( 'POST', '', $wrong, 400 );
		}
		$draft = $this->ask( 'POST', '', array( 'style' => 'wooden-figure' ) + array( 'fields' => array( 'name' => 'Holz Fiktiv' ) ) );
		$this->assertSame( array( 'wooden-figure', '', true ), array( $draft['style'], $draft['style_text'], '' !== $draft['style_name'] ) );
		$this->assertSame( 'wooden-figure', $this->ask( 'POST', '', array( 'fields' => array( 'age' => 'in their 50s' ) ) )['style'], 'What is left out stays.' );
		$member = $this->ask( 'POST', '/uebernehmen' )['member_id'];
		$this->assertSame( 'wooden-figure', Presenters::style( $member )['style'] );

		// The next draft begins with the style of the person and can take it away.
		$this->assertSame( 'wooden-figure', $this->start( array( 'member_id' => $member ) )['style'] );
		$this->ask( 'POST', '', array( 'style' => '' ) );
		$this->assertSame( 'wooden-figure', Presenters::style( $member )['style'], 'Only the last click changes the person.' );
		$this->ask( 'POST', '/uebernehmen' );
		$this->assertSame( '', Presenters::style( $member )['style'] );
		$this->assertSame( array(), $this->orders );
	}

	public function test_a_draft_without_a_chosen_style_leaves_that_of_the_person(): void {
		$draft = $this->start( array( 'member_id' => '{member}' ) );
		$this->assertArrayNotHasKey( 'look', Draft::get( $this->draft ), 'As drafts from before 1.4.' );
		$this->assertSame( '', $draft['style'] );
		Presenters::save_style( $this->ids['member'], Styles::OWN, 'Paper collage' );
		$draft = $this->ask( 'GET' );
		$this->assertSame( array( Styles::OWN, 'Paper collage' ), array( $draft['style'], $draft['style_text'] ) );
		$this->ask( 'POST', '/uebernehmen' );
		$this->assertSame( 'Paper collage', Presenters::style( $this->ids['member'] )['style_text'] );
	}
}
