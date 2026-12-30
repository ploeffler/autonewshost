<?php
/**
 * Appearance of a presenter in videos.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Approval\Episode;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Staff\Speaker;

defined( 'ABSPATH' ) || exit;

/**
 * Post meta `_anh_avatar` of a staff member: a figure of the render scripts, or the first
 * picture of the member with the place of the mouth. Nothing set means no avatar.
 * Callers of save() check capability and nonce.
 */
final class Looks {

	public const META = '_anh_avatar';

	/**
	 * The figures of worker/anh_render/avatar.py.
	 */
	public const FIGURES = array( 'alex', 'kim' );

	public const PICTURE = 'picture';

	/**
	 * Centre and size of the mouth in shares of the picture, as a start value.
	 */
	public const MOUTH = array(
		'x'      => 0.5,
		'y'      => 0.62,
		'width'  => 0.16,
		'height' => 0.06,
	);

	private const EXTENSIONS = '/\.(png|jpe?g|webp)$/i';
	private const MAX_BYTES  = 20971520; // As the render scripts.

	/**
	 * Choice of a member.
	 *
	 * @param int $id Staff id.
	 * @return array{look:string,mouth:array<string,float>}
	 */
	public static function get( int $id ): array {
		$meta = $id > 0 ? get_post_meta( $id, self::META, true ) : array();
		$meta = is_array( $meta ) ? $meta : array();
		$look = (string) ( $meta['look'] ?? '' );
		return array(
			'look'  => self::PICTURE === $look || in_array( $look, self::FIGURES, true ) ? $look : '',
			'mouth' => self::mouth( $meta['mouth'] ?? null ) ?? self::MOUTH,
		);
	}

	/**
	 * Place of the mouth in a picture, null if it is not the one it was set for.
	 *
	 * @param int    $id      Staff id.
	 * @param string $picture File.
	 * @return array<string,float>|null
	 */
	public static function mouth_in( int $id, string $picture ): ?array {
		$choice = self::get( $id );
		$member = self::PICTURE === $choice['look'] ? Repository::member( $id ) : null;
		return $member && '' !== $picture && self::picture( (int) ( $member->images[0] ?? 0 ) ) === $picture ? $choice['mouth'] : null;
	}

	/**
	 * Stores the choice of a member.
	 *
	 * @param int                 $id    Staff id.
	 * @param string              $look  "", a figure or self::PICTURE.
	 * @param array<string,mixed> $mouth x, y, width, height.
	 * @return bool False, and nothing is stored, if a value is not usable.
	 */
	public static function save( int $id, string $look, array $mouth ): bool {
		if ( '' !== $look && self::PICTURE !== $look && ! in_array( $look, self::FIGURES, true ) ) {
			return false;
		}
		$checked = self::mouth( $mouth );
		if ( self::PICTURE === $look && ! $checked ) {
			return false;
		}
		update_post_meta(
			$id,
			self::META,
			array(
				'look'  => $look,
				'mouth' => $checked ?? self::MOUTH,
			)
		);
		return true;
	}

	/**
	 * Filter `anh_render_presenter`, after the speaker is chosen: adds the avatar fields.
	 *
	 * @param mixed               $presenter name and voice.
	 * @param array<string,mixed> $show      Show.
	 * @param Episode             $episode   Episode.
	 * @return mixed
	 */
	public static function presenter( $presenter, array $show, Episode $episode ) {
		$stored = get_option( Speaker::PREFIX . $episode->id );
		$id     = is_array( $stored ) ? (int) ( $stored['id'] ?? 0 ) : 0;
		return is_array( $presenter ) && $id ? self::add( $presenter, $id ) : $presenter;
	}

	/**
	 * Filter `anh_render_co_presenters`: the same for everybody else who speaks.
	 *
	 * @param mixed $others List of id, name and voice.
	 * @return mixed
	 */
	public static function co_presenters( $others ) {
		return is_array( $others )
			? array_map( static fn( $person ) => is_array( $person ) ? self::add( $person, (int) ( $person['id'] ?? 0 ) ) : $person, $others )
			: $others;
	}

	/**
	 * Adds the avatar fields of a member.
	 *
	 * @param array<string,mixed> $presenter name and voice.
	 * @param int                 $id        Staff id.
	 * @return array<string,mixed>
	 */
	private static function add( array $presenter, int $id ): array {
		$choice = self::get( $id );
		if ( in_array( $choice['look'], self::FIGURES, true ) ) {
			$presenter['figure'] = $choice['look'];
		} elseif ( self::PICTURE === $choice['look'] ) {
			$image = (int) ( Repository::member( $id )->images[0] ?? 0 );
			if ( '' !== self::picture( $image ) ) {
				$presenter['image_attachment'] = $image;
				$presenter['mouth']            = $choice['mouth'];
			}
		}
		return $presenter;
	}

	/**
	 * Filter `anh_openhands_request`: puts the pictures of the presenters next to job.json
	 * and names them there.
	 *
	 * @param mixed $request Request of Factchecker\Api::job_create().
	 * @return mixed
	 */
	public static function openhands( $request ) {
		foreach ( is_array( $request ) ? (array) ( $request['inputs'] ?? array() ) : array() as $index => $input ) {
			if ( 'job.json' !== ( $input['name'] ?? '' ) ) {
				continue;
			}
			// Objects stay objects, empty ones included.
			$job     = json_decode( (string) ( $input['text'] ?? '' ) );
			$people  = array_merge( array( $job->presenter ?? null ), (array) ( $job->co_presenters ?? array() ) );
			$changed = false;
			foreach ( $people as $number => $person ) {
				if ( ! isset( $person->image_attachment ) ) {
					continue;
				}
				$changed = true;
				$path    = self::picture( (int) $person->image_attachment );
				unset( $person->image_attachment );
				if ( '' === $path ) {
					unset( $person->mouth );
					continue;
				}
				$person->image       = 'presenter' . ( $number ? '-' . ( $number + 1 ) : '' ) . '.' . strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
				$request['inputs'][] = array(
					'name' => $person->image,
					'path' => $path,
				);
			}
			if ( $changed ) {
				$request['inputs'][ $index ]['text'] = (string) wp_json_encode( $job );
			}
		}
		return $request;
	}

	/**
	 * Path of a usable picture of the media library, empty if there is none.
	 *
	 * @param int $id Attachment.
	 */
	public static function picture( int $id ): string {
		if ( $id <= 0 || 'attachment' !== get_post_type( $id ) ) {
			return '';
		}
		$path = (string) get_attached_file( $id );
		return preg_match( self::EXTENSIONS, $path ) && is_readable( $path ) && filesize( $path ) <= self::MAX_BYTES ? $path : '';
	}

	/**
	 * A mouth rectangle the render scripts accept, or null.
	 *
	 * @param mixed $value x, y, width, height.
	 * @return array<string,float>|null
	 */
	private static function mouth( $value ): ?array {
		$limits = array(
			'x'      => 1.0,
			'y'      => 1.0,
			'width'  => 0.5,
			'height' => 0.2,
		);
		$found  = array();
		foreach ( $limits as $key => $limit ) {
			$number = is_array( $value ) ? str_replace( ',', '.', (string) ( $value[ $key ] ?? '' ) ) : '';
			if ( ! is_numeric( $number ) || (float) $number <= 0 || (float) $number >= $limit ) {
				return null;
			}
			$found[ $key ] = (float) $number;
		}
		return $found;
	}
}
