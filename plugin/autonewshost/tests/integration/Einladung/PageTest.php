<?php
/**
 * The page behind the link of an invitation.
 *
 * @package Autonewshost
 */

use Autonewshost\Einladung\Acceptance;
use Autonewshost\Einladung\Invitation;
use Autonewshost\Einladung\Mail;
use Autonewshost\Einladung\Page;
use Autonewshost\Einladung\Store;
use Autonewshost\Newsroom\Repository;

/**
 * What the script shows is checked in the browser; here: what the server prints and answers.
 */
class PageTest extends WP_UnitTestCase {

	private const EMAIL = 'mira@example.org';

	private int $room;
	private int $admin;

	public function set_up(): void {
		parent::set_up();
		Autonewshost\Data\Installer::maybe_upgrade();
		delete_option( Autonewshost\Roles\Installer::OPTION );
		Autonewshost\Roles\Installer::maybe_sync();
		$GLOBALS['wp_rest_server'] = null;
		reset_phpmailer_instance();
		$this->room  = Repository::save_newsroom( array( 'name' => 'Morning' ) );
		$this->admin = self::factory()->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Ada Admin',
			)
		);
	}

	public function tear_down(): void {
		unset( $_GET[ Mail::QUERY ] );
		$GLOBALS['wp_rest_server'] = null;
		$GLOBALS['wp_scripts']     = null;
		$GLOBALS['wp_styles']      = null;
		parent::tear_down();
	}

	/**
	 * An invitation with its secrets.
	 *
	 * @return array{id:int,mail:string,copy:string}
	 */
	private function invitation( string $language = 'de' ): array {
		$id = Store::create( $this->room, $this->admin, self::EMAIL, 'editor', 'Hello there', $language );
		return array( 'id' => $id ) + Store::renew( $id, $this->admin );
	}

	/**
	 * The page as a browser gets it for a value in the address.
	 */
	private function html( string $value ): string {
		$_GET[ Mail::QUERY ] = $value;
		ob_start();
		Page::render( Page::language() );
		return (string) ob_get_clean();
	}

	/**
	 * Asks one of the open routes.
	 *
	 * @param array<string,mixed> $body Body.
	 */
	private function ask( string $path, array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/autonewshost/v1/einladung/' . $path );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		return rest_do_request( $request );
	}

	public function test_opening_changes_nothing_and_tells_nothing(): void {
		$invitation = $this->invitation();
		self::factory()->user->create( array( 'user_email' => self::EMAIL ) );
		$before = get_post_meta( $invitation['id'] );
		foreach ( array( 'mail', 'copy' ) as $kind ) {
			$html = $this->html( $invitation[ $kind ] );
			foreach ( array( $invitation[ $kind ], self::EMAIL, 'example.org"', 'Hello there', 'Ada Admin', 'Morning' ) as $private ) {
				$this->assertStringNotContainsString( $private, $html );
			}
		}
		$this->assertSame( $before, get_post_meta( $invitation['id'] ) );
		$this->assertSame( Invitation::OPEN, Store::get( $invitation['id'] )->state );
		$this->assertSame( 0, count( tests_retrieve_phpmailer_instance()->mock_sent ) );
	}

	public function test_the_page_is_the_same_whether_the_address_has_an_account(): void {
		$secret = $this->invitation()['copy'];
		$before = $this->html( $secret );
		self::factory()->user->create( array( 'user_email' => self::EMAIL ) );
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		$this->assertSame( $before, $this->html( $secret ) );
	}

	public function test_before_the_proof_the_answer_names_neither_address_nor_account(): void {
		$secret = $this->invitation()['copy'];
		self::factory()->user->create( array( 'user_email' => self::EMAIL ) );
		$seen = $this->ask( 'ansehen', array( 'secret' => $secret ) );
		$this->assertStringNotContainsString( self::EMAIL, (string) wp_json_encode( $seen->get_data() ) );
		$this->assertNull( $seen->get_data()['account'] );
	}

	public function test_the_headers_keep_the_secret(): void {
		$headers = Page::headers();
		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
		$this->assertSame( 'no-referrer', $headers['Referrer-Policy'] );
		$this->assertStringContainsString( 'noindex', $headers['X-Robots-Tag'] );
		$this->assertSame( 1, has_filter( 'do_parse_request', array( Page::class, 'serve' ) ) );
		$this->assertTrue( Page::serve( true ), 'Other requests go on.' );
	}

	public function test_it_stands_alone_and_needs_no_foreign_files(): void {
		add_action(
			'wp_head',
			static function (): void {
				echo 'THEME';
			}
		);
		$html = $this->html( $this->invitation()['mail'] );
		$this->assertStringNotContainsString( 'THEME', $html );
		$this->assertStringContainsString( 'annahme.js', $html );
		$this->assertStringContainsString( 'annahme.css', $html );
		$this->assertStringContainsString( 'noindex', $html );
		preg_match_all( '/<(?:script|link|img)[^>]+(?:src|href)=["\'](https?:[^"\']+)/', $html, $files );
		$this->assertNotEmpty( $files[1] );
		foreach ( $files[1] as $file ) {
			$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $file, PHP_URL_HOST ), $file );
		}
	}

	public function test_it_speaks_the_language_of_the_invitation(): void {
		$files = array();
		$spy   = static function ( $file, $handle ) use ( &$files ) {
			$files[ $handle ][] = basename( (string) $file );
			return $file;
		};
		add_filter( 'load_script_translation_file', $spy, 5, 2 );
		$html = $this->html( $this->invitation( 'de' )['mail'] );
		remove_filter( 'load_script_translation_file', $spy, 5 );
		$this->assertStringContainsString( '<html lang="de">', $html );
		$this->assertStringContainsString( '-de_DE-', implode( ' ', $files[ Page::HANDLE ] ), 'The texts of the script.' );
		$this->assertSame( 'en_US', determine_locale() );
		// The short address after the login keeps it, everything else is the language of the website.
		$this->assertStringContainsString( '<html lang="de">', $this->html( 'de' ) );
		foreach ( array( '', 'xx', '1-' . str_repeat( 'a', 64 ) ) as $value ) {
			$_GET[ Mail::QUERY ] = $value;
			$this->assertSame( 'en', Page::language() );
		}
		$_GET[ Mail::QUERY ] = array( 'de' );
		$this->assertSame( 'en', Page::language() );
	}

	public function test_login_and_logout_lead_back_without_the_secret(): void {
		$secret = $this->invitation()['mail'];
		$here   = add_query_arg( Mail::QUERY, 'de', home_url( '/' ) );
		$this->assertStringContainsString( 'name="redirect_to" value="' . esc_url( $here ) . '"', $this->html( $secret ) );

		wp_set_current_user( $this->admin );
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		$html                  = $this->html( $secret );
		$this->assertStringNotContainsString( 'name="pwd"', $html );
		$this->assertStringContainsString( '"nonce":"' . wp_create_nonce( 'wp_rest' ), $html );
		$this->assertStringContainsString( rawurlencode( $here ), $html );
		$this->assertStringNotContainsString( $secret, $html );
	}

	public function test_errors_come_in_the_language_of_the_page_and_name_the_field(): void {
		$english = $this->ask( 'ansehen', array( 'secret' => 'x' ) )->get_data()['message'];
		$filter  = static fn( $text, $id, $domain ) => 'autonewshost' === $domain ? '[' . Mail::locale( 'de' ) . '|' . (int) is_textdomain_loaded( 'autonewshost' ) . '] ' . $id : $text;
		add_filter( 'gettext', $filter, 10, 3 );
		$german  = $this->ask(
			'ansehen',
			array(
				'secret'   => 'x',
				'language' => 'de',
			)
		)->get_data()['message'];
		remove_filter( 'gettext', $filter, 10 );
		$this->assertStringStartsWith( '[de_DE|1] ', $german );
		$this->assertSame( $english, $this->ask( 'ansehen', array( 'secret' => 'x' ) )->get_data()['message'], 'The language of the request is back.' );

		$mail = $this->invitation()['mail'];
		$data = $this->ask(
			'annehmen',
			array(
				'secret'   => $mail,
				'login'    => 'ü',
				'password' => 'short',
			)
		)->get_data();
		$this->assertSame( 'anh_invalid', $data['code'] );
		$this->assertSame( array( 'login', 'password' ), array_keys( (array) $data['data']['params'] ) );
		$this->assertCount( 2, $data['data']['errors'] );
	}

	public function test_the_language_survives_the_mail_with_the_code(): void {
		$inside = Mail::in(
			'de',
			static function (): array {
				$before = __( 'Editor', 'autonewshost' );
				Mail::in( 'fr', static fn(): string => __( 'Editor', 'autonewshost' ) );
				return array( $before, __( 'Editor', 'autonewshost' ) );
			}
		);
		$this->assertNotSame( 'Editor', $inside[0] );
		$this->assertSame( $inside[0], $inside[1] );
		$this->assertSame( 'Editor', __( 'Editor', 'autonewshost' ) );
	}

	public function test_an_ended_invitation_says_how_it_ended(): void {
		$invitation = $this->invitation();
		Store::move( $invitation['id'], Invitation::OPEN, Invitation::ACCEPTED );
		$used = $this->ask( 'ansehen', array( 'secret' => $invitation['mail'] ) );
		$this->assertSame( array( 410, Invitation::ACCEPTED ), array( $used->get_status(), $used->get_data()['data']['state'] ) );

		$expired = $this->invitation();
		update_post_meta( $expired['id'], '_anh_invitation_end', time() - 1 );
		$this->assertSame( Invitation::EXPIRED, $this->ask( 'ansehen', array( 'secret' => $expired['mail'] ) )->get_data()['data']['state'] );

		$unknown = $this->ask( 'ansehen', array( 'secret' => $invitation['id'] . '-' . str_repeat( 'a', 64 ) ) );
		$this->assertSame( array( 404, Acceptance::UNKNOWN ), array( $unknown->get_status(), $unknown->get_data()['code'] ) );
	}

	public function test_mistakes_of_the_inviting_person_name_the_field(): void {
		wp_set_current_user( $this->admin );
		$request = new WP_REST_Request( 'POST', "/autonewshost/v1/redaktion/{$this->room}/einladungen" );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( '{"email":"no","role":"","language":"en"}' );
		$response = rest_do_request( $request );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array( 'email', 'role' ), array_keys( (array) $response->get_data()['data']['params'] ) );
	}
}
