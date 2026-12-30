<?php
/**
 * What people do with own videos.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Video;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\I18n\Language;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Uploading and changing needs the right to manage studios, approving the right to approve
 * episodes, both in the newsroom of the video. Every step is written to the log.
 */
final class Actions {

	private const TITLE       = 200;
	private const DESCRIPTION = 2000;
	private const DETAIL      = 300;

	/**
	 * Stores a new video.
	 *
	 * @param Actor               $actor    Who uploads.
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $input    title, description, source, rights, language (of the subtitles).
	 * @param array<string,mixed> $files    Entries of $_FILES: file, and subtitles if there are any.
	 * @return int|\WP_Error Video.
	 */
	public static function add( Actor $actor, int $newsroom, array $input, array $files ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STUDIO, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( ! Repository::find( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		$texts = self::texts( $input );
		if ( is_wp_error( $texts ) ) {
			return $texts;
		}
		$entry = self::store( $actor, $texts, $input, $files );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$id = Library::create( $newsroom, $texts['title'], $texts['description'], $actor->user_id, $entry );
		if ( ! $id ) {
			Library::remove_files( $entry );
			return self::not_stored();
		}
		self::log( $actor, $id, 'uploaded', array( 'version' => 1 ) + self::facts( $entry ) );
		return $id;
	}

	/**
	 * Adds a new file as the next version. Older ones stay as long as they are needed.
	 *
	 * @param Actor               $actor Who uploads.
	 * @param int                 $id    Video.
	 * @param array<string,mixed> $input source, rights, language; source and rights as before if left out.
	 * @param array<string,mixed> $files As in add().
	 * @return int|\WP_Error Video.
	 */
	public static function add_version( Actor $actor, int $id, array $input, array $files ) {
		$video = self::video_for( $actor, $id, Capabilities::MANAGE_STUDIO );
		if ( is_wp_error( $video ) ) {
			return $video;
		}
		$before = $video['versions'][ $video['current'] ];
		$texts  = self::texts( array_intersect_key( $input, array_flip( array( 'source', 'rights' ) ) ) + $before + $video );
		if ( is_wp_error( $texts ) ) {
			return $texts;
		}
		$entry = self::store( $actor, $texts, $input, $files );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$number = 0;
		$done   = Library::change(
			$id,
			static function ( array $versions ) use ( $entry, &$number ): array {
				$number = max( array_keys( $versions ) ) + 1;
				return $versions + array( $number => array( 'version' => $number ) + $entry );
			}
		);
		if ( is_wp_error( $done ) ) {
			Library::remove_files( $entry );
			return $done;
		}
		self::log( $actor, $id, 'version_added', array( 'version' => $number ) + self::facts( $entry ) );
		Library::prune( $id );
		return $id;
	}

	/**
	 * Changes the texts and subtitles of the current version. A change of source, rights or
	 * subtitles needs a new approval.
	 *
	 * @param Actor               $actor Who changes.
	 * @param int                 $id    Video.
	 * @param array<string,mixed> $input Fields as in add(); what is left out stays. `subtitles` "none" removes the subtitles.
	 * @param array<string,mixed> $files Entry of $_FILES: subtitles.
	 * @return int|\WP_Error Video.
	 */
	public static function change( Actor $actor, int $id, array $input, array $files ) {
		$video = self::video_for( $actor, $id, Capabilities::MANAGE_STUDIO );
		if ( is_wp_error( $video ) ) {
			return $video;
		}
		$current = $video['versions'][ $video['current'] ];
		$texts   = self::texts( array_intersect_key( $input, array_flip( array( 'title', 'description', 'source', 'rights' ) ) ) + $current + $video );
		if ( is_wp_error( $texts ) ) {
			return $texts;
		}
		$subtitles = 'none' === NewsroomGuard::text( $input['subtitles'] ?? '' ) ? null : $current['subtitles'];
		$new       = isset( $files['subtitles'] );
		if ( $new ) {
			$subtitles = self::subtitles( $input, $files, $current['seconds'] );
			if ( is_wp_error( $subtitles ) ) {
				return $subtitles;
			}
		} elseif ( $subtitles && isset( $input['language'] ) ) {
			$subtitles['language'] = self::language( $input );
		}
		$old     = null;
		$changed = array();
		$done    = Library::change(
			$id,
			static function ( array $versions ) use ( $current, $texts, $subtitles, &$old, &$changed ) {
				$number = $current['version'];
				if ( max( array_keys( $versions ) ) !== $number || $versions[ $number ]['subtitles'] !== $current['subtitles'] ) {
					return new \WP_Error( 'anh_approval_stale', __( 'Somebody else has just changed this video. Look at it again.', 'autonewshost' ) );
				}
				$next    = array(
					'source'    => $texts['source'],
					'rights'    => $texts['rights'],
					'subtitles' => $subtitles,
				);
				$changed = array_keys( array_filter( $next, static fn( $value, string $key ): bool => $versions[ $number ][ $key ] !== $value, ARRAY_FILTER_USE_BOTH ) );
				if ( ! $changed ) {
					return $versions;
				}
				$old                 = $versions[ $number ];
				$versions[ $number ] = array(
					'state'   => Library::FRESH,
					'decided' => null,
				) + $next + $old;
				return $versions;
			}
		);
		if ( is_wp_error( $done ) ) {
			if ( $new ) {
				Folder::remove( $subtitles['file'] );
			}
			return $done;
		}
		if ( $old && ( $old['subtitles']['file'] ?? '' ) !== ( $subtitles['file'] ?? '' ) ) {
			Folder::remove( $old['subtitles']['file'] ?? '' );
		}
		foreach ( array( 'title', 'description' ) as $field ) {
			if ( $texts[ $field ] !== $video[ $field ] ) {
				$changed[] = $field;
			}
		}
		if ( array_intersect( array( 'title', 'description' ), $changed ) ) {
			Library::rename( $id, $texts['title'], $texts['description'] );
		}
		if ( $changed ) {
			self::log(
				$actor,
				$id,
				'changed',
				array(
					'version'  => $current['version'],
					'fields'   => $changed,
					'reopened' => $old && Library::FRESH !== $old['state'],
				)
			);
		}
		return $id;
	}

	/**
	 * Approves or rejects the current version. Rejecting an approved one withdraws the approval.
	 *
	 * @param Actor               $actor Who decides.
	 * @param int                 $id    Video.
	 * @param array<string,mixed> $input `decision` (approved, rejected), `seal` of what was seen, `note`.
	 * @return int|\WP_Error Video.
	 */
	public static function decide( Actor $actor, int $id, array $input ) {
		$video = self::video_for( $actor, $id, Capabilities::APPROVE_EPISODES );
		if ( is_wp_error( $video ) ) {
			return $video;
		}
		$decision = NewsroomGuard::text( $input['decision'] ?? '' );
		$seal     = NewsroomGuard::text( $input['seal'] ?? '' );
		$note     = self::line( $input['note'] ?? '', self::DETAIL );
		if ( ! in_array( $decision, array( Library::APPROVED, Library::REJECTED ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Approve the video or reject it.', 'autonewshost' ) ) );
		}
		$number = 0;
		$news   = false;
		$done   = Library::change(
			$id,
			static function ( array $versions ) use ( $actor, $decision, $seal, $note, &$number, &$news ) {
				$number = max( array_keys( $versions ) );
				$entry  = $versions[ $number ];
				if ( ! hash_equals( Library::seal( $entry ), $seal ) ) {
					return new \WP_Error( 'anh_approval_stale', __( 'The video has changed since you opened it. Look at it again before you decide.', 'autonewshost' ) );
				}
				if ( Library::APPROVED === $decision && '' === Folder::path( $entry['file'] ) ) {
					return NewsroomGuard::invalid( array( __( 'The file of this video is missing on the server.', 'autonewshost' ) ) );
				}
				$news = $decision !== $entry['state'];
				if ( ! $news ) {
					return $versions; // Pressed twice.
				}
				$versions[ $number ] = array(
					'state'   => $decision,
					'decided' => self::stamp( $actor ) + array( 'note' => $note ),
				) + $entry;
				return $versions;
			}
		);
		if ( is_wp_error( $done ) || ! $news ) {
			return is_wp_error( $done ) ? $done : $id;
		}
		self::log(
			$actor,
			$id,
			$decision,
			array(
				'version' => $number,
				'hash'    => $done[ $number ]['hash'],
				'note'    => $note,
			)
		);
		Library::prune( $id );
		if ( Library::APPROVED === $decision ) {
			/**
			 * Fires when a video has been approved. Episodes that wait for it can go on.
			 *
			 * @param int $id Video.
			 */
			do_action( 'anh_video_approved', $id );
		}
		return $id;
	}

	/**
	 * Deletes a video with all versions, unless it is used.
	 *
	 * @param Actor $actor Who deletes.
	 * @param int   $id    Video.
	 * @return true|\WP_Error
	 */
	public static function delete( Actor $actor, int $id ) {
		$video = self::video_for( $actor, $id, Capabilities::MANAGE_STUDIO );
		if ( is_wp_error( $video ) ) {
			return $video;
		}
		$uses = Library::uses( $id );
		if ( $uses ) {
			$names = array_map(
				static fn( array $place ): string => sprintf(
					/* translators: 1: title of a show, 2: number of an episode. */
					'episode' === $place['type'] ? __( '%1$s, episode %2$d', 'autonewshost' ) : '%1$s',
					$place['title'],
					$place['id']
				),
				$uses
			);
			/* translators: %s: list of shows and episodes. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The video cannot be deleted because it is used here: %s.', 'autonewshost' ), implode( '; ', array_unique( $names ) ) ) ) );
		}
		if ( ! wp_delete_post( $id, true ) ) {
			return NewsroomGuard::invalid( array( __( 'The video could not be deleted.', 'autonewshost' ) ) );
		}
		self::log( $actor, $id, 'deleted', array( 'title' => $video['title'] ) );
		return true;
	}

	/**
	 * Error for a video that has not arrived.
	 */
	public static function lost(): \WP_Error {
		/* translators: %d: size in megabytes. */
		return NewsroomGuard::invalid( array( sprintf( __( 'The video did not arrive. This server accepts files of up to %d MB.', 'autonewshost' ), Limits::upload_bytes() >> 20 ) ) );
	}

	/**
	 * A video in a newsroom where the actor holds a right.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Video.
	 * @param string $cap   Capability.
	 * @return array<string,mixed>|\WP_Error As Library::get().
	 */
	public static function video_for( Actor $actor, int $id, string $cap ) {
		$video = Library::get( $id );
		if ( ! $video ) {
			return new \WP_Error( 'anh_not_found', __( 'Not found.', 'autonewshost' ) );
		}
		$denied = NewsroomGuard::deny( $actor, $cap, $video['newsroom_id'] );
		return $denied ? $denied : $video;
	}

	/**
	 * Checks an uploaded file and stores it.
	 *
	 * @param Actor                $actor Who uploads.
	 * @param array<string,string> $texts Result of texts().
	 * @param array<string,mixed>  $input `language` of the subtitles.
	 * @param array<string,mixed>  $files Entries of $_FILES.
	 * @return array<string,mixed>|\WP_Error Version without number.
	 */
	private static function store( Actor $actor, array $texts, array $input, array $files ) {
		$file = self::arrived( $files['file'] ?? null );
		if ( ! $file ) {
			return self::lost();
		}
		$facts = ( new Inspector() )->check( $file['path'], $file['name'] );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		$subtitles = isset( $files['subtitles'] ) ? self::subtitles( $input, $files, $facts['seconds'] ) : null;
		if ( is_wp_error( $subtitles ) ) {
			return $subtitles;
		}
		$hash = (string) hash_file( 'sha256', $file['path'] );
		$name = Folder::take( $file['path'], $facts['type'] );
		if ( '' === $name ) {
			Folder::remove( $subtitles['file'] ?? '' );
			return self::not_stored();
		}
		return array(
			'file'      => $name,
			'name'      => self::line( $file['name'], self::TITLE ),
			'hash'      => $hash,
			'source'    => $texts['source'],
			'rights'    => $texts['rights'],
			'subtitles' => $subtitles,
			'uploaded'  => self::stamp( $actor ),
			'state'     => Library::FRESH,
			'decided'   => null,
		) + $facts;
	}

	/**
	 * Stores uploaded subtitles.
	 *
	 * @param array<string,mixed> $input   `language`.
	 * @param array<string,mixed> $files   Entries of $_FILES.
	 * @param float               $seconds Length of the video.
	 * @return array{file:string,language:string}|\WP_Error
	 */
	private static function subtitles( array $input, array $files, float $seconds ) {
		$language = self::language( $input );
		if ( '' === $language ) {
			return NewsroomGuard::invalid( array( __( 'Enter the language of the subtitles, for example "de" or "en".', 'autonewshost' ) ) );
		}
		$file = self::arrived( $files['subtitles'] ?? null );
		if ( ! $file ) {
			return NewsroomGuard::invalid( array( __( 'The subtitles did not arrive.', 'autonewshost' ) ) );
		}
		$vtt = Subtitles::convert( $file['path'], $file['name'], $seconds );
		if ( is_wp_error( $vtt ) ) {
			return $vtt;
		}
		$name = Folder::write( $vtt, 'vtt' );
		return '' === $name ? self::not_stored() : array(
			'file'     => $name,
			'language' => $language,
		);
	}

	/**
	 * Language code of the input, empty if there is none.
	 *
	 * @param array<string,mixed> $input `language`.
	 */
	private static function language( array $input ): string {
		$language = trim( NewsroomGuard::text( $input['language'] ?? '' ) );
		return preg_match( '/^[a-z]{2,3}(?:[_-][a-z]+)*$/i', $language ) ? Language::of( $language ) : '';
	}

	/**
	 * Path and name of a file that has arrived.
	 *
	 * @param mixed $file Entry of $_FILES.
	 * @return array{path:string,name:string}|null
	 */
	private static function arrived( $file ): ?array {
		if ( ! is_array( $file ) || UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_string( $file['tmp_name'] ?? null ) || ! is_string( $file['name'] ?? null ) || ! is_file( $file['tmp_name'] ) ) {
			return null;
		}
		return array(
			'path' => $file['tmp_name'],
			'name' => $file['name'],
		);
	}

	/**
	 * Sanitised texts; title, source and rights must be there.
	 *
	 * @param array<string,mixed> $input Fields.
	 * @return array{title:string,description:string,source:string,rights:string}|\WP_Error
	 */
	private static function texts( array $input ) {
		$texts  = array(
			'title'       => self::line( $input['title'] ?? '', self::TITLE ),
			'description' => mb_substr( sanitize_textarea_field( NewsroomGuard::text( $input['description'] ?? '' ) ), 0, self::DESCRIPTION ),
			'source'      => self::line( $input['source'] ?? '', self::DETAIL ),
			'rights'      => self::line( $input['rights'] ?? '', self::DETAIL ),
		);
		$errors = array();
		if ( '' === $texts['title'] ) {
			$errors[] = __( 'The video needs a title.', 'autonewshost' );
		}
		if ( '' === $texts['source'] ) {
			$errors[] = __( 'Enter who made the video or where it comes from.', 'autonewshost' );
		}
		if ( '' === $texts['rights'] ) {
			$errors[] = __( 'Enter why you may use the video.', 'autonewshost' );
		}
		return $errors ? NewsroomGuard::invalid( $errors ) : $texts;
	}

	/**
	 * One line of text.
	 *
	 * @param mixed $value Raw text.
	 * @param int   $limit Characters.
	 */
	private static function line( $value, int $limit ): string {
		return mb_substr( sanitize_text_field( NewsroomGuard::text( $value ) ), 0, $limit );
	}

	/**
	 * Who did something now.
	 *
	 * @param Actor $actor Who.
	 * @return array{type:string,id:int,at:int}
	 */
	private static function stamp( Actor $actor ): array {
		return array(
			'type' => $actor->type,
			'id'   => $actor->id,
			'at'   => time(),
		);
	}

	/**
	 * What the log says about a file.
	 *
	 * @param array<string,mixed> $entry Version.
	 * @return array<string,mixed>
	 */
	private static function facts( array $entry ): array {
		return array_intersect_key( $entry, array_flip( array( 'name', 'bytes', 'seconds', 'hash' ) ) );
	}

	/**
	 * Writes to the log.
	 *
	 * @param Actor               $actor   Who.
	 * @param int                 $id      Video.
	 * @param string              $action  What.
	 * @param array<string,mixed> $details Further data.
	 */
	private static function log( Actor $actor, int $id, string $action, array $details ): void {
		NewsroomGuard::log( $actor, 'video', $id, $action, $details );
	}

	/**
	 * Error if the server cannot write.
	 */
	private static function not_stored(): \WP_Error {
		return NewsroomGuard::invalid( array( __( 'The file could not be stored.', 'autonewshost' ) ) );
	}
}
