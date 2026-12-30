<?php
/**
 * A show with a presenter, a studio and pictures of both for the tests of the start pictures.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Studio\Repository as Studios;

require_once dirname( __DIR__ ) . '/Rest/RestCase.php';
require_once dirname( __DIR__ ) . '/Fal/FalAnswers.php';

/**
 * Names and pictures are invented; no request leaves the test.
 */
abstract class StartbilderCase extends RestCase {

	use FalAnswers;

	public function set_up(): void {
		parent::set_up();
		$this->ids['face'] = $this->image();
		$this->ids['room'] = $this->image();
		$this->person( $this->ids['member'], array( $this->ids['face'] ) );
		$this->studio( array( 'desk' => $this->ids['room'] ) );
	}

	/** A picture in the media library; each has its own size. */
	protected function image( int $width = 160, int $height = 90 ): int {
		static $count = 0;
		$file         = get_temp_dir() . 'anh-start-' . ( ++$count ) . '.png';
		imagepng( imagecreatetruecolor( $width, $height ), $file );
		$id = (int) self::factory()->attachment->create_upload_object( $file );
		wp_delete_file( $file );
		return $id;
	}

	protected function person( int $id, array $images, string $appearance = '' ): void {
		Repository::save_staff(
			array(
				'id'         => $id,
				'images'     => $images,
				'voice'      => '',
				'appearance' => $appearance,
			)
		);
	}

	protected function studio( array $scenes, array $more = array() ): void {
		$entry = static fn( int $id ): array => array(
			'id'     => $id,
			'source' => 'own photo',
			'rights' => 'all rights',
		);
		Studios::save( $more + array( 'scenes' => array_map( $entry, $scenes ) ) + Studios::get( $this->ids['studio'] ), $this->ids['studio'] );
	}

	/** Puts a picture into use, as if a person had taken it. */
	protected function put( int $person, string $scene, int $image, string $format = 'landscape', int $show = 0 ): void {
		$show = $show ? $show : $this->ids['show'];
		$key  = Needs::key( $person, $scene, $format );
		Pictures::change(
			$show,
			static function ( array $all ) use ( $key, $image, $show, $person, $scene ): array {
				$all['cells'][ $key ] = array(
					'image' => $image,
					'state' => Autonewshost\Startbild\Material::state( Autonewshost\Show\Template::get( $show ), $person, $scene ),
					'at'    => time(),
				);
				return $all;
			}
		);
	}

	/** Lets the background work on every order until nothing changes. */
	protected function work( string ...$ids ): void {
		foreach ( $ids as $id ) {
			for ( $i = 0; $i < 4; $i++ ) {
				ImageMaker::run( $id );
			}
		}
	}

	/** Answer of a request that must have this status. */
	protected function ask( string $method, string $path, ?array $body = null, int $status = 200, array $files = array() ): array {
		$response = $this->call( $method, $path, $body, $files );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return (array) $response->get_data();
	}

	/** One field of all pictures by name, without the id of the person. */
	protected static function column( array $data, string $field ): array {
		return array_combine( array_map( static fn( array $cell ): string => $cell['scene'] . '-' . $cell['format'], $data['cells'] ), array_column( $data['cells'], $field ) );
	}
}
