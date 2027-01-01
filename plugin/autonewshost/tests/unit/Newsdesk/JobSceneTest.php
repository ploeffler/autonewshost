<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Api\Jobs;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/Support/AiWpStubs.php';

/**
 * #557: the scene a job may carry, checked before it reaches OpenHands.
 */
final class JobSceneTest extends TestCase {

	protected function setUp(): void {
		anh_nd_test_reset();
	}

	/**
	 * The private check of a request's scene.
	 *
	 * @param mixed $value Value of `scene`.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function scene( $value ) {
		$method = new ReflectionMethod( Jobs::class, 'scene' );
		$method->setAccessible( true );
		return $method->invoke( null, $value );
	}

	public function test_no_scene_is_an_empty_array(): void {
		$this->assertSame( array(), $this->scene( null ) );
		$this->assertSame( array(), $this->scene( array() ) );
	}

	public function test_a_section_of_an_episode_is_taken_as_numbers(): void {
		$this->assertSame(
			array(
				'episode' => 42,
				'part'    => 2,
				'of'      => 3,
			),
			$this->scene(
				array(
					'episode' => '42',
					'part'    => '2',
					'of'      => '3',
				)
			)
		);
	}

	/**
	 * @return array<string,array{array<string,mixed>}>
	 */
	public static function refusals(): array {
		return array(
			'part 0'             => array(
				array(
					'episode' => 42,
					'part'    => 0,
					'of'      => 3,
				),
			),
			'part beyond of'     => array(
				array(
					'episode' => 42,
					'part'    => 4,
					'of'      => 3,
				),
			),
			'one section'        => array(
				array(
					'episode' => 42,
					'part'    => 1,
					'of'      => 1,
				),
			),
			'too many sections'  => array(
				array(
					'episode' => 42,
					'part'    => 1,
					'of'      => 5,
				),
			),
			'episode missing'    => array(
				array(
					'part' => 1,
					'of'   => 2,
				),
			),
			'negative episode'   => array(
				array(
					'episode' => -1,
					'part'    => 1,
					'of'      => 2,
				),
			),
			'fields missing'     => array( array( 'episode' => 42 ) ),
			'not an array'       => array( 'part 1 of 2' ),
		);
	}

	/**
	 * @dataProvider refusals
	 *
	 * @param mixed $value Value of `scene`.
	 */
	public function test_a_broken_scene_is_refused( $value ): void {
		$scene = $this->scene( $value );

		$this->assertInstanceOf( \WP_Error::class, $scene );
		$this->assertSame( 'anh_nd_invalid', $scene->get_error_code() );
	}
}
