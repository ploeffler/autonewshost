<?php
/**
 * Invitations over REST: invite, send again, withdraw, look, code, accept, expire, clean up.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Log;
use Autonewshost\Data\Schema;
use Autonewshost\Einladung\Acceptance;
use Autonewshost\Einladung\Invitation;
use Autonewshost\Einladung\Invitations;
use Autonewshost\Einladung\Mail;
use Autonewshost\Einladung\PersonalData;
use Autonewshost\Einladung\Store;
use Autonewshost\Maintenance\Cleanup;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Assignments;
use Autonewshost\Roles\Grants;

/**
 * No mail leaves the test suite of WordPress; the last ones are kept and read here.
 */
class InvitationsTest extends WP_UnitTestCase {

	private const EMAIL    = 'mira@example.org';
	private const PASSWORD = 'a "long" pass\'word';

	private int $room;
	private int $other;
	private int $admin;

	public function set_up(): void {
		parent::set_up();
		Autonewshost\Data\Installer::maybe_upgrade();
		delete_option( Autonewshost\Roles\Installer::OPTION );
		Autonewshost\Roles\Installer::maybe_sync();
		$GLOBALS['wp_rest_server'] = null;
		reset_phpmailer_instance();
		update_option( 'users_can_register', 0 );
		$this->room  = Repository::save_newsroom( array( 'name' => 'Morning & "Evening"' ) );
		$this->other = Repository::save_newsroom( array( 'name' => 'Other' ) );
		$this->admin = self::factory()->user->create(
			array(
				'role'         => 'administrator',
				'display_name' => 'Ada Admin',
			)
		);
		wp_set_current_user( $this->admin );
	}

	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null;
		reset_phpmailer_instance();
		parent::tear_down();
	}

	/**
	 * Sends a request as the current user.
	 *
	 * @param array<string,mixed>|null $body Body.
	 */
	private function call( string $method, string $path, ?array $body = null ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/autonewshost/v1' . $path );
		if ( null !== $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		return rest_do_request( $request );
	}

	/**
	 * Invites as the current user.
	 *
	 * @param array<string,mixed> $input Fields that differ.
	 */
	private function invite( array $input = array(), int $room = 0 ): WP_REST_Response {
		return $this->call(
			'POST',
			'/redaktion/' . ( $room ? $room : $this->room ) . '/einladungen',
			$input + array(
				'email'    => self::EMAIL,
				'role'     => 'editor',
				'language' => 'en',
			)
		);
	}

	/**
	 * Invites and returns id and both secrets.
	 *
	 * @param array<string,mixed> $input Fields that differ.
	 * @return array{id:int,mail:string,copy:string}
	 */
	private function invited( array $input = array() ): array {
		$response = $this->invite( $input );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return array(
			'id'   => $response->get_data()['invitation']['id'],
			'mail' => self::secret( self::mail()->body ),
			'copy' => self::secret( $response->get_data()['link'] ),
		);
	}

	private static function secret( string $text ): string {
		return preg_match( '/' . Mail::QUERY . '=(\d+-[a-f0-9]{64})/', $text, $m ) ? $m[1] : '';
	}

	/**
	 * The newest mail.
	 */
	private static function mail(): object {
		$mailer = tests_retrieve_phpmailer_instance();
		return $mailer->get_sent( count( $mailer->mock_sent ) - 1 );
	}

	private static function mails(): int {
		return count( tests_retrieve_phpmailer_instance()->mock_sent );
	}

	/**
	 * Asks for a code and reads it from the mail.
	 */
	private function code( string $secret ): string {
		$this->assertSame( 200, $this->call( 'POST', '/einladung/code', array( 'secret' => $secret ) )->get_status() );
		$this->assertSame( 1, preg_match( '/\b(\d{6})\b/', self::mail()->body, $m ) );
		return $m[1];
	}

	/**
	 * Accepts as a visitor with a new account.
	 *
	 * @param array<string,mixed> $input Fields that differ.
	 */
	private function accept( string $secret, array $input = array(), int $user = 0 ): WP_REST_Response {
		wp_set_current_user( $user );
		return $this->call(
			'POST',
			'/einladung/annehmen',
			$input + array(
				'secret'   => $secret,
				'login'    => 'mira',
				'password' => self::PASSWORD,
			)
		);
	}

	private function assert_refused( int $status, string $code, WP_REST_Response $response ): void {
		$this->assertSame( array( $status, $code ), array( $response->get_status(), $response->get_data()['code'] ?? '' ), (string) wp_json_encode( $response->get_data() ) );
	}

	public function test_from_the_mail_to_a_new_account(): void {
		$invited = $this->invited( array( 'message' => "Welcome!\n<b>See</b> you" ) );
		$mail    = self::mail();
		$this->assertSame( self::EMAIL, $mail->to[0][0] );
		$this->assertStringContainsString( 'text/plain', $mail->header );
		$this->assertStringContainsString( 'Ada Admin invites you to the newsroom "Morning & "Evening""', $mail->body );
		$this->assertStringContainsString( "Welcome!\nSee you", str_replace( "\r", '', $mail->body ) );
		$this->assertStringContainsString( 'Your role: Editor', $mail->body );

		wp_set_current_user( 0 );
		for ( $i = 0; $i < 3; $i++ ) { // Looking uses nothing up.
			$seen = $this->call( 'POST', '/einladung/ansehen', array( 'secret' => $invited['mail'] ) );
			$this->assertSame( 200, $seen->get_status() );
		}
		$this->assertSame( 'private, no-store', $seen->get_headers()['Cache-Control'] );
		$seen = $seen->get_data();
		$this->assertSame( array( true, self::EMAIL, false, null, 'editor', 'Ada Admin' ), array( $seen['proven'], $seen['address'], $seen['account'], $seen['signed_in'], $seen['role'], $seen['inviter'] ) );
		$this->assertFalse( get_user_by( 'email', self::EMAIL ) );

		$done = $this->accept( $invited['mail'] );
		$this->assertSame( 200, $done->get_status(), (string) wp_json_encode( $done->get_data() ) );
		$user = get_user_by( 'email', self::EMAIL );
		$this->assertSame( array( $user->ID, true, 'mira' ), array( $done->get_data()['user_id'], $done->get_data()['created'], $done->get_data()['login'] ) );
		$this->assertSame( array( 'subscriber' ), $user->roles );
		if ( is_multisite() ) {
			$this->assertSame( array( get_current_blog_id() ), array_keys( get_blogs_of_user( $user->ID ) ) );
		}
		$this->assertSame( array( $this->room => array( 'editor' ) ), Assignments::get( $user->ID ) );
		// As the login form does it.
		$this->assertInstanceOf( WP_User::class, wp_authenticate( 'mira', wp_slash( self::PASSWORD ) ) );
		$this->assertSame( 1, self::mails(), 'Only the invitation was sent.' );

		$this->assert_refused( 410, Acceptance::OVER, $this->accept( $invited['mail'], array( 'login' => 'mira2' ) ) );
		$this->assert_refused( 410, Acceptance::OVER, $this->accept( $invited['copy'], array( 'login' => 'mira2' ) ) );
	}

	public function test_the_mail_is_written_in_the_chosen_language(): void {
		$before = __( 'Editor', 'autonewshost' );
		$german = $this->invite( array( 'language' => 'de' ) );
		$this->assertSame( 200, $german->get_status() );
		$this->assertStringNotContainsString( ': Editor', self::mail()->body );
		$this->assertSame( $before, __( 'Editor', 'autonewshost' ), 'The language of the request is back.' );
		$this->assert_refused( 400, 'anh_invalid', $this->invite( array( 'language' => 'xx' ) ) );
	}

	/**
	 * Languages of the mail on a German site.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function mail_languages(): array {
		return array(
			'German'              => array( 'de' ),
			'English'             => array( 'en' ),
			'without these texts' => array( 'fr' ),
		);
	}

	/**
	 * @dataProvider mail_languages
	 */
	public function test_a_german_site_stays_german_after_the_mail( string $language ): void {
		add_filter( 'locale', static fn(): string => 'de_DE' );
		// The tests run outside the folder of the plugins, where WordPress looks.
		add_filter( 'lang_dir_for_domain', static fn( $path, string $domain ) => 'autonewshost' === $domain ? ANH_ND_DIR . 'languages/' : $path, 10, 2 );
		// WordPress 6.5 loads the file at once and has only this filter.
		add_filter( 'load_textdomain_mofile', static fn( $file, string $domain ) => 'autonewshost' === $domain ? ANH_ND_DIR . 'languages/' . basename( $file ) : $file, 10, 2 );
		unload_textdomain( 'autonewshost', true );
		unset( $GLOBALS['l10n_unloaded']['autonewshost'] ); // A request begins without it.
		Autonewshost\Newsdesk\Plugin::load_textdomain();
		$this->assertSame( 'Redakteur/in', __( 'Editor', 'autonewshost' ) );
		$answer = $this->invite( array( 'language' => $language ) )->get_data();
		$german = str_contains( self::mail()->body, 'Deine Rolle: Redakteur/in' );
		$answer = array( $answer['message'], $answer['invitation']['role_name'], __( 'Editor', 'autonewshost' ) );
		remove_all_filters( 'locale' );
		remove_all_filters( 'lang_dir_for_domain' );
		remove_all_filters( 'load_textdomain_mofile' );
		unload_textdomain( 'autonewshost' );
		Autonewshost\Newsdesk\Plugin::load_textdomain();
		$this->assertSame( 'de' === $language, $german );
		$this->assertSame( array( 'Die Einladung ist unterwegs.', 'Redakteur/in', 'Redakteur/in' ), $answer );
	}

	public function test_changed_unknown_and_replaced_links_are_refused(): void {
		$first = $this->invited();
		$flip  = substr( $first['mail'], 0, -1 ) . ( str_ends_with( $first['mail'], 'a' ) ? 'b' : 'a' );
		foreach ( array( $flip, '', 'x', ( $first['id'] + 1 ) . strstr( $first['mail'], '-' ), $this->room . strstr( $first['mail'], '-' ), $first['mail'] . "\n" ) as $wrong ) {
			$this->assert_refused( 404, Acceptance::UNKNOWN, $this->accept( $wrong ) );
		}

		wp_set_current_user( $this->admin );
		$again = $this->call( 'POST', "/redaktion/{$this->room}/einladungen/{$first['id']}/senden" );
		$this->assertSame( 200, $again->get_status() );
		$mail = self::secret( self::mail()->body );
		$this->assertNotContains( $mail, $first );
		$this->assert_refused( 404, Acceptance::UNKNOWN, $this->accept( $first['mail'] ) );
		$this->assert_refused( 404, Acceptance::UNKNOWN, $this->accept( $first['copy'] ) );

		wp_set_current_user( $this->admin );
		$second = $this->invited( array( 'email' => strtoupper( self::EMAIL ) ) );
		$this->assert_refused( 410, Acceptance::OVER, $this->accept( $mail ) );
		$this->assertSame( 200, $this->accept( $second['mail'] )->get_status() );
	}

	public function test_withdrawn_and_expired_links_are_refused(): void {
		$one = $this->invited();
		$two = $this->invited( array( 'email' => 'two@example.org' ) );
		$url = "/redaktion/{$this->room}/einladungen";
		$this->assertSame( 200, $this->call( 'DELETE', "$url/{$one['id']}" )->get_status() );
		$this->assertSame( 404, $this->call( 'DELETE', "$url/{$one['id']}" )->get_status() );
		$this->assertSame( 404, $this->call( 'POST', "$url/{$one['id']}/senden" )->get_status() );
		$this->assert_refused( 410, Acceptance::OVER, $this->accept( $one['mail'] ) );

		update_post_meta( $two['id'], '_anh_invitation_end', time() - 1 );
		$this->assert_refused( 410, Acceptance::OVER, $this->accept( $two['mail'] ) );
		wp_set_current_user( $this->admin );
		$row = $this->call( 'GET', $url )->get_data()['invitations'];
		$this->assertCount( 1, $row );
		$this->assertTrue( $row[0]['expired'] );

		Cleanup::run(); // Notes that it has expired.
		$this->assertSame( Invitation::EXPIRED, get_post_meta( $two['id'], '_anh_invitation_state', true ) );
		$this->assertSame( 200, $this->call( 'POST', "$url/{$two['id']}/senden" )->get_status() );
		$this->assertSame( 200, $this->accept( self::secret( self::mail()->body ) )->get_status() );
	}

	public function test_two_requests_at_the_same_time_accept_once(): void {
		$invited = $this->invited();
		$second  = null;
		// The second request arrives while the first one creates the account.
		add_filter(
			'pre_user_login',
			function ( $login ) use ( $invited, &$second ) {
				if ( null === $second ) {
					$second = $this->accept( $invited['mail'], array( 'login' => 'other' ) );
				}
				return $login;
			}
		);
		$this->assertSame( 200, $this->accept( $invited['mail'] )->get_status() );
		$this->assert_refused( 410, Acceptance::OVER, $second );
		$this->assertFalse( get_user_by( 'login', 'other' ) );

		// Both have read the old state: the database decides.
		$this->assertTrue( Store::swap( $invited['id'], Store::TRIES, (string) get_post_meta( $invited['id'], Store::TRIES, true ), 'x' ) );
		$this->assertFalse( Store::swap( $invited['id'], Store::TRIES, 'y', 'z' ) );
		$this->assertFalse( Store::move( $invited['id'], Invitation::OPEN, Invitation::ACCEPTED ) );
	}

	public function test_an_account_that_cannot_be_created_leaves_the_link_usable(): void {
		$invited = $this->invited();
		add_filter( 'pre_user_login', '__return_empty_string' );
		$this->assert_refused( 400, 'anh_invalid', $this->accept( $invited['mail'] ) );
		remove_filter( 'pre_user_login', '__return_empty_string' );
		$this->assertSame( 200, $this->accept( $invited['mail'] )->get_status() );
	}

	public function test_name_and_password_are_checked(): void {
		$invited = $this->invited();
		foreach ( array(
			array( 'login' => '' ),
			array( 'login' => 'mi<ra' ),
			array( 'login' => get_userdata( $this->admin )->user_login ),
			array( 'login' => 'somebody@else.example' ),
			array( 'password' => 'short' ),
			array( 'password' => 'long enough \\ but' ),
			array( 'password' => array( 'x' ) ),
		) as $input ) {
			$this->assert_refused( 400, 'anh_invalid', $this->accept( $invited['mail'], $input ) );
		}
		$this->assertSame( 200, $this->accept( $invited['mail'] )->get_status() );
	}

	public function test_the_copied_link_needs_the_code_from_the_mail(): void {
		$account = self::factory()->user->create( array( 'user_email' => self::EMAIL ) );
		$secret  = $this->invited()['copy'];
		wp_set_current_user( 0 );
		$seen = $this->call( 'POST', '/einladung/ansehen', array( 'secret' => $secret ) )->get_data();
		$this->assertSame( array( false, 'm…@example.org', null, null ), array( $seen['proven'], $seen['address'], $seen['account'], $seen['signed_in'] ) );
		$this->assert_refused( 403, Acceptance::CODE, $this->accept( $secret ) );
		$this->assert_refused( 403, Acceptance::CODE, $this->accept( $secret, array( 'code' => '123456' ) ) );

		$code  = $this->code( $secret );
		$wrong = '000000' === $code ? '000001' : '000000';
		$this->assert_refused( 403, Acceptance::CODE, $this->accept( $secret, array( 'code' => $wrong ), $account ) );
		$this->assert_refused( 403, Acceptance::CODE, $this->call( 'POST', '/einladung/ansehen', array( 'secret' => $secret, 'code' => $wrong ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assertTrue( $this->call( 'POST', '/einladung/ansehen', array( 'secret' => $secret, 'code' => $code ) )->get_data()['account'] ); // phpcs:ignore WordPress.Arrays
		$this->assertSame( 200, $this->accept( $secret, array( 'code' => " $code " ), $account )->get_status() );
	}

	public function test_codes_run_out(): void {
		$invited = $this->invited();
		$secret  = $invited['copy'];
		wp_set_current_user( 0 );
		$code  = $this->code( $secret );
		$wrong = '000000' === $code ? '000001' : '000000';
		$this->assert_refused( 429, Acceptance::LIMITED, $this->call( 'POST', '/einladung/code', array( 'secret' => $secret ) ) );
		for ( $i = 0; $i < Acceptance::CODE_TRIES; $i++ ) {
			$this->assert_refused( 403, Acceptance::CODE, $this->accept( $secret, array( 'code' => $wrong ) ) );
		}
		$this->assert_refused( 429, Acceptance::LIMITED, $this->accept( $secret, array( 'code' => $code ) ) );

		// A new code, but too late.
		update_post_meta( $invited['id'], Store::CODES, '1/' . ( time() - 61 ) );
		$code = $this->code( $secret );
		update_post_meta( $invited['id'], Store::CODE, preg_replace( '#/\d+/#', '/' . time() . '/', get_post_meta( $invited['id'], Store::CODE, true ) ) );
		$this->assert_refused( 403, Acceptance::CODE, $this->accept( $secret, array( 'code' => $code ) ) );

		update_post_meta( $invited['id'], Store::CODES, Acceptance::MAX_CODES . '/1' );
		$this->assert_refused( 429, Acceptance::LIMITED, $this->call( 'POST', '/einladung/code', array( 'secret' => $secret ) ) );
		$this->assert_refused( 400, 'anh_invalid', $this->call( 'POST', '/einladung/code', array( 'secret' => $invited['mail'] ) ) );
	}

	public function test_a_link_can_be_tried_thirty_times(): void {
		$secret = $this->invited()['mail'];
		for ( $i = 0; $i < Acceptance::MAX_TRIES; $i++ ) {
			$this->assertSame( 400, $this->accept( $secret, array( 'password' => 'short' ) )->get_status() );
		}
		$this->assert_refused( 429, Acceptance::LIMITED, $this->accept( $secret ) );
	}

	public function test_an_existing_account_must_be_logged_in_and_keeps_its_roles(): void {
		$account = self::factory()->user->create(
			array(
				'user_email' => self::EMAIL,
				'role'       => 'author',
			)
		);
		Assignments::set( $account, $this->room, array( 'producer' ) );
		Assignments::set( $account, $this->other, array( 'approver' ) );
		$stranger = self::factory()->user->create();
		$secret   = $this->invited()['mail'];

		$this->assert_refused( 401, Acceptance::LOGIN, $this->accept( $secret ) );
		$this->assert_refused( 403, Acceptance::ACCOUNT, $this->accept( $secret, array(), $stranger ) );
		$done = $this->accept( $secret, array(), $account );
		$this->assertSame( array( 200, false ), array( $done->get_status(), $done->get_data()['created'] ) );
		$this->assertSame( array( 'editor', 'producer' ), Assignments::roles( $account, $this->room ) );
		$this->assertSame( array( 'approver' ), Assignments::roles( $account, $this->other ) );
		$this->assertSame( array( 'author' ), get_userdata( $account )->roles );
		$this->assertNull( Assignments::get( $stranger ) );
	}

	public function test_somebody_logged_in_cannot_accept_for_an_address_without_an_account(): void {
		$this->assert_refused( 403, Acceptance::ACCOUNT, $this->accept( $this->invited()['mail'], array(), self::factory()->user->create() ) );
		$this->assertFalse( get_user_by( 'email', self::EMAIL ) );
	}

	/**
	 * What can go away between invitation and acceptance.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function losses(): array {
		return array(
			'right of the inviting person' => array( 'right' ),
			'inviting person'              => array( 'person' ),
			'newsroom'                     => array( 'newsroom' ),
			'role'                         => array( 'role' ),
		);
	}

	/**
	 * @dataProvider losses
	 */
	public function test_it_lapses_when_its_ground_is_gone( string $loss ): void {
		$invited = $this->invited();
		$less    = static function ( array $roles ): array {
			unset( $roles['editor'] );
			return $roles;
		};
		if ( 'right' === $loss ) {
			get_userdata( $this->admin )->set_role( 'editor' );
		} elseif ( 'person' === $loss ) {
			self::delete_user( $this->admin );
		} elseif ( 'newsroom' === $loss ) {
			wp_delete_post( $this->room, true );
		} else {
			add_filter( 'anh_roles', $less );
		}
		wp_set_current_user( 0 );
		$this->assert_refused( 410, Acceptance::OVER, $this->call( 'POST', '/einladung/ansehen', array( 'secret' => $invited['mail'] ) ) );
		$this->assertSame( Invitation::OPEN, Store::get( $invited['id'] )->state, 'Looking changes nothing.' );
		$this->assert_refused( 410, Acceptance::OVER, $this->accept( $invited['mail'] ) );
		remove_filter( 'anh_roles', $less );
		$this->assertSame( Invitation::LAPSED, Store::get( $invited['id'] )->state );
		$this->assertFalse( get_user_by( 'email', self::EMAIL ) );
		$this->assertContains( 'invitation_lapsed', array_column( Log::of( 'newsroom', $this->room ), 'action' ) );
	}

	public function test_an_administrator_role_cannot_be_given(): void {
		foreach ( array( 'administrator', 'anh_editor', 'presenter', '', array( 'editor' ) ) as $role ) {
			$this->assert_refused( 400, 'anh_invalid', $this->invite( array( 'role' => $role ) ) );
		}
	}

	public function test_the_answer_says_nothing_about_an_account(): void {
		self::factory()->user->create( array( 'user_email' => 'known@example.org' ) );
		$answers = array();
		$bodies  = array();
		foreach ( array( 'known@example.org', 'nobody@example.org' ) as $email ) {
			$response  = $this->invite( array( 'email' => $email ) );
			$same      = array( self::secret( $response->get_data()['link'] ), self::secret( self::mail()->body ), $email, (string) $response->get_data()['invitation']['id'] );
			$answers[] = array( $response->get_status(), str_replace( $same, '', (string) wp_json_encode( $response->get_data(), JSON_UNESCAPED_SLASHES ) ) );
			$bodies[]  = str_replace( $same, '', self::mail()->body );
		}
		$this->assertSame( preg_replace( '/"(sent|expires)":\d+/', '', $answers[0] ), preg_replace( '/"(sent|expires)":\d+/', '', $answers[1] ) );
		$this->assertSame( $bodies[0], $bodies[1] );
	}

	public function test_secrets_are_in_no_later_answer_log_export_or_table(): void {
		global $wpdb;
		$invited = $this->invited();
		wp_set_current_user( 0 );
		$code = $this->code( $invited['copy'] );
		$seen = $this->call( 'POST', '/einladung/ansehen', array( 'secret' => $invited['copy'], 'code' => $code ) )->get_data(); // phpcs:ignore WordPress.Arrays
		wp_set_current_user( $this->admin );
		$list   = $this->call( 'GET', "/redaktion/{$this->room}/einladungen" )->get_data();
		$export = PersonalData::export( self::EMAIL );
		$log    = $wpdb->get_col( 'SELECT details FROM ' . Schema::table( 'log' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed name.
		$stored = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d", $invited['id'] ) );
		$hashes = array( hash( 'sha256', $invited['mail'] ), hash( 'sha256', $invited['copy'] ), strstr( get_post_meta( $invited['id'], Store::CODE, true ), '/', true ) );
		$this->assertCount( 1, $list['invitations'] );
		$this->assertCount( 1, $export['data'] );
		$this->assertNotEmpty( $log );
		foreach ( array_merge( $hashes, array( substr( $invited['mail'], -64 ), substr( $invited['copy'], -64 ), $code ) ) as $i => $secret ) {
			$this->assertNotEmpty( $secret );
			foreach ( array( $seen, $list, $export, $log ) as $place ) {
				$this->assertStringNotContainsString( $secret, (string) wp_json_encode( $place ) );
			}
			if ( $i > 2 ) {
				$this->assertNotContains( $secret, $stored );
				$this->assertStringNotContainsString( 6 === strlen( $secret ) ? "\n$secret" : $secret, "\n" . implode( "\n", $stored ) );
			}
		}
		$this->assertStringNotContainsString( self::EMAIL, implode( ' ', $log ) );
		$this->assertFalse( get_post_type_object( Store::TYPE )->can_export );
		$this->assertTrue( get_post_type_object( Store::TYPE )->exclude_from_search );
	}

	public function test_nobody_without_the_right_invites(): void {
		$url = "/redaktion/{$this->room}/einladungen";
		$id  = $this->invited()['id'];
		foreach ( array( 'editor', 'operator', '' ) as $role ) {
			$user = self::factory()->user->create();
			if ( $role ) {
				Assignments::set( $user, $this->room, array( $role ) );
			}
			wp_set_current_user( $user );
			$this->assertSame( 403, $this->invite()->get_status() );
			$this->assertSame( 403, $this->call( 'GET', $url )->get_status() );
			$this->assertSame( 403, $this->call( 'POST', "$url/$id/senden" )->get_status() );
			$this->assertSame( 403, $this->call( 'DELETE', "$url/$id" )->get_status() );
		}
		$this->assertSame( 1, self::mails() );
	}

	/**
	 * Logs in an editor-in-chief of the newsroom.
	 */
	private function chief(): int {
		$chief = self::factory()->user->create();
		Assignments::set( $chief, $this->room, array( 'editor_in_chief' ) );
		wp_set_current_user( $chief );
		return $chief;
	}

	public function test_an_editor_in_chief_invites_only_when_an_administrator_allows_it(): void {
		$id  = $this->invited( array( 'email' => 'two@example.org' ) )['id'];
		$url = "/redaktion/{$this->room}/einladungen";
		$this->chief();
		foreach ( array( $this->invite(), $this->call( 'GET', $url ), $this->call( 'POST', "$url/$id/senden" ), $this->call( 'DELETE', "$url/$id" ) ) as $response ) {
			$this->assert_refused( 403, 'anh_forbidden', $response );
			$this->assertStringContainsString( 'Only administrators', $response->get_data()['message'] );
		}
		$this->assertSame( 1, self::mails() );

		Grants::delegate( $this->room, true );
		$invited = $this->invited();
		$this->assertSame( 403, $this->invite( array(), $this->other )->get_status(), 'Another newsroom.' );
		$this->assertSame( 200, $this->accept( $invited['mail'] )->get_status() );
		$this->assertSame( array( 'editor' ), Assignments::roles( get_user_by( 'email', self::EMAIL )->ID, $this->room ) );
	}

	public function test_an_editor_in_chief_gives_no_role_above_their_own(): void {
		$above = $this->invited( array( 'role' => 'operator' ) )['id'];
		$url   = "/redaktion/{$this->room}/einladungen";
		Grants::delegate( $this->room, true );
		$this->chief();
		$this->assert_refused( 403, 'anh_forbidden', $this->invite( array( 'role' => 'operator', 'email' => 'x@example.org' ) ) ); // phpcs:ignore WordPress.Arrays
		$this->assert_refused( 400, 'anh_invalid', $this->invite( array( 'role' => 'administrator' ) ) );
		$list = $this->call( 'GET', $url )->get_data();
		$this->assertContains( 'editor_in_chief', array_column( $list['roles'], 'key' ) );
		$this->assertNotContains( 'operator', array_column( $list['roles'], 'key' ) );
		$this->assertFalse( $list['invitations'][0]['can_change'] );
		$this->assert_refused( 403, 'anh_forbidden', $this->call( 'POST', "$url/$above/senden" ) );
		$this->assert_refused( 403, 'anh_forbidden', $this->call( 'DELETE', "$url/$above" ) );
		// Nor by a new invitation in place of that one.
		$this->assert_refused( 403, 'anh_forbidden', $this->invite() );
		$this->assertSame( Invitation::OPEN, Store::get( $above )->state );
	}

	public function test_the_permission_must_still_hold_when_it_is_accepted(): void {
		Grants::delegate( $this->room, true );
		$chief  = $this->chief();
		$first  = $this->invited()['mail'];
		$second = $this->invited( array( 'email' => 'two@example.org' ) )['mail'];
		Grants::delegate( $this->room, false );
		$this->assert_refused( 410, Acceptance::OVER, $this->accept( $first ) );
		Grants::delegate( $this->room, true );
		Assignments::set( $chief, $this->room, array( 'editor' ) );
		$this->assert_refused( 410, Acceptance::OVER, $this->accept( $second ) );
		$this->assertFalse( get_user_by( 'email', self::EMAIL ) );
	}

	/**
	 * The invitation itself says nothing; whoever has proven the address learns only that it does not hold.
	 */
	public function test_an_editor_in_chief_reaches_neither_themselves_nor_people_above(): void {
		Grants::delegate( $this->room, true );
		$operator = self::factory()->user->create( array( 'user_email' => 'operator@example.org' ) );
		Assignments::set( $operator, $this->room, array( 'operator' ) );
		wp_update_user( array( 'ID' => $this->admin, 'user_email' => 'boss@example.org' ) ); // phpcs:ignore WordPress.Arrays
		$chief = $this->chief();
		foreach ( array( $operator, $this->admin, $chief ) as $user ) {
			wp_set_current_user( $chief );
			$before = Assignments::roles( $user, $this->room );
			$secret = $this->invited( array( 'email' => get_userdata( $user )->user_email ) )['mail'];
			$answer = $this->accept( $secret, array(), $user );
			$this->assert_refused( 410, Acceptance::OVER, $answer );
			$this->assertStringNotContainsString( 'dministrator', $answer->get_data()['message'] );
			$this->assertSame( $before, Assignments::roles( $user, $this->room ) );
		}
	}

	public function test_an_invitation_belongs_to_its_newsroom(): void {
		$id = $this->invited()['id'];
		$this->assertSame( 404, $this->call( 'DELETE', "/redaktion/{$this->other}/einladungen/$id" )->get_status() );
		$this->assertSame( array(), $this->call( 'GET', "/redaktion/{$this->other}/einladungen" )->get_data()['invitations'] );
		$this->assertSame( 404, $this->call( 'GET', '/redaktion/999999/einladungen' )->get_status() );
		$this->assertSame( Invitation::OPEN, Store::get( $id )->state );
	}

	public function test_invitations_of_a_person_are_limited_per_day(): void {
		for ( $i = 0; $i < Invitations::PER_DAY; $i++ ) {
			$this->assertSame( 200, $this->invite( array( 'email' => "p$i@example.org" ) )->get_status() );
		}
		$this->assert_refused( 429, Invitations::LIMITED, $this->invite() );
		$id = Store::pending( $this->room )[0]->id;
		$this->assert_refused( 429, Invitations::LIMITED, $this->call( 'POST', "/redaktion/{$this->room}/einladungen/$id/senden" ) );
	}

	public function test_wrong_input_is_named(): void {
		foreach ( array(
			array( 'email' => 'no address' ),
			array( 'email' => "a@example.org\nBcc: b@example.org" ),
			array( 'message' => str_repeat( 'ä', 501 ) ),
		) as $input ) {
			$this->assert_refused( 400, 'anh_invalid', $this->invite( $input ) );
		}
		$this->assertSame( 200, $this->invite( array( 'message' => str_repeat( 'ä', 500 ) ) )->get_status() );
	}

	public function test_a_mail_that_fails_is_told_and_can_be_sent_again(): void {
		add_filter( 'pre_wp_mail', '__return_false' );
		$response = $this->invite();
		$this->assertSame( array( 200, false, false ), array( $response->get_status(), $response->get_data()['mailed'], $response->get_data()['invitation']['mailed'] ) );
		$this->assertStringContainsString( 'could not be sent', $response->get_data()['message'] );
		wp_set_current_user( 0 );
		$this->assert_refused( 503, Acceptance::MAIL, $this->call( 'POST', '/einladung/code', array( 'secret' => self::secret( $response->get_data()['link'] ) ) ) );
		remove_filter( 'pre_wp_mail', '__return_false' );
		wp_set_current_user( $this->admin );
		$again = $this->call( 'POST', "/redaktion/{$this->room}/einladungen/" . $response->get_data()['invitation']['id'] . '/senden' );
		$this->assertTrue( $again->get_data()['mailed'] );
	}

	public function test_ended_invitations_are_deleted_after_thirty_days(): void {
		$waits   = $this->invited()['id'];
		$used    = $this->invited( array( 'email' => 'used@example.org' ) );
		$gone    = $this->invited( array( 'email' => 'gone@example.org' ) )['id'];
		$expired = $this->invited( array( 'email' => 'expired@example.org' ) )['id'];
		$this->call( 'DELETE', "/redaktion/{$this->room}/einladungen/$gone" );
		$this->assertSame( 200, $this->accept( $used['mail'] )->get_status() );
		update_post_meta( $expired, '_anh_invitation_end', time() - HOUR_IN_SECONDS );

		Cleanup::run( time() + 29 * DAY_IN_SECONDS );
		foreach ( array( $waits, $used['id'], $gone, $expired ) as $id ) {
			$this->assertNotNull( get_post( $id ) );
		}
		Cleanup::run( time() + 31 * DAY_IN_SECONDS );
		$this->assertNotNull( get_post( $waits ), 'Its seven days come first.' );
		foreach ( array( $used['id'], $gone, $expired ) as $id ) {
			$this->assertNull( get_post( $id ) );
			$this->assertSame( array(), (array) get_post_meta( $id ) );
		}
		Cleanup::run( time() + 38 * DAY_IN_SECONDS );
		$this->assertNull( get_post( $waits ) );
		$actions = array_count_values( array_column( Log::of( 'newsroom', $this->room ), 'action' ) );
		$this->assertSame( array( 4, 1, 1, 2 ), array( $actions['invitation_created'], $actions['invitation_withdrawn'], $actions['invitation_accepted'], $actions['invitation_expired'] ) );
	}

	public function test_the_privacy_tools_of_wordpress_know_them(): void {
		$this->invited( array( 'message' => 'Hello <i>' ) );
		$keep      = $this->invited( array( 'email' => 'keep@example.org' ) )['id'];
		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$export    = call_user_func( $exporters['autonewshost-invitations']['callback'], self::EMAIL, 1 );
		$this->assertTrue( $export['done'] );
		$this->assertCount( 1, $export['data'] );
		$this->assertContains( self::EMAIL, array_column( $export['data'][0]['data'], 'value' ) );
		$erased = call_user_func( $erasers['autonewshost-invitations']['callback'], self::EMAIL, 1 );
		$this->assertTrue( $erased['items_removed'] );
		$this->assertSame( array(), PersonalData::export( self::EMAIL )['data'] );
		$this->assertNotNull( get_post( $keep ) );
		$this->assertFalse( PersonalData::erase( '' )['items_removed'] );
	}
}
