<?php
/**
 * The LoRA of a presenter, or of a draft of the assistant "Create anchor".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\Loras;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Writing\Persons;

defined( 'ABSPATH' ) || exit;

/**
 * A presenter has at most one. The draft of an existing presenter uses the one of the presenter;
 * that of a new one keeps its own until it is adopted. Callers check the rights.
 */
final class Lora {

	/**
	 * Meta entry of the staff member: id of the LoRA.
	 */
	public const META = '_anh_lora';

	/**
	 * LoRA of a presenter, empty if there is none.
	 *
	 * @param int $member Staff id.
	 */
	public static function of_member( int $member ): string {
		return (string) get_post_meta( $member, self::META, true );
	}

	/**
	 * LoRA a draft uses, empty if there is none.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function of_draft( array $draft ): string {
		return $draft['member_id'] ? self::of_member( $draft['member_id'] ) : (string) ( $draft['lora'] ?? '' );
	}

	/**
	 * Imports a LoRA for a presenter in place of the one so far, or changes the details of it if
	 * `source` is missing.
	 *
	 * @param Actor               $actor  Who acts.
	 * @param StaffMember         $member Presenter.
	 * @param array<string,mixed> $input  As for Fal\Loras::import().
	 * @param mixed               $file   Entry of $_FILES.
	 * @return array<string,mixed>|\WP_Error Record.
	 */
	public static function save_member( Actor $actor, StaffMember $member, array $input, $file ) {
		if ( Roles::PRESENTER !== $member->role ) {
			return NewsroomGuard::invalid( array( __( 'Only presenters can have a LoRA.', 'autonewshost' ) ) );
		}
		$old    = self::of_member( $member->id );
		$record = self::save( $actor, $old, $input, $file );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( $record['id'] !== $old ) {
			update_post_meta( $member->id, self::META, $record['id'] );
			Loras::delete( $old );
		}
		NewsroomGuard::log( $actor, 'staff', $member->id, $record['id'] === $old ? 'lora_changed' : 'lora_imported' );
		return $record;
	}

	/**
	 * The same for a draft.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $draft Draft without a presenter.
	 * @param array<string,mixed> $input As for Fal\Loras::import().
	 * @param mixed               $file  Entry of $_FILES.
	 * @return array<string,mixed>|\WP_Error Record.
	 */
	public static function save_draft( Actor $actor, array $draft, array $input, $file ) {
		$old    = self::of_draft( $draft );
		$record = self::save( $actor, $old, $input, $file );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( $record['id'] !== $old ) {
			$noted = Draft::change( $draft['id'], static fn( array $draft ): ?array => $draft['member_id'] ? null : array( 'lora' => $record['id'] ) + $draft );
			Loras::delete( $noted ? $old : $record['id'] );
			if ( ! $noted ) {
				return NewsroomGuard::invalid( array( __( 'The draft was changed at the same time. Try again.', 'autonewshost' ) ) );
			}
		}
		NewsroomGuard::log( $actor, 'newsroom', $draft['newsroom_id'], $record['id'] === $old ? 'lora_changed' : 'lora_imported' );
		return $record;
	}

	/**
	 * Imports or changes.
	 *
	 * @param Actor               $actor Who acts.
	 * @param string              $old   LoRA so far.
	 * @param array<string,mixed> $input Input.
	 * @param mixed               $file  Entry of $_FILES.
	 * @return array<string,mixed>|\WP_Error Record.
	 */
	private static function save( Actor $actor, string $old, array $input, $file ) {
		$denied = Persons::deny( __( 'Trigger word', 'autonewshost' ), NewsroomGuard::text( $input['trigger'] ?? '' ) );
		if ( $denied ) {
			return $denied;
		}
		return isset( $input['source'] ) ? Loras::import( $actor, $input, $file ) : Loras::change( $old, $input );
	}

	/**
	 * Removes the LoRA of a presenter. Adopted pictures stay.
	 *
	 * @param Actor       $actor  Who acts.
	 * @param StaffMember $member Presenter.
	 */
	public static function remove_member( Actor $actor, StaffMember $member ): void {
		$lora = self::of_member( $member->id );
		delete_post_meta( $member->id, self::META );
		Loras::delete( $lora );
		NewsroomGuard::log( $actor, 'staff', $member->id, 'lora_removed' );
	}

	/**
	 * Removes the LoRA of a draft.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $draft Draft without a presenter.
	 */
	public static function remove_draft( Actor $actor, array $draft ): void {
		$lora = self::of_draft( $draft );
		Draft::change( $draft['id'], static fn( array $draft ): array => array( 'lora' => '' ) + $draft );
		Loras::delete( $lora );
		NewsroomGuard::log( $actor, 'newsroom', $draft['newsroom_id'], 'lora_removed' );
	}

	/**
	 * Hands the LoRA of a draft to the presenter that was just made from it.
	 *
	 * @param array<string,mixed> $draft  Draft.
	 * @param int                 $member Staff id.
	 */
	public static function hand_over( array $draft, int $member ): void {
		if ( '' !== ( $draft['lora'] ?? '' ) ) {
			update_post_meta( $member, self::META, $draft['lora'] );
		}
	}

	/**
	 * Removes the LoRA of a draft that is thrown away, unless a presenter has it.
	 *
	 * @param array<string,mixed> $draft Draft.
	 */
	public static function forget_draft( array $draft ): void {
		$lora = (string) ( $draft['lora'] ?? '' );
		if ( '' !== $lora && ( ! $draft['member_id'] || self::of_member( $draft['member_id'] ) !== $lora ) ) {
			Loras::delete( $lora );
		}
	}

	/**
	 * Action `before_delete_post`: the LoRA goes with the presenter.
	 *
	 * @param mixed $post_id Post id.
	 */
	public static function on_delete( $post_id ): void {
		if ( PostTypes::STAFF === get_post_type( (int) $post_id ) ) {
			Loras::delete( self::of_member( (int) $post_id ) );
		}
	}
}
