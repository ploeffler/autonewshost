<?php
/**
 * An episode without its AI disclosure cannot be published.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\MissingDisclosure;

defined( 'ABSPATH' ) || exit;

/**
 * Publishing needs a current record and passes Disclosure\Gate with the page as it will be
 * shown and with the metadata of the post. Anything else stays a draft.
 */
final class PublishGuard {

	private const PUBLIC_STATUS = array( 'publish', 'future', 'private' );

	/**
	 * Whether a post may be public.
	 *
	 * @param int $post_id Post.
	 */
	public static function allows( int $post_id ): bool {
		$record = $post_id ? Record::get( $post_id ) : array();
		if ( ! Record::is_current( $record ) ) {
			return false;
		}
		$label    = Record::disclosure( $record );
		$metadata = array();
		foreach ( array_keys( $label['metadata'] ) as $key ) {
			$metadata[ $key ] = get_post_meta( $post_id, $key, true );
		}
		try {
			Gate::assert(
				array(
					'disclosure'    => $label,
					'auto_approved' => ! empty( $record['auto_approved'] ),
					'description'   => View::player( $record ),
					'metadata'      => $metadata,
				)
			);
		} catch ( MissingDisclosure $error ) {
			return false;
		}
		return true;
	}

	/**
	 * Filter `wp_insert_post_data`.
	 *
	 * @param array<string,mixed> $data    Post data about to be stored.
	 * @param array<string,mixed> $postarr Input, with the id of an existing post.
	 * @return array<string,mixed>
	 */
	public static function filter_data( array $data, array $postarr ): array {
		if ( PostType::NAME === ( $data['post_type'] ?? '' ) && in_array( $data['post_status'] ?? '', self::PUBLIC_STATUS, true )
			&& ! self::allows( (int) ( $postarr['ID'] ?? 0 ) ) ) {
			$data['post_status'] = 'draft';
		}
		return $data;
	}

	/**
	 * Action `transition_post_status`, for wp_publish_post(), which skips the filter above.
	 *
	 * @param string   $status New status.
	 * @param string   $old    Old status.
	 * @param \WP_Post $post   Post.
	 */
	public static function on_transition( $status, $old, $post ): void {
		if ( PostType::NAME === $post->post_type && in_array( $status, self::PUBLIC_STATUS, true ) && ! self::allows( $post->ID ) ) {
			wp_update_post(
				array(
					'ID'          => $post->ID,
					'post_status' => 'draft',
				)
			);
		}
	}
}
