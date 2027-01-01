<?php
/**
 * The list "what is still missing" of a person.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Anchor;

use Autonewshost\Anchor\Missing;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class MissingTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_a_person_without_anything_needs_everything(): void {
		$list = Missing::list( array(), true, 12 );
		$this->assertSame( Missing::KEYS, array_column( $list, 'key' ) );
	}

	public function test_what_is_there_is_left_out(): void {
		$list = Missing::list(
			array(
				Missing::PICTURE => true,
				Missing::VOICE   => true,
			),
			false,
			12
		);
		$this->assertSame( array( Missing::VIEWS, Missing::APPEARANCE, Missing::SERVICE, Missing::SHOW ), array_column( $list, 'key' ) );
	}

	public function test_a_person_with_one_picture_from_the_front_is_not_wrong(): void {
		$list = Missing::list(
			array(
				Missing::PICTURE    => true,
				Missing::VIEWS      => false,
				Missing::APPEARANCE => true,
				Missing::VOICE      => true,
				Missing::SERVICE    => true,
				Missing::SHOW       => true,
			),
			true,
			12
		);
		$this->assertSame( array( Missing::VIEWS ), array_column( $list, 'key' ) );
		$this->assertFalse( $list[0]['needed'], 'More views are only recommended.' );
	}

	public function test_the_voice_of_the_avatar_service_is_only_needed_when_it_is_set_up(): void {
		$this->assertTrue( Missing::needed( Missing::SERVICE, true ) );
		$this->assertFalse( Missing::needed( Missing::SERVICE, false ) );
		$this->assertFalse( Missing::needed( Missing::VIEWS, true ) );
		$this->assertTrue( Missing::needed( Missing::PICTURE, false ) );
		$this->assertTrue( Missing::needed( Missing::APPEARANCE, false ) );
		$this->assertTrue( Missing::needed( Missing::VOICE, false ) );
		$this->assertTrue( Missing::needed( Missing::SHOW, false ) );
	}

	public function test_every_point_leads_to_its_place(): void {
		$this->assertSame( array( 'anchor' ), Missing::parts( Missing::PICTURE, 12 ) );
		$this->assertSame( array( 'anchor' ), Missing::parts( Missing::VIEWS, 12 ) );
		$this->assertSame( array( 'sendungen' ), Missing::parts( Missing::SHOW, 12 ) );
		$this->assertSame( array( 'redaktion', 'team', '12' ), Missing::parts( Missing::VOICE, 12 ) );
		$this->assertSame( array( 'redaktion', 'team' ), Missing::parts( Missing::VOICE, 0 ) );
	}

	public function test_every_point_has_a_text(): void {
		foreach ( Missing::KEYS as $key ) {
			$this->assertNotSame( '', Missing::label( $key ), $key );
		}
		$this->assertSame( '', Missing::label( 'outfit' ) );
	}

	public function test_every_text_of_a_point_stands_in_the_source_as_its_own_call(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 3 ) . '/src/Anchor/Missing.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the test.
		foreach ( Missing::KEYS as $key ) {
			$this->assertStringContainsString( "'" . Missing::label( $key ) . "'", $source, $key );
		}
	}
}
