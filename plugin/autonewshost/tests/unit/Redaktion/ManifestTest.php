<?php
/**
 * The manifest that lets the workspace be installed as an app.
 *
 * @package Autonewshost
 */

use Autonewshost\Redaktion\Manifest;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ManifestTest extends TestCase {

	/**
	 * The global $wp_rewrite before the test.
	 *
	 * @var mixed
	 */
	private $rewrite;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		$this->rewrite         = $GLOBALS['wp_rewrite'] ?? null;
		$GLOBALS['wp_rewrite'] = new class() {
			/**
			 * Whether the site uses pretty permalinks.
			 *
			 * @var bool
			 */
			public bool $pretty = true;

			/**
			 * Whether pretty permalinks are on.
			 *
			 * @return bool
			 */
			public function using_permalinks(): bool {
				return $this->pretty;
			}

			/**
			 * Whether the address carries index.php.
			 *
			 * @return bool
			 */
			public function using_index_permalinks(): bool {
				return false;
			}
		};

		Functions\when( 'get_option' )->justReturn( false );
		Functions\when( 'get_bloginfo' )->justReturn( 'Kanal Eins' );
		Functions\when( 'determine_locale' )->justReturn( 'de_DE' );
		Functions\when( 'is_rtl' )->justReturn( false );
		Functions\when( '__' )->returnArg();
		Functions\when( 'get_page_by_path' )->justReturn( null );
		Functions\when( 'wp_specialchars_decode' )->returnArg();
		Functions\when( 'add_query_arg' )->alias(
			static fn( $key, $value, $url ) => $url . '?' . $key . '=' . $value
		);
		Functions\when( 'plugins_url' )->alias(
			static fn( $path ) => 'https://example.test/wp-content/plugins/autonewshost/' . $path
		);
		Functions\when( 'home_url' )->alias(
			static fn( $path = '/' ) => 'https://example.test/blog' . $path
		);
	}

	protected function tearDown(): void {
		$GLOBALS['wp_rewrite'] = $this->rewrite;
		unset( $_GET[ Manifest::QUERY ] );
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_the_app_starts_at_the_workspace(): void {
		$data = Manifest::data();
		$this->assertSame( 'https://example.test/blog/redaktion/', $data['start_url'] );
		$this->assertSame( 'https://example.test/blog/redaktion/', $data['scope'] );
		$this->assertSame( 'https://example.test/blog/redaktion/', $data['id'] );
		$this->assertSame( 'standalone', $data['display'] );
	}

	/**
	 * Without pretty permalinks the workspace lives in the query of the site, and the app with it.
	 */
	public function test_without_pretty_permalinks_the_second_address_is_the_app(): void {
		$GLOBALS['wp_rewrite']->pretty = false;
		$data                          = Manifest::data();
		$this->assertSame( 'https://example.test/blog/?anh_redaktion=1', $data['start_url'] );
		$this->assertSame( 'https://example.test/blog/', $data['scope'] );
	}

	public function test_name_language_and_colours_come_from_the_workspace(): void {
		$data = Manifest::data();
		$this->assertSame( 'Newsroom of Kanal Eins', $data['name'] );
		$this->assertSame( 'Kanal Eins', $data['short_name'] );
		$this->assertSame( 'de-DE', $data['lang'] );
		$this->assertSame( 'ltr', $data['dir'] );
		$this->assertSame( Manifest::THEME_COLOR, $data['theme_color'] );
		$this->assertSame( Manifest::BACKGROUND_COLOR, $data['background_color'] );
	}

	public function test_a_language_from_right_to_left_is_named(): void {
		Functions\when( 'is_rtl' )->justReturn( true );
		$this->assertSame( 'rtl', Manifest::data()['dir'] );
	}

	public function test_both_sizes_of_icons_are_named(): void {
		$icons = Manifest::data()['icons'];
		$this->assertCount( 2, $icons );
		$this->assertSame( '192x192', $icons[0]['sizes'] );
		$this->assertSame( 'https://example.test/wp-content/plugins/autonewshost/assets/branding/app-192.png', $icons[0]['src'] );
		$this->assertSame( '512x512', $icons[1]['sizes'] );
		$this->assertSame( 'https://example.test/wp-content/plugins/autonewshost/assets/branding/favicon.png', $icons[1]['src'] );
		foreach ( $icons as $icon ) {
			$this->assertSame( 'image/png', $icon['type'] );
			$this->assertSame( 'any', $icon['purpose'] );
		}
		$this->assertSame( 'https://example.test/wp-content/plugins/autonewshost/assets/branding/app-180.png', Manifest::touch_icon() );
	}

	/**
	 * Browsers fetch the manifest without the login, so nothing but public data may stand in it.
	 */
	public function test_the_manifest_holds_nothing_confidential(): void {
		$this->assertSame(
			array( 'id', 'name', 'short_name', 'description', 'lang', 'dir', 'start_url', 'scope', 'display', 'orientation', 'background_color', 'theme_color', 'icons' ),
			array_keys( Manifest::data() )
		);
	}

	public function test_the_manifest_has_an_address_without_the_login(): void {
		$this->assertSame( 'https://example.test/blog/?anh_redaktion_manifest=1', Manifest::url() );
	}

	public function test_the_request_for_the_manifest_is_recognised(): void {
		$this->assertFalse( Manifest::requested() );
		$_GET[ Manifest::QUERY ] = '1';
		$this->assertTrue( Manifest::requested() );
	}
}
