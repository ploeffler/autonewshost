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
 * picture of the member with the place of the mouth. `image` names the picture the mouth was
 * marked in. Nothing set means no avatar.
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
		$meta = self::stored( $id );
		$look = (string) ( $meta['look'] ?? '' );
		return array(
			'look'  => self::PICTURE === $look || in_array( $look, self::FIGURES, true ) ? $look : '',
			'mouth' => self::mouth( $meta['mouth'] ?? null ) ?? self::MOUTH,
		);
	}

	/**
	 * Place of the mouth as somebody marked it for the current first picture, null if nobody
	 * did. An entry without the number of its picture, from before version 1.6, counts unless it
	 * is the start value.
	 *
	 * @param int $id Staff id.
	 * @return array<string,float>|null
	 */
	public static function marked( int $id ): ?array {
		$meta  = self::stored( $id );
		$mouth = self::mouth( $meta['mouth'] ?? null );
		if ( ! $mouth ) {
			return null;
		}
		if ( ! isset( $meta['image'] ) ) {
			return self::MOUTH === $mouth ? null : $mouth;
		}
		return $meta['image'] > 0 && self::first( $id ) === (int) $meta['image'] ? $mouth : null;
	}

	/**
	 * Place of the mouth for a video this plugin does not order at the avatar service. While the
	 * service is ready nobody can mark it, so a guessed place gives a still picture.
	 *
	 * @param int $id Staff id.
	 * @return array<string,float>|null
	 */
	public static function mouth_for_job( int $id ): ?array {
		return Module::ready() ? self::marked( $id ) : self::get( $id )['mouth'];
	}

	/**
	 * Place of the mouth in a picture, null if it is not the one it was marked in.
	 *
	 * @param int    $id      Staff id.
	 * @param string $picture File.
	 * @return array<string,float>|null
	 */
	public static function mouth_in( int $id, string $picture ): ?array {
		$mouth = self::PICTURE === self::get( $id )['look'] ? self::marked( $id ) : null;
		return $mouth && '' !== $picture && self::picture( self::first( $id ) ) === $picture ? $mouth : null;
	}

	/**
	 * Stores the choice of a member.
	 *
	 * @param int                      $id    Staff id.
	 * @param string                   $look  "", a figure or self::PICTURE.
	 * @param array<string,mixed>|null $mouth x, y, width, height, marked in the first picture;
	 *                                        null keeps what is stored.
	 * @return bool False, and nothing is stored, if a value is not usable.
	 */
	public static function save( int $id, string $look, ?array $mouth = null ): bool {
		if ( '' !== $look && self::PICTURE !== $look && ! in_array( $look, self::FIGURES, true ) ) {
			return false;
		}
		$checked = null === $mouth ? null : self::mouth( $mouth );
		if ( self::PICTURE === $look && null !== $mouth && ! $checked ) {
			return false;
		}
		$kept = array_intersect_key( self::stored( $id ), array_flip( array( 'mouth', 'image' ) ) );
		update_post_meta(
			$id,
			self::META,
			array( 'look' => $look ) + ( $checked ? array(
				'mouth' => $checked,
				'image' => self::first( $id ),
			) : $kept )
		);
		return true;
	}

	/**
	 * Action `update_post_meta`: before the pictures of a member change, an entry from before
	 * version 1.6 gets the number of the picture its mouth belongs to.
	 *
	 * @param mixed $meta_id Unused.
	 * @param mixed $id      Post.
	 * @param mixed $key     Meta key.
	 */
	public static function pin( $meta_id, $id, $key ): void {
		if ( Repository::META_IMAGES !== $key ) {
			return;
		}
		$meta = self::stored( (int) $id );
		if ( ! isset( $meta['image'] ) && self::marked( (int) $id ) ) {
			update_post_meta( (int) $id, self::META, array( 'image' => self::first( (int) $id ) ) + $meta );
		}
	}

	/**
	 * The entry as it is stored.
	 *
	 * @param int $id Staff id.
	 * @return array<string,mixed>
	 */
	private static function stored( int $id ): array {
		$meta = $id > 0 ? get_post_meta( $id, self::META, true ) : array();
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * First picture of a member, 0 if there is none.
	 *
	 * @param int $id Staff id.
	 */
	private static function first( int $id ): int {
		return (int) ( Repository::member( $id )->images[0] ?? 0 );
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
				$mouth                         = self::mouth_for_job( $id );
				if ( $mouth ) {
					$presenter['mouth'] = $mouth;
				}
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
