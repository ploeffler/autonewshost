<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Fetch\Fetcher;
use Autonewshost\Newsdesk\Sources\Discovery;
use DOMDocument;
use PHPUnit\Framework\TestCase;

/**
 * Whitespace and a byte order mark in front of the XML declaration: issue #619.
 */
final class FeedCleanTest extends TestCase {

	private const FEED = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<rss version=\"2.0\"><channel><title>Beispiel</title><item><title>Meldung</title></item></channel></rss>";
	private const BOM  = "\xEF\xBB\xBF";

	public function test_whitespace_before_the_xml_declaration_is_removed(): void {
		$this->assertSame( self::FEED, Fetcher::clean_feed( "\n\n  " . self::FEED ) );
		$this->assertSame( self::FEED, Fetcher::clean_feed( "\t\r\n " . self::FEED ) );
	}

	public function test_bom_before_the_xml_declaration_is_removed(): void {
		$this->assertSame( self::FEED, Fetcher::clean_feed( self::BOM . self::FEED ) );
		$this->assertSame( self::FEED, Fetcher::clean_feed( self::BOM . "\n " . self::FEED ) );
		$this->assertSame( self::FEED, Fetcher::clean_feed( "\n " . self::BOM . self::FEED ) );
	}

	public function test_bom_before_a_feed_without_declaration_is_removed(): void {
		$feed = '<feed xmlns="http://www.w3.org/2005/Atom"><title>Beispiel</title></feed>';
		$this->assertSame( $feed, Fetcher::clean_feed( self::BOM . $feed ) );
	}

	public function test_readable_feeds_stay_as_they_are(): void {
		$this->assertSame( self::FEED, Fetcher::clean_feed( self::FEED ) );
		$this->assertSame( '', Fetcher::clean_feed( '' ) );
		$page = "\n<html><body>Kein Feed</body></html>";
		$this->assertSame( $page, Fetcher::clean_feed( $page ) );
	}

	public function test_broken_xml_is_not_repaired(): void {
		$broken = "<?xml version=\"1.0\"?>\n<rss version=\"2.0\"><channel><title>Beispiel</channel>";
		$this->assertSame( $broken, Fetcher::clean_feed( "\n" . $broken ) );
		$this->assertSame( 'kein xml', Fetcher::clean_feed( self::BOM . 'kein xml' ) );
	}

	public function test_the_cleaned_feed_is_read_where_the_original_is_not(): void {
		$raw = "\n\n" . self::FEED;
		$this->assertFalse( $this->parses( $raw ) );
		$this->assertTrue( $this->parses( Fetcher::clean_feed( $raw ) ) );
		$this->assertFalse( $this->parses( "<?xml version=\"1.0\"?><rss><channel>" ) );
	}

	public function test_the_response_body_of_a_feed_download_is_cleaned(): void {
		$body     = "\n \n" . self::FEED;
		$response = array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array( 'code' => 200 ),
		);
		$clean    = Fetcher::clean_response( $response );
		$this->assertSame( self::FEED, $clean['body'] );
		$this->assertSame( array( 'code' => 200 ), $clean['response'] );
		$this->assertSame( 'kein Feld body', Fetcher::clean_response( 'kein Feld body' ) );
		$this->assertSame( array( 'body' => array( 'x' ) ), Fetcher::clean_response( array( 'body' => array( 'x' ) ) ) );
	}

	public function test_the_feed_search_accepts_whitespace_and_bom(): void {
		$this->assertTrue( Discovery::is_feed( self::FEED ) );
		$this->assertTrue( Discovery::is_feed( "\n\n" . self::FEED ) );
		$this->assertTrue( Discovery::is_feed( self::BOM . self::FEED ) );
		$this->assertTrue( Discovery::is_feed( self::BOM . "\n" . self::FEED ) );
		$this->assertTrue( Discovery::is_feed( '<feed xmlns="http://www.w3.org/2005/Atom">' ) );
		$this->assertFalse( Discovery::is_feed( '<!doctype html><html><body>Kein Feed</body></html>' ) );
		$this->assertFalse( Discovery::is_feed( self::BOM . '<!doctype html><html></html>' ) );
	}

	private function parses( string $xml ): bool {
		$previous = libxml_use_internal_errors( true );
		$ok       = ( new DOMDocument() )->loadXML( $xml, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		return (bool) $ok;
	}
}
