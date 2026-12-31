<?php
/**
 * The station style as a copy at fal: one entry, kept current, never a second one.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Fal\StationStyle;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Style\Store;

require_once __DIR__ . '/StationStyleAnswers.php';

class StationStyleTest extends WP_UnitTestCase {

	use StationStyleAnswers;

	private Connection $fal;

	public function set_up(): void {
		parent::set_up();
		Autonewshost\Data\Installer::maybe_upgrade();
		StationStyle::register();
		$this->fal = $this->connect_style();
	}

	public function tear_down(): void {
		wp_clear_scheduled_hook( StationStyle::HOOK );
		unset( $_POST, $_REQUEST );
		parent::tear_down();
	}

	/**
	 * Publishes a style with reference pictures from the media library.
	 *
	 * @param int    $count How many pictures.
	 * @param string $name  Name of the station.
	 * @return int[] Attachments.
	 */
	private function publish( int $count, string $name = 'Stadtkanal' ): array {
		$images = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$images[] = Importer::add( 'https://v3.fal.media/files/stil' . $i . '.png', array( 'kind' => 'character' ), 'Stil ' . $i, 0 );
		}
		Store::publish(
			array(
				'name'   => $name,
				'images' => $images,
			)
		);
		return $images;
	}

	/**
	 * Runs the background work until nothing is planned any more.
	 */
	private function sync(): void {
		StationStyle::due();
		for ( $i = 0; $i < 3; $i++ ) {
			$next = wp_next_scheduled( StationStyle::HOOK );
			if ( ! $next ) {
				return;
			}
			wp_clear_scheduled_hook( StationStyle::HOOK );
			do_action( StationStyle::HOOK );
		}
	}

	public function test_a_style_without_pictures_makes_nothing_at_fal(): void {
		Store::publish( array( 'name' => 'Stadtkanal' ) );
		$this->sync();
		$this->assertSame( array(), $this->styles );
		$this->assertSame( array(), $this->entries );
	}

	public function test_the_reference_pictures_are_kept_as_one_style_at_fal(): void {
		$this->publish( 2 );
		$this->sync();
		$this->assertCount( 1, $this->styles );
		$style = reset( $this->styles );
		$this->assertSame( 'style', $style['type'] );
		$this->assertSame( 'Stadtkanal', $style['name'] );
		$this->assertStringContainsString( 'version 1', $style['description'] );
		$this->assertCount( 2, $style['references'] );
		$this->assertContains( 'library_create create_entity', $this->asked );
	}

	public function test_a_changed_version_changes_the_same_entry(): void {
		$this->publish( 2 );
		$this->sync();
		$id = (string) reset( $this->styles )['id'];

		$this->publish( 3, 'Stadtkanal neu' );
		$this->sync();
		$this->assertCount( 1, $this->styles, 'There is only one style per station.' );
		$this->assertArrayHasKey( $id, $this->styles );
		$this->assertSame( 'Stadtkanal neu', $this->styles[ $id ]['name'] );
		$this->assertStringContainsString( 'version 2', $this->styles[ $id ]['description'] );
		$this->assertCount( 3, $this->styles[ $id ]['references'] );
		$this->assertContains( 'library_update update_entity', $this->asked );
	}

	public function test_the_same_version_sends_nothing_twice(): void {
		$this->publish( 2 );
		$this->sync();
		$sent          = $this->entries;
		$this->entries = array();
		$this->asked   = array();
		$this->sync();
		$this->assertSame( array(), $this->entries );
		$this->assertSame( array(), array_values( array_intersect( $this->asked, array( 'library_create create_entity', 'library_update update_entity' ) ) ) );
		$this->assertCount( 1, $this->styles );
		$this->assertNotSame( array(), $sent );
	}

	public function test_an_answer_that_gets_lost_makes_no_second_entry(): void {
		$images                         = $this->publish( 2 );
		$this->trouble['create_entity'] = 'lost';
		$this->sync();
		$this->assertCount( 1, $this->styles, 'fal made the entry.' );
		$this->assertSame( 'failed', get_option( 'anh_fal_station_style' )[ $this->fal->id ]['state'] );

		// The next run finds it by its mark and changes it instead of making a second one.
		$this->publish( 2, 'Anderer Name' );
		$this->sync();
		$this->assertCount( 1, $this->styles );
		$this->assertSame( 'Anderer Name', (string) reset( $this->styles )['name'] );
		$this->assertSame( 2, count( $images ) );
	}

	public function test_an_entry_that_fal_no_longer_has_is_made_again(): void {
		$this->publish( 2 );
		$this->sync();
		$this->styles = array();
		Store::publish(
			array(
				'name'   => 'Stadtkanal',
				'images' => Store::pictures(),
			)
		);
		$this->sync();
		$this->assertCount( 1, $this->styles );
	}

	public function test_without_the_shelf_nothing_is_sent(): void {
		wp_clear_scheduled_hook( StationStyle::HOOK );
		Connections::save(
			new Connection(
				'fal-9',
				'fal',
				'fal.ai',
				true,
				array(),
				array(
					'key'   => 'style-secret-123:abcdef',
					'shelf' => 'off',
				)
			)
		);
		Shelf::reset();
		StationStyle::due();
		$this->assertFalse( wp_next_scheduled( StationStyle::HOOK ) );
	}
}
