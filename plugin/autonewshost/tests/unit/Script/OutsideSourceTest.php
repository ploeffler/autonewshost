<?php
/**
 * Tests for a script whose show type brings its own material instead of stories.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Script;

use Autonewshost\Ai\FakeAi;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Selection;
use Autonewshost\Source\ArrayEventSource;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class OutsideSourceTest extends TestCase {

	private FakeAi $ai;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		$this->ai = new FakeAi( array( 'text' => 'Der Spruch des Tages.' ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A format of a show type without news, with a block for the material of its source.
	 *
	 * @param string $id Format id and source id.
	 * @return array<string,mixed>
	 */
	private function format( string $id = 'saying' ): array {
		return array(
			'id'        => $id,
			'title'     => 'Spruch des Tages',
			'kind'      => 'regular',
			'duration'  => array(
				'target' => 30,
				'min'    => 15,
				'max'    => 45,
			),
			'max_items' => 1,
			'source'    => $id,
			'fields'    => array( 'min_rating' => false ),
			'segments'  => array(
				array( 'type' => 'intro' ),
				array( 'type' => $id ),
				array( 'type' => 'outro' ),
			),
		);
	}

	/**
	 * Registers the format and a source that hands back what is given.
	 *
	 * @param callable $material Material of the source.
	 * @param string   $id       Format and source id.
	 */
	private function source( callable $material, string $id = 'saying' ): void {
		$format = $this->format( $id );
		Functions\when( 'apply_filters' )->alias(
			static function ( string $tag, $value ) use ( $format, $material, $id ) {
				if ( 'anh_show_formats' === $tag ) {
					return array( $id => $format ) + (array) $value;
				}
				if ( 'anh_show_sources' === $tag ) {
					return array(
						$id => array(
							'section'  => $id,
							'label'    => 'Spruch des Tages',
							'material' => $material,
						),
					);
				}
				return $value;
			}
		);
	}

	/**
	 * A show of that format.
	 *
	 * @param string $id Format id.
	 * @return array<string,mixed>
	 */
	private function show( string $id = 'saying' ): array {
		return array(
			'id'          => 7,
			'newsroom_id' => 1,
			'format'      => $id,
			'language'    => 'de',
			'approval'    => 'auto_rules',
		);
	}

	private function writer(): Writer {
		$no_words = static fn(): string => '';
		return new Writer( new ArrayEventSource( array() ), $this->ai, static fn(): array => array(), $no_words );
	}

	public function test_the_block_of_the_source_is_the_script(): void {
		$this->source( static fn(): array => array( new Segment( 'saying', 'Heute vor Jahren brannte die Lagerhalle in Graz.' ) ) );

		$script = $this->writer()->write( new Selection(), $this->show() );

		$this->assertSame( Script::READY, $script->status );
		$this->assertSame( array(), $script->notes );
		$this->assertSame( array( 'intro', 'saying', 'outro' ), array_column( $script->segments, 'type' ) );
		$this->assertStringContainsString( 'Lagerhalle', $script->text() );
		$this->assertSame( array(), $this->ai->requests, 'A source brings its words, so no request is made.' );
		Gate::assert( $script->payload() );
	}

	public function test_the_source_is_asked_for_the_show_and_the_format(): void {
		$asked = array();
		$this->source(
			static function ( array $show, array $format ) use ( &$asked ): array {
				$asked = array( $show['id'], $format['id'] );
				return array( new Segment( 'saying', 'Ein Satz.' ) );
			}
		);

		$this->writer()->write( new Selection(), $this->show() );

		$this->assertSame( array( 7, 'saying' ), $asked );
	}

	public function test_a_source_without_material_leaves_an_empty_script(): void {
		$this->source( static fn(): array => array() );

		$script = $this->writer()->write( new Selection(), $this->show() );

		$this->assertSame( Script::EMPTY, $script->status );
		$this->assertSame( 'no_material', $script->notes[0]['note'] );
	}

	public function test_a_failing_source_leaves_an_empty_script_with_its_reason(): void {
		$failure = new class() {
			public function get_error_message(): string {
				return 'Der Wetterdienst antwortet nicht.';
			}
		};
		Functions\when( 'is_wp_error' )->alias( static fn( $thing ): bool => $thing === $failure );
		$this->source( static fn() => $failure );

		$script = $this->writer()->write( new Selection(), $this->show() );

		$this->assertSame( Script::EMPTY, $script->status );
		$this->assertSame( 'Der Wetterdienst antwortet nicht.', $script->notes[0]['note'] );
	}

	public function test_a_source_that_has_to_wait_waits(): void {
		$this->source( static fn(): array => throw new \Autonewshost\Ai\LimitReached( 'Tagesgrenze erreicht.' ) );

		$script = $this->writer()->write( new Selection(), $this->show() );

		$this->assertSame( Script::WAITING, $script->status );
		$this->assertSame( 'Tagesgrenze erreicht.', $script->notes[0]['note'] );
	}

	public function test_stories_are_still_told_without_a_source(): void {
		$this->source( static fn(): array => array( new Segment( 'saying', 'Ein Satz.' ) ) );

		$script = $this->writer()->write( new Selection(), $this->show( 'main' ) );

		$this->assertSame( Script::EMPTY, $script->status, 'The newsdesk format has no stories here.' );
	}
}
