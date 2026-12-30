<?php
/**
 * Own videos as blocks of a script.
 *
 * @package Autonewshost
 */

use Autonewshost\Render\Core\OwnVideos;
use Autonewshost\Script\OwnVideo;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class OwnVideoTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private static function script(): Script {
		return Script::from_array(
			array(
				'status'   => Script::READY,
				'language' => 'de',
				'segments' => array_map(
					static fn( array $s ): array => array(
						'type'     => $s[0],
						'text'     => $s[1],
						'event_id' => $s[2] ?? 0,
						'origin'   => Segment::ORIGIN_TEMPLATE,
					),
					array( array( 'intro', 'Guten Abend.' ), array( 'headlines', 'Die Themen.' ), array( 'story', 'Erstens.', 7 ), array( 'story', 'Zweitens.', 8 ), array( 'outro', 'Bis bald.' ) )
				),
			)
		);
	}

	private static function video( array $change = array() ): Segment {
		return OwnVideo::segment(
			$change + array(
				'id'      => 5,
				'version' => 2,
				'seal'    => 'abc',
				'title'   => 'Film',
				'source'  => 'Own camera',
				'start'   => 1,
				'end'     => 4.5,
			)
		);
	}

	private static function place( string ...$places ): Script {
		return OwnVideo::insert(
			self::script(),
			array_map(
				static fn( string $place ): array => array(
					'place'   => $place,
					'segment' => self::video( array( 'title' => $place ) ),
				),
				$places
			)
		);
	}

	/** Titles of the videos between the types of the spoken blocks. */
	private static function order( Script $script ): string {
		return implode( ' ', array_map( static fn( Segment $s ): string => $s->is_video() ? '[' . $s->video['title'] . ']' : $s->type, $script->segments ) );
	}

	public function test_every_place(): void {
		$script = self::place( 'end', 'start', 'intro', 'story_1', 'headlines', 'close', 'story_2', 'intro' );
		$this->assertSame( '[start] intro [intro] [intro] headlines [headlines] story [story_1] story [story_2] [close] outro [end]', self::order( $script ) );
		$this->assertSame( array(), $script->notes );
	}

	public function test_a_place_the_episode_does_not_have_is_the_next_one_before_it(): void {
		$script = self::place( 'story_4' );
		$this->assertSame( 'intro headlines story story [story_4] outro', self::order( $script ) );
		$this->assertSame( array( 'video_moved', 'story_4', 'story_2' ), array( $script->notes[0]['note'], $script->notes[0]['wanted'], $script->notes[0]['place'] ) );
	}

	public function test_the_version_depends_on_everything_that_is_shown(): void {
		$plain = self::script();
		$with  = static fn( array $change ): string => $plain->with_segments( array_merge( array( self::video( $change ) ), $plain->segments ) )->hash();
		$seen  = array( $plain->hash(), $with( array() ) );
		foreach ( array(
			array( 'id' => 6 ),
			array( 'version' => 3 ),
			array( 'seal' => 'x' ),
			array( 'source' => 'Other' ),
			array( 'title' => 'Other' ),
			array( 'start' => 1.1 ),
			array( 'end' => 4 ),
			array( 'sound' => false ),
			array( 'volume' => 90 ),
			array( 'fit' => 'crop' ),
			array( 'missing' => 'skip' ),
		) as $change ) {
			$seen[] = $with( $change );
		}
		$this->assertCount( count( $seen ), array_unique( $seen ) );
		$this->assertSame( $plain->hash(), $plain->with_segments( $plain->segments )->hash() );
		// Stored and read again it is the same version.
		$script = self::place( 'intro' );
		$this->assertSame( $script->hash(), Script::from_array( json_decode( (string) json_encode( $script->to_array() ), true ) )->hash() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/** Captured before there were own videos: approvals given with an older version stay valid. */
	public function test_scripts_without_videos_keep_their_version(): void {
		$this->assertSame( '7e7cbc82c3b6bf9f2dc9cd0314fdb93e0626043824a5c8a09d012a37f06bd7a5', self::script()->hash() );
		$this->assertStringNotContainsString( 'video', (string) json_encode( self::script()->to_array() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	public function test_what_is_spoken_leaves_the_video_out(): void {
		$script = self::place( 'start', 'story_1' );
		$this->assertSame( self::script()->text(), $script->text() );
		$this->assertCount( 5, $script->spoken() );
		$this->assertSame( array( 0, 4 ), array_keys( $script->videos() ) );
		$this->assertEqualsWithDelta( 7.0, $script->video_seconds(), 0.001 );
	}

	public function test_values_are_kept_in_range(): void {
		$data = OwnVideo::data(
			array(
				'volume'  => 900,
				'fit'     => 'x',
				'missing' => 'y',
			)
		);
		$this->assertSame( array( 150, 'pad', 'wait', true ), array( $data['volume'], $data['fit'], $data['missing'], $data['sound'] ) );
	}

	public function test_the_label_has_the_language_of_the_episode(): void {
		$this->assertSame( 'Eigenes Video, Quelle: Ada', OwnVideo::label( 'Ada', 'de_AT' ) );
		$this->assertSame( 'Own video, source: 100 %', OwnVideo::label( '100 %', 'fi' ) );
	}
}
