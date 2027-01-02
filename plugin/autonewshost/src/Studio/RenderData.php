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
 * runs the render scripts elsewhere calls bundle() to get the media files and to name
 * them in job.json, so job.json never names a file that does not travel with it.
 */
final class RenderData {

	/**
	 * Scenes that may lie over the beginning of a block, field `insert` of a block.
	 */
	public const INSERTS = array( 'total', 'talk', 'round' );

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
		$data   = array(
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
		$scenes = array();
		foreach ( $studio['scenes'] as $scene => $entry ) {
			if ( $entry['id'] ) {
				$scenes[ $scene ] = array(
					'attachment_id' => $entry['id'],
					'source'        => $entry['source'],
					'rights'        => $entry['rights'],
				);
			}
		}
		if ( $scenes ) {
			$data['scenes'] = $scenes;
		}
		return $data;
	}

	/**
	 * Adds the media files to a job.json. A file that is gone, too large or of another
	 * type is left out, so the episode renders without it.
	 *
	 * @param array<string,mixed> $job job.json with the key "studio".
	 * @return array{0:array<string,mixed>,1:array<int,array{name:string,path:string}>} Job and files to put next to it.
	 */
	public static function bundle( array $job ): array {
		// The cut of the episode: the camera a person gave a block, and the rules of the cut.
		$job    = Cut::apply( $job );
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
			$logo = self::media_file( $studio, 'logo' );
		}
		$background = self::media_file( $studio, 'background' );

		if ( '' !== $logo && is_readable( $logo ) ) {
			$station['logo'] = self::file( $files, 'studio-logo', $logo );
		}
		if ( '' !== $background ) {
			$studio['background'] = self::file( $files, 'studio-background', $background );
		}
		$scenes = 'audio' === (string) ( $job['format'] ?? '' ) ? array() : self::scenes( $studio, (array) ( $job['segments'] ?? array() ) );
		unset( $studio['scenes'] );
		foreach ( $scenes as $scene => $path ) {
			$studio['scenes'][ $scene ] = self::file( $files, 'studio-scene-' . $scene, $path );
		}
		// A reel has none of these, and a file of sound only the jingle.
		$slots = array();
		if ( 'reel' !== (string) ( $job['disclosure']['kind'] ?? '' ) ) {
			$slots = 'audio' === (string) ( $job['format'] ?? '' ) ? array( 'jingle' ) : array( 'intro', 'outro', 'jingle' );
		}
		foreach ( $slots as $slot ) {
			$path = self::media_file( $studio, $slot );
			if ( '' !== $path ) {
				$studio[ $slot ] = self::file( $files, 'studio-' . $slot, $path );
			}
		}
		$job['studio']  = $studio;
		$job['station'] = (object) $station;
		return array( $job, $files );
	}

	/**
	 * Pictures of the scenes that the blocks of a job use. A scene without a usable picture
	 * is replaced by the desk; the render scripts do the same.
	 *
	 * @param array<string,mixed> $studio   Result of data().
	 * @param array<int,mixed>    $segments Blocks of job.json.
	 * @return array<string,string> Files by scene.
	 */
	private static function scenes( array $studio, array $segments ): array {
		$paths = array();
		foreach ( array_keys( (array) ( $studio['scenes'] ?? array() ) ) as $scene ) {
			$path = self::scene_file( $studio, (string) $scene );
			if ( '' !== $path ) {
				$paths[ $scene ] = $path;
			}
		}
		$used = array();
		foreach ( $segments as $segment ) {
			$scene = is_array( $segment ) ? (string) ( $segment['scene'] ?? '' ) : '';
			if ( in_array( $scene, Repository::SCENES, true ) ) {
				$scene = isset( $paths[ $scene ] ) ? $scene : Repository::FALLBACK_SCENE;
				if ( isset( $paths[ $scene ] ) ) {
					$used[ $scene ] = $paths[ $scene ];
				}
			}
			// Shown for a moment only, so nothing stands in for a missing one.
			$insert = is_array( $segment ) ? (string) ( $segment['insert'] ?? '' ) : '';
			if ( in_array( $insert, self::INSERTS, true ) && isset( $paths[ $insert ] ) ) {
				$used[ $insert ] = $paths[ $insert ];
			}
		}
		return $used;
	}

	/**
	 * Path of the usable picture of a scene, empty if there is none. Nothing stands in for it.
	 *
	 * @param array<string,mixed> $studio Result of data().
	 * @param string              $scene  One of Repository::SCENES.
	 */
	public static function scene_file( array $studio, string $scene ): string {
		return in_array( $scene, Repository::SCENES, true ) ? self::usable( (int) ( $studio['scenes'][ $scene ]['attachment_id'] ?? 0 ), 'background' ) : '';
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
	 * Path of the usable file of a slot, empty if there is none.
	 *
	 * @param array<string,mixed> $studio Result of data().
	 * @param string              $slot   Key of Repository::SLOTS.
	 */
	public static function media_file( array $studio, string $slot ): string {
		return self::usable( (int) ( $studio['media'][ $slot ]['attachment_id'] ?? 0 ), $slot );
	}

	/**
	 * Path of a file if it may stand in a slot, empty otherwise.
	 *
	 * @param int    $id   Attachment.
	 * @param string $slot Key of Repository::SLOTS.
	 */
	private static function usable( int $id, string $slot ): string {
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! in_array( (string) get_post_mime_type( $id ), Repository::SLOTS[ $slot ], true ) ) {
			return '';
		}
		$path    = (string) get_attached_file( $id );
		$endings = array(
			'background' => 'png|jpe?g|webp',
			'logo'       => 'png|jpe?g|webp',
			'intro'      => 'mp4|webm',
			'outro'      => 'mp4|webm',
			'jingle'     => 'mp3|m4a|wav|ogg',
		);
		if ( ! preg_match( '/\.(' . $endings[ $slot ] . ')$/i', $path ) || ! is_readable( $path ) || filesize( $path ) > Repository::max_bytes( $slot ) ) {
			return '';
		}
		return $path;
	}
}
