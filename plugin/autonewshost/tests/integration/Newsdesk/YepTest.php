<?php
/**
 * Yep offers no free check: the result of the last real search stays, and only "Test search" pays for one.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Editor;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Newsdesk\Connections\Usage;
use Autonewshost\Newsdesk\Fetch\Drivers\Yep;
use Autonewshost\Newsdesk\Fetch\Providers;

/**
 * All answers are mocked; every request is counted.
 */
class YepTest extends WP_Ajax_UnitTestCase {

	private const KEY = 'yep-geheim-0123456789';

	/**
	 * Addresses of the requests.
	 *
	 * @var string[]
	 */
	private array $requests = array();

	/**
	 * HTTP code of the mocked answers.
	 *
	 * @var int
	 */
	private int $code = 200;

	/**
	 * Cost in the mocked answers, null for none.
	 *
	 * @var float|null
	 */
	private ?float $cost = 0.004;

	public function set_up(): void {
		parent::set_up();
		ConnectionsPage::register(); // The plugin does this only in the backend.
		foreach ( array( 'core', 'plugins', 'themes' ) as $what ) {
			remove_action( 'admin_init', '_maybe_update_' . $what ); // Would ask WordPress.org for updates.
		}
		remove_action( 'admin_init', 'wp_admin_headers' ); // The output of PHPUnit has already begun.
		remove_action( 'admin_init', 'send_frame_options_header' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = $url;
				$body             = 200 === $this->code ? array(
					'results' => array(),
					'balance' => array( 'after' => 4.996 ),
				) + ( null === $this->cost ? array() : array( 'api_cost' => array( 'cost' => $this->cost ) ) ) : array( 'error' => 'refused ' . self::KEY );
				return array(
					'response' => array( 'code' => $this->code ),
					'body'     => wp_json_encode( $body ),
				);
			},
			10,
			3
		);
		add_filter(
			'wp_redirect',
			static function () {
				throw new RuntimeException( 'redirect' );
			}
		);
	}

	public function tear_down(): void {
		$_POST    = array();
		$_REQUEST = array();
		$_GET     = array();
		parent::tear_down();
	}

	private function yep( ?int $calls = 5 ): Connection {
		return Repository::save( new Connection( '', 'yep', 'Yep', true, array( 'search' ), array( 'key' => self::KEY ), $calls ) );
	}

	/**
	 * Pretends that the last search and the last check were a while ago.
	 *
	 * @param string $id Connection.
	 * @param int    $at Time.
	 */
	private function age( string $id, int $at ): void {
		$rows = get_option( StatusStore::OPTION );
		foreach ( array_intersect( array( 'checked_at', 'called_at', 'error_at' ), array_keys( $rows[ $id ] ) ) as $key ) {
			$rows[ $id ][ $key ] = $at;
		}
		update_option( StatusStore::OPTION, $rows );
	}

	/**
	 * Presses "Test search".
	 *
	 * @param string $id    Connection.
	 * @param bool   $nonce With a valid nonce.
	 * @return array{ok:bool,text:string}|null Notice; null if the action was refused.
	 */
	private function press( string $id, bool $nonce = true ): ?array {
		$post     = array( 'id' => $id ) + ( $nonce ? array( '_wpnonce' => wp_create_nonce( 'anh_nd_connection_test_search' ) ) : array() );
		$_POST    = $post;
		$_REQUEST = $post;
		delete_transient( 'anh_nd_connections_notice' );
		$level = ob_get_level();
		ob_start();
		try {
			do_action( 'admin_post_anh_nd_connection_test_search' );
		} catch ( WPDieException $e ) {
			return null;
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirect', $e->getMessage() );
		} finally {
			while ( ob_get_level() > $level ) { // A refusal has closed it already.
				ob_end_clean();
			}
		}
		return get_transient( 'anh_nd_connections_notice' );
	}

	/**
	 * The status request the page sends when it opens, or with force for "Check" and "Check all".
	 *
	 * @param string $id    Connection.
	 * @param bool   $force Pressed.
	 * @return array<string,mixed>
	 */
	private function request( string $id, bool $force ): array {
		$this->_last_response = '';
		$_POST                = array(
			'id'    => $id,
			'nonce' => wp_create_nonce( 'anh_nd_connection_status' ),
		) + ( $force ? array( 'force' => '1' ) : array() );
		try {
			$this->_handleAjax( 'anh_nd_connection_status' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		return json_decode( $this->_last_response, true )['data'];
	}

	public function test_without_a_search_the_page_says_why_there_is_no_state(): void {
		$c = $this->yep();
		foreach ( array( false, true ) as $force ) {
			$row = $this->request( $c->id, $force );
			$this->assertSame( 'unchecked', $row['state'] );
			$this->assertStringContainsString( 'Yep offers no free check. The state appears after the first search.', $row['detail'] );
		}
		$this->assertSame( array(), $this->requests );
		$keyless = ConnectionsPage::row_data( $c->with_settings( array() ), null );
		$this->assertSame( '', $keyless['detail'], 'Without a key the missing key is the reason' );
	}

	public function test_ok_of_a_real_search_survives_every_check(): void {
		$c = $this->yep();
		Providers::search( 'Haushalt' );
		$this->assertCount( 1, $this->requests );
		$then = time() - 2 * DAY_IN_SECONDS;
		$this->age( $c->id, $then );
		foreach ( array( false, true, true ) as $force ) {
			$row = $this->request( $c->id, $force );
			$this->assertSame( 'ok', $row['state'] );
			$this->assertStringContainsString( 'last search on ' . wp_date( 'Y-m-d H:i', $then ), $row['detail'] );
			$this->assertStringContainsString( '4.996', $row['detail'] );
		}
		$this->assertGreaterThan( $then, StatusStore::get( $c->id )->checked_at );
		$this->assertCount( 1, $this->requests, 'Checking never searches' );
	}

	public function test_an_error_of_a_real_search_survives_every_check(): void {
		$c          = $this->yep();
		$this->code = 402;
		$this->assertNull( Providers::search( 'Haushalt' ) );
		$then = time() - DAY_IN_SECONDS;
		$this->age( $c->id, $then );
		foreach ( array( false, true, true ) as $force ) {
			$row = $this->request( $c->id, $force );
			$this->assertSame( 'error', $row['state'] );
			$this->assertStringContainsString( 'The credit at Yep is too low (HTTP 402). (' . wp_date( 'Y-m-d H:i', $then ), $row['error'] );
		}
		$this->assertCount( 1, $this->requests );
	}

	public function test_a_result_stored_by_version_1_3_stays_with_its_time(): void {
		$c = $this->yep();
		update_option(
			StatusStore::OPTION,
			array(
				$c->id => array(
					'state'      => 'ok',
					'latency_ms' => 80,
					'checked_at' => 1800000000,
				),
			)
		);
		Editor::check( $c, true );
		$status = Editor::check( $c, true );
		$this->assertSame( array( 'ok', 1800000000 ), array( $status->state, $status->called_at ) );
	}

	public function test_a_changed_key_drops_the_result(): void {
		$c = $this->yep();
		Providers::search( 'Haushalt' );
		$this->assertSame( 'ok', Editor::check( $c, true )->state );
		Services::store( 'yep', array( 'key' => 'ein-anderer' ) );
		$c = Repository::get( $c->id );
		$this->assertSame( 'ein-anderer', $c->get( 'key' ) );
		$this->assertSame( 'unchecked', Editor::check( $c, true )->state );
	}

	public function test_a_removed_key_wins_over_the_last_result(): void {
		$c = $this->yep();
		Providers::search( 'Haushalt' );
		$this->assertSame( 'not_configured', Editor::check( $c->with_settings( array() ), true )->state );
	}

	public function test_a_driver_with_its_own_check_replaces_the_last_result(): void {
		$c = Repository::save( new Connection( '', 'tavily', 'Tavily', true, array( 'fetch' ), array( 'key' => 'tav' ), 5 ) );
		StatusStore::record_error( $c->id, 'HTTP 500' );
		$status = Editor::check( $c, true );
		$this->assertSame( Status::OK, $status->state );
		$this->assertNull( $status->called_at );
		StatusStore::record_success( $c->id, 10 );
		$this->code = 401;
		$this->assertSame( Status::ERROR, Editor::check( $c, true )->state );
	}

	public function test_the_test_search_sends_one_search_and_counts_it(): void {
		$c          = $this->yep();
		$this->cost = null;
		$notice     = $this->press( $c->id );
		$this->assertTrue( $notice['ok'], $notice['text'] );
		$this->assertStringContainsString( 'OK', $notice['text'] );
		$this->assertSame( array( Yep::URL ), $this->requests );
		$this->assertSame( 1, Usage::today( $c )['calls'] );
		$this->assertEqualsWithDelta( 0.004, Usage::today( $c )['usd'], 1e-9, 'The documented price when the answer names none' );
		$row = ConnectionsPage::row_data( $c, StatusStore::get( $c->id ) );
		$this->assertSame( 'ok', $row['state'] );
		$this->assertStringContainsString( '4.996', $row['detail'], 'New balance at once' );
	}

	/**
	 * Codes with a reason of their own.
	 *
	 * @return array<string,array{0:int,1:string}>
	 */
	public static function reasons(): array {
		return array(
			'key'      => array( 401, 'Yep rejected the key' ),
			'credit'   => array( 402, 'credit at Yep is too low' ),
			'too many' => array( 429, 'Too many requests' ),
			'other'    => array( 500, 'HTTP 500: refused' ),
		);
	}
	public function test_the_balance_is_in_the_language_of_the_site(): void {
		$c = $this->yep();
		StatusStore::record_meta( $c->id, array( 'balance' => 4.2 ) );
		$german = static fn( string $text, string $key ): string => 'Balance %s USD (last known)' === $key ? 'Guthaben %s USD (zuletzt bekannt)' : $text;
		add_filter( 'gettext_autonewshost', $german, 10, 2 );
		$this->assertSame( 'Guthaben 4.200 USD (zuletzt bekannt)', ( new Yep() )->status( $c )->account );
	}


	/**
	 * @dataProvider reasons
	 *
	 * @param int    $code HTTP code.
	 * @param string $text Part of the reason.
	 */
	public function test_the_test_search_names_the_reason_without_the_key( int $code, string $text ): void {
		$c          = $this->yep();
		$this->code = $code;
		$notice     = $this->press( $c->id );
		$this->assertFalse( $notice['ok'] );
		$this->assertStringContainsString( $text, $notice['text'] );
		$this->assertStringNotContainsString( self::KEY, $notice['text'] . wp_json_encode( get_option( StatusStore::OPTION ) ) );
		$this->assertSame( Status::ERROR, StatusStore::get( $c->id )->state );
		$this->assertCount( 1, $this->requests );
	}

	public function test_the_test_search_sends_nothing_without_limit_right_or_nonce(): void {
		$none = $this->yep( null );
		$this->assertStringContainsString( 'Limit missing', $this->press( $none->id )['text'] );
		$used = $this->yep( 1 );
		Usage::record( $used );
		$this->assertStringContainsString( 'Limit reached', $this->press( $used->id )['text'] );
		$other = Repository::save( new Connection( '', 'tavily', 'Tavily', true, array( 'fetch' ), array( 'key' => 'tav' ), 5 ) );
		$this->assertFalse( $this->press( $other->id )['ok'], 'Only for Yep' );

		$c = $this->yep();
		$this->assertNull( $this->press( $c->id, false ), 'No nonce' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNull( $this->press( $c->id ), 'No right' );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( 0, Usage::today( $c )['calls'] );
	}

	public function test_the_button_shows_its_price_and_rendering_searches_nothing(): void {
		$this->yep();
		$_GET = array( 'section' => 'search' );
		ob_start();
		ConnectionsPage::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( "Test search (0.004\u{a0}USD)", html_entity_decode( $html ) );
		$this->assertStringContainsString( 'Yep offers no free check.', $html );
		$this->assertStringNotContainsString( self::KEY, $html );
		$this->assertSame( array(), $this->requests );
	}
}
