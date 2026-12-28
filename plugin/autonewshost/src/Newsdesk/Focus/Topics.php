<?php
/**
 * Checks and stores focus topics. The term form of WordPress and the REST routes of the
 * workspace share it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Focus;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Focus topics belong to the whole site, so any person who manages a newsroom may change them.
 * Fields carry the name of their meta key without "anh_nd_".
 */
final class Topics {

	/**
	 * Fields that store() accepts.
	 */
	public const FIELDS = array( 'image_url', 'from', 'to', 'status', 'rules', 'auto', 'focus_text_auto_on', 'focus_text_manual' );

	/**
	 * Null when the actor may change focus topics, else the error.
	 *
	 * @param Actor $actor Who acts.
	 */
	public static function deny( Actor $actor ): ?\WP_Error {
		foreach ( NewsroomGuard::newsrooms() as $id => $newsroom ) {
			if ( ! NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $id ) ) {
				return null;
			}
		}
		return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
	}

	/**
	 * Creates a focus topic ($id 0) or changes it. Fields that are not given stay as they are.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input `name`, `description`, `parent` (id) and FIELDS; unslashed.
	 * @param int                 $id    Term id, 0 for a new one.
	 * @return int|\WP_Error Term id.
	 */
	public static function save( Actor $actor, array $input, int $id = 0 ) {
		$denied = self::deny( $actor );
		if ( $denied ) {
			return $denied;
		}
		$errors = array();
		$args   = array();
		if ( ! $id || isset( $input['name'] ) ) {
			$args['name'] = trim( sanitize_text_field( NewsroomGuard::text( $input['name'] ?? '' ) ) );
			if ( '' === $args['name'] ) {
				$errors[] = __( 'The focus topic needs a name.', 'autonewshost' );
			}
		}
		if ( $id && ! term_exists( $id, Focus::TAXONOMY ) ) {
			$errors[] = __( 'This focus topic does not exist.', 'autonewshost' );
		}
		if ( isset( $input['parent'] ) ) {
			$args['parent'] = absint( NewsroomGuard::text( $input['parent'] ) );
			if ( $args['parent'] && ( $args['parent'] === $id || ! term_exists( $args['parent'], Focus::TAXONOMY ) ) ) {
				$errors[] = __( 'The parent focus topic does not exist.', 'autonewshost' );
			}
		}
		foreach ( array( 'from', 'to' ) as $key ) {
			$date = NewsroomGuard::text( $input[ $key ] ?? '' );
			if ( '' !== $date && '' === self::date( $date ) ) {
				$errors[] = __( 'Dates must be given as YYYY-MM-DD.', 'autonewshost' );
				break;
			}
		}
		if ( $errors ) {
			return NewsroomGuard::invalid( $errors );
		}
		if ( isset( $input['description'] ) ) {
			$args['description'] = sanitize_textarea_field( NewsroomGuard::text( $input['description'] ) );
		}
		if ( $id ) {
			$saved = $args ? wp_update_term( $id, Focus::TAXONOMY, wp_slash( $args ) ) : array( 'term_id' => $id );
		} else {
			$saved  = wp_insert_term( wp_slash( $args['name'] ), Focus::TAXONOMY, wp_slash( $args ) );
			$input += array( 'status' => 'running' );
		}
		if ( is_wp_error( $saved ) ) {
			return NewsroomGuard::invalid( array( $saved->get_error_message() ) );
		}
		$term_id = (int) $saved['term_id'];
		self::store( $term_id, $input );
		NewsroomGuard::log( $actor, 'focus', $term_id, $id ? 'updated' : 'created' );
		return $term_id;
	}

	/**
	 * Deletes a focus topic. Its posts stay.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Term id.
	 * @return int|\WP_Error Term id.
	 */
	public static function delete( Actor $actor, int $id ) {
		$denied = self::deny( $actor );
		if ( $denied ) {
			return $denied;
		}
		$term = get_term( $id, Focus::TAXONOMY );
		if ( ! $term instanceof \WP_Term || true !== wp_delete_term( $id, Focus::TAXONOMY ) ) {
			return NewsroomGuard::invalid( array( __( 'This focus topic does not exist.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'focus', $id, 'deleted', array( 'name' => $term->name ) );
		return $id;
	}

	/**
	 * Sanitises and stores the given fields of FIELDS.
	 *
	 * @param int                 $term_id Term.
	 * @param array<string,mixed> $input   Fields, unslashed.
	 */
	public static function store( int $term_id, array $input ): void {
		foreach ( self::FIELDS as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				update_term_meta( $term_id, 'anh_nd_' . $field, self::sanitize( $field, $input[ $field ] ) );
			}
		}
		delete_transient( 'anh_nd_focus_stats_' . $term_id );
	}

	/**
	 * One field in the form it is stored.
	 *
	 * @param string $field One of FIELDS.
	 * @param mixed  $input Value.
	 */
	private static function sanitize( string $field, mixed $input ): string {
		$value = NewsroomGuard::text( $input );
		switch ( $field ) {
			case 'image_url':
				return esc_url_raw( $value );
			case 'from':
			case 'to':
				return self::date( $value );
			case 'status':
				return 'closed' === $value ? 'closed' : 'running';
			case 'rules':
				return sanitize_textarea_field( $value );
			default:
				return filter_var( $value, FILTER_VALIDATE_BOOLEAN ) ? '1' : '0';
		}
	}

	/**
	 * A date as Y-m-d, empty for anything else.
	 *
	 * @param string $date Entered date.
	 */
	private static function date( string $date ): string {
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '';
	}
}
