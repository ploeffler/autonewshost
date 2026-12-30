<?php
/**
 * Addresses and models in the drivers agree with data/ki-anbieter.json.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\Providers;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\AI\Verdict;
use Autonewshost\Newsdesk\Connections\Editor;

/**
 * No driver reads the file, so that a change there never moves a running connection.
 */
class ProviderFactsTest extends WP_UnitTestCase {

	public function test_every_provider_has_a_driver(): void {
		$this->assertEqualsCanonicalizing( Providers::IDS, array_keys( Verdict::PROVIDERS ) );
		$this->assertEqualsCanonicalizing( Providers::IDS, array_keys( Providers::all() ) );
	}

	public function test_addresses_and_preselected_models_agree(): void {
		foreach ( Verdict::PROVIDERS as $id => $class ) {
			$asked = array();
			$spy   = static function ( $pre, array $args, string $url ) use ( &$asked ): WP_Error {
				$asked[] = $url;
				return new WP_Error( 'test', 'No request leaves the test.' );
			};
			add_filter( 'pre_http_request', $spy, 10, 3 );
			$c      = Editor::create( $id );
			$driver = new $class( $c->with_settings( $c->settings + array( 'api_key' => 'test-0123456789abcdef' ) ) );
			$driver->verify();
			remove_filter( 'pre_http_request', $spy );

			$facts = Providers::get( $id )['facts'];
			$this->assertNotEmpty( $asked, $id );
			$this->assertStringStartsWith( untrailingslashit( preg_replace( '~/openai/?$~', '', $facts['base_url']['value'] ) ), $asked[0], $id );
			$this->assertSame( $facts['model']['value']['id'], $driver->model(), $id );
		}
	}

	public function test_the_free_models_of_openhands_agree(): void {
		$facts = Providers::get( 'openhands' )['facts'];
		$this->assertSame( $facts['free']['value']['models'], OpenHands::FREE_MODELS );
		$this->assertSame( $facts['model']['value']['id'], OpenHands::FREE_MODEL );
		$this->assertSame( $facts['base_url']['value'], OpenHands::CLOUD );
	}
}
