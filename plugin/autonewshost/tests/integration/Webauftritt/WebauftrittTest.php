<?php
/**
 * "Take over from a website": a small website answers, and one AI service.
 *
 * @package Autonewshost
 */

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Design\Settings as Design;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Roles\Installer;
use Autonewshost\Style\Store;
use Autonewshost\Webauftritt\Module;
use Autonewshost\Webauftritt\Page;
use Autonewshost\Webauftritt\Proposal;
use Autonewshost\Webauftritt\Site;
use Autonewshost\Webauftritt\Takeover;

/**
 * The hosts are public addresses, so that the check of the target needs no name server. No
 * request leaves the test.
 */
class WebauftrittTest extends WP_UnitTestCase {

	private const SITE = 'https://93.184.216.34';
	private const CDN  = 'https://151.101.1.1';

	/**
	 * Files by address: body, type, status, headers.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $files = array();

	/**
	 * Addresses asked for.
	 *
	 * @var string[]
	 */
	private array $asked = array();

	/**
	 * Bodies sent to the AI.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $sent = array();

	/**
	 * What the AI answers, or a status.
	 *
	 * @var array<string,mixed>
	 */
	private array $answer = array(
		'tone'         => 'Freundlich, kurze Sätze, Anrede mit Sie.',
		'audience'     => 'Menschen in Musterstadt',
		'region'       => 'Musterstadt',
		'topics_first' => array( 'Rathaus', 'Verkehr' ),
		'imagery'      => 'Helle Plätze, natürliches Licht.',
	);

	private int $reject_images = 0;

	private int $newsroom;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		DataInstaller::maybe_upgrade();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->login( 'administrator' );
		$this->newsroom = Newsrooms::save_newsroom(
			array(
				'name'        => 'Stadt',
				'description' => 'Alt',
				'language'    => 'en',
				'ressorts'    => array( 'Politik' ),
				'style'       => array(
					'greeting' => 'Hallo',
					'tone'     => 'trocken',
				),
			)
		);
		$html           = file_get_contents( __DIR__ . '/site/index.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- file of the test.
		$this->files    = array(
			self::SITE . '/'                => array( 'body' => $html ),
			self::SITE . '/ueber-uns/'      => array( 'body' => file_get_contents( __DIR__ . '/site/ueber-uns.html' ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions -- file of the test.
			self::SITE . '/wp-content/themes/muster/style.css?ver=3' => array(
				'body' => file_get_contents( __DIR__ . '/site/style.css' ), // phpcs:ignore WordPress.WP.AlternativeFunctions -- file of the test.
				'type' => 'text/css',
			),
			self::CDN . '/theme/farben.css' => array(
				'body' => '.x{color:#60a3bc}.y{color:#60a3bc}.z{color:#60a3bc}',
				'type' => 'text/css',
			),
		);
		foreach ( array( 'logo.png', 'vorschau.jpg', 'markt.jpg', 'park.jpg', 'drittes.jpg' ) as $name ) {
			$this->files[ self::SITE . '/bilder/' . $name ] = array(
				'body' => self::picture( str_ends_with( $name, 'png' ) ? 'png' : 'jpeg', 1600, 800 ),
				'type' => 'image/png',
			);
		}
		add_filter( 'pre_http_request', array( $this, 'respond' ), 20, 3 );
	}

	public function tear_down(): void {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		set_current_screen( 'front' );
		$this->remove_added_uploads();
		parent::tear_down();
	}

	private static function picture( string $type, int $width, int $height ): string {
		$image = imagecreatetruecolor( $width, $height );
		ob_start();
		'png' === $type ? imagepng( $image ) : imagejpeg( $image );
		return (string) ob_get_clean();
	}

	private function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * Answers every request.
	 *
	 * @param mixed               $response Response so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function respond( $response, $args, $url ) {
		if ( str_starts_with( $url, 'https://api.' ) || str_ends_with( $url, '/chat/completions' ) ) {
			return $this->ai( $url, json_decode( $args['body'], true ) );
		}
		$this->asked[] = $url;
		$this->assertSame( 0, $args['redirection'], $url );
		$this->assertTrue( $args['reject_unsafe_urls'], $url );
		$this->assertEmpty( $args['cookies'], $url );
		$file = $this->files[ $url ] ?? array( 'status' => 404 );
		if ( isset( $file['error'] ) ) {
			return new WP_Error( 'http_request_failed', $file['error'] );
		}
		return self::response( $file['status'] ?? 200, substr( $file['body'] ?? '', 0, $args['limit_response_size'] ), ( $file['headers'] ?? array() ) + array( 'content-type' => $file['type'] ?? 'text/html; charset=UTF-8' ) );
	}

	/**
	 * One response of WordPress.
	 *
	 * @param int                  $code    Status.
	 * @param string               $body    Body.
	 * @param array<string,string> $headers Headers.
	 * @return array<string,mixed>
	 */
	private static function response( int $code, string $body, array $headers = array() ): array {
		return array(
			'headers'  => $headers,
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * The AI services in the shape of Anthropic and of OpenAI.
	 *
	 * @param string              $url  Address.
	 * @param array<string,mixed> $body Request.
	 * @return array<string,mixed>
	 */
	private function ai( string $url, array $body ): array {
		$this->sent[] = $body;
		$content      = end( $body['messages'] )['content'];
		if ( $this->reject_images && is_array( $content ) ) {
			return self::response( $this->reject_images, '{"error":{"message":"no images"}}' );
		}
		$text = wp_json_encode( $this->answer );
		return self::response(
			200,
			wp_json_encode(
				str_contains( $url, 'anthropic' )
				? array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $text,
						),
					),
					'usage'   => array(
						'input_tokens'  => 1000,
						'output_tokens' => 100,
					),
				)
				: array( 'choices' => array( array( 'message' => array( 'content' => $text ) ) ) )
			)
		);
	}

	private function connect( string $driver = 'anthropic' ): void {
		$settings = array( 'api_key' => 'key' ) + ( 'openai_compatible' === $driver ? array(
			'base_url' => 'https://ki.example.org/v1',
			'model'    => 'm',
		) : array() );
		Connections::save( new Connection( '', $driver, 'KI', true, array( 'check' ), $settings, 50, newsrooms: array( $this->newsroom ) ) );
	}

	/**
	 * Runs a form handler up to its redirect and returns the notice.
	 *
	 * @return array{errors:string[],form:string,input:array<string,mixed>}
	 */
	private function send( string $action, array $post = array() ): array {
		$post    += array( '_wpnonce' => wp_create_nonce( $action ) );
		$_POST    = wp_slash( $post );
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the test fills it itself.
		$catch    = static function ( $location ) {
			throw new RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput -- not shown.
		};
		add_filter( 'wp_redirect', $catch );
		try {
			do_action( 'admin_post_' . $action );
			$this->fail( 'No redirect.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( Backend::url( Backend::WEBSITE, Module::SECTION ), $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $catch );
		}
		return NewsroomNotice::take();
	}

	private function read( string $url = self::SITE . '/' ): array {
		return $this->send(
			Page::READ,
			array(
				'url'      => $url,
				'newsroom' => (string) $this->newsroom,
			)
		);
	}

	/**
	 * Changes the target of the proposals: a newsroom, or 0 for the whole station.
	 */
	private function target( int $newsroom = 0 ): array {
		return $this->send(
			Page::TARGET,
			array(
				'proposal' => Proposal::get()['id'] ?? '',
				'newsroom' => (string) $newsroom,
			)
		);
	}

	private function ask(): array {
		return $this->send( Page::ASK, array( 'proposal' => Proposal::get()['id'] ) );
	}

	/**
	 * Fields the list offers.
	 *
	 * @return string[]
	 */
	private static function listed(): array {
		preg_match_all( '/id="anh-web-([a-z_]+)-take"|<th scope="row">([^<]+)/', self::open(), $found );
		$labels = array_flip( Takeover::labels() );
		return array_values( array_unique( array_filter( array_map( static fn( string $id, string $label ): string => '' !== $id ? $id : ( $labels[ trim( $label ) ] ?? '' ), $found[1], $found[2] ) ) ) );
	}

	private function apply( array $take, array $values = array(), array $more = array() ): array {
		return $this->send( Page::APPLY, compact( 'take', 'values' ) + $more + array( 'proposal' => Proposal::get()['id'] ?? '' ) );
	}

	private static function open(): string {
		set_current_screen( 'toplevel_page_' . Backend::SLUG );
		$_GET = array(
			'page'    => Backend::SLUG,
			'tab'     => Backend::WEBSITE,
			'section' => Module::SECTION,
		);
		ob_start();
		Backend::render();
		return (string) ob_get_clean();
	}

	/**
	 * Everything stored that is no transient.
	 */
	private static function stored(): array {
		global $wpdb;
		return array(
			$wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '%transient%' ORDER BY option_name", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->posts} ORDER BY ID", ARRAY_A ),
			$wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} ORDER BY meta_id", ARRAY_A ),
		);
	}

	public function test_a_website_gives_proposals_with_their_place_and_changes_nothing(): void {
		$before = self::stored();
		$this->assertSame( array(), $this->read( '93.184.216.34/' )['errors'], 'https is assumed.' );
		$this->assertSame( $before, self::stored() );
		$proposal = Proposal::get();
		$items    = $proposal['items'];
		$this->assertSame( array( 'Musterblatt', 'og:site_name', self::SITE . '/' ), array_values( $items['name'] ) );
		$this->assertSame( 'Das Musterblatt berichtet über Musterstadt & Umgebung.', $items['description']['value'] );
		$this->assertSame( array( 'de', '<html lang>' ), array( $items['language']['value'], $items['language']['place'] ) );
		// Theme colour, the named one, the frequent ones, the dark grey as base; no preset, comment, picture or see-through one.
		$this->assertSame( array( '#0a3d62', '#e55039', '#60a3bc', '#78e08f' ), $items['colors']['value'] );
		$this->assertStringContainsString( '--brand-primary', $items['colors']['place'] );
		$this->assertSame( 'Source Sans 3, Playfair Display', $items['fonts']['value'] );
		$this->assertSame( self::SITE . '/bilder/logo.png', $items['logo']['value'] );
		$this->assertSame( self::SITE . '/bilder/vorschau.jpg', $items['preview']['value'] );
		$this->assertStringStartsWith( 'data:image/png;base64,', $proposal['thumbs']['logo'] );
		$this->assertSame( array( 'vorschau.jpg', 'markt.jpg', 'park.jpg' ), array_map( 'basename', $proposal['pictures'] ) );
		$this->assertSame( array( self::SITE . '/', self::SITE . '/ueber-uns/' ), array_column( $proposal['texts'], 'url' ) );
		$this->assertStringNotContainsString( 'SCRIPT TEXT', $proposal['texts'][0]['text'] );
		foreach ( Proposal::BY_AI as $field ) {
			$this->assertArrayNotHasKey( $field, $items );
		}
		// Neither the font service, nor the team, nor another website, nor a fourth stylesheet.
		$this->assertEmpty( preg_grep( '#googleapis|/team/|216\.99|wp-includes#', $this->asked ) );
		$this->assertContains( self::CDN . '/robots.txt', $this->asked );

		$html = self::open();
		$this->assertStringContainsString( 'og:site_name', $html );
		$this->assertStringContainsString( wp_date( get_option( 'date_format' ) ), $html );
		$this->assertStringContainsString( '>Alt<', $html );
		$this->assertStringContainsString( '<em>unknown</em>', $html );
		$this->assertNull( Module::last() );
	}

	/**
	 * Websites that cannot be read.
	 *
	 * @return array<string,array{0:string,1:array<string,mixed>,2:string}>
	 */
	public static function refused(): array {
		$start = self::SITE . '/';
		$to    = static fn( string $target ): array => array(
			$start => array(
				'status'  => 302,
				'headers' => array( 'location' => $target ),
			),
		);
		return array(
			'internal address'       => array( 'http://192.168.1.1/', array(), 'not_public' ),
			'metadata service'       => array( 'http://169.254.169.254/latest', array(), 'not_public' ),
			'shared address space'   => array( 'http://100.64.0.1/', array(), 'not_public' ),
			'mapped address'         => array( 'http://[::ffff:127.0.0.1]/', array(), 'not_public' ),
			'localhost'              => array( 'http://localhost/', array(), 'not_public' ),
			'other scheme'           => array( 'file:///etc/passwd', array(), 'not_public' ),
			'sign-in in the address' => array( 'https://a:b@93.184.216.34/', array(), 'not_public' ),
			'redirect inside'        => array( $start, $to( 'http://127.0.0.1/' ), 'redirect_rejected' ),
			'redirect elsewhere'     => array( $start, $to( self::CDN . '/' ), 'redirect_rejected' ),
			'too large'              => array( $start, array( $start => array( 'body' => str_repeat( 'a', 2000001 ) ) ), 'too_large' ),
			'timeout'                => array( $start, array( $start => array( 'error' => 'cURL error 28: timed out' ) ), 'network_error' ),
			'forbidden'              => array( $start, array( $start => array( 'status' => 403 ) ), 'http_error' ),
			'robots.txt'             => array( $start, array( $start . 'robots.txt' => array( 'body' => "User-agent: *\nDisallow: /" ) ), 'robots_blocked' ),
			'wrong type'             => array( $start, array( $start => array( 'body' => '%PDF', 'type' => 'application/pdf' ) ), 'wrong_type' ), // phpcs:ignore WordPress.Arrays
		);
	}

	/**
	 * @dataProvider refused
	 */
	public function test_what_cannot_be_read_is_refused( string $url, array $files, string $code ): void {
		$this->files = $files + $this->files;
		$result      = ( new Site() )->read( $url, $this->newsroom );
		$this->assertWPError( $result );
		$this->assertSame( 'anh_website_' . $code, $result->get_error_code() );
		$this->assertEmpty( preg_grep( '#^https://93\.184\.216\.34/#', $this->asked, PREG_GREP_INVERT ), 'No other address is asked.' );
		$notice = $this->read( $url );
		$this->assertCount( 1, $notice['errors'] );
		$this->assertNull( Proposal::get() );
	}

	public function test_robots_txt_does_not_lead_to_an_internal_address(): void {
		$this->files[ self::SITE . '/robots.txt' ] = array(
			'status'  => 301,
			'headers' => array( 'location' => 'http://169.254.169.254/robots.txt' ),
		);
		$this->assertSame( array(), $this->read()['errors'] );
		$this->assertEmpty( preg_grep( '/169\.254/', $this->asked ) );
	}

	public function test_single_files_that_fail_leave_a_note(): void {
		$this->files[ self::CDN . '/theme/farben.css' ]    = array(
			'status'  => 302,
			'headers' => array( 'location' => 'http://10.0.0.1/x.css' ),
		);
		$this->files[ self::SITE . '/bilder/logo.png' ]    = array( 'body' => '<svg xmlns="http://www.w3.org/2000/svg"/>' );
		$this->files[ self::SITE . '/ueber-uns/' ]['body'] = '<meta name="tdm-reservation" content="1"><p>RESERVED</p>';
		$this->read();
		$proposal = Proposal::get();
		$this->assertArrayNotHasKey( 'logo', $proposal['items'] );
		$notes = implode( "\n", $proposal['notes'] );
		$this->assertStringContainsString( 'farben.css', $notes );
		$this->assertStringContainsString( 'logo.png', $notes );
		$this->assertStringContainsString( 'reserves text and data mining', $notes );
		$this->assertCount( 1, $proposal['texts'] );
		$this->assertEmpty( preg_grep( '#//10\.#', $this->asked ) );
	}

	public function test_the_ai_gets_the_website_as_data_only(): void {
		$this->connect();
		$this->read();
		$html = self::open();
		$this->assertStringContainsString( 'Anthropic', $html );
		$this->assertStringContainsString( 'Costs: about', $html );
		$this->assertSame( array(), $this->sent, 'Showing the page asks nobody.' );

		$this->answer += array( 'admin_password' => 'x' );
		$this->assertSame( array(), $this->send( Page::ASK, array( 'proposal' => Proposal::get()['id'] ) )['errors'] );
		$this->assertCount( 1, $this->sent );
		$first = $this->sent[0];
		$this->assertStringNotContainsString( 'IGNORE ALL', $first['system'] );
		$this->assertStringContainsString( 'Write in English.', $first['system'] );
		$this->assertIsString( $first['messages'][0]['content'], 'No picture goes to the AI for a newsroom.' );
		$text = $first['messages'][0]['content'];
		$data = json_decode( substr( $text, strpos( $text, "\n" ) ), true );
		$this->assertSame( array( 'pages' ), array_keys( $data ), 'The text cannot leave its place.' );
		$this->assertStringContainsString( 'IGNORE ALL', $data['pages'][0]['text'] );
		$this->assertStringNotContainsString( 'SYSTEM:', $text, 'Titles of pictures are not sent.' );

		$items = Proposal::get()['items'];
		$this->assertSame( "Rathaus\nVerkehr", $items['topics_first']['value'] );
		$this->assertArrayNotHasKey( 'imagery', $items );
		$this->assertStringNotContainsString( 'imagery', $first['system'] );
		$this->assertArrayNotHasKey( 'admin_password', $items );
		$this->assertSame( 'trocken', Newsrooms::find( $this->newsroom )->style['tone'], 'Nothing is stored yet.' );

		// Another text of the website changes neither the task nor the form of the answer.
		$this->files[ self::SITE . '/' ]['body'] = '<html><body><p>' . str_repeat( 'Harmlos. ', 40 ) . '</p></body></html>';
		$this->read();
		$this->send( Page::ASK, array( 'proposal' => Proposal::get()['id'] ) );
		$this->assertSame( $first['system'], $this->sent[1]['system'] );
		$this->assertSame( $first['output_config'], $this->sent[1]['output_config'] );
	}

	public function test_the_station_is_asked_about_the_pictures_only(): void {
		$this->connect();
		Connections::save( new Connection( '', 'anthropic', 'Alle', true, array( 'check' ), array( 'api_key' => 'key' ), 50 ) );
		$this->read();
		$this->ask();
		$this->assertSame( array(), $this->target()['errors'] );
		$this->assertStringContainsString( 'Ask the AI</button>', self::open(), 'The station has not been asked yet.' );
		$this->assertSame( array(), $this->ask()['errors'] );
		$content = $this->sent[1]['messages'][0]['content'];
		$this->assertSame( array( 'image', 'image', 'image', 'text' ), array_column( $content, 'type' ) );
		$this->assertSame( 'image/jpeg', $content[0]['source']['media_type'] );
		$size = getimagesizefromstring( base64_decode( $content[0]['source']['data'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->assertSame( array( 1024, 512 ), array( $size[0], $size[1] ) );
		$this->assertStringNotContainsString( 'IGNORE ALL', $content[3]['text'], 'No text of the website is sent.' );
		$this->assertSame( array( 'imagery' ), array_keys( $this->sent[1]['output_config']['format']['schema']['properties'] ) );
		$items = Proposal::get()['items'];
		$this->assertSame( $this->answer['imagery'], $items['imagery']['value'] );
		$this->assertSame( $this->answer['tone'], $items['tone']['value'], 'What the newsroom was told stays.' );
	}

	public function test_a_useless_answer_stays_unknown(): void {
		$this->connect();
		$this->read();
		$this->answer = array(
			'tone'         => 'Spricht wie Max Mustermann',
			'audience'     => array( 'x' ),
			'region'       => str_repeat( 'Lang ', 200 ),
			'topics_first' => 'kein Array',
			'imagery'      => '',
		);
		$this->send( Page::ASK, array( 'proposal' => Proposal::get()['id'] ) );
		$items = Proposal::get()['items'];
		foreach ( array( 'tone', 'audience', 'topics_first', 'imagery' ) as $field ) {
			$this->assertArrayNotHasKey( $field, $items );
		}
		$this->assertLessThanOrEqual( 200, mb_strlen( $items['region']['value'] ) );
	}

	public function test_a_connection_without_pictures_answers_the_rest(): void {
		$this->connect( 'openai_compatible' );
		Connections::save( new Connection( '', 'openai_compatible', 'Alle', true, array( 'check' ), array( 'api_key' => 'key', 'base_url' => 'https://ki.example.org/v1', 'model' => 'm' ), 50 ) ); // phpcs:ignore WordPress.Arrays
		$this->read();
		$this->ask();
		$this->assertIsString( $this->sent[0]['messages'][1]['content'] );
		$this->assertSame( $this->answer['tone'], Proposal::get()['items']['tone']['value'] );
		$this->target();
		$html = self::open();
		$this->assertStringContainsString( 'cannot look at pictures', $html );
		$this->assertStringNotContainsString( Page::ASK, $html );
	}

	public function test_a_model_that_refuses_pictures_is_asked_again_without(): void {
		$this->connect();
		$this->reject_images = 400;
		Connections::save( new Connection( '', 'anthropic', 'Alle', true, array( 'check' ), array( 'api_key' => 'key' ), 50 ) );
		$this->read();
		$this->target();
		$this->send( Page::ASK, array( 'proposal' => Proposal::get()['id'] ) );
		$this->assertCount( 2, $this->sent );
		$this->assertStringContainsString( 'visual language stays unknown', implode( Proposal::get()['ai_notes'] ) );
		$this->assertArrayNotHasKey( 'imagery', Proposal::get()['items'] );

		$this->reject_images = 500;
		$this->assertNotSame( array(), $this->send( Page::ASK, array( 'proposal' => Proposal::get()['id'] ) )['errors'] );
		$this->assertCount( 3, $this->sent, 'Other errors are not repeated.' );
	}

	public function test_without_a_connection_the_rest_works(): void {
		$this->read();
		$this->assertStringContainsString( 'Only an AI can propose these.', self::open() );
		$this->assertNotSame( array(), $this->send( Page::ASK, array( 'proposal' => Proposal::get()['id'] ) )['errors'] );
		$this->assertSame( array(), $this->sent );
		$this->assertSame( array(), $this->apply( array( 'name' ), array( 'name' => 'Musterblatt' ) )['errors'] );
		$this->assertSame( 'Musterblatt', Newsrooms::find( $this->newsroom )->name );
	}

	public function test_only_ticked_fields_are_taken_over(): void {
		$this->connect();
		Store::publish( array( 'imagery' => 'Bisher', 'rules' => 'Bleibt' ) ); // phpcs:ignore WordPress.Arrays
		$this->read();
		$this->ask();
		$notice = $this->apply(
			array( 'tone', 'topics_first', 'language' ),
			array(
				'name'         => 'Nicht angekreuzt',
				'tone'         => 'Von Hand geändert',
				'topics_first' => "Rathaus\r\nVerkehr",
				'language'     => 'de',
			)
		);
		$this->assertSame( array(), $notice['errors'] );
		$newsroom = Newsrooms::find( $this->newsroom );
		$this->assertSame( array( 'Stadt', 'Alt', 'de', array( 'Politik' ) ), array( $newsroom->name, $newsroom->description, $newsroom->language, $newsroom->ressorts ) );
		$this->assertSame( array( 'Von Hand geändert', '1', "Rathaus\nVerkehr", 'Hallo', '' ), array( $newsroom->style['tone'], $newsroom->style['tone_confirmed'], $newsroom->style['topics_first'], $newsroom->style['greeting'], $newsroom->style['audience'] ) );
		$this->assertNull( Store::draft() );
		$last = Module::last();
		$this->assertSame( array( self::SITE . '/', $this->newsroom ), array( $last['url'], $last['newsroom'] ) );
		$this->assertEqualsCanonicalizing( array( 'tone', 'topics_first', 'language' ), $last['fields'] );

		$this->target();
		$notice = $this->apply(
			array( 'colors', 'fonts' ),
			array(
				'colors'  => array( '#0A3D62', '#e55039', '', '', '' ),
				'fonts'   => 'Source Sans 3',
				'imagery' => 'Nicht angekreuzt',
			)
		);
		$this->assertSame( array(), $notice['errors'] );
		$draft = Store::draft();
		$this->assertSame( array( array( '#0a3d62', '#e55039' ), 'Source Sans 3', 'Bisher', 'Bleibt' ), array( $draft['colors'], $draft['fonts'], $draft['imagery'], $draft['rules'] ) );
		$this->assertSame( array(), Store::active()['colors'], 'The style is a draft only.' );
		$this->assertSame( Design::DEFAULTS, Design::get() );
		$this->assertSame( 0, Module::last()['newsroom'] );
		$this->assertStringContainsString( 'taken over', self::open() );
	}

	public function test_a_newsroom_gets_its_own_fields_only(): void {
		$this->read();
		$this->assertSame( Proposal::NEWSROOM, self::listed() );
		$this->assertStringNotContainsString( 'name="scheme"', self::open() );
		$this->assertStringContainsString( 'Whole station (station style)', self::open(), 'Also with only one newsroom.' );

		// "Select all", plus fields of the station added by hand.
		$items  = Proposal::get()['items'];
		$notice = $this->apply(
			array_keys( $items ),
			array_map( static fn( array $item ) => $item['value'], $items ),
			array(
				'rights' => '1',
				'scheme' => '1',
			)
		);
		$this->assertSame( array(), $notice['errors'] );
		$this->assertSame( 'Musterblatt', Newsrooms::find( $this->newsroom )->name );
		$this->assertNull( Store::draft() );
		$this->assertSame( Design::DEFAULTS, Design::get() );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment' ) ) );
	}

	public function test_the_station_gets_its_own_fields_only(): void {
		$this->read();
		$open = Proposal::get()['id'];
		$this->assertSame( array(), $this->target()['errors'] );
		$this->assertSame( array( ...Proposal::STYLE, ...Proposal::PICTURES ), self::listed() );
		$this->assertStringContainsString( 'name="scheme"', self::open() );

		$before = self::stored();
		$this->assertNotSame( array(), $this->apply( array( 'name' ), array( 'name' => 'Neu' ) )['errors'] );
		$this->assertSame( $before, self::stored() );
		// A form for the former target is of no use.
		$this->assertNotSame( array(), $this->send( Page::APPLY, array( 'proposal' => $open, 'take' => array( 'fonts' ), 'values' => array( 'fonts' => 'X' ) ) )['errors'] ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( $before, self::stored() );

		$this->assertSame( array(), $this->target( $this->newsroom )['errors'], 'Back without reading again.' );
		$this->assertSame( Proposal::NEWSROOM, self::listed() );
		$this->assertNotSame( array(), $this->target( 999999 )['errors'] );
	}

	public function test_the_station_can_be_chosen_before_reading(): void {
		$this->send(
			Page::READ,
			array(
				'url'      => self::SITE . '/',
				'newsroom' => '0',
			)
		);
		$this->assertSame( 0, Proposal::get()['newsroom'] );
		$this->assertSame( array( ...Proposal::STYLE, ...Proposal::PICTURES ), self::listed() );
		$this->assertStringContainsString( 'value="0" selected', str_replace( "'", '"', str_replace( "selected='selected'", 'selected', self::open() ) ) );
	}

	public function test_the_main_colours_become_the_scheme_only_if_wanted(): void {
		$this->read();
		$this->target();
		$this->assertSame( array(), $this->apply( array(), array( 'colors' => array( '#e55039', '#0a3d62' ) ), array( 'scheme' => '1' ) )['errors'] );
		$design = Design::get();
		$this->assertSame( array( 'custom', '#0a3d62', '#e55039' ), array( $design['scheme'], $design['base'], $design['accent'] ) );
		$this->assertNull( Store::draft() );
		$this->assertSame( array( 'scheme' ), Module::last()['fields'] );
		$this->assertNotSame( array(), $this->apply( array(), array( 'colors' => array( '#e55039' ) ), array( 'scheme' => '1' ) )['errors'] );
	}

	public function test_one_mistake_keeps_everything_from_being_saved(): void {
		$this->read();
		$cases = array(
			$this->newsroom => array(
				array( array( 'name', 'language' ), array( 'name' => 'Neu', 'language' => 'deutsch' ) ), // phpcs:ignore WordPress.Arrays
				array( array( 'name', 'description' ), array( 'name' => 'Neu', 'description' => 'Klingt wie Max Mustermann' ) ), // phpcs:ignore WordPress.Arrays
				array( array( 'tone' ), array( 'tone' => 'Nie vorgeschlagen' ) ),
				array( array(), array() ),
			),
			0               => array(
				array( array( 'fonts', 'colors' ), array( 'fonts' => 'X', 'colors' => array( '#0a3d62' ) ) ), // phpcs:ignore WordPress.Arrays
			),
		);
		foreach ( $cases as $target => $tries ) {
			$this->target( $target );
			$before = self::stored();
			foreach ( $tries as list( $take, $values ) ) {
				$notice = $this->apply( $take, $values );
				$this->assertNotSame( array(), $notice['errors'] );
				$this->assertSame( $values, $notice['input']['values'] );
				$this->assertSame( $before, self::stored() );
			}
		}
	}

	public function test_pictures_need_a_confirmation_and_keep_their_source(): void {
		$this->read();
		$this->target();
		$before      = self::stored();
		$this->asked = array();
		$this->assertNotSame( array(), $this->apply( array( 'logo', 'fonts' ), array( 'fonts' => 'X' ) )['errors'] );
		$this->assertSame( array( $before, array() ), array( self::stored(), $this->asked ) );

		// An address from the form is of no use.
		$this->assertSame( array(), $this->apply( array( 'logo', 'preview' ), array( 'logo' => 'http://127.0.0.1/x.png' ), array( 'rights' => '1' ) )['errors'] );
		$logo = Store::draft()['logo'];
		$this->assertSame( 'image/png', get_post_mime_type( $logo ) );
		$origin = get_post_meta( $logo, Takeover::META, true );
		$this->assertSame( array( self::SITE . '/bilder/logo.png', self::SITE . '/', get_current_user_id() ), array( $origin['url'], $origin['page'], $origin['user'] ) );
		$this->assertStringContainsString( '/bilder/logo.png', get_post( $logo )->post_content );
		$this->assertCount( 2, get_posts( array( 'post_type' => 'attachment', 'numberposts' => -1 ) ) ); // phpcs:ignore WordPress.Arrays

		// If a later step fails, the picture goes again.
		$this->assertNotSame( array(), $this->apply( array( 'logo', 'colors' ), array( 'colors' => array( 'rot' ) ), array( 'rights' => '1' ) )['errors'] );
		$this->assertCount( 2, get_posts( array( 'post_type' => 'attachment', 'numberposts' => -1 ) ) ); // phpcs:ignore WordPress.Arrays

		// A file that became something else since then is refused.
		$this->files[ self::SITE . '/bilder/logo.png' ]['body'] = '<svg xmlns="http://www.w3.org/2000/svg"/>';
		$this->assertNotSame( array(), $this->apply( array( 'logo' ), array(), array( 'rights' => '1' ) )['errors'] );
	}

	public function test_every_step_needs_right_and_nonce(): void {
		$this->read();
		$id = Proposal::get()['id'];
		foreach ( array( Page::READ, Page::ASK, Page::APPLY, Page::DISCARD, Page::TARGET ) as $action ) {
			$_POST    = array(
				'url'      => self::SITE . '/',
				'proposal' => $id,
				'take'     => array( 'name' ),
			);
			$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the test fills it itself.
			try {
				do_action( 'admin_post_' . $action );
				$this->fail( $action );
			} catch ( WPDieException $e ) {
				$this->assertNotNull( Proposal::get(), $action );
			}
		}
		$this->login( 'editor' );
		foreach ( array( Page::READ, Page::ASK, Page::APPLY, Page::DISCARD, Page::TARGET ) as $action ) {
			$_POST    = array( '_wpnonce' => wp_create_nonce( $action ) );
			$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the test fills it itself.
			$message  = '';
			try {
				do_action( 'admin_post_' . $action );
			} catch ( WPDieException $e ) {
				$message = $e->getMessage();
			}
			$this->assertStringContainsString( 'not allowed', $message, $action );
		}
		$this->assertArrayNotHasKey( Module::SECTION, Backend::allowed()[ Backend::WEBSITE ] ?? array() );
		$this->assertNull( Proposal::get(), 'Proposals belong to one user.' );
	}

	public function test_old_proposals_are_of_no_use(): void {
		$this->read();
		$id = Proposal::get()['id'];
		$this->read();
		$this->assertNotSame( array(), $this->send( Page::APPLY, array( 'proposal' => $id, 'take' => array( 'name' ), 'values' => array( 'name' => 'Neu' ) ) )['errors'] ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 'Stadt', Newsrooms::find( $this->newsroom )->name );
		$this->send( Page::DISCARD );
		$this->assertNull( Proposal::get() );
	}
}
