<?php
/**
 * LoRA of a presenter: import, checks, order of several portraits.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Anchor\Draft;
use Autonewshost\Anchor\Lora;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Loras;
use Autonewshost\Fal\LoraSource;
use Autonewshost\Fal\Safetensors;
use Autonewshost\Newsroom\Repository;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once __DIR__ . '/AnchorAnswers.php';
require_once __DIR__ . '/LoraFiles.php';

class LoraTest extends RestCase {

	use AnchorAnswers;
	use LoraFiles;

	private const MEMBER = '/redaktion/mitarbeiter/{member}/lora';

	private string $draft = '';

	public function set_up(): void {
		parent::set_up();
		$this->connect_services();
		$this->connect_sources();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
	}

	// Helpers.

	private function ask( string $method, string $path, ?array $body = null, int $status = 200, array $files = array() ): array {
		$response = $this->call( $method, $path, $body, $files );
		$text     = (string) wp_json_encode( $response->get_data() );
		$this->assertSame( $status, $response->get_status(), $text );
		foreach ( array( 'sig=', 'token=', 'fcv1:', '.bin', LoraSource::FOLDER ) as $secret ) {
			$this->assertStringNotContainsString( $secret, str_replace( array( '.pt and .bin can', '.ckpt, .pt and .bin' ), '', $text ) );
		}
		return (array) $response->get_data();
	}

	/** Tries an import that must fail and leave nothing behind. */
	private function refused( array $change, string $message, array $files = array() ): void {
		$before = self::records();
		$data   = $this->ask( 'POST', self::MEMBER, self::fields( $change ), 400, $files );
		$this->assertStringContainsString( $message, $data['message'] );
		$this->assertSame( $before, self::records() );
		$this->assertSame( array(), self::kept() );
		$this->assertSame( '', Lora::of_member( $this->ids['member'] ) );
	}

	private function upload( string $content, string $name = 'anna.safetensors' ): array {
		return self::picture( $name, $content );
	}

	/** A draft of the presenter. */
	private function open(): string {
		$this->draft = $this->ask( 'POST', '/redaktion/anchor', array( 'member_id' => '{member}' ) )['id'];
		return '/redaktion/anchor/' . $this->draft;
	}

	private function order( array $change = array(), int $status = 200 ): array {
		return $this->ask(
			'POST',
			'/redaktion/anchor/' . $this->draft . '/bilder',
			$change + array(
				'id'    => wp_generate_uuid4(),
				'kind'  => 'lora',
				'count' => 3,
				'usd'   => 0.04,
			),
			$status
		);
	}

	private function work( int $times = 4 ): void {
		foreach ( Draft::get( $this->draft )['orders'] as $id => $order ) {
			for ( $i = 0; $i < $times; $i++ ) {
				ImageMaker::run( $id );
			}
		}
	}

	/** Several pictures as fal returns them. */
	private function several( int $count, array $held = array() ): void {
		$images = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$images[] = array( 'url' => "https://v3b.fal.media/files/lora-$i.png" );
		}
		$this->answers['requests/1/status'] = array( 200, array( 'status' => 'COMPLETED' ) );
		$this->answers['requests/1']        = array(
			200,
			array(
				'images'            => $images,
				'has_nsfw_concepts' => $held,
			),
		);
	}

	// The file.

	public function test_checks_the_head_of_a_file(): void {
		$check = static fn( string $file, ?int $size = null ) => Safetensors::inspect( static fn( int $bytes ): string => substr( $file, 0, $bytes ), $size ?? strlen( $file ) );
		$this->assertSame( 'flux1', $check( self::lora() )['hint'] );
		$this->assertSame( '', $check( self::lora( array() ) )['hint'] );
		$this->assertSame( 'zimage', $check( self::lora( array( 'modelspec.architecture' => '<b>zimage</b>' ) ) )['hint'] );
		// A head that does not fit into the first piece.
		$this->assertSame(
			'flux1',
			$check(
				self::lora(
					array(
						'ss_base_model_version' => 'flux1',
						'tags'                  => str_repeat( 'a', 300000 ),
					)
				)
			)['hint']
		);
		$this->assertNotSame( $check( self::lora() )['print'], $check( self::lora( array( 'a' => 'b' ) ) )['print'] );

		$block = '{"a":{"dtype":"F16","shape":[4],"data_offsets":[0,64]}}';
		$this->assertIsArray( $check( self::with_head( $block ) ) );
		foreach ( array(
			'pickle in a zip'  => "PK\x03\x04" . str_repeat( 'archive/data.pkl', 20 ),
			'plain pickle'     => "\x80\x02}q\x00(X\x05\x00\x00\x00" . str_repeat( 'x', 90 ),
			'page of a site'   => '<!DOCTYPE html><html>' . str_repeat( ' ', 90 ),
			'empty'            => '',
			'head too long'    => pack( 'P', 5000000 ) . '{' . str_repeat( ' ', 90 ),
			'negative length'  => str_repeat( "\xff", 8 ) . '{' . str_repeat( ' ', 90 ),
			'no JSON'          => self::with_head( '{"a":' ),
			'no numbers'       => self::with_head( '{}' ),
			'only free text'   => self::with_head( '{"__metadata__":{"a":"b"}}' ),
			'cut off'          => substr( self::with_head( $block ), 0, -1 ),
			'something behind' => self::with_head( $block ) . 'x',
			'turned round'     => self::with_head( '{"a":{"dtype":"F16","shape":[4],"data_offsets":[64,0]}}' ),
			'no offsets'       => self::with_head( '{"a":{"dtype":"F16","shape":[4]}}' ),
			'too large'        => null,
		) as $name => $file ) {
			$this->assertWPError( null === $file ? $check( self::lora(), Safetensors::MAX_BYTES + 1 ) : $check( $file ), $name );
		}
	}

	public function test_stores_an_uploaded_file_out_of_reach(): void {
		$data = $this->ask( 'POST', self::MEMBER, self::fields( array( 'source' => 'file' ) ), 200, $this->upload( self::lora() ) );
		$this->assertSame( 'anna.safetensors', $data['lora']['name'] );
		$this->assertSame( 0.8, $data['lora']['scale'] );
		$this->assertSame( '', $data['lora']['problem'] );
		$this->assertSame( 'flux-1', $data['lora']['suggestion'] );
		$this->assertSame( wp_get_current_user()->display_name, $data['lora']['confirmed_by'] );
		$this->assertEqualsWithDelta( time(), $data['lora']['confirmed_at'], 5 );
		$this->assertCount( 1, self::kept() );
		$this->assertMatchesRegularExpression( '#/[A-Za-z0-9]{40}\.bin$#', self::kept()[0] );
		$this->assertStringEqualsFile( self::kept()[0], self::lora() );
		$this->assertStringContainsString( 'Require all denied', (string) file_get_contents( dirname( self::kept()[0] ) . '/.htaccess' ) );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment' ) ) );

		// Nothing goes to fal before an order.
		$this->assertSame( array(), preg_grep( '#rest\.fal\.ai#', $this->requests ) );

		// Those who only look see nothing of it, and another newsroom not even the person.
		self::login( 'anh_observer', $this->ids['home'] );
		$this->assertArrayNotHasKey( 'lora', $this->ask( 'GET', '/redaktion/mitarbeiter/{member}' ) );
		$this->ask( 'DELETE', self::MEMBER, null, 403 );
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$this->ask( 'GET', '/redaktion/mitarbeiter/{member}', null, 403 );
		$this->ask( 'POST', self::MEMBER, self::fields(), 403 );
		$this->assertCount( 1, self::kept() );

		// Changing the details needs no new file, removing takes the file with it.
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$data = $this->ask( 'POST', self::MEMBER, array( 'scale' => 1.2 ) );
		$this->assertSame( array( 1.2, 'ANHTOK' ), array( $data['lora']['scale'], $data['lora']['trigger'] ) );
		$this->assertNull( $this->ask( 'DELETE', self::MEMBER )['lora'] );
		$this->assertSame( array(), self::kept() );
		$this->assertSame( 0, self::records() );
	}

	public function test_a_new_import_replaces_the_old_one_and_a_deleted_person_leaves_nothing(): void {
		foreach ( array( 'one.safetensors', 'two.safetensors' ) as $name ) {
			$data = $this->ask( 'POST', self::MEMBER, self::fields( array( 'source' => 'file' ) ), 200, $this->upload( self::lora(), $name ) );
			$this->assertSame( $name, $data['lora']['name'] );
			$this->assertCount( 1, self::kept() );
			$this->assertSame( 1, self::records() );
		}
		wp_delete_post( $this->ids['member'], true );
		$this->assertSame( array(), self::kept() );
		$this->assertSame( 0, self::records() );
	}

	public function test_refuses_files_and_details(): void {
		$file = array( 'source' => 'file' );
		$this->refused( $file, 'This server takes uploads of up to' );
		foreach ( array( 'anna.ckpt', 'anna.pt', 'anna.safetensors.pt', 'anna.bin' ) as $name ) {
			$this->refused( $file, 'Only files that end in .safetensors', $this->upload( self::lora(), $name ) );
		}
		$this->refused( $file, 'This is no .safetensors file', $this->upload( "PK\x03\x04" . str_repeat( 'archive/data.pkl', 20 ) ) );
		$this->refused( $file, 'damaged', $this->upload( substr( self::lora(), 0, -3 ) ) );
		foreach ( array( false, '', 'no' ) as $answer ) {
			$this->refused( array( 'confirmed' => $answer ), 'Confirm' );
		}
		$this->assertSame( array(), $this->looked_at, 'Nothing is loaded without the confirmation.' );
		$this->refused( array( 'source' => 'ftp' ), 'where the LoRA comes from' );
		$this->refused( array( 'licence' => '' ), 'licence of the LoRA' );
		$this->refused( array( 'scale' => '4.5' ), 'strength' );
		$this->refused( array( 'scale' => 'much' ), 'strength' );
		$this->refused( array( 'trigger' => str_repeat( 'a', 101 ) ), 'longer than 100' );
		$this->refused( array( 'trigger' => 'looks like Greta Garbo' ), 'real person' );
	}

	public function test_loads_only_the_head_of_a_file_elsewhere(): void {
		$url                 = self::$good . '?token=geheim';
		$this->files[ $url ] = self::lora( array( 'ss_base_model_version' => 'flux2' ), 900000 );
		$data                = $this->ask( 'POST', self::MEMBER, self::fields( array( 'address' => $url ) ) );
		$this->assertSame( 'anna.safetensors (93.184.216.34)', $data['lora']['name'] );
		$this->assertSame( strlen( $this->files[ $url ] ), $data['lora']['size'] );
		$this->assertSame( 'flux-2', $data['lora']['suggestion'] );
		$this->assertSame( array( "$url bytes=0-262143" ), $this->looked_at );
		$this->assertSame( array(), self::kept() );
		// The address can hold a token.
		$this->assertStringNotContainsString( 'geheim', (string) wp_json_encode( get_option( 'anh_lora_' . Lora::of_member( $this->ids['member'] ) ) ) );
	}

	public function test_finds_the_file_of_a_repository(): void {
		$sha                                   = str_repeat( 'ab', 20 );
		$api                                   = 'https://huggingface.co/api/models/anna/anchor';
		$repo                                  = array(
			'sha'      => $sha,
			'gated'    => false,
			'siblings' => array( array( 'rfilename' => 'README.md' ), array( 'rfilename' => 'sub/anna v1.safetensors' ) ),
			'cardData' => array(
				'license'    => 'apache-2.0',
				'base_model' => array( 'black-forest-labs/FLUX.1-dev' ),
			),
		);
		$file                                  = "https://huggingface.co/anna/anchor/resolve/$sha/sub/anna%20v1.safetensors";
		$this->files[ $api ]                   = (string) wp_json_encode( $repo );
		$this->files[ $file ]                  = self::$good . '?sig=1';
		$this->files[ self::$good . '?sig=1' ] = self::lora( array() );
		$data                                  = $this->ask(
			'POST',
			self::MEMBER,
			self::fields(
				array(
					'source'  => 'hub',
					'address' => 'anna/anchor',
					'licence' => '',
				)
			)
		);
		$this->assertSame( array( 'anna/anchor', 'apache-2.0', 'black-forest-labs/FLUX.1-dev', 'flux-1' ), array( $data['lora']['name'], $data['lora']['licence'], $data['lora']['hint'], $data['lora']['suggestion'] ) );
		$this->ask( 'DELETE', self::MEMBER );

		// The page of a file stands for the file.
		$this->files[ $file ] = self::$good;
		$this->ask( 'POST', self::MEMBER, self::fields( array( 'address' => str_replace( '/resolve/', '/blob/', $file ) ) ) );
		$this->ask( 'DELETE', self::MEMBER );

		$hub                 = array(
			'source'  => 'hub',
			'address' => 'anna/anchor',
		);
		$this->files[ $api ] = (string) wp_json_encode( array( 'gated' => 'manual' ) + $repo );
		$this->refused( $hub, 'no public repository' );
		$repo['siblings'][]  = array( 'rfilename' => 'other.safetensors' );
		$this->files[ $api ] = (string) wp_json_encode( $repo );
		$this->refused( $hub, 'several' );
		$this->files[ $api ] = (string) wp_json_encode( array( 'siblings' => array( array( 'rfilename' => 'model.ckpt' ) ) ) + $repo );
		$this->refused( $hub, 'no .safetensors file' );
		$this->files[ $api ] = '429';
		$this->refused( $hub, 'HTTP 429' );
		$this->refused( array( 'address' => 'anna/../../x' ) + $hub, 'owner/name' );
	}

	public function test_does_not_reach_internal_places(): void {
		foreach ( array( 'https://127.0.0.1/a.safetensors', 'https://169.254.169.254/latest', 'https://10.0.0.5/a', 'https://localhost/a', 'https://[::1]/a', 'https://me:pw@93.184.216.34/a', 'http://93.184.216.34/a.safetensors', 'file:///etc/passwd', 'ftp://93.184.216.34/a' ) as $url ) {
			$this->refused( array( 'address' => $url ), 'public address' );
		}
		$this->assertSame( array(), $this->looked_at );
		foreach ( array( 'https://127.0.0.1/a.safetensors', 'https://192.168.1.1/', 'http://93.184.216.34/files/plain' ) as $target ) {
			$this->files[ self::$good ] = $target;
			$this->looked_at            = array();
			$this->refused( array(), 'not public' );
			$this->assertCount( 1, $this->looked_at );
		}
		$this->files[ self::$good ] = self::$good;
		$this->refused( array(), 'redirects' );
		unset( $this->files[ self::$good ] );
		$this->refused( array(), 'HTTP 404' );
	}

	// Orders.

	public function test_makes_several_portraits_in_one_order(): void {
		$this->ask( 'POST', self::MEMBER, self::fields() );
		$before = Repository::member( $this->ids['member'] )->images;
		$url    = $this->open();
		$this->several( 3 );
		$price = $this->ask(
			'POST',
			"$url/preis",
			array(
				'kind'  => 'lora',
				'count' => 3,
			)
		);
		$this->assertSame( array( 0.04, '' ), array( $price['usd'], $price['refusal'] ) );
		$this->assertSame( array(), $this->orders );

		$this->order();
		$this->work();
		$this->assertCount( 1, $this->orders );
		$sent = $this->orders[0];
		$this->assertContains( 'POST https://queue.fal.run/fal-ai/flux-lora', $this->requests );
		$this->assertSame(
			array(
				3,
				'landscape_16_9',
				array(
					array(
						'path'  => self::$good,
						'scale' => 0.8,
					),
				),
			),
			array( $sent['num_images'], $sent['image_size'], $sent['loras'] )
		);
		$this->assertStringStartsWith( "ANHTOK\n", $sent['prompt'] );
		$this->assertStringEndsWith( 'The person is invented. Not resembling any real person.', $sent['prompt'] );
		$this->assertSame( array( 40000 ), self::costs() );

		$draft = $this->ask( 'GET', $url );
		$this->assertCount( 3, $draft['orders'][0]['images'] );
		$this->assertSame( array( 'lora', 'lora', 'lora' ), array_column( $draft['pictures'], 'kind' ) );
		foreach ( $draft['pictures'] as $picture ) {
			$this->assertNotEmpty( get_post_meta( $picture['id'], Importer::META, true ), 'The picture is marked as generated.' );
			$this->assertStringNotContainsString( self::$good, (string) wp_json_encode( get_post_meta( $picture['id'] ) ) );
		}

		// Nothing changes on the person before the last step.
		$this->assertSame( $before, Repository::member( $this->ids['member'] )->images );
		$this->ask( 'POST', $url, array( 'picture' => $draft['pictures'][1]['id'] ) );
		$this->assertSame( $before, Repository::member( $this->ids['member'] )->images );
		$this->ask( 'POST', "$url/uebernehmen" );
		$this->assertSame( $draft['pictures'][1]['id'], Repository::member( $this->ids['member'] )->images[0] );

		// Adopted pictures outlive the LoRA.
		$this->ask( 'DELETE', self::MEMBER );
		$this->assertSame( $draft['pictures'][1]['id'], Repository::member( $this->ids['member'] )->images[0] );
		$this->assertTrue( wp_attachment_is_image( $draft['pictures'][1]['id'] ) );
	}

	public function test_the_trigger_word_stays_in_front_of_the_visual_style(): void {
		$this->ask( 'POST', self::MEMBER, self::fields( array( 'trigger' => 'annaface' ) ) );
		$draft  = $this->ask( 'POST', $this->open(), array( 'style' => 'black-white-comic' ) );
		$prompt = $draft['prompts']['lora']['full'];
		$this->assertStringStartsWith( "annaface\nMedium close-up portrait", $prompt );
		$this->assertSame( 1, substr_count( $prompt, 'annaface' ) );
		$this->assertStringContainsString( 'Black and white comic style, sharp focus', $prompt );
		$this->assertStringContainsString( 'Visual style of the person: "', $prompt );
		$this->assertStringNotContainsString( 'hotorealistic', $prompt );
	}

	public function test_an_interrupted_order_stores_each_picture_once(): void {
		$this->ask( 'POST', self::MEMBER, self::fields() );
		$url = $this->open();
		$this->several( 4, array( false, true, false, false ) );
		$bad                               = 0;
		$this->answers['files/lora-3.png'] = static function () use ( &$bad ): array {
			return ++$bad < 6 ? array( 500, '' ) : array( 200, self::png() );
		};
		$id                                = wp_generate_uuid4();
		$this->order(
			array(
				'id'    => $id,
				'count' => 4,
			)
		);
		$this->work( 6 );
		$draft = $this->ask( 'GET', $url );
		$this->assertSame( array( 'failed', true, array() ), array( $draft['orders'][0]['state'], $draft['orders'][0]['again'], $draft['orders'][0]['images'] ) );
		$bad = 6;
		$this->ask( 'POST', "$url/bilder/$id" );
		$this->work();
		// fal held one back; the other three are there once, and only one order was paid.
		$this->assertCount( 3, $this->ask( 'GET', $url )['pictures'] );
		$this->assertCount( 3, ImageMaker::stored_all( $id ) );
		$this->assertCount( 1, $this->orders );
	}

	public function test_nothing_is_ordered_without_price_limit_or_lora(): void {
		$url = $this->open();
		$this->order( array(), 400 );
		$this->ask( 'POST', self::MEMBER, self::fields() );
		$this->order( array( 'count' => 1 ), 400 );
		$this->order( array( 'count' => 5 ), 400 );
		$this->order( array( 'usd' => 0.03 ), 400 );
		$this->answers['pricing/estimate'] = array( 400, array( 'detail' => 'does not support request estimates yet' ) );
		$price                             = $this->ask(
			'POST',
			"$url/preis",
			array(
				'kind'  => 'lora',
				'count' => 2,
			)
		);
		$this->assertNull( $price['usd'] );
		$this->assertStringContainsString( 'does not tell the price', $price['refusal'] );
		$this->order( array(), 400 );
		unset( $this->answers['pricing/estimate'] );
		ImageMaker::save_limits( '0.03', '2' );
		$this->order( array(), 400 );
		$this->assertSame( array(), $this->orders );
		$this->assertSame( array(), $this->ask( 'GET', $url )['orders'] );
	}

	public function test_an_unknown_base_model_is_stored_but_not_used(): void {
		$this->refused( array( 'base' => 'other' ), 'base model' );
		$this->refused( array( 'base' => 'sdxl' ), 'base model' );
		$data = $this->ask(
			'POST',
			self::MEMBER,
			self::fields(
				array(
					'base'         => 'other',
					'base_name'    => 'SDXL 1.0',
					'base_licence' => 'OpenRAIL++',
				)
			)
		);
		$this->assertStringStartsWith( 'Not usable yet', $data['lora']['problem'] );
		$this->assertSame( 'SDXL 1.0', $data['lora']['base_name'] );
		$url = $this->open();
		$this->ask(
			'POST',
			"$url/preis",
			array(
				'kind'  => 'lora',
				'count' => 2,
			),
			400
		);
		$this->order( array(), 400 );
		$this->assertSame( array(), $this->orders );
		// The head only suggests; the person decides.
		$this->assertSame( 'flux-1', $data['lora']['suggestion'] );
		$this->ask( 'POST', self::MEMBER, array( 'base' => 'flux-1' ) );
		$this->order();
	}

	public function test_a_file_that_was_replaced_is_not_sent(): void {
		$this->ask( 'POST', self::MEMBER, self::fields() );
		$url = $this->open();
		$this->order();
		$this->files[ self::$good ] = self::lora( array( 'ss_base_model_version' => 'other' ) );
		$this->work();
		$order = $this->ask( 'GET', $url )['orders'][0];
		$this->assertSame( 'failed', $order['state'] );
		$this->assertStringContainsString( 'has changed', $order['error'] );
		$this->assertSame( array(), $this->orders );
		$this->assertSame( array(), self::costs() );
	}

	public function test_errors_never_show_the_address(): void {
		$url                 = self::$good . '?token=geheim';
		$this->files[ $url ] = self::lora();
		$this->ask( 'POST', self::MEMBER, self::fields( array( 'address' => $url ) ) );
		$draft = $this->open();
		$this->answers['queue.fal.run/fal-ai/flux-lora'] = array( 422, array( 'detail' => "Could not load $url now" ) );
		$this->order();
		$this->work();
		$order = $this->ask( 'GET', $draft )['orders'][0];
		$this->assertSame( 'failed', $order['state'] );
		$this->assertStringNotContainsString( 'geheim', (string) wp_json_encode( $order ) );
		$this->assertStringNotContainsString( '93.184', $order['error'] );
	}

	public function test_an_uploaded_file_goes_to_fal_in_pieces_with_the_first_order(): void {
		$file = self::lora( array( 'ss_base_model_version' => 'flux1' ), 11000000 );
		$this->ask( 'POST', self::MEMBER, self::fields( array( 'source' => 'file' ) ), 200, $this->upload( $file ) );
		$headers                               = array();
		$this->answers['https://rest.fal.ai/'] = array(
			200,
			array(
				'upload_url' => 'https://v3b.fal.media/files/part?sig=1',
				'file_url'   => 'https://v3b.fal.media/files/copy.safetensors',
			),
		);
		add_filter(
			'http_request_args',
			static function ( $args, $url ) use ( &$headers ) {
				if ( str_contains( $url, 'fal' ) ) {
					$headers[] = array( $url, $args['headers'] );
				}
				return $args;
			},
			10,
			2
		);
		$this->several( 2 );
		$url = $this->open();
		// One piece is lost at first; the order waits and goes on without paying twice.
		$this->answers['part'] = array( 500, '' );
		$this->order( array( 'count' => 2 ) );
		$this->work( 1 );
		$this->assertSame( 'queued', $this->ask( 'GET', $url )['orders'][0]['state'] );
		$this->assertSame( array(), $this->orders );
		unset( $this->answers['part'] );
		$this->work();
		$this->assertCount( 1, $this->orders );
		$this->assertSame( 'https://v3b.fal.media/files/copy.safetensors', $this->orders[0]['loras'][0]['path'] );
		$first  = 'PUT https://v3b.fal.media/files/part/1?sig=1';
		$second = 'PUT https://v3b.fal.media/files/part/2?sig=1';
		$this->assertSame( hash( 'sha256', $file ), hash( 'sha256', $this->sent[ $first ] . $this->sent[ $second ] ) );
		$this->assertSame(
			array(
				'parts' => array(
					array(
						'partNumber' => 1,
						'etag'       => 'e10485760',
					),
					array(
						'partNumber' => 2,
						'etag'       => 'e' . ( strlen( $file ) - 10485760 ),
					),
				),
			),
			json_decode( $this->sent['POST https://v3b.fal.media/files/part/complete?sig=1'], true )
		);
		foreach ( $headers as list( $address, $sent ) ) {
			if ( str_contains( $address, 'fal.media' ) ) {
				$this->assertArrayNotHasKey( 'Authorization', $sent, 'The key goes only to fal itself.' );
			} elseif ( str_contains( $address, 'rest.fal.ai' ) ) {
				$this->assertSame( '{"expiration_duration_seconds":10800}', $sent['X-Fal-Object-Lifecycle'] );
			}
		}

		// The next order uses the same copy.
		$this->order( array( 'count' => 2 ) );
		$this->work();
		$this->assertCount( 2, $this->orders );
		$this->assertCount( 1, preg_grep( '#rest\.fal\.ai#', $this->requests ) );
	}

	public function test_an_upload_that_keeps_failing_ends_without_costs(): void {
		$this->ask( 'POST', self::MEMBER, self::fields( array( 'source' => 'file' ) ), 200, $this->upload( self::lora() ) );
		$url                                   = $this->open();
		$this->answers['https://rest.fal.ai/'] = array( 503, '' );
		$this->order();
		$this->work( 5 );
		$order = $this->ask( 'GET', $url )['orders'][0];
		$this->assertSame( array( 'failed', false ), array( $order['state'], $order['again'] ) );
		$this->assertSame( array(), $this->orders );
		$this->assertSame( array(), self::costs() );
	}

	// Drafts.

	public function test_a_new_person_takes_the_lora_of_the_draft(): void {
		$this->draft = $this->ask( 'POST', '/redaktion/anchor', array( 'newsroom_id' => '{home}' ) )['id'];
		$url         = '/redaktion/anchor/' . $this->draft;
		$this->assertNull( $this->ask( 'GET', $url )['lora'] );
		$data = $this->ask( 'POST', "$url/lora", self::fields( array( 'source' => 'file' ) ), 200, $this->upload( self::lora() ) );
		$this->assertSame( 'ANHTOK', $data['lora']['trigger'] );
		$this->assertStringStartsWith( "ANHTOK\n", $data['prompts']['lora']['full'] );
		$this->several( 2 );
		$this->order( array( 'count' => 2 ) );
		$this->answers['https://rest.fal.ai/'] = array(
			200,
			array(
				'upload_url' => 'https://v3b.fal.media/files/part?sig=1',
				'file_url'   => 'https://v3b.fal.media/files/copy.safetensors',
			),
		);
		$this->work();
		$picture = $this->ask( 'GET', $url )['pictures'][0]['id'];
		$this->ask(
			'POST',
			$url,
			array(
				'picture' => $picture,
				'fields'  => array( 'name' => 'Anna Muster' ),
			)
		);
		$member = $this->ask( 'POST', "$url/uebernehmen" )['member_id'];
		$data   = $this->ask( 'GET', "/redaktion/mitarbeiter/$member" );
		$this->assertSame( 'ANHTOK', $data['lora']['trigger'] );
		$this->assertCount( 1, self::kept() );
	}

	public function test_a_discarded_draft_takes_its_lora_with_it_but_not_that_of_a_person(): void {
		$this->draft = $this->ask( 'POST', '/redaktion/anchor', array( 'newsroom_id' => '{home}' ) )['id'];
		$url         = '/redaktion/anchor/' . $this->draft;
		$this->ask( 'POST', "$url/lora", self::fields( array( 'source' => 'file' ) ), 200, $this->upload( self::lora() ) );
		$this->ask( 'DELETE', $url );
		$this->assertSame( array( array(), 0 ), array( self::kept(), self::records() ) );

		$this->ask( 'POST', self::MEMBER, self::fields() );
		$this->ask( 'DELETE', $this->open() );
		$this->assertNotNull( Loras::get( Lora::of_member( $this->ids['member'] ) ) );
	}

	public function test_a_draft_from_before_this_version_still_works(): void {
		$this->draft = $this->ask( 'POST', '/redaktion/anchor', array( 'newsroom_id' => '{home}' ) )['id'];
		Draft::change(
			$this->draft,
			static function ( array $draft ): array {
				unset( $draft['lora'] );
				return $draft;
			}
		);
		$url  = '/redaktion/anchor/' . $this->draft;
		$data = $this->ask( 'GET', $url );
		$this->assertNull( $data['lora'] );
		$this->assertStringNotContainsString( 'ANHTOK', (string) wp_json_encode( $data['prompts'] ) );
		$this->ask( 'DELETE', $url );
	}

	public function test_shows_of_the_person(): void {
		$this->assertSame( array( $this->ids['show'] ), array_column( $this->ask( 'GET', '/redaktion/mitarbeiter/{member}' )['shows'], 'id' ) );
	}
}
