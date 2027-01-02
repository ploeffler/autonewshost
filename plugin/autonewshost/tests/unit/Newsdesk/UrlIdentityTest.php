<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Fetch\Url;
use DOMDocument;
use PHPUnit\Framework\TestCase;

/**
 * Identity of addresses with query parts without "=" (XenForo "index.php?threads/titel.123/", WoltLab "index.php?thread/123-titel/").
 */
final class UrlIdentityTest extends TestCase {

	private static function expected( string $normalized ): string {
		return substr( hash( 'sha256', $normalized ), 0, 24 );
	}

	public function test_path_like_query_parts_tell_threads_apart(): void {
		$xenforo_first  = 'https://forum.example/index.php?threads/erster-beitrag.1/';
		$xenforo_second = 'https://forum.example/index.php?threads/zweiter-beitrag.2/';
		$this->assertNotSame( Url::identity( $xenforo_first, 'Erster Beitrag' ), Url::identity( $xenforo_second, 'Zweiter Beitrag' ) );
		$this->assertNotSame( Url::identity( $xenforo_first, 'X' ), Url::identity( 'https://forum.example/index.php', 'X' ), 'Ein Beitrag darf nicht die Kennung der nackten index.php tragen.' );
		$this->assertNotSame(
			Url::identity( 'https://forum.example/index.php?thread/123-titel/', 'A' ),
			Url::identity( 'https://forum.example/index.php?thread/124-titel/', 'A' )
		);
		$this->assertSame( 24, strlen( Url::identity( $xenforo_first, 'X' ) ) );
	}

	public function test_tracking_stays_out_while_the_thread_part_stays_in(): void {
		$xenforo = 'https://forum.example/index.php?threads/erster-beitrag.1/';
		$this->assertSame( Url::identity( $xenforo, 'A' ), Url::identity( 'https://forum.example/index.php?utm_source=rss&threads/erster-beitrag.1/&fbclid=abc', 'B' ) );
		$this->assertNotSame( Url::identity( $xenforo, 'A' ), Url::identity( 'https://forum.example/index.php?utm_source=rss&threads/zweiter-beitrag.2/', 'A' ) );
	}

	public function test_other_addresses_keep_their_identity(): void {
		$this->assertSame( self::expected( 'https://orf.at/stories/123?id=5' ), Url::identity( 'https://orf.at/stories/123?id=5&ref=x', '' ) );
		$this->assertSame( self::expected( 'https://orf.at/stories/123' ), Url::identity( 'https://orf.at/stories/123?print', 'X' ), 'Ein Schalter ohne "=" und ohne "/" bleibt draußen.' );
		$this->assertSame( self::expected( 'https://orf.at/stories/123' ), Url::identity( 'https://orf.at/stories/123', 'X' ) );
		$this->assertSame( self::expected( 'https://orf.at/a?q=Gr%C3%BC%C3%9Fe' ), Url::identity( 'https://orf.at/a?q=Grüße&utm_campaign=z', 'X' ) );
		$this->assertSame( self::expected( 'https://orf.at/a?x=1&y=2' ), Url::identity( 'https://ORF.at/a?x=1&y=2&utm_medium=mail', 'X' ) );
		$this->assertSame( self::expected( 'f|brand in graz' ), Url::identity( '', 'Brand in Graz', 'f' ) );
	}

	public function test_foreign_feed_with_threads_gives_every_item_its_own_identity(): void {
		$feed = 'https://forum.example/forums/-/index.rss';
		$xml  = '<?xml version="1.0" encoding="utf-8"?><rss version="2.0"><channel><title>Forum</title>';
		$urls = array();
		foreach ( array( 'erster-beitrag.1', 'zweiter-beitrag.2', 'dritter-beitrag.3', 'vierter-beitrag.4' ) as $thread ) {
			$url    = 'https://forum.example/index.php?threads/' . $thread . '/';
			$urls[] = $url;
			$xml   .= '<item><title>' . $thread . '</title><link>' . htmlspecialchars( $url, ENT_XML1 ) . '</link></item>';
		}
		$xml .= '</channel></rss>';

		$dom = new DOMDocument();
		$this->assertTrue( $dom->loadXML( $xml ) );
		$uids = array();
		foreach ( $dom->getElementsByTagName( 'item' ) as $item ) {
			$link   = $item->getElementsByTagName( 'link' )->item( 0 )->textContent;
			$title  = $item->getElementsByTagName( 'title' )->item( 0 )->textContent;
			$uids[] = Url::identity( $link, $title, $feed );
		}

		$this->assertCount( 4, $uids );
		$this->assertCount( 4, array_unique( $uids ), 'Jeder Forenbeitrag braucht eine eigene Kennung, sonst bleibt nur einer übrig.' );
		$this->assertNotContains( Url::identity( 'https://forum.example/index.php', '', $feed ), $uids );
		$this->assertSame( array_unique( $urls ), $urls );
	}
}
