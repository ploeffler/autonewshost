<?php
/**
 * Tests for the GitHub updater.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Update;

use Autonewshost\Update\GitHubUpdater;
use PHPUnit\Framework\TestCase;

final class GitHubUpdaterTest extends TestCase {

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
}
