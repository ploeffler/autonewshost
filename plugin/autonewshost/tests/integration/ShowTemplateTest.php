<?php
/**
 * Integration test: show templates are stored in WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

/**
 * Cross-Source Fact Check is not installed, so the post type is registered by hand.
 */
class ShowTemplateTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		PostType::register_post_type();
	}

	public function test_save_and_get_round_trip(): void {
		$id = Template::save(
			array(
				'title'         => 'Morning "news" \\ edition',
				'newsroom_id'   => 5,
				'blocked_terms' => array( 'O\'Neil \\ Co' ),
			)
		);
		$this->assertIsInt( $id );
		$show = Template::get( $id );
		$this->assertSame( 'Morning "news" \\ edition', $show['title'] );
		$this->assertSame( array( 'O\'Neil \\ Co' ), $show['blocked_terms'] );
		$this->assertSame( 5, $show['newsroom_id'] );
		$this->assertSame( $id, Template::save( array_merge( $show, array( 'title' => 'Evening' ) ), $id ) );
		$this->assertSame( 'Evening', Template::get( $id )['title'] );
	}

	public function test_the_announcement_is_off_unless_chosen_and_stays_short(): void {
		$id   = Template::save(
			array(
				'title'       => 'Morning',
				'newsroom_id' => 5,
			)
		);
		$show = Template::get( $id );
		$this->assertFalse( $show['announcement'] );
		$this->assertSame( '', $show['announcement_opening'] );

		Template::save(
			array(
				'announcement'         => '1',
				'announcement_opening' => " <b>Radio</b>\nBeispiel " . str_repeat( 'x', 400 ),
			) + $show,
			$id
		);
		$show = Template::get( $id );
		$this->assertTrue( $show['announcement'] );
		$this->assertStringStartsWith( 'Radio Beispiel xx', $show['announcement_opening'] );
		$this->assertSame( Template::ANNOUNCEMENT_LENGTH, mb_strlen( $show['announcement_opening'] ) );
	}

	public function test_invalid_template_is_not_stored(): void {
		$result = Template::save( array( 'title' => 'No newsroom' ) );
		$this->assertWPError( $result );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'post_type'   => PostType::NAME,
					'post_status' => 'any',
				)
			)
		);
	}

	public function test_get_ignores_other_posts(): void {
		$this->assertSame( array(), Template::get( self::factory()->post->create() ) );
		$this->assertWPError(
			Template::save(
				array(
					'title'       => 'x',
					'newsroom_id' => 1,
				),
				999999
			)
		);
	}
}
