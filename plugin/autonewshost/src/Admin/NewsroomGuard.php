<?php
/**
 * Shared checks of the newsroom and show actions.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Data\Log;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * Permission, input and log helpers. Real and virtual actors pass the same checks.
 */
final class NewsroomGuard {

	public const FORBIDDEN = 'anh_forbidden';
	public const INVALID   = 'anh_invalid';

	/**
	 * Null when the actor may, else the error to return.
	 *
	 * @param Actor    $actor    Who acts.
	 * @param string   $cap      Capability.
	 * @param int|null $newsroom Newsroom concerned.
	 */
	public static function deny( Actor $actor, string $cap, ?int $newsroom ): ?\WP_Error {
		if ( Matrix::allowed( $actor, $cap, $newsroom ) ) {
			return null;
		}
		return new \WP_Error( self::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
	}

	/**
	 * Validation error.
	 *
	 * @param string[] $errors Messages.
	 */
	public static function invalid( array $errors ): \WP_Error {
		return new \WP_Error( self::INVALID, implode( ' ', $errors ), $errors );
	}

	/**
	 * Whether the actor sees a newsroom and what belongs to it.
	 *
	 * @param Actor $actor    Who looks.
	 * @param int   $newsroom Newsroom id.
	 */
	public static function sees( Actor $actor, int $newsroom ): bool {
		return Matrix::allowed( $actor, Capabilities::VIEW, $newsroom );
	}

	/**
	 * Id, name and state of every newsroom, deactivated ones included.
	 *
	 * @return array<int,array{id:int,name:string,active:bool}> By id, ordered by name.
	 */
	public static function newsrooms(): array {
		$result = array();
		foreach ( get_posts(
			array(
				'post_type'   => PostTypes::NEWSROOM,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		) as $post ) {
			$result[ (int) $post->ID ] = array(
				'id'     => (int) $post->ID,
				'name'   => $post->post_title,
				'active' => 'publish' === $post->post_status,
			);
		}
		return $result;
	}

	/**
	 * Non-empty trimmed lines of a text field.
	 *
	 * @param mixed $input Text or list.
	 * @return string[]
	 */
	public static function lines( mixed $input ): array {
		$lines = is_array( $input ) ? $input : preg_split( '/\R/', self::text( $input ) );
		$lines = array_map( static fn( $line ): string => trim( self::text( $line ) ), (array) $lines );
		return array_values( array_filter( $lines, static fn( string $line ): bool => '' !== $line ) );
	}

	/**
	 * A scalar as string, anything else as empty string.
	 *
	 * @param mixed $value Value.
	 */
	public static function text( mixed $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Writes a change to the audit log.
	 *
	 * @param Actor               $actor   Who acted.
	 * @param string              $type    Kind of object.
	 * @param int                 $id      Object id.
	 * @param string              $action  What happened.
	 * @param array<string,mixed> $details Further data.
	 */
	public static function log( Actor $actor, string $type, int $id, string $action, array $details = array() ): void {
		Log::add( $type, $id, $action, $actor->type, $actor->id, $details );
	}
}
