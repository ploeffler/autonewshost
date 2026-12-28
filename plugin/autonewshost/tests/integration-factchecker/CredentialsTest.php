<?php
/**
 * Integration test: credentials while Cross-Source Fact Check is active (W9-C).
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Publish\Telegram;
use Autonewshost\Render\Avatar;
use Autonewshost\Social\Core as Social;
use Autonewshost\Social\Drivers\Mastodon;

require_once dirname( __DIR__ ) . '/integration/LegacyCredentials.php';
require_once dirname( __DIR__ ) . '/integration/Render/MockAvatarDriver.php';

/**
 * The page "Connections" does not exist then, so the pages of 1.0.0 keep their fields.
 */
class CredentialsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		add_filter( 'anh_avatar_drivers', static fn(): array => array( new MockAvatarDriver() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		LegacyCredentials::store();
	}

	public function tear_down(): void {
		Actor::reset();
		parent::tear_down();
	}

	public function test_credentials_of_1_0_keep_working_encrypted(): void {
		$this->assertSame( LegacyCredentials::TELEGRAM, Telegram\Config::token() );
		$this->assertSame( LegacyCredentials::MASTODON, Social\Config::credentials( new Mastodon() )->get( 'token' ) );
		$this->assertSame( LegacyCredentials::AVATAR, Avatar\Config::key() );
		foreach ( LegacyCredentials::SECRETS as $secret ) {
			$this->assertStringNotContainsString( $secret, LegacyCredentials::database() );
		}
	}

	public function test_the_pages_keep_their_fields_and_can_change_the_credentials(): void {
		$html = '';
		foreach ( array( Telegram\Page::class, Social\Page::class, Avatar\Page::class ) as $page ) {
			ob_start();
			$page::render();
			$html .= ob_get_clean();
		}
		foreach ( array( 'name="token"', 'name="fields[token]"', 'name="key"', 'name="driver"' ) as $field ) {
			$this->assertStringContainsString( $field, $html );
		}
		$this->assertStringNotContainsString( 'page=anh-nd-connections', $html );
		foreach ( LegacyCredentials::SECRETS as $secret ) {
			$this->assertStringNotContainsString( $secret, $html );
		}

		$new = '987654:NEUaaBBccDDeeFFggHHiiJJkkLL';
		$this->assertTrue( Telegram\Actions::save( Actor::current(), array( 'token' => $new ) ) );
		$this->assertSame( $new, Telegram\Config::token() );
	}

	public function test_a_key_of_an_unknown_kind_is_encrypted_too(): void {
		// The drivers of the newsdesk are not registered here.
		$this->assertArrayNotHasKey( 'anthropic', Repository::drivers() );
		Repository::save( new \Autonewshost\Newsdesk\Connections\Connection( '', 'anthropic', settings: array( 'api_key' => 'sk-klartext-0123456789' ) ) );
		$this->assertStringNotContainsString( 'sk-klartext', LegacyCredentials::database() );
		$this->assertSame( 'sk-klartext-0123456789', Repository::get( 'anthropic-1' )->get( 'api_key' ) );
	}
}
