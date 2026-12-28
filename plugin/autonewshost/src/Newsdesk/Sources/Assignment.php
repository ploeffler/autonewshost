<?php
/**
 * Rights for putting sources into a newsroom and moving them.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Sources;

use Autonewshost\Data\Log;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * Moving needs the right to manage both newsrooms. The nonce is checked by the caller.
 */
final class Assignment {

	/**
	 * Whether an actor manages a newsroom.
	 *
	 * @param Actor|null $actor    Who acts.
	 * @param int        $newsroom Newsroom id.
	 */
	public static function may( ?Actor $actor, int $newsroom ): bool {
		return $actor && $newsroom > 0 && Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
	}

	/**
	 * Newsroom for a new source. The only newsroom needs no choice and no further right.
	 *
	 * @param Actor|null $actor  Who acts.
	 * @param int        $chosen Newsroom id, 0 for no choice.
	 * @return int|\WP_Error
	 */
	public static function for_new( ?Actor $actor, int $chosen ) {
		$newsroom = Feeds::pick( $chosen );
		if ( ! $newsroom ) {
			return new \WP_Error( Feeds::HOMELESS, __( 'Choose the newsroom this source belongs to.', 'autonewshost' ) );
		}
		if ( Feeds::pick( 0 ) !== $newsroom && ! self::may( $actor, $newsroom ) ) {
			return self::forbidden();
		}
		return $newsroom;
	}

	/**
	 * Moves sources to an active newsroom. Sources of a newsroom the actor does not manage stay.
	 *
	 * @param Actor|null $actor Who acts.
	 * @param int[]      $ids   Source ids.
	 * @param int        $to    Newsroom id.
	 * @return array{moved:int,denied:int}|\WP_Error
	 */
	public static function move( ?Actor $actor, array $ids, int $to ) {
		if ( ! Repository::find( $to ) ) {
			return new \WP_Error( Feeds::HOMELESS, __( 'This newsroom does not exist or is deactivated.', 'autonewshost' ) );
		}
		if ( ! self::may( $actor, $to ) ) {
			return self::forbidden();
		}
		$moved  = array();
		$denied = 0;
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( SourcePostType::NAME !== get_post_type( $id ) ) {
				continue;
			}
			$from = Feeds::newsroom_of( $id );
			if ( $from === $to ) {
				continue;
			}
			if ( $from && ! self::may( $actor, $from ) ) {
				++$denied;
			} elseif ( $from ? Feeds::move( $id, $to ) : true === Feeds::save( $id, $to, (string) get_post_meta( $id, Feeds::URL_META, true ) ) ) {
				$moved[ $from ][] = $id;
			}
		}
		foreach ( $moved as $from => $sources ) {
			Log::add(
				'newsroom',
				$to,
				'sources_moved',
				$actor->type,
				$actor->id,
				array(
					'from'    => $from,
					'sources' => $sources,
				)
			);
		}
		return array(
			'moved'  => array_sum( array_map( 'count', $moved ) ),
			'denied' => $denied,
		);
	}

	/**
	 * Sources that match every given criterion.
	 *
	 * @param array{newsroom?:int,folder?:int,country?:string,section?:string} $criteria Newsroom id, folder id
	 *        (with subfolders), country code, section path (with the sections below it).
	 * @return int[] Empty without any criterion.
	 */
	public static function find( array $criteria ): array {
		$sets = array();
		if ( ! empty( $criteria['newsroom'] ) ) {
			$sets[] = Feeds::sources_of( (int) $criteria['newsroom'] );
		}
		if ( ! empty( $criteria['folder'] ) ) {
			$sets[] = Folders::source_ids( (int) $criteria['folder'] );
		}
		if ( ! empty( $criteria['country'] ) ) {
			$sets[] = self::by_meta( 'anh_nd_country', strtoupper( (string) $criteria['country'] ) );
		}
		if ( ! empty( $criteria['section'] ) ) {
			$path   = (string) $criteria['section'];
			$sets[] = array_merge( self::by_meta( 'anh_nd_section', $path ), self::by_meta( 'anh_nd_section', $path . ' > ', true ) );
		}
		return $sets ? array_values( array_unique( array_intersect( ...$sets ) ) ) : array();
	}

	/**
	 * Sources with a meta value.
	 *
	 * @param string $key    Meta key.
	 * @param string $value  Value.
	 * @param bool   $prefix Whether the value may go on.
	 * @return int[]
	 */
	private static function by_meta( string $key, string $value, bool $prefix = false ): array {
		global $wpdb;
		$like = $wpdb->esc_like( $value ) . ( $prefix ? '%' : '' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- admin action.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = %s AND m.meta_key = %s AND m.meta_value LIKE %s", SourcePostType::NAME, $key, $like ) ) );
	}

	/**
	 * Error for a newsroom the actor does not manage.
	 */
	private static function forbidden(): \WP_Error {
		return new \WP_Error( 'anh_forbidden', __( 'You do not manage this newsroom.', 'autonewshost' ) );
	}
}
