<?php
/**
 * Scripts of the show types from before 1.2.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Script;

use Autonewshost\Ai\FakeAi;
use Autonewshost\Ai\Request;
use Autonewshost\Script\Script;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Item;
use Autonewshost\Selection\Selection;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * The file old-types.json was written by the code of version 1.1 with scripts() below. A
 * difference means that approved episodes of existing shows would change.
 */
final class OldTypesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( '__' )->returnArg();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Script and hash of each type, with one and with two presenters, worded by the AI and not.
	 *
	 * @return array<string,array{hash:string,script:array<string,mixed>}>
	 */
	public static function scripts(): array {
		$events  = array();
		$claims  = array();
		$sources = array();
		foreach ( array_slice( require __DIR__ . '/samples.php', 0, 4 ) as $i => list( $language, $title, $summary ) ) {
			$id             = $i + 1;
			$events[]       = new Event( $id, title: $title, summary: $summary, rating: array( 'multiple', 'official', 'single', 'contradictory' )[ $i ], language: $language );
			$claims[ $id ]  = array(
				new Claim( 10 * $id, $id, text: $summary, rating: 'multiple' ),
				new Claim( 10 * $id + 1, $id, text: 'Der Bürgermeister widerspricht.', rating: 'contradictory' ),
				new Claim( 10 * $id + 2, $id, text: 'Das ist frei erfunden.', rating: 'multiple', editorial_verdict: 'falsch' ),
			);
			$sources[ $id ] = array( new SourceRef( 100 * $id, 'kurier.at' ), new SourceRef( 100 * $id + 1, 'APA' ) );
		}
		$result = array();
		foreach ( array( 'main', 'short', 'weekly', 'breaking' ) as $format ) {
			foreach ( array( array(), array( 5, 6 ) ) as $speakers ) {
				foreach ( array( true, false ) as $worded ) {
					$ai     = new FakeAi(
						static function ( Request $r ) use ( $worded, $events ): array {
							foreach ( $events as $event ) {
								if ( $worded && str_contains( $r->prompt, trim( (string) json_encode( $event->title, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), '"' ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
									return array( 'text' => $event->summary );
								}
							}
							return array( 'text' => '' );
						}
					);
					$writer = new Writer(
						new ArrayEventSource( $events, $claims, $sources ),
						$ai,
						static fn(): array => array(
							'station_name' => 'Radio Beispiel',
							'greeting'     => 'Servus',
							'sign_off'     => 'Bis morgen',
						),
						static fn( int $id ): string => 5 === $id ? 'ruhig' : 'knapp'
					);
					$items  = array_map( static fn( Event $e ): Item => new Item( $e, '', 30, 'breaking' === $format, 2 === $e->id, array() ), $events );
					$script = $writer->write(
						new Selection( 'breaking' === $format ? array_slice( $items, 0, 1 ) : $items ),
						array(
							'id'          => 7,
							'newsroom_id' => 1,
							'format'      => $format,
							'language'    => 'de',
							'approval'    => 'auto_rules',
							'speakers'    => $speakers,
						)
					);

					$result[ $format . ' ' . max( 1, count( $speakers ) ) . ( $worded ? ' ai' : ' source' ) ] = array(
						'hash'   => $script->hash(),
						'script' => $script->to_array(),
					);
				}
			}
		}
		return $result;
	}

	public function test_scripts_and_hashes_are_as_before(): void {
		$before = json_decode( file_get_contents( __DIR__ . '/old-types.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertCount( 16, $before );
		$this->assertSame( $before, self::scripts() );
		foreach ( $before as $row ) {
			$this->assertSame( $row['hash'], Script::from_array( $row['script'] )->hash(), 'A stored script keeps its hash.' );
		}
	}
}
