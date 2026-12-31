<?php
/**
 * Pictures that are there already: choosing one instead of uploading or ordering one.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\ImageMaker;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Studio\Repository as Studios;

require_once __DIR__ . '/StartbilderCase.php';

class ShelfSourcesTest extends StartbilderCase {

	public function set_up(): void {
		parent::set_up();
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
	}

	private function key( string $scene = 'desk', string $format = 'landscape' ): string {
		return Needs::key( $this->ids['member'], $scene, $format );
	}

	/**
	 * Chooses a picture for the desk picture.
	 *
	 * @param array<string,mixed> $body Body.
	 * @param int                 $status Expected status.
	 * @return array<string,mixed> Answer.
	 */
	private function choose( array $body, int $status = 200 ): array {
		return $this->ask( 'POST', '/startbilder/{show}/bilder/' . $this->key() . '/wahl', $body, $status );
	}

	/**
	 * What is stored for the desk picture.
	 *
	 * @return array<string,mixed>
	 */
	private function cell(): array {
		return Pictures::all( $this->ids['show'] )['cells'][ $this->key() ] ?? array();
	}

	/**
	 * What a source offers for the desk picture.
	 *
	 * @param string $source One of the sources.
	 * @param int    $status Expected status.
	 * @return array<string,mixed> Answer.
	 */
	private function available( string $source, int $status = 200 ): array {
		return $this->ask( 'GET', '/startbilder/{show}/vorhanden?cell=' . $this->key() . '&source=' . $source, null, $status );
	}

	public function test_a_start_picture_of_the_same_person_is_taken_over_without_an_order(): void {
		$this->connect_fal();
		ImageMaker::save_limits( '1', '10' );
		$other = $this->image( 320, 180 );
		$this->person( $this->ids['member'], array( $this->ids['face'], $other ) );

		$data = $this->choose(
			array(
				'source'    => 'startbilder',
				'id'        => $other,
				'confirmed' => true,
			)
		);

		$this->assertSame( array(), $this->orders, 'Nothing is ordered.' );
		$this->assertSame( array(), $this->requests, 'fal is not asked.' );
		$this->assertSame( $other, (int) $this->cell()['next']['image'] );
		$this->assertSame( 'review', $data['cells'][0]['state'] );
		$this->assertSame( 0, Pictures::picture( $this->ids['show'], $this->ids['member'], 'desk' ), 'Nobody has taken it yet.' );

		$data = $this->ask(
			'POST',
			'/startbilder/{show}/bilder/' . $this->key(),
			array(
				'action' => 'take',
				'image'  => $other,
			)
		);
		$this->assertSame( 'present', $data['cells'][0]['state'] );
		$this->assertSame( $other, Pictures::picture( $this->ids['show'], $this->ids['member'], 'desk' ) );
		$this->assertNotNull( get_post( $this->ids['face'] ), 'The picture before stays in the media library.' );
	}

	public function test_without_a_confirmation_nothing_is_taken_over(): void {
		$this->choose(
			array(
				'source' => 'startbilder',
				'id'     => $this->ids['face'],
			),
			400
		);
		$this->assertSame( array(), $this->cell(), 'Nothing is stored.' );
	}

	public function test_a_picture_that_this_person_may_not_see_is_refused_and_kept(): void {
		$foreign = $this->image();
		$this->choose(
			array(
				'source'    => 'startbilder',
				'id'        => $foreign,
				'confirmed' => true,
			),
			403
		);
		$this->assertSame( array(), $this->cell() );
		$this->assertNotNull( get_post( $foreign ), 'The picture is never deleted.' );
	}

	public function test_a_picture_of_the_wrong_shape_is_refused(): void {
		$upright = $this->image( 90, 160 );
		$this->person( $this->ids['member'], array( $this->ids['face'], $upright ) );
		$answer = $this->choose(
			array(
				'source'    => 'startbilder',
				'id'        => $upright,
				'confirmed' => true,
			),
			400
		);
		$this->assertStringContainsString( 'landscape', $answer['message'] );
		$this->assertSame( array(), $this->cell() );
	}

	public function test_a_file_that_is_no_picture_is_refused(): void {
		$file = get_temp_dir() . 'anh-start-notes.txt';
		file_put_contents( $file, 'Geheim' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		$id = (int) self::factory()->attachment->create_upload_object( $file );
		wp_delete_file( $file );
		$this->person( $this->ids['member'], array( $this->ids['face'], $id ) );
		$answer = $this->choose(
			array(
				'source'    => 'startbilder',
				'id'        => $id,
				'confirmed' => true,
			),
			400
		);
		$this->assertStringContainsString( 'JPEG', $answer['message'] );
	}

	public function test_the_media_library_needs_the_wordpress_right_to_upload(): void {
		$this->available( 'mediathek', 403 );
		$this->choose(
			array(
				'source'    => 'mediathek',
				'id'        => $this->ids['face'],
				'confirmed' => true,
			),
			403
		);
		$this->assertSame( array(), $this->cell() );
	}

	public function test_the_list_names_the_start_pictures_of_the_person_in_the_right_shape(): void {
		$upright = $this->image( 90, 160 );
		$this->person( $this->ids['member'], array( $this->ids['face'], $upright ) );

		$data = $this->available( 'startbilder' );
		$this->assertSame( array( $this->ids['face'] ), array_column( $data['pictures'], 'id' ) );
		$this->assertSame( 'Geheim Presenter', $data['pictures'][0]['where'] );
		$this->assertSame( '', $data['sources']['startbilder']['why'] );
		$this->assertSame( '', $data['sources']['studio']['why'] );
		$this->assertNotSame( '', $data['sources']['mediathek']['why'], 'The media library stays closed to newsroom roles.' );

		$this->ask( 'POST', '/startbilder/{show}', array( 'portrait' => true ) );
		$portrait = $this->ask( 'GET', '/startbilder/{show}/vorhanden?cell=' . Needs::key( $this->ids['member'], 'desk', 'portrait' ) . '&source=startbilder' );
		$this->assertSame( array( $upright ), array_column( $portrait['pictures'], 'id' ) );
	}

	public function test_the_pictures_of_the_studio_come_with_their_source_and_rights(): void {
		$data = $this->available( 'studio' );
		$this->assertSame( array( $this->ids['room'] ), array_column( $data['pictures'], 'id' ) );
		$this->assertSame( array( 'own photo', 'all rights' ), array( $data['pictures'][0]['source'], $data['pictures'][0]['rights'] ) );
	}

	public function test_only_the_administration_chooses_from_fal(): void {
		$this->available( 'fal', 403 );
		$this->choose(
			array(
				'source'    => 'fal',
				'picture'   => 'as-1',
				'confirmed' => true,
			),
			403
		);
		$this->assertSame( array(), $this->cell() );
	}

	public function test_a_scene_takes_a_picture_of_the_media_library_only_with_source_and_rights(): void {
		self::login( 'administrator', $this->ids['home'] );
		$free = $this->image( 320, 180 );

		$answer = $this->ask(
			'POST',
			'/sendungen/studios/{studio}/szenen/wahl',
			array(
				'scene'  => 'total',
				'picker' => 'mediathek',
				'id'     => $free,
			),
			400
		);
		$this->assertStringContainsString( 'rights', $answer['message'] );
		$this->assertSame( 0, (int) Studios::get( $this->ids['studio'] )['scenes']['total']['id'] );

		$this->ask(
			'POST',
			'/sendungen/studios/{studio}/szenen/wahl',
			array(
				'scene'  => 'total',
				'picker' => 'mediathek',
				'id'     => $free,
				'source' => 'own photo',
				'rights' => 'all rights',
			)
		);
		$stored = Studios::get( $this->ids['studio'] )['scenes']['total'];
		$this->assertSame( array( $free, 'own photo', 'all rights' ), array( (int) $stored['id'], $stored['source'], $stored['rights'] ) );
	}

	public function test_a_scene_takes_a_picture_of_the_studio_with_its_known_rights(): void {
		$this->ask(
			'POST',
			'/sendungen/studios/{studio}/szenen/wahl',
			array(
				'scene'  => 'total',
				'picker' => 'studio',
				'id'     => $this->ids['room'],
			)
		);
		$stored = Studios::get( $this->ids['studio'] )['scenes']['total'];
		$this->assertSame( array( $this->ids['room'], 'own photo', 'all rights' ), array( (int) $stored['id'], $stored['source'], $stored['rights'] ) );
	}
}
