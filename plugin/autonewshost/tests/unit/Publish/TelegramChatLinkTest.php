<?php
/**
 * Links to Telegram chats.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Publish;

use Autonewshost\Publish\Telegram\ChatLink;
use Autonewshost\Publish\Telegram\Config;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * What becomes a chat, what stays, and what is said about an invitation.
 */
final class TelegramChatLinkTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Links and their chats.
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function links(): array {
		return array(
			array( 't.me/mein_kanal', '@mein_kanal' ),
			array( ' https://t.me/Mein_Kanal/ ', '@Mein_Kanal' ),
			array( 'http://www.t.me/mein_kanal/123', '@mein_kanal' ),
			array( 'https://telegram.me/mein_kanal/123?single&t=5', '@mein_kanal' ),
			array( 'HTTPS://T.ME/mein_kanal#x', '@mein_kanal' ),
			array( 'https://t.me/s/mein_kanal', '@mein_kanal' ),
			array( 'https://t.me/s/mein_kanal/7', '@mein_kanal' ),
			array( 'https://t.me/meine_gruppe/4/9', '@meine_gruppe' ),
			array( 't.me/c/1234567890/5', '-1001234567890' ),
			array( 'https://t.me/c/1234567890/3/5?thread=3', '-1001234567890' ),
			array( 'https://t.me/c/1234567890', '-1001234567890' ),
			array( 'https://t.me/c/42/1', '-1000000000042' ),
			array( ' @mein_kanal ', '@mein_kanal' ),
			array( '-1001234567890', '-1001234567890' ),
			array( '', '' ),
		);
	}

	/**
	 * @dataProvider links
	 */
	public function test_a_link_becomes_a_chat( string $entered, string $chat ): void {
		$this->assertSame( $chat, ChatLink::to_chat( $entered ) );
		$this->assertTrue( '' === $chat || Config::is_chat( $chat ) );
	}

	/**
	 * What leads to no chat, and whether it is an invitation.
	 *
	 * @return array<int,array{0:string,1:bool}>
	 */
	public static function others(): array {
		return array(
			array( 'https://t.me/+AbCdEf123', true ),
			array( 't.me/joinchat/AbCdEf123', true ),
			array( 'https://t.me/addstickers/Tiere', false ),
			array( 'https://t.me/share/url?url=https://example.org', false ),
			array( 'https://t.me/share?url=x', false ),
			array( 'https://t.me/addlist/abc', false ),
			array( 'https://t.me/boost/mein_kanal', false ),
			array( 'https://t.me/mein_bot/app', false ),
			array( 'https://t.me/c/abc/5', false ),
			array( 'https://t.me/c/0/5', false ),
			array( 'https://t.me/c', false ),
			array( 'https://t.me/s', false ),
			array( 'https://t.me/', false ),
			array( 'https://example.org/mein_kanal', false ),
			array( 'https://t.me.example.org/mein_kanal', false ),
			array( 'not a chat', false ),
		);
	}

	/**
	 * @dataProvider others
	 */
	public function test_other_links_are_no_chats( string $entered, bool $invitation ): void {
		$this->assertFalse( Config::is_chat( ChatLink::to_chat( $entered ) ) );
		$this->assertSame( $invitation, str_contains( ChatLink::problem( $entered ), 'invitation' ) );
	}
}
