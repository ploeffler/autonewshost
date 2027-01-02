<?php
/**
 * Reads and writes specialist editors.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Special;

use Autonewshost\Newsroom\Repository as Newsroom;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffMember;

defined( 'ABSPATH' ) || exit;

/**
 * A specialist editor is a virtual staff member of a newsroom with the role Special editor, a
 * logic and the settings of that logic. The logic is set when the editor is created and never
 * changes: whoever wants another one adds another editor.
 *
 * Data access. Callers check capability and nonce before writing.
 */
final class Repository {

	/**
	 * Id of the logic, set once.
	 */
	public const META_LOGIC = 'anh_specialist_logic';

	/**
	 * Settings of that logic, as its own settings class cleans them.
	 */
	public const META_SETTINGS = 'anh_specialist_settings';

	/**
	 * Longest name of an editor.
	 */
	public const MAX_NAME = 120;

	/**
	 * All specialist editors of a newsroom, oldest first.
	 *
	 * @param int  $newsroom_id Newsroom post id.
	 * @param bool $active_only Leave out deactivated editors.
	 * @return array<int,array<string,mixed>> Id => editor.
	 */
	public static function all( int $newsroom_id, bool $active_only = true ): array {
		$editors = array();
		foreach ( Newsroom::staff( $newsroom_id, Roles::SPECIAL_EDITOR, $active_only ) as $member ) {
			$editors[ $member->id ] = self::of( $member );
		}
		return $editors;
	}

	/**
	 * One specialist editor, null when there is none of that id or the member holds another role.
	 *
	 * @param int $id Staff post id.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		$member = $id > 0 ? Newsroom::member( $id ) : null;
		return $member && Roles::SPECIAL_EDITOR === $member->role ? self::of( $member ) : null;
	}

	/**
	 * Logic of an editor, empty when there is none.
	 *
	 * @param int $id Staff post id.
	 */
	public static function logic( int $id ): string {
		return (string) ( self::get( $id )['logic'] ?? '' );
	}

	/**
	 * Settings of an editor, with the defaults of its logic for what is not set.
	 *
	 * @param int $id Staff post id.
	 * @return array<string,mixed>
	 */
	public static function settings( int $id ): array {
		$editor = self::get( $id );
		return $editor ? $editor['settings'] : array();
	}

	/**
	 * Creates an editor. The logic must exist and is stored once; the settings start with the
	 * defaults of that logic.
	 *
	 * @param array<string,mixed> $data newsroom_id, name, logic, settings.
	 * @return int|\WP_Error Staff post id.
	 */
	public static function create( array $data ) {
		$newsroom = (int) ( $data['newsroom_id'] ?? 0 );
		$logic    = sanitize_key( (string) ( $data['logic'] ?? '' ) );
		$name     = trim( sanitize_text_field( (string) ( $data['name'] ?? '' ) ) );
		if ( ! Newsroom::find( $newsroom ) ) {
			return new \WP_Error( 'anh_special_newsroom', __( 'This newsroom does not exist.', 'autonewshost' ) );
		}
		if ( ! Logics::has( $logic ) ) {
			return new \WP_Error( 'anh_special_logic', __( 'Unknown logic of a specialist editor.', 'autonewshost' ) );
		}
		if ( '' === $name ) {
			return new \WP_Error( 'anh_special_name', __( 'A specialist editor needs a name.', 'autonewshost' ) );
		}
		$id = Newsroom::save_staff(
			array(
				'newsroom_id' => $newsroom,
				'name'        => mb_substr( $name, 0, self::MAX_NAME ),
				'role'        => Roles::SPECIAL_EDITOR,
				'active'      => true,
			)
		);
		if ( ! $id ) {
			return new \WP_Error( 'anh_special_saved', __( 'The specialist editor was not saved.', 'autonewshost' ) );
		}
		update_post_meta( $id, self::META_LOGIC, $logic );
		self::write( $id, Logics::clean( $logic, (array) ( $data['settings'] ?? array() ) ) );
		return $id;
	}

	/**
	 * Renames an editor. The logic stays as it is.
	 *
	 * @param int    $id   Staff post id.
	 * @param string $name New name.
	 * @return true|\WP_Error
	 */
	public static function rename( int $id, string $name ) {
		$editor = self::get( $id );
		$name   = trim( sanitize_text_field( $name ) );
		if ( ! $editor ) {
			return new \WP_Error( 'anh_special_missing', __( 'This specialist editor does not exist.', 'autonewshost' ) );
		}
		if ( '' === $name ) {
			return new \WP_Error( 'anh_special_name', __( 'A specialist editor needs a name.', 'autonewshost' ) );
		}
		Newsroom::save_staff(
			array(
				'id'   => $id,
				'name' => mb_substr( $name, 0, self::MAX_NAME ),
			)
		);
		return true;
	}

	/**
	 * Switches an editor on or off. A deactivated editor keeps its shows, and their episodes say
	 * why they have no material.
	 *
	 * @param int  $id     Staff post id.
	 * @param bool $active Whether the editor may be used.
	 * @return true|\WP_Error
	 */
	public static function set_active( int $id, bool $active ) {
		if ( ! self::get( $id ) ) {
			return new \WP_Error( 'anh_special_missing', __( 'This specialist editor does not exist.', 'autonewshost' ) );
		}
		Newsroom::save_staff(
			array(
				'id'     => $id,
				'active' => $active,
			)
		);
		return true;
	}

	/**
	 * Stores settings of an editor, cleaned by the class that owns the fields of its logic.
	 *
	 * @param int                 $id    Staff post id.
	 * @param array<string,mixed> $input Fields, raw.
	 * @return array<string,mixed>|\WP_Error Settings as they now stand.
	 */
	public static function save_settings( int $id, array $input ) {
		$editor = self::get( $id );
		if ( ! $editor ) {
			return new \WP_Error( 'anh_special_missing', __( 'This specialist editor does not exist.', 'autonewshost' ) );
		}
		$settings = Logics::clean( $editor['logic'], array_merge( $editor['settings'], $input ) );
		self::write( $id, $settings );
		return $settings;
	}

	/**
	 * Writes the settings of an editor as they are.
	 *
	 * @param int                 $id       Staff post id.
	 * @param array<string,mixed> $settings Settings, already cleaned.
	 */
	public static function write( int $id, array $settings ): void {
		update_post_meta( $id, self::META_SETTINGS, $settings );
	}

	/**
	 * An editor as the pages show it.
	 *
	 * @param StaffMember $member Staff member with the role of a specialist editor.
	 * @return array<string,mixed>
	 */
	private static function of( StaffMember $member ): array {
		$logic    = (string) get_post_meta( $member->id, self::META_LOGIC, true );
		$stored   = get_post_meta( $member->id, self::META_SETTINGS, true );
		$settings = Logics::has( $logic ) ? Logics::clean( $logic, is_array( $stored ) ? $stored : array() ) : array();
		return array(
			'id'          => $member->id,
			'newsroom_id' => $member->newsroom_id,
			'name'        => $member->name,
			'logic'       => $logic,
			'logic_label' => '' === $logic ? '' : Logics::label( $logic ),
			'settings'    => $settings,
			'active'      => $member->active,
		);
	}
}
