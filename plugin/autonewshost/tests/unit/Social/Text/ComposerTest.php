<?php
/**
 * Post texts: limits per network and a disclosure that is never cut.
 *
 * @package Autonewshost
 */

use Autonewshost\Disclosure\Gate;
use Autonewshost\Social\Text\Composer;
use Autonewshost\Social\Text\Network;
use Autonewshost\Social\Text\Networks;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

final class ComposerTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function facts( array $facts = array() ): array {
		return $facts + array(
			'title'    => 'Abendausgabe, 27.12.2026 18:00 ' . str_repeat( 'Überlänge 😀 ', 40 ),
			'stories'  => array_fill( 0, 30, str_repeat( 'Straße gesperrt ', 5 ) ),
			'events'   => array_combine( range( 1, 30 ), range( 101, 130 ) ),
			'hashtags' => array( 'Österreich', 'Wirtschaft & Finanzen', 'wirtschaft finanzen', '2026', 'Sport', 'Kultur', 'Chronik' ),
			'link'     => 'https://example.org/folge/' . str_repeat( 'a', 60 ) . '/',
			'language' => 'de',
		);
	}

	public function test_every_network_keeps_its_limit_the_disclosure_and_the_link(): void {
		foreach ( Networks::all() as $network ) {
			foreach ( array( false, true ) as $auto ) {
				$draft = Composer::compose( $network, $this->facts( array( 'auto_approved' => $auto ) ) );
				$this->assertNotNull( $draft, $network->id );
				$this->assertLessThanOrEqual( $network->limit, $network->length( $draft->text, $draft->link ), $network->id );
				$this->assertStringStartsWith( $draft->disclosure[ $network->long ? 'description' : 'short' ], $draft->text );
				$this->assertStringContainsString( $draft->link, $draft->text );
				$this->assertLessThanOrEqual( $network->hashtags, count( $draft->hashtags ) );
				$this->assertLessThanOrEqual( $network->title_limit, $network->length( $draft->title ) );
				Gate::assert( $draft->payload() );
			}
		}
	}

	public function test_every_length_of_a_small_network_is_kept(): void {
		for ( $limit = 1; $limit <= 400; $limit++ ) {
			foreach ( array( false, true ) as $bytes ) {
				$network = new Network( 'tiny', $limit, $bytes, 0, 3 );
				$draft   = Composer::compose( $network, $this->facts() );
				if ( $draft ) {
					$this->assertLessThanOrEqual( $limit, $network->length( $draft->text ) );
					$this->assertStringContainsString( $draft->disclosure['short'], $draft->text );
					$this->assertStringContainsString( $draft->link, $draft->text );
				}
			}
		}
	}

	public function test_no_post_if_disclosure_and_link_do_not_fit(): void {
		$this->assertNull( Composer::compose( new Network( 'tiny', 60 ), $this->facts() ) );
	}

	public function test_only_named_stories_count_as_told(): void {
		$draft = Composer::compose( Networks::get( 'mastodon' ), $this->facts() );
		$named = substr_count( $draft->text, '• ' );
		$this->assertGreaterThan( 0, $named );
		$this->assertSame( array_slice( range( 101, 130 ), 0, $named ), array_values( $draft->events ) );
		$this->assertSame( range( 1, $named ), array_keys( $draft->events ) );
	}

	public function test_link_counts_as_the_network_says(): void {
		$link = 'https://example.org/' . str_repeat( 'a', 100 );
		$this->assertSame( 26, Networks::get( 'mastodon' )->length( "ab\n" . $link, $link ) );
	}

	public function test_hashtags_are_clean_and_unique(): void {
		$this->assertSame(
			array( 'Österreich', 'WirtschaftFinanzen', 'a1' ),
			Composer::hashtags( array( 'Österreich', 'Wirtschaft &amp; Finanzen', 'wirtschaft finanzen', '2026', '', '#a1' ) )
		);
	}

	public function test_titles_from_sources_cannot_mention_link_or_tag(): void {
		$draft = Composer::compose(
			Networks::get( 'youtube' ),
			$this->facts(
				array(
					'title'   => 'T',
					'stories' => array( "<b>Neu</b>\n@jemand #tag https://evil.example/x" ),
				)
			)
		);
		$this->assertStringContainsString( '• Neu ＠jemand ＃tag', $draft->text );
		$this->assertStringNotContainsString( 'evil.example', $draft->text );
		$this->assertStringNotContainsString( '<', $draft->text );
	}
}
