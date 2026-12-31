<?php
/**
 * The sign-in file in WordPress: the open route and the box on the connector card.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\OAuth\Admin;
use Autonewshost\Newsdesk\OAuth\ClientFile;

/**
 * Sign-in with a file.
 */
class OAuthClientFileWpTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = null;
	}

	public function test_the_file_is_read_without_an_account_and_holds_only_addresses(): void {
		wp_set_current_user( 0 );
		$answer = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/autonewshost/v1/oauth/client' ) );
		$this->assertSame( 200, $answer->get_status() );
		$data = $answer->get_data();
		$this->assertSame( ClientFile::own_url(), $data['client_id'] );
		$this->assertSame( array( admin_url( 'admin-post.php?action=anh_nd_oauth_return' ) ), $data['redirect_uris'] );
		$this->assertSame(
			array( 'client_id', 'client_uri', 'client_name', 'redirect_uris', 'grant_types', 'response_types', 'token_endpoint_auth_method' ),
			array_keys( $data )
		);
	}

	public function test_the_card_of_an_elevenlabs_connector_names_the_shared_return_page_for_a_private_site(): void {
		ob_start();
		Admin::render_box( new Connector( 'c1', 'custom', 'ElevenLabs', true, 'https://api.elevenlabs.io/v1/mcp-creative' ) );
		$html = (string) ob_get_clean();
		// The test site is http://example.org, which no provider can read.
		$this->assertStringContainsString( ClientFile::SHARED_RETURN, $html );
		$this->assertStringNotContainsString( 'name="shared"', $html );
	}

	public function test_other_connectors_show_nothing_about_a_file(): void {
		ob_start();
		Admin::render_box( new Connector( 'c2', 'custom', 'Other', true, 'https://mcp.example.com/mcp' ) );
		$this->assertStringNotContainsString( 'sign-in file', (string) ob_get_clean() );
	}
}
