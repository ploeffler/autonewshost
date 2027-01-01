<?php
/**
 * What can be said about a picture of a person without a model.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Anchor;

use Autonewshost\Anchor\Checks;
use Autonewshost\Render\Avatar\Figure;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ChecksTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_a_picture_of_the_right_size_and_format_passes(): void {
		$verdict = Checks::verdict( 1024, 1536, 'png' );
		$this->assertTrue( $verdict['ok'] );
		$this->assertSame( '', $verdict['error'] );
		$this->assertSame( '', $verdict['hint'] );
	}

	public function test_a_format_that_is_no_picture_is_refused(): void {
		$verdict = Checks::verdict( 1024, 1536, 'gif' );
		$this->assertFalse( $verdict['ok'] );
		$this->assertNotSame( '', $verdict['error'] );
	}

	public function test_a_picture_that_is_too_small_is_refused(): void {
		$verdict = Checks::verdict( 400, 800, 'jpg' );
		$this->assertFalse( $verdict['ok'] );
		$this->assertStringContainsString( (string) Checks::MIN_SIDE, $verdict['error'] );
	}

	public function test_a_picture_that_cannot_be_read_is_refused(): void {
		$this->assertFalse( Checks::verdict( 0, 0, 'webp' )['ok'] );
	}

	public function test_a_wide_picture_is_only_a_hint(): void {
		$verdict = Checks::verdict( 1920, 1080, 'jpeg' );
		$this->assertTrue( $verdict['ok'] );
		$this->assertNotSame( '', $verdict['hint'] );
	}

	public function test_a_square_picture_gets_no_hint(): void {
		$this->assertSame( '', Checks::verdict( 1024, 1024, 'png' )['hint'] );
	}

	public function test_the_checklist_of_a_whole_figure_asks_for_head_and_feet(): void {
		$full = Checks::todo( Figure::FULL );
		$face = Checks::todo( Figure::FRONT );
		$this->assertCount( 3, $full );
		$this->assertCount( 2, $face );
		$this->assertNotContains( $full[1], $face );
	}

	public function test_every_view_has_its_own_checklist_and_a_further_picture_too(): void {
		foreach ( array_merge( Figure::ROLES, array( '' ) ) as $role ) {
			$this->assertNotEmpty( Checks::todo( $role ), $role );
		}
	}
}
