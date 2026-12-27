<?php
/**
 * Login guards of the service accounts, without WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsroom\ServiceAccount;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class ServiceAccountTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'get_user_meta' )->alias( static fn( $id ) => 7 === $id ? '3' : '' );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_guards_are_registered(): void {
		ServiceAccount::protect();
		$this->assertNotFalse( has_filter( 'authenticate', array( ServiceAccount::class, 'deny_authentication' ) ) );
		$this->assertNotFalse( has_filter( 'determine_current_user', array( ServiceAccount::class, 'deny_current_user' ) ) );
		$this->assertNotFalse( has_filter( 'allow_password_reset', array( ServiceAccount::class, 'deny_for_service_account' ) ) );
	}

	public function test_only_service_accounts_are_denied(): void {
		$this->assertSame( 0, ServiceAccount::deny_current_user( 7 ) );
		$this->assertSame( 8, ServiceAccount::deny_current_user( 8 ) );
		$this->assertFalse( ServiceAccount::deny_current_user( false ) );
		$this->assertFalse( ServiceAccount::deny_for_service_account( true, 7 ) );
		$this->assertTrue( ServiceAccount::deny_for_service_account( true, 8 ) );
	}
}
