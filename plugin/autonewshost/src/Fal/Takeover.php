<?php
/**
 * Puts a character or pictures of fal into the team and a picture into a studio.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\StaffActions;
use Autonewshost\Admin\StudioActions;
use Autonewshost\Fal\Shelf\People;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Staff\Presenters;
use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

/**
 * Copies pictures and texts; afterwards nothing depends on fal. That only administrators may
 * use the fal library is checked by the REST controller, the rights in the newsroom or for the
 * studio are checked here.
 */
final class Takeover {

	/**
	 * What was taken over for a member: id, name, description and at of the character, `images`
	 * (hash of the address => attachment), and `pictures` from collections (id at fal => attachment).
	 */
	public const META = '_anh_fal_character';

	/**
	 * Most pictures taken over at once.
	 */
	public const MAX_IMAGES = 8;

	/**
	 * Slots of a studio that take a picture.
	 */
	public const SLOTS = array( 'background', 'logo' );

	/**
	 * Takes a character over as a new member, or adds to an existing one.
	 *
	 * @param Actor               $actor     Who acts.
	 * @param array<string,mixed> $character Character as from Library.
	 * @param array<string,mixed> $input     confirmed, member (0 for a new one), newsroom_id (new only), name and
	 *                                       appearance (stay as they are if left out), images (addresses of the
	 *                                       character), first (the one of them that becomes the first picture).
	 * @return int|\WP_Error Staff id.
	 */
	public static function person( Actor $actor, array $character, array $input ) {
		$target = self::target( $actor, $input );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$urls   = array_values( array_unique( array_filter( (array) ( $input['images'] ?? array() ), 'is_string' ) ) );
		$errors = self::problems( $target, $input, count( $urls ) );
		if ( array_diff( $urls, $character['images'] ) ) {
			$errors[] = __( 'This picture no longer belongs to the character. Load the character again.', 'autonewshost' );
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}
		$pictures = array();
		foreach ( $urls as $url ) {
			$pictures[ $url ] = array(
				'url'    => $url,
				'title'  => $character['name'],
				'origin' => array(
					'kind' => 'character',
					'id'   => $character['id'],
				),
			);
		}
		return self::add(
			$actor,
			$target,
			$input,
			$pictures,
			static fn( array $image, array $before ): array => array(
				'id'          => $character['id'],
				'name'        => $character['name'],
				'description' => $character['description'],
				'at'          => time(),
				'images'      => array_combine( array_map( 'md5', array_keys( $image ) ), array_values( $image ) ) + $before['images'],
			) + $before
		);
	}

	/**
	 * Takes pictures of a collection over for a new or an existing member. Of an existing one
	 * only the pictures change.
	 *
	 * @param Actor               $actor      Who acts.
	 * @param string              $collection Id of the collection at fal.
	 * @param array<string,mixed> $input      confirmed, member (0 for a new one), newsroom_id, name and appearance (new
	 *                                        only), pictures (each with id and cursor, the page it was on), first (id
	 *                                        of the one that becomes the first picture).
	 * @param callable            $find       Gets id => cursor and returns id => picture as from Library, or an error;
	 *                                        called once everything else is right.
	 * @return int|\WP_Error Staff id.
	 */
	public static function pictures( Actor $actor, string $collection, array $input, callable $find ) {
		$target = self::target( $actor, $input );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$wanted = array();
		foreach ( array_filter( (array) ( $input['pictures'] ?? array() ), 'is_array' ) as $picture ) {
			$id = NewsroomGuard::text( $picture['id'] ?? '' );
			if ( '' !== $id ) {
				$wanted[ $id ] = NewsroomGuard::text( $picture['cursor'] ?? '' );
			}
		}
		$errors = self::problems( $target, $input, count( $wanted ) );
		if ( ! $wanted ) {
			$errors[] = __( 'Choose at least one picture.', 'autonewshost' );
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}
		$found = $find( $wanted );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$pictures = array();
		foreach ( $found as $id => $picture ) {
			$pictures[ $id ] = array(
				'url'    => $picture['url'],
				'title'  => self::title( $picture ),
				'origin' => self::collection_origin( $collection, (string) $id ),
			);
		}
		if ( $target['member'] ) {
			unset( $input['name'], $input['appearance'] );
		}
		return self::add(
			$actor,
			$target,
			$input,
			$pictures,
			static fn( array $image, array $before ): array => array( 'pictures' => $image + $before['pictures'] ) + $before
		);
	}

	/**
	 * Title of a picture of a collection in the media library.
	 *
	 * @param array<string,mixed> $picture Picture as from Library.
	 */
	public static function title( array $picture ): string {
		return '' === $picture['title'] ? 'fal' : $picture['title'];
	}

	/**
	 * What is noted at a picture of a collection.
	 *
	 * @param string $collection Id of the collection.
	 * @param string $id         Id of the picture.
	 * @return array{kind:string,id:string,collection:string}
	 */
	public static function collection_origin( string $collection, string $id ): array {
		return array(
			'kind'       => 'collection',
			'id'         => $id,
			'collection' => $collection,
		);
	}

	/**
	 * The one of some attachments that was loaded from an address at fal, so that nothing is stored twice.
	 *
	 * @param int[]  $attachments Attachments.
	 * @param string $url         Address.
	 * @return int Attachment or 0.
	 */
	public static function stored( array $attachments, string $url ): int {
		foreach ( array_unique( array_filter( array_map( 'intval', $attachments ) ) ) as $attachment ) {
			$origin = get_post_meta( $attachment, Importer::META, true );
			// What was made here is left out: a part cut out of a picture carries the address of the whole one.
			if ( is_array( $origin ) && 'generated' !== ( $origin['kind'] ?? '' ) && ( $origin['url'] ?? '' ) === $url && wp_attachment_is_image( $attachment ) ) {
				return $attachment;
			}
		}
		return 0;
	}

	/**
	 * Who gets the pictures, if the actor may change that.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input member and newsroom_id.
	 * @return array{member:StaffMember|null,newsroom:int}|\WP_Error
	 */
	private static function target( Actor $actor, array $input ) {
		$id       = absint( NewsroomGuard::text( $input['member'] ?? 0 ) );
		$member   = $id ? Repository::member( $id ) : null;
		$newsroom = $member ? $member->newsroom_id : absint( NewsroomGuard::text( $input['newsroom_id'] ?? 0 ) );
		if ( $id && ! $member ) {
			return NewsroomGuard::invalid( array( __( 'This staff member does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $newsroom );
		return $denied ? $denied : array(
			'member'   => $member,
			'newsroom' => $newsroom,
		);
	}

	/**
	 * What is wrong with an input, whether it is for a character or a collection.
	 *
	 * @param array{member:StaffMember|null,newsroom:int} $target From target().
	 * @param array<string,mixed>                         $input  Input.
	 * @param int                                         $count  Number of chosen pictures.
	 * @return string[]
	 */
	private static function problems( array $target, array $input, int $count ): array {
		$errors = self::unconfirmed( $input );
		if ( ! Repository::find( $target['newsroom'] ) ) {
			$errors[] = __( 'This newsroom does not exist or is deactivated.', 'autonewshost' );
		}
		if ( ! $target['member'] && '' === trim( NewsroomGuard::text( $input['name'] ?? '' ) ) ) {
			$errors[] = __( 'The staff member needs a name.', 'autonewshost' );
		}
		if ( $count > self::MAX_IMAGES ) {
			/* translators: %d: highest number of pictures. */
			$errors[] = sprintf( __( 'Choose at most %d pictures at once.', 'autonewshost' ), self::MAX_IMAGES );
		}
		return $errors;
	}

	/**
	 * Loads what is not here yet, saves the member and notes the origin.
	 *
	 * @param Actor                                       $actor    Who acts.
	 * @param array{member:StaffMember|null,newsroom:int} $target   From target().
	 * @param array<string,mixed>                         $input    Checked input.
	 * @param array<string,array<string,mixed>>           $pictures Key, as in `first` of the input => url, title and origin.
	 * @param callable                                    $note     Gets key => attachment and what was noted before,
	 *                                                              returns what is noted now.
	 * @return int|\WP_Error Staff id.
	 */
	private static function add( Actor $actor, array $target, array $input, array $pictures, callable $note ) {
		$member = $target['member'];
		$before = self::origin( $member ? $member->id : 0 );
		$here   = array_merge( $member ? $member->images : array(), array_values( $before['images'] ), array_values( $before['pictures'] ) );
		$added  = array();
		$image  = array();
		foreach ( $pictures as $key => $picture ) {
			$attachment = self::stored( $here, $picture['url'] );
			if ( ! $attachment && $member ) {
				$attachment = People::picture( $member->id, $picture['url'] ); // It went to fal from here.
			}
			if ( ! $attachment ) {
				$attachment = Importer::add( $picture['url'], $picture['origin'], $picture['title'], $actor->user_id );
				if ( is_wp_error( $attachment ) ) {
					self::discard( $added );
					return $attachment;
				}
				$added[] = $attachment;
			}
			$image[ $key ] = $attachment;
		}
		$saved = self::save_member( $actor, $member, $target['newsroom'], $input, $image );
		if ( is_wp_error( $saved ) ) {
			self::discard( $added );
			return $saved;
		}
		update_post_meta( $saved, self::META, wp_slash( $note( $image, $before ) ) );
		NewsroomGuard::log( $actor, 'staff', $saved, 'fal_imported', array( 'images' => count( $added ) ) );
		return $saved;
	}

	/**
	 * Saves the member with the new pictures; what the input leaves out stays.
	 *
	 * @param Actor               $actor    Who acts.
	 * @param StaffMember|null    $member   Existing member.
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $input    Input of person() or pictures().
	 * @param array<string,int>   $image    Key as in `first` => attachment.
	 * @return int|\WP_Error Staff id.
	 */
	private static function save_member( Actor $actor, ?StaffMember $member, int $newsroom, array $input, array $image ) {
		$images = array_merge( $member ? $member->images : array(), array_values( $image ) );
		$first  = $image[ NewsroomGuard::text( $input['first'] ?? '' ) ] ?? 0;
		if ( $first ) {
			array_unshift( $images, $first );
		}
		$data   = $member ? get_object_vars( $member ) : array(
			'newsroom_id' => $newsroom,
			'role'        => Roles::PRESENTER,
		);
		$name   = trim( NewsroomGuard::text( $input['name'] ?? '' ) );
		$fields = array( 'images' => implode( ',', array_unique( $images ) ) ) + ( '' === $name ? array() : array( 'name' => $name ) );
		$id     = NewsroomActions::save_staff( $actor, array_merge( $data, $fields ), $member ? $member->id : 0 );
		if ( is_wp_error( $id ) || ! isset( $input['appearance'] ) || Roles::PRESENTER !== $data['role'] ) {
			return $id;
		}
		return StaffActions::save_presenter(
			$actor,
			$id,
			array(
				'voice'      => $member ? $member->voice : '',
				'appearance' => $input['appearance'],
				'weekdays'   => Presenters::weekdays( $id ),
			)
		);
	}

	/**
	 * The members a character was taken over for, with what has changed at fal since then.
	 *
	 * @param Actor               $actor     Who asks.
	 * @param array<string,mixed> $character Character as from Library.
	 * @return array<int,array<string,mixed>> `changes` has name and description (old and new value), new (addresses) and gone (number of pictures).
	 */
	public static function members( Actor $actor, array $character ): array {
		$result = array();
		foreach ( self::people( $actor ) as $person ) {
			if ( $person['character'] !== $character['id'] ) {
				continue;
			}
			$before  = self::origin( $person['id'] );
			$changes = array();
			foreach ( array( 'name', 'description' ) as $field ) {
				if ( $before[ $field ] !== $character[ $field ] ) {
					$changes[ $field ] = array( $before[ $field ], $character[ $field ] );
				}
			}
			$now      = array_map( 'md5', $character['images'] );
			$new      = array_values( array_filter( $character['images'], static fn( string $url ): bool => ! isset( $before['images'][ md5( $url ) ] ) && ! People::picture( $person['id'], $url ) ) );
			$gone     = count( array_diff( array_keys( $before['images'] ), $now ) );
			$result[] = $person + array(
				'taken'   => $before['at'],
				'changes' => $changes + array(
					'new'  => $new,
					'gone' => $gone,
				),
			);
		}
		return $result;
	}

	/**
	 * Members of the newsrooms where the actor may manage the staff.
	 *
	 * @param Actor $actor Who asks.
	 * @return array<int,array{id:int,name:string,newsroom_id:int,presenter:bool,appearance:string,character:string}>
	 */
	public static function people( Actor $actor ): array {
		$result = array();
		foreach ( Repository::all() as $newsroom ) {
			if ( NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $newsroom->id ) ) {
				continue;
			}
			foreach ( Repository::staff( $newsroom->id, null, false ) as $member ) {
				$result[] = array(
					'id'          => $member->id,
					'name'        => $member->name,
					'newsroom_id' => $member->newsroom_id,
					'presenter'   => Roles::PRESENTER === $member->role,
					'appearance'  => Presenters::appearance( $member->id ),
					'character'   => self::origin( $member->id )['id'],
				);
			}
		}
		return $result;
	}

	/**
	 * Uses a picture in a studio. The picture used before stays in the media library.
	 *
	 * @param Actor               $actor   Who acts.
	 * @param int                 $id      Studio.
	 * @param array<string,mixed> $input   confirmed, slot, source, rights.
	 * @param callable            $picture Returns the attachment or an error; called once everything else is right.
	 * @return int|\WP_Error Studio id.
	 */
	public static function studio( Actor $actor, int $id, array $input, callable $picture ) {
		$studio = Studios::get( $id );
		if ( ! $studio ) {
			return NewsroomGuard::invalid( array( __( 'This studio does not exist.', 'autonewshost' ) ) );
		}
		$denied = StudioActions::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		$slot   = NewsroomGuard::text( $input['slot'] ?? '' );
		$source = sanitize_text_field( NewsroomGuard::text( $input['source'] ?? '' ) );
		$rights = sanitize_text_field( NewsroomGuard::text( $input['rights'] ?? '' ) );
		$errors = self::unconfirmed( $input );
		if ( ! in_array( $slot, self::SLOTS, true ) ) {
			$errors[] = __( 'Choose where the studio uses the picture.', 'autonewshost' );
		}
		if ( '' === $source || '' === $rights ) {
			$errors[] = __( 'Source and rights are required for every file.', 'autonewshost' );
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}
		$attachment = $picture();
		if ( is_wp_error( $attachment ) ) {
			return $attachment;
		}
		$studio['media'][ $slot ] = array(
			'id'     => $attachment,
			'source' => $source,
			'rights' => $rights,
		);
		if ( 'logo' === $slot ) {
			$studio['logo_mode'] = 'own';
		}
		// Shows that are left out would lose the studio.
		return StudioActions::save( $actor, array( 'shows' => array_keys( Studios::shows_of( $id ) ) ) + $studio, $id );
	}

	/**
	 * What was taken over for a member.
	 *
	 * @param int $id Staff id.
	 * @return array{id:string,name:string,description:string,at:int,images:array<string,int>,pictures:array<string,int>}
	 */
	private static function origin( int $id ): array {
		$meta = $id ? get_post_meta( $id, self::META, true ) : array();
		$meta = is_array( $meta ) ? $meta : array();
		return array(
			'id'          => (string) ( $meta['id'] ?? '' ),
			'name'        => (string) ( $meta['name'] ?? '' ),
			'description' => (string) ( $meta['description'] ?? '' ),
			'at'          => (int) ( $meta['at'] ?? 0 ),
			'images'      => (array) ( $meta['images'] ?? array() ),
			'pictures'    => (array) ( $meta['pictures'] ?? array() ),
		);
	}

	/**
	 * The error when the right of use is not confirmed.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return string[]
	 */
	private static function unconfirmed( array $input ): array {
		return true === filter_var( $input['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN )
			? array()
			: array( __( 'Confirm that you may use the pictures and that they do not imitate a real person without consent.', 'autonewshost' ) );
	}

	/**
	 * Deletes pictures stored a moment ago in this request; nothing uses them yet.
	 *
	 * @param int[] $attachments Attachments.
	 */
	private static function discard( array $attachments ): void {
		foreach ( $attachments as $attachment ) {
			wp_delete_attachment( $attachment, true );
		}
	}
}
