<?php
/**
 * Appearance of a presenter in videos.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Approval\Episode;
use Autonewshost\Data\Log;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Core\State;
use Autonewshost\Staff\Speaker;

defined( 'ABSPATH' ) || exit;

/**
 * Post meta `_anh_avatar` of a staff member: a figure of the render scripts, or the first
 * picture of the member with the place of the mouth. `image` names the picture the mouth was
 * marked in. Nothing set means no avatar.
 * Callers of save() check capability and nonce.
 *
 * The same class puts the pictures next to job.json, which every way of making the video needs,
 * and says at the episode who a video cannot show and why: that is the one place of the hint in
 * the history of an episode.
 */
final class Looks {

	public const META = '_anh_avatar';

	/**
	 * The figures of worker/anh_render/avatar.py.
	 */
	public const FIGURES = array( 'alex', 'kim' );

	public const PICTURE = 'picture';

	/**
	 * Log entry when a video cannot show somebody of the moderation.
	 */
	public const LOG = 'render_moderation';

	/**
	 * Why a video shows nobody, next to "" for somebody it shows: nothing chosen, the own
	 * picture is gone, or it cannot be read.
	 */
	public const WHY_NONE       = 'none';
	public const WHY_MISSING    = 'missing';
	public const WHY_UNREADABLE = 'unreadable';

	/**
	 * Why a way of making the video shows no moderation at all.
	 */
	public const WHY_WAY = 'way';

	private const REASONS = array( self::WHY_NONE, self::WHY_MISSING, self::WHY_UNREADABLE, self::WHY_WAY );

	/**
	 * Most people one note in the history of an episode names.
	 */
	private const MOST_NOTED = 5;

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
	 * Choice of a member. `why` stays "" while a video can show them, otherwise it says why not.
	 *
	 * @param int $id Staff id.
	 * @return array{look:string,mouth:array<string,float>,why:string}
	 */
	public static function get( int $id ): array {
		$meta = self::stored( $id );
		$look = (string) ( $meta['look'] ?? '' );
		$look = self::PICTURE === $look || in_array( $look, self::FIGURES, true ) ? $look : '';
		return array(
			'look'  => $look,
			'mouth' => self::mouth( $meta['mouth'] ?? null ) ?? self::MOUTH,
			'why'   => self::reason( $look, $id ),
		);
	}

	/**
	 * Why a video shows this member, empty if it does.
	 *
	 * @param int $id Staff id.
	 */
	public static function why( int $id ): string {
		return self::get( $id )['why'];
	}

	/**
	 * Why a video with this choice shows nobody, empty if it shows the member.
	 *
	 * @param string $look Choice, result of get()['look'].
	 * @param int    $id   Staff id.
	 */
	private static function reason( string $look, int $id ): string {
		if ( in_array( $look, self::FIGURES, true ) ) {
			return '';
		}
		if ( self::PICTURE !== $look ) {
			return self::WHY_NONE;
		}
		$image = self::first( $id );
		if ( ! $image ) {
			return self::WHY_MISSING;
		}
		return '' === self::picture( $image ) ? self::WHY_UNREADABLE : '';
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
			$image = self::first( $id );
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
	 * Puts the pictures of the presenters next to job.json and names them there, as the sandbox
	 * and the render scripts of this server need them.
	 *
	 * @param array<string,mixed>                       $job   job.json.
	 * @param array<int,array{name:string,path:string}> $files Files that go with it so far.
	 * @return array{0:array<string,mixed>,1:array<int,array{name:string,path:string}>} Both.
	 */
	public static function attach( array $job, array $files ): array {
		$people = array_merge( array( $job['presenter'] ?? array() ), array_values( (array) ( $job['co_presenters'] ?? array() ) ) );
		$found  = array();
		foreach ( $people as $number => $person ) {
			$found[ $number ] = is_array( $person ) ? self::person( $person, (int) $number, $files ) : $person;
		}
		if ( $found && isset( $job['presenter'] ) ) {
			$job['presenter'] = $found[0];
		}
		if ( $found && isset( $job['co_presenters'] ) ) {
			$job['co_presenters'] = array_slice( $found, 1 );
		}
		return array( $job, $files );
	}

	/**
	 * Who of the job a video cannot show, and why.
	 *
	 * @param array<string,mixed> $job job.json, the pictures already put next to it.
	 * @param bool                $way Whether the way of making the video shows the moderation at
	 *                                  all; false names everybody with Looks::WHY_WAY.
	 * @return array<int,array{name:string,why:string}>
	 */
	public static function hidden( array $job, bool $way = true ): array {
		$episode = (int) ( $job['episode_id'] ?? 0 );
		$speaker = (int) ( Speaker::stored( $episode )['id'] ?? 0 );
		$people  = array_merge( array( $job['presenter'] ?? array() ), array_values( (array) ( $job['co_presenters'] ?? array() ) ) );
		$found   = array();
		foreach ( $people as $number => $person ) {
			if ( ! is_array( $person ) ) {
				continue;
			}
			$name = mb_substr( (string) ( $person['name'] ?? '' ), 0, 200 );
			if ( '' === $name ) {
				continue;
			}
			if ( ! $way ) {
				$found[] = array(
					'name' => $name,
					'why'  => self::WHY_WAY,
				);
				continue;
			}
			if ( isset( $person['figure'] ) || isset( $person['image'] ) ) {
				continue;
			}
			$id      = (int) ( $person['id'] ?? ( 0 === $number ? $speaker : 0 ) );
			$found[] = array(
				'name' => $name,
				'why'  => $id ? self::why( $id ) : self::WHY_NONE,
			);
		}
		return $found;
	}

	/**
	 * Notes at the episode who a video cannot show and why. Every way of making the video uses
	 * this one place, so that the history of an episode says it once.
	 *
	 * @param int                                      $episode_id Episode.
	 * @param array<int,array{name:string,why:string}> $people     Result of hidden().
	 */
	public static function note( int $episode_id, array $people ): void {
		if ( ! $episode_id ) {
			return;
		}
		$rows = array();
		foreach ( $people as $person ) {
			$name = mb_substr( sanitize_text_field( (string) ( $person['name'] ?? '' ) ), 0, 200 );
			$why  = (string) ( $person['why'] ?? '' );
			if ( '' !== $name && in_array( $why, self::REASONS, true ) ) {
				$rows[ $why . ':' . $name ] = array(
					'name' => $name,
					'why'  => $why,
				);
			}
		}
		$rows   = array_slice( array_values( $rows ), 0, self::MOST_NOTED );
		$before = self::noted( $episode_id );
		if ( $before === $rows ) {
			return;
		}
		State::update( $episode_id, array( 'moderation' => $rows ) );
		if ( $rows ) {
			Log::add( 'episode', $episode_id, self::LOG, Log::VIRTUAL, 0, array( 'people' => $rows ) );
		}
	}

	/**
	 * Who the note at the episode names now, result of hidden() as it was noted.
	 *
	 * @param int $episode_id Episode.
	 * @return array<int,array{name:string,why:string}>
	 */
	public static function noted( int $episode_id ): array {
		$rows = State::read( $episode_id )['moderation'] ?? array();
		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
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
			$files   = array();
			$changed = false;
			foreach ( $people as $number => $person ) {
				if ( ! isset( $person->image_attachment ) ) {
					continue;
				}
				$changed = true;
				$fields  = self::person( (array) $person, (int) $number, $files );
				if ( $number ) {
					$job->co_presenters[ $number - 1 ] = (object) $fields;
				} else {
					$job->presenter = (object) $fields;
				}
			}
			if ( $changed ) {
				$request['inputs'][ $index ]['text'] = (string) wp_json_encode( $job );
			}
			if ( $files ) {
				$request['inputs'] = array_merge( (array) ( $request['inputs'] ?? array() ), $files );
			}
			$sent = json_decode( (string) wp_json_encode( $job ), true );
			if ( is_array( $sent ) ) {
				self::note( (int) ( $sent['episode_id'] ?? 0 ), self::hidden( $sent ) );
			}
		}
		return $request;
	}

	/**
	 * Fields of one presenter as the render scripts read them: the picture as a file next to
	 * job.json instead of `image_attachment`, or no picture at all.
	 *
	 * @param array<string,mixed>                       $person Fields of presenter or co_presenter.
	 * @param int                                       $number 0 for the presenter, 1 and up for the others.
	 * @param array<int,array{name:string,path:string}> $files  Files that go with job.json, extended.
	 * @return array<string,mixed>
	 */
	private static function person( array $person, int $number, array &$files ): array {
		if ( ! isset( $person['image_attachment'] ) ) {
			return $person;
		}
		$path = self::picture( (int) $person['image_attachment'] );
		unset( $person['image_attachment'] );
		if ( '' === $path ) {
			unset( $person['mouth'] );
			return $person;
		}
		$person['image'] = 'presenter' . ( $number ? '-' . ( $number + 1 ) : '' ) . '.' . strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		$files[]         = array(
			'name' => $person['image'],
			'path' => $path,
		);
		return $person;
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
