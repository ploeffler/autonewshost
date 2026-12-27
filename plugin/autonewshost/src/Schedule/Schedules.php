<?php
/**
 * Stores schedules. A show refers to one with its `schedule_id`.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Schedule;

defined( 'ABSPATH' ) || exit;

/**
 * Post type `anh_schedule`, all fields in one meta entry.
 *
 * Callers check capability and nonce before save().
 */
final class Schedules {

	public const POST_TYPE = 'anh_schedule';
	public const META      = '_anh_schedule';

	/**
	 * Registers the internal post type.
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Schedules', 'autonewshost' ),
					'singular_name' => __( 'Schedule', 'autonewshost' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title' ),
				'capability_type' => self::POST_TYPE,
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * One schedule, with `id` and `active_from` (no slot before this time is produced).
	 *
	 * @param int $id Post id.
	 * @return array<string,mixed> Empty when there is no such schedule.
	 */
	public static function get( int $id ): array {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return array();
		}
		$meta = get_post_meta( $id, self::META, true );
		$meta = is_array( $meta ) ? $meta : array();
		return array_merge(
			Plan::sanitize( $meta ),
			array(
				'id'          => $id,
				'title'       => $post->post_title,
				'active_from' => (int) ( $meta['active_from'] ?? 0 ),
			)
		);
	}

	/**
	 * Sanitises, checks and stores a schedule. Past slots are not made up after a change.
	 *
	 * @param array<string,mixed> $data Fields as in Plan::defaults().
	 * @param int                 $id   Existing schedule, 0 for a new one.
	 * @return int|\WP_Error Post id.
	 */
	public static function save( array $data, int $id = 0 ) {
		$data          = Plan::sanitize( $data );
		$data['title'] = sanitize_text_field( $data['title'] );
		$errors        = Plan::validate( $data );
		if ( $id && ! self::get( $id ) ) {
			$errors[] = __( 'This schedule does not exist.', 'autonewshost' );
		}
		if ( $errors ) {
			return new \WP_Error( 'anh_schedule_invalid', implode( ' ', $errors ), $errors );
		}
		$post = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $data['title'],
		);
		if ( $id ) {
			$post['ID'] = $id;
		}
		$saved = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		unset( $data['title'] );
		$data['active_from'] = time();
		update_post_meta( $saved, self::META, $data );
		return $saved;
	}
}
