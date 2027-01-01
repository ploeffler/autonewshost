<?php
/**
 * Tests for the GitHub updater.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Update;

use Autonewshost\Update\GitHubUpdater;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class GitHubUpdaterTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function release( array $data = array() ): array {
		return $data + array(
			'tag_name' => 'v1.0.0',
			'assets'   => array(
				array(
					'name'                 => 'autonewshost-wporg.zip',
					'browser_download_url' => 'https://example.test/wporg.zip',
				),
				array(
					'name'                 => 'autonewshost.zip',
					'browser_download_url' => 'https://example.test/autonewshost.zip',
				),
			),
		);
	}

	public function test_takes_the_build_with_the_updater(): void {
		$release = GitHubUpdater::parse_release( $this->release() );
		$this->assertSame( '1.0.0', $release['version'] );
		$this->assertSame( 'https://example.test/autonewshost.zip', $release['package'] );
	}

	public function test_ignores_drafts_prereleases_and_other_releases(): void {
		$this->assertNull( GitHubUpdater::parse_release( $this->release( array( 'draft' => true ) ) ) );
		$this->assertNull( GitHubUpdater::parse_release( $this->release( array( 'prerelease' => true ) ) ) );
		// Releases of the old Python project carry no plugin ZIP.
		$this->assertNull( GitHubUpdater::parse_release( $this->release( array( 'assets' => array() ) ) ) );
	}

	public function test_errors_are_named(): void {
		$this->assertSame( 'no_release', GitHubUpdater::interpret( 404, '', null )['error'] );
		$this->assertSame( 'rate_limit', GitHubUpdater::interpret( 403, '0', null )['error'] );
		$this->assertSame( 'unreachable', GitHubUpdater::interpret( 500, '', null )['error'] );
		$this->assertSame( '', GitHubUpdater::interpret( 200, '', $this->release() )['error'] );
	}

	/**
	 * Two-part versions such as 1.2 sort between 1.1.0 and 1.2.1.
	 *
	 * @dataProvider versions
	 */
	public function test_two_part_versions_are_offered( string $installed, string $tag, bool $offered ): void {
		$file = 'autonewshost/autonewshost.php';
		Functions\when( 'plugin_basename' )->justReturn( $file );
		Functions\when( 'get_site_transient' )->justReturn( GitHubUpdater::parse_release( $this->release( array( 'tag_name' => $tag ) ) ) );
		$transient = GitHubUpdater::inject_update(
			(object) array(
				'checked'   => array( $file => $installed ),
				'response'  => array(),
				'no_update' => array(),
			)
		);
		$this->assertSame( $offered, isset( $transient->response[ $file ] ) );
		$this->assertSame( ! $offered, isset( $transient->no_update[ $file ] ) );
	}

	public static function versions(): array {
		return array(
			'1.1.0 to 1.2'           => array( '1.1.0', 'v1.2', true ),
			'test build to 1.2'      => array( '1.1.99', 'v1.2', true ),
			'1.2 is up to date'      => array( '1.2', 'v1.2', false ),
			'1.2 to 1.2.1'           => array( '1.2', 'v1.2.1', true ),
			'1.2 to 1.2.5'           => array( '1.2', 'v1.2.5', true ),
			'1.2.5 to 1.3'           => array( '1.2.5', 'v1.3', true ),
			'1.3 to 1.4'             => array( '1.3', 'v1.4', true ),
			'1.4 to 1.5'             => array( '1.4', 'v1.5', true ),
			'1.5 to 1.6'             => array( '1.5', 'v1.6', true ),
			'1.6 to 1.6.5'           => array( '1.6', 'v1.6.5', true ),
			'no way back from 1.2.1' => array( '1.2.1', 'v1.2', false ),
		);
	}
}
