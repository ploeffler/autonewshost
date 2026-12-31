<?php
/**
 * Sign-in with a client id metadata document: for servers that register no applications but read a public file
 * (ElevenLabs). A public website serves the file itself; every other website uses the one file and the return page
 * of the plugin's website, which forwards to the site after a click. PKCE stays with the site.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\OAuth;

use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

/**
 * The sign-in file and the choice between the own and the shared one.
 */
final class ClientFile {

	public const SHARED        = 'https://ploeffler.github.io/autonewshost/oauth/client.json';
	public const SHARED_RETURN = 'https://ploeffler.github.io/autonewshost/oauth/zurueck.html';

	private const REST_NAMESPACE = 'autonewshost/v1';
	private const ROUTE          = '/oauth/client';

	/**
	 * Registers the public route of the file.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_route' ) );
	}

	/**
	 * The route: read only and open, because the sign-in server reads it without an account.
	 */
	public static function register_route(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'document' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Address of the file this site serves; it is also the client id.
	 */
	public static function own_url(): string {
		return rest_url( self::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Content of the file this site serves. It holds only public addresses.
	 *
	 * @return array<string,mixed>
	 */
	public static function document(): array {
		return array(
			'client_id'  => self::own_url(),
			'client_uri' => home_url( '/' ),
		) + Flow::registration_body( Link::redirect_uri(), Link::CLIENT_NAME );
	}

	/**
	 * Whether the sign-in server can read the file of this site: https, a public name, public addresses.
	 */
	public static function is_public(): bool {
		foreach ( array( self::own_url(), Link::redirect_uri() ) as $url ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! str_contains( $host, '.' ) || Link::is_local( $url )
				|| preg_match( '/\.(lan|home|home\.arpa|fritz\.box|localdomain)$/', $host ) || ! Url::allowed( $url, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a server is signed in to with a file: it registers nothing itself and says it reads such files.
	 *
	 * @param array<mixed> $server Endpoints from Discovery.
	 */
	public static function applies( array $server ): bool {
		return '' === (string) ( $server['registration_endpoint'] ?? '' ) && ! empty( $server['client_id_metadata'] );
	}

	/**
	 * State for the shared return page: the random value, a dot and the return address of the site.
	 *
	 * @param string $random Random value.
	 */
	public static function shared_state( string $random ): string {
		return $random . '.' . Pkce::b64url( Link::redirect_uri() );
	}

	/**
	 * Whether the address belongs to ElevenLabs.
	 *
	 * @param string $url Address.
	 */
	public static function is_elevenlabs( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return 'elevenlabs.io' === $host || str_ends_with( $host, '.elevenlabs.io' );
	}

	/**
	 * Permissions asked for at the sign-in. ElevenLabs offers many; the plugin asks only for what pictures need.
	 *
	 * @param string $mcp_url Address of the MCP server.
	 */
	public static function scope( string $mcp_url ): string {
		/**
		 * Filters the permissions asked for at a sign-in with a file (space separated, empty = the server decides).
		 *
		 * @param string $scope   Permissions.
		 * @param string $mcp_url Address of the MCP server.
		 */
		return (string) apply_filters( 'anh_nd_oauth_scope', self::is_elevenlabs( $mcp_url ) ? 'image_video_generation flows user_read' : '', $mcp_url );
	}
}
