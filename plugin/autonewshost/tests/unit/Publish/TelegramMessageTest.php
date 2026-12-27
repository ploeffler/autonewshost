<?php
/**
 * Text of a Telegram message.
 *
 * @package Autonewshost
 */

use Autonewshost\Publish\Telegram\Message;
use PHPUnit\Framework\TestCase;

final class TelegramMessageTest extends TestCase {

	public function test_length_counts_utf16_units(): void {
		$this->assertSame( 4, Message::length( 'aü😀' ) );
	}

	public function test_disclosure_and_link_survive_a_long_episode(): void {
		$stories = array_fill( 0, 40, str_repeat( 'Meldung 😀 ', 8 ) );
		$text    = Message::build( 'KI-Hinweis.', str_repeat( 'Titel ', 300 ), $stories, 'https://example.org/e' );
		$this->assertLessThanOrEqual( Message::LIMIT, Message::length( $text ) );
		$this->assertStringStartsWith( 'KI-Hinweis.', $text );
		$this->assertStringEndsWith( "\n\nhttps://example.org/e", $text );

		$short = Message::build( 'KI-Hinweis.', 'Kurz', $stories, '' );
		$this->assertLessThanOrEqual( Message::LIMIT, Message::length( $short ) );
		$this->assertStringContainsString( '• Meldung', $short );
	}
}
