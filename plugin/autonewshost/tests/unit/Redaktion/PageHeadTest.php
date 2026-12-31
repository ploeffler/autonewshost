<?php
/**
 * What the workspace puts into the head of its page for the installation as an app.
 *
 * @package Autonewshost
 */

use Autonewshost\Redaktion\Manifest;
use Autonewshost\Redaktion\Page;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class PageHeadTest extends TestCase {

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
			 * Whether pretty permalinks are on.
			 *
			 * @return bool
			 */
			public function using_permalinks(): bool {
				return true;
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
		Functions\when( 'get_page_by_path' )->justReturn( null );
		Functions\when( 'wp_specialchars_decode' )->returnArg();
		Functions\when( 'esc_url' )->returnArg();
		Functions\when( 'esc_attr' )->returnArg();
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
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_the_head_names_the_manifest_and_the_icons(): void {
		ob_start();
		Page::app_head();
		$head = (string) ob_get_clean();
		$this->assertStringContainsString( '<link rel="manifest" href="https://example.test/blog/?anh_redaktion_manifest=1">', $head );
		$this->assertStringContainsString( '<link rel="apple-touch-icon" sizes="180x180" href="https://example.test/wp-content/plugins/autonewshost/assets/branding/app-180.png">', $head );
		$this->assertStringContainsString( '<meta name="theme-color" content="' . Manifest::THEME_COLOR . '">', $head );
		$this->assertStringContainsString( '<meta name="apple-mobile-web-app-title" content="Kanal Eins">', $head );
		$this->assertStringContainsString( '<meta name="apple-mobile-web-app-capable" content="yes">', $head );
	}
}
