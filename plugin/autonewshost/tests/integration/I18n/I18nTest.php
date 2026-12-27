<?php
/**
 * Language of episode posts inside a real WordPress, with a stand-in for Polylang.
 *
 * @package Autonewshost
 */

use Autonewshost\Episode\PostType;
use Autonewshost\I18n\Adapter;
use Autonewshost\I18n\Module;

/**
 * Posts get the language of their script and are linked only if a key says so.
 */
class I18nTest extends WP_UnitTestCase {

	/**
	 * Stand-in that records the calls.
	 *
	 * @var Adapter
	 */
	private $adapter;

	public function set_up(): void {
		parent::set_up();
		PostType::register();
		$this->adapter = new class() implements Adapter {
			public array $calls = array();

			public function languages(): array {
				return array(
					'de' => 'de_DE',
					'en' => 'en_US',
				);
			}

			public function assign( int $post_id, string $slug, array $siblings ): void {
				$this->calls[] = array( $post_id, $slug, $siblings );
			}
		};
		add_filter( 'anh_translation_adapter', fn() => $this->adapter );
		Module::register();
	}

	private function episode( string $language ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'draft',
			)
		);
		update_post_meta( $id, PostType::RECORD, array( 'language' => $language ) );
		return $id;
	}

	public function test_post_gets_the_language_of_its_script(): void {
		$id = $this->episode( 'en' );
		$this->assertSame( array( array( $id, 'en', array() ) ), $this->adapter->calls );
	}

	public function test_a_language_the_site_lacks_is_left_alone(): void {
		$this->episode( 'fr' );
		$this->assertSame( array(), $this->adapter->calls );
	}

	public function test_versions_with_the_same_key_are_linked(): void {
		add_filter( 'anh_translation_group', static fn(): string => 'morning-1' );
		$german  = $this->episode( 'de' );
		$english = $this->episode( 'en' );
		$this->assertSame( array( $english, 'en', array( 'de' => $german ) ), end( $this->adapter->calls ) );
	}

	public function test_episodes_are_translatable_for_polylang(): void {
		$this->assertArrayHasKey( PostType::NAME, apply_filters( 'pll_get_post_types', array() ) );
	}
}
