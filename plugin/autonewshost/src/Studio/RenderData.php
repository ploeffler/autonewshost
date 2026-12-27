<?php
/**
 * What the renderers get from a studio.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

defined( 'ABSPATH' ) || exit;

/**
 * data() is `RenderJob.studio`. It names media by attachment id only. A renderer that
 * runs the render scripts elsewhere calls bundle() to get the picture files and to name
 * them in job.json, so job.json never names a file that does not travel with it.
 */
final class RenderData {

	/**
	 * Studio data of a show. A missing or deleted studio means the standard studio.
	 *
	 * @param int $studio_id Studio, 0 for the standard studio.
	 * @return array<string,mixed>
	 */
	public static function data( int $studio_id ): array {
		$studio = Repository::get( $studio_id );
		$id     = $studio ? $studio_id : 0;
		$studio = $studio ? $studio : Repository::defaults();
		$media  = array();
		foreach ( $studio['media'] as $slot => $entry ) {
			if ( $entry['id'] ) {
				$media[ $slot ] = array(
					'attachment_id' => $entry['id'],
					'source'        => $entry['source'],
					'rights'        => $entry['rights'],
				);
			}
		}
		return array(
			'id'                 => $id,
			'background_color'   => $studio['background_color'],
			'accent_color'       => $studio['accent_color'],
			'station_name'       => $studio['station_name'],
			'logo_mode'          => $studio['logo_mode'],
			'presenter_position' => $studio['presenter_position'],
			'source_position'    => $studio['source_position'],
			'subtitle_position'  => $studio['subtitle_position'],
			'media'              => $media,
		);
	}

	/**
	 * Adds the picture files to a job.json. A file that is gone, too large or of another
	 * type is left out, so the episode renders without it.
	 *
	 * @param array<string,mixed> $job job.json with the key "studio".
	 * @return array{0:array<string,mixed>,1:array<int,array{name:string,path:string}>} Job and files to put next to it.
	 */
	public static function bundle( array $job ): array {
		$studio = (array) ( $job['studio'] ?? array() );
		if ( ! isset( $studio['logo_mode'] ) ) {
			// Studio data from elsewhere stays as it is.
			return array( $job, array() );
		}
		$files   = array();
		$station = array();
		if ( '' !== (string) ( $studio['station_name'] ?? '' ) ) {
			$station['name'] = (string) $studio['station_name'];
		}
		$logo = '';
		if ( 'plugin' === $studio['logo_mode'] ) {
			$logo = ANH_DIR . 'assets/studio/logo-on-dark.png';
		} elseif ( 'own' === $studio['logo_mode'] ) {
			$logo = self::picture( (int) ( $studio['media']['logo']['attachment_id'] ?? 0 ) );
		}
		$background = self::picture( (int) ( $studio['media']['background']['attachment_id'] ?? 0 ) );

		if ( '' !== $logo && is_readable( $logo ) ) {
			$station['logo'] = self::file( $files, 'studio-logo', $logo );
		}
		if ( '' !== $background ) {
			$studio['background'] = self::file( $files, 'studio-background', $background );
		}
		$job['studio']  = $studio;
		$job['station'] = (object) $station;
		return array( $job, $files );
	}

	/**
	 * Adds a file under a fixed name.
	 *
	 * @param array<int,array{name:string,path:string}> $files Files so far.
	 * @param string                                    $base  Name without ending.
	 * @param string                                    $path  File.
	 * @return string Name.
	 */
	private static function file( array &$files, string $base, string $path ): string {
		$name    = $base . '.' . strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$files[] = array(
			'name' => $name,
			'path' => $path,
		);
		return $name;
	}

	/**
	 * Path of a usable picture of the media library, empty if there is none.
	 *
	 * @param int $id Attachment.
	 */
	private static function picture( int $id ): string {
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! in_array( (string) get_post_mime_type( $id ), Repository::SLOTS['background'], true ) ) {
			return '';
		}
		$path = (string) get_attached_file( $id );
		if ( ! preg_match( '/\.(png|jpe?g|webp)$/i', $path ) || ! is_readable( $path ) || filesize( $path ) > Repository::MAX_IMAGE_BYTES ) {
			return '';
		}
		return $path;
	}
}
