<?php

namespace {
	// Stand-ins for the addresses of the site; the tests set $GLOBALS['anh_nd_test_home'].
	if ( ! function_exists( 'home_url' ) ) {
		function home_url( $path = '' ) {
			return ( $GLOBALS['anh_nd_test_home'] ?? 'https://site.example' ) . $path;
		}
	}
	if ( ! function_exists( 'rest_url' ) ) {
		function rest_url( $path = '' ) {
			return ( $GLOBALS['anh_nd_test_home'] ?? 'https://site.example' ) . '/wp-json/' . ltrim( $path, '/' );
		}
	}
}

namespace Autonewshost\Newsdesk\Tests {

	use Autonewshost\Newsdesk\Connectors\Connector;
	use Autonewshost\Newsdesk\OAuth\ClientFile;
	use Autonewshost\Newsdesk\OAuth\Link;
	use Autonewshost\Newsdesk\OAuth\Session;
	use Autonewshost\Newsdesk\OAuth\Store;
	use PHPUnit\Framework\TestCase;

	/**
	 * Sign-in at a server that reads a public file instead of registering the site (ElevenLabs).
	 */
	final class OAuthClientFileTest extends TestCase {

		private const ISSUER = 'https://api.us.elevenlabs.io';
		private const MCP    = 'https://api.elevenlabs.io/v1/mcp-creative';

		/** @var array<int,array<string,string>> */
		private array $sent = array();

		protected function setUp(): void {
			anh_nd_test_reset();
			$this->sent = array();
		}

		private static function connector(): Connector {
			return new Connector( 'c1', 'custom', 'ElevenLabs', true, self::MCP );
		}

		private function link( bool $public, array $meta = array() ): Link {
			$get = static function ( string $url ) use ( $meta ): ?array {
				if ( str_contains( $url, 'oauth-protected-resource' ) ) {
					return array( 'authorization_servers' => array( self::ISSUER ) );
				}
				return str_contains( $url, 'oauth-authorization-server' ) ? $meta + array(
					'issuer'                                => self::ISSUER,
					'authorization_endpoint'                => 'https://elevenlabs.io/app/oauth/authorize',
					'token_endpoint'                        => self::ISSUER . '/v1/oauth/token',
					'code_challenge_methods_supported'      => array( 'S256' ),
					'client_id_metadata_document_supported' => true,
					'authorization_response_iss_parameter_supported' => true,
				) : null;
			};
			return new Link(
				$get,
				static function (): array {
					throw new \LogicException( 'nothing is registered' );
				},
				function ( string $url, array $fields ): array {
					$this->sent[] = $fields;
					return array(
						'status' => 200,
						'data'   => array(
							'access_token'  => 'ACCESS-1',
							'refresh_token' => 'REFRESH-1',
							'expires_in'    => 3600,
						),
					);
				},
				static fn(): bool => $public
			);
		}

		private static function query_of( string $url ): array {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
			return $q;
		}

		public function test_a_public_site_uses_its_own_file(): void {
			$link = $this->link( true );
			$q    = self::query_of( $link->begin( self::connector(), 7 )['url'] );
			$this->assertSame( 'https://site.example/wp-json/autonewshost/v1/oauth/client', $q['client_id'] );
			$this->assertSame( Link::redirect_uri(), $q['redirect_uri'] );
			$this->assertStringNotContainsString( '.', $q['state'] );
			$this->assertSame( 'S256', $q['code_challenge_method'] );
			$this->assertSame( 'image_video_generation flows user_read', $q['scope'] );

			$r = $link->finish(
				array(
					'state' => $q['state'],
					'code'  => 'abc',
					'iss'   => self::ISSUER,
				),
				7,
				1000
			);
			$this->assertSame( array( 'id' => 'c1' ), $r );
			$this->assertSame( $q['client_id'], $this->sent[0]['client_id'] );
			$this->assertSame( Link::redirect_uri(), $this->sent[0]['redirect_uri'] );
			$this->assertNotEmpty( $this->sent[0]['code_verifier'] );
		}

		public function test_a_private_site_uses_the_shared_file_and_return_page(): void {
			$link = $this->link( false );
			$q    = self::query_of( $link->begin( self::connector(), 7 )['url'] );
			$this->assertSame( 'https://ploeffler.github.io/autonewshost/oauth/client.json', $q['client_id'] );
			$this->assertSame( 'https://ploeffler.github.io/autonewshost/oauth/zurueck.html', $q['redirect_uri'] );
			// The state tells the return page where this site is.
			list( , $encoded ) = explode( '.', $q['state'], 2 );
			$this->assertSame( Link::redirect_uri(), base64_decode( strtr( $encoded, '-_', '+/' ) ) );

			$link->finish(
				array(
					'state' => $q['state'],
					'code'  => 'abc',
					'iss'   => self::ISSUER,
				),
				7,
				1000
			);
			$this->assertSame( ClientFile::SHARED, $this->sent[0]['client_id'] );
			$this->assertSame( ClientFile::SHARED_RETURN, $this->sent[0]['redirect_uri'] );
		}

		public function test_the_shared_file_can_be_asked_for(): void {
			$q = self::query_of( $this->link( true )->begin( self::connector(), 7, true )['url'] );
			$this->assertSame( ClientFile::SHARED, $q['client_id'] );
		}

		public function test_the_answer_must_come_from_the_server_that_was_asked(): void {
			foreach ( array( array( 'iss' => 'https://evil.example' ), array() ) as $iss ) {
				$link  = $this->link( true );
				$state = self::query_of( $link->begin( self::connector(), 7 )['url'] )['state'];
				$this->assertSame( array( 'error' => 'issuer' ), $link->finish( $iss + array( 'state' => $state, 'code' => 'abc' ), 7, 1000 ) );
			}
			$this->assertSame( array(), $this->sent, 'the code is not sent anywhere' );
		}

		public function test_a_new_sign_in_keeps_the_client_of_the_stored_token_until_it_succeeds(): void {
			$link  = $this->link( true );
			$state = self::query_of( $link->begin( self::connector(), 7 )['url'] )['state'];
			$link->finish( array( 'state' => $state, 'code' => 'abc', 'iss' => self::ISSUER ), 7, 1000 );
			$own = Store::get( 'c1' )['client_id'];
			$link->begin( self::connector(), 7, true ); // Abandoned.
			$this->assertSame( $own, Store::get( 'c1' )['client_id'] );

			$renew = array();
			( new Session(
				static function ( string $url, array $fields ) use ( &$renew ): array {
					$renew = $fields;
					return array(
						'status' => 200,
						'data'   => array( 'access_token' => 'ACCESS-2' ),
					);
				}
			) )->access_token( 'c1', self::MCP, 10000 );
			$this->assertSame( $own, $renew['client_id'] );
		}

		public function test_a_server_without_registration_and_without_files_is_refused(): void {
			$link = $this->link( true, array( 'client_id_metadata_document_supported' => false ) );
			$this->assertSame( array( 'error' => 'registration' ), $link->begin( self::connector(), 7 ) );
		}

		public function test_the_file_of_the_site(): void {
			$doc = ClientFile::document();
			$this->assertSame( ClientFile::own_url(), $doc['client_id'] );
			$this->assertSame( array( Link::redirect_uri() ), $doc['redirect_uris'] );
			$this->assertSame( 'none', $doc['token_endpoint_auth_method'] );
			$this->assertArrayNotHasKey( 'client_secret', $doc );
		}

		public function test_private_and_plain_http_sites_are_not_public(): void {
			foreach ( array( 'http://93.184.216.34', 'https://192.168.1.5', 'https://localhost', 'https://nas', 'https://wp.lan', 'https://wp.home.arpa', 'https://wp.fritz.box', 'https://wp.local' ) as $home ) {
				$GLOBALS['anh_nd_test_home'] = $home;
				$this->assertFalse( ClientFile::is_public(), $home );
			}
			unset( $GLOBALS['anh_nd_test_home'] );
		}

		public function test_only_elevenlabs_gets_a_list_of_permissions(): void {
			$this->assertSame( '', ClientFile::scope( 'https://mcp.example.com/mcp' ) );
			$this->assertSame( '', ClientFile::scope( 'https://evilelevenlabs.io/mcp' ) );
		}
	}
}
