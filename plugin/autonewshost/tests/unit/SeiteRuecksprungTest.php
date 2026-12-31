<?php
/**
 * The return page of the sign-in on the plugin's website (seite/oauth/) is no open redirector.
 * It runs the script of the page with Node.
 *
 * @package Autonewshost
 */

use PHPUnit\Framework\TestCase;

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.AlternativeFunctions -- no WordPress here: the test runs the page with Node and reads local files.

final class SeiteRuecksprungTest extends TestCase {

	private const SEITE = __DIR__ . '/../../../../seite/oauth/';

	/**
	 * What the script of the page makes of a query: the target or null.
	 */
	private static function ziel( string $query ): ?array {
		$code    = 'process.stdout.write(JSON.stringify(require(process.argv[1]).ziel(process.argv[2])));';
		$process = proc_open( array( 'node', '-e', $code, '--', self::SEITE . 'zurueck.js', $query ), array( 1 => array( 'pipe', 'w' ) ), $pipes );
		$out     = (string) stream_get_contents( $pipes[1] );
		fclose( $pipes[1] );
		self::assertSame( 0, proc_close( $process ) );
		return json_decode( $out, true );
	}

	private static function query( string $target, array $over = array() ): string {
		return '?' . http_build_query(
			$over + array(
				'code'  => 'abc',
				'state' => 'r4nd0m.' . rtrim( strtr( base64_encode( $target ), '+/', '-_' ), '=' ),
			)
		);
	}

	public function test_it_forwards_to_the_return_address_of_the_plugin(): void {
		$r = self::ziel(
			self::query(
				'http://192.168.1.5/blog/wp-admin/admin-post.php?action=anh_nd_oauth_return',
				array(
					'iss'  => 'https://api.us.elevenlabs.io',
					'next' => 'https://evil.example',
				)
			)
		);
		$this->assertStringStartsWith( 'http://192.168.1.5/blog/wp-admin/admin-post.php?action=anh_nd_oauth_return&code=abc&state=r4nd0m.', $r['url'] );
		$this->assertStringContainsString( 'iss=https%3A%2F%2Fapi.us.elevenlabs.io', $r['url'] );
		$this->assertStringNotContainsString( 'evil', $r['url'] );
		$this->assertSame( '192.168.1.5', $r['host'] );
		$this->assertTrue( $r['eigenesNetz'] );
	}

	public function test_only_names_of_the_own_network_go_without_the_confirmation(): void {
		foreach ( array( 'nas', 'wp.local', 'wp.fritz.box', '10.0.0.2', '172.16.0.1', '[::1]', '[fd12::1]' ) as $host ) {
			$this->assertTrue( self::ziel( self::query( "http://$host/wp-admin/admin-post.php?action=anh_nd_oauth_return" ) )['eigenesNetz'], $host );
		}
		foreach ( array( 'example.org', '8.8.8.8', '172.32.0.1', 'lan.example.org', 'fritz.box.example.org', '[2001:db8::1]' ) as $host ) {
			$this->assertFalse( self::ziel( self::query( "https://$host/wp-admin/admin-post.php?action=anh_nd_oauth_return" ) )['eigenesNetz'], $host );
		}
	}

	public function test_it_forwards_nowhere_else(): void {
		$bad = array(
			'https://evil.example/',
			'https://evil.example/?action=anh_nd_oauth_return',
			'https://evil.example/wp-admin/admin-post.php',
			'https://evil.example/wp-admin/admin-post.php?action=other',
			'https://evil.example/wp-admin/admin-post.php?action=anh_nd_oauth_return&action=other',
			'https://user@evil.example/wp-admin/admin-post.php?action=anh_nd_oauth_return',
			'https://evil.example/wp-admin/admin-post.php?action=anh_nd_oauth_return#x',
			'javascript:alert(1)//wp-admin/admin-post.php?action=anh_nd_oauth_return',
			'//evil.example/wp-admin/admin-post.php?action=anh_nd_oauth_return',
		);
		foreach ( $bad as $target ) {
			$this->assertNull( self::ziel( self::query( $target ) ), $target );
		}
		$good = 'https://my.example/wp-admin/admin-post.php?action=anh_nd_oauth_return';
		$this->assertNull( self::ziel( self::query( $good, array( 'code' => '' ) ) ), 'no code and no error' );
		$this->assertNull( self::ziel( '?code=abc&state=nodot' ) );
		$this->assertNull( self::ziel( '?code=abc&state=a.%21%21' ) );
		$this->assertNull( self::ziel( '' ) );
	}

	public function test_the_page_never_forwards_on_its_own(): void {
		$js = (string) file_get_contents( self::SEITE . 'zurueck.js' );
		$this->assertSame( 1, substr_count( $js, 'location.assign' ) );
		$this->assertStringContainsString( "addEventListener('click', () => window.location.assign", $js );
		$this->assertStringNotContainsString( 'http-equiv="refresh"', (string) file_get_contents( self::SEITE . 'zurueck.html' ) );
	}

	public function test_the_shared_sign_in_file_names_itself_and_this_page(): void {
		$file = json_decode( (string) file_get_contents( self::SEITE . 'client.json' ), true );
		$this->assertSame( 'https://ploeffler.github.io/autonewshost/oauth/client.json', $file['client_id'] );
		$this->assertSame( array( 'https://ploeffler.github.io/autonewshost/oauth/zurueck.html' ), $file['redirect_uris'] );
		$this->assertSame( 'none', $file['token_endpoint_auth_method'] );
	}
}
