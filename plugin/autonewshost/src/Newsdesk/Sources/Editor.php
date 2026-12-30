<?php
/**
 * Checks and stores what people change on a source. The edit screen, the side panel and
 * the REST routes of the workspace all go through this class.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Sources;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Display\Limits;
use Autonewshost\Newsdesk\Fetch\WebSource;
use Autonewshost\Newsdesk\Publish\Categories;
use Autonewshost\Newsdesk\Publish\Images;
use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Input is always unslashed. Fields carry the name of their meta key without "anh_nd_";
 * a field that is not given stays as it is.
 */
final class Editor {

	/**
	 * Fields that store() accepts. Address, newsroom, folder, title and classification have
	 * rules of their own, see apply().
	 */
	public const FIELDS = array( 'site_url', 'owner', 'filter_rules', 'country', 'language', 'license_note', 'role', 'cap_severity', 'financing', 'genre', 'press_council', 'section', 'fetch_interval', 'display_limit', 'active', 'fulltext', 'breaking_feed', 'image_rights', 'source_type', 'page_rules', 'search_query' );

	/**
	 * Choices for the image rights of a source. The keys are the values
	 * Images::rights() reads; unknown is the default.
	 *
	 * @return array<string,string>
	 */
	public static function image_rights_options(): array {
		return array(
			'unknown'  => __( 'unknown', 'autonewshost' ),
			'approved' => __( 'approved', 'autonewshost' ),
			'blocked'  => __( 'blocked', 'autonewshost' ),
		);
	}

	/**
	 * Changes a source for a person who manages its newsroom.
	 *
	 * @param Actor               $actor Who acts.
	 * @param int                 $id    Source id.
	 * @param array<string,mixed> $input Fields as in apply().
	 * @return int|\WP_Error Source id.
	 */
	public static function update( Actor $actor, int $id, array $input ) {
		$denied = self::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		$result = self::apply( $actor, $id, $input );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		NewsroomGuard::log( $actor, 'source', $id, 'updated' );
		return $id;
	}

	/**
	 * Moves a source to the trash. It keeps its address there and can be restored in WordPress.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Source id.
	 * @return int|\WP_Error Source id.
	 */
	public static function trash( Actor $actor, int $id ) {
		$denied = self::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		if ( ! wp_trash_post( $id ) ) {
			return NewsroomGuard::invalid( array( __( 'The source could not be moved to the trash.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'source', $id, 'trashed' );
		return $id;
	}

	/**
	 * Null when the actor manages the newsroom of a source, else the error.
	 *
	 * @param Actor $actor Who acts.
	 * @param int   $id    Source id.
	 */
	public static function deny( Actor $actor, int $id ): ?\WP_Error {
		if ( Assignment::may( $actor, Feeds::newsroom_of( $id ) ) ) {
			return null;
		}
		return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You do not manage the newsroom of this source.', 'autonewshost' ) );
	}

	/**
	 * Changes a source; the caller has checked the right to do so.
	 *
	 * Beyond FIELDS it takes `title`, `feed_url`, `newsroom_id`, `folder` (id, 0 for none),
	 * `reliability` and `reliability_note`. Nothing is stored when classification, address or
	 * newsroom are refused.
	 *
	 * @param Actor|null          $actor Who acts.
	 * @param int                 $id    Source id.
	 * @param array<string,mixed> $input Fields.
	 * @return true|\WP_Error
	 */
	public static function apply( ?Actor $actor, int $id, array $input ) {
		$classify = self::check_classification( $id, $input );
		if ( is_wp_error( $classify ) ) {
			return $classify;
		}
		if ( array_intersect_key( $input, array_flip( array( 'feed_url', 'newsroom_id', 'source_type', 'search_query' ) ) ) ) {
			$type    = self::text( $input['source_type'] ?? get_post_meta( $id, 'anh_nd_source_type', true ) );
			$query   = sanitize_text_field( self::text( $input['search_query'] ?? get_post_meta( $id, 'anh_nd_search_query', true ) ) );
			$address = sanitize_text_field( self::text( $input['feed_url'] ?? get_post_meta( $id, Feeds::URL_META, true ) ) );
			$placed  = self::place( $actor, $id, absint( self::text( $input['newsroom_id'] ?? 0 ) ), self::address( $type, $query, $address ) );
			if ( is_wp_error( $placed ) ) {
				return $placed;
			}
		}
		if ( $classify ) {
			self::set_reliability( $id, ...$classify );
		}
		$title = trim( sanitize_text_field( self::text( $input['title'] ?? '' ) ) );
		$old   = get_post_field( 'post_title', $id, 'raw' );
		if ( '' !== $title && $old !== $title ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'         => $id,
						'post_title' => $title,
					)
				)
			);
		}
		self::store( $id, $input );
		if ( isset( $input['folder'] ) ) {
			$folder = absint( self::text( $input['folder'] ) );
			wp_set_object_terms( $id, $folder && term_exists( $folder, Folders::TAXONOMY ) ? array( $folder ) : array(), Folders::TAXONOMY );
		}
		return true;
	}

	/**
	 * Sanitises and stores the given fields of FIELDS.
	 *
	 * @param int                 $id    Source id.
	 * @param array<string,mixed> $input Fields.
	 */
	public static function store( int $id, array $input ): void {
		foreach ( self::FIELDS as $field ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			$key = 'image_rights' === $field ? Images::RIGHTS_META : 'anh_nd_' . $field;
			if ( 'section' === $field && self::text( $input[ $field ] ) === get_post_meta( $id, $key, true ) ) {
				continue; // An imported section that the website does not have stays until somebody chooses another one.
			}
			update_post_meta( $id, $key, wp_slash( self::sanitize( $field, $input[ $field ] ) ) );
		}
		if ( array_key_exists( 'image_rights', $input ) ) {
			// Images::rights() still reads the old switch first, so it has to stay in step with the choice.
			$blocked = 'blocked' === self::sanitize( 'image_rights', $input['image_rights'] );
			update_post_meta( $id, 'anh_nd_no_image', $blocked );
		}
		if ( array_key_exists( 'display_limit', $input ) ) {
			Limits::flush();
		}
	}

	/**
	 * One field in the form it is stored.
	 *
	 * @param string $field One of FIELDS.
	 * @param mixed  $input Value.
	 * @return string|int|bool
	 */
	private static function sanitize( string $field, mixed $input ): string|int|bool {
		if ( in_array( $field, array( 'active', 'fulltext', 'breaking_feed' ), true ) ) {
			return filter_var( $input, FILTER_VALIDATE_BOOLEAN );
		}
		if ( in_array( $field, array( 'filter_rules', 'page_rules' ), true ) ) {
			return sanitize_textarea_field( self::text( $input ) );
		}
		$value   = sanitize_text_field( self::text( $input ) );
		$choices = array(
			'role'          => array( SourcePostType::role_options(), 'news' ),
			'cap_severity'  => array( SourcePostType::cap_severity_options(), 'severe' ),
			'financing'     => array( SourcePostType::financing_options(), '' ),
			'genre'         => array( SourcePostType::genre_options(), '' ),
			'press_council' => array( SourcePostType::press_council_options(), '' ),
			'image_rights'  => array( self::image_rights_options(), 'unknown' ),
		);
		if ( isset( $choices[ $field ] ) ) {
			return isset( $choices[ $field ][0][ $value ] ) ? $value : $choices[ $field ][1];
		}
		switch ( $field ) {
			case 'site_url':
				return esc_url_raw( $value );
			case 'country':
				return strtoupper( substr( (string) preg_replace( '/[^a-z]/i', '', $value ), 0, 2 ) );
			case 'language':
				return strtolower( substr( (string) preg_replace( '/[^a-z-]/i', '', $value ), 0, 10 ) );
			case 'license_note':
				return mb_substr( $value, 0, 500 );
			case 'source_type':
				return WebSource::type( sanitize_key( $value ) );
			case 'section':
				$section = trim( (string) preg_replace( '/\s*>\s*/u', ' > ', $value ) );
				return in_array( $section, Categories::paths( Categories::tree_with_fallback() ), true ) ? $section : '';
			case 'fetch_interval':
				$minutes = (int) $value;
				return min( 1440, max( 1, $minutes ? $minutes : 15 ) );
			case 'display_limit':
				return '' === $value ? '' : (string) max( 0, min( 100, (int) $value ) );
			default:
				return $value;
		}
	}

	/**
	 * Saves newsroom and address of a source.
	 *
	 * @param Actor|null $actor     Who acts.
	 * @param int        $source_id Source id.
	 * @param int        $chosen    Newsroom id, 0 to leave it as it is.
	 * @param string     $url       Address.
	 * @return true|\WP_Error Nothing is changed on an error.
	 */
	public static function place( ?Actor $actor, int $source_id, int $chosen, string $url ) {
		$taken = Feeds::taken( $url, $source_id );
		if ( $taken ) {
			return $taken;
		}
		$newsroom = Feeds::newsroom_of( $source_id );
		if ( ! $newsroom ) {
			$newsroom = Assignment::for_new( $actor, $chosen );
			if ( is_wp_error( $newsroom ) ) {
				return $newsroom;
			}
		} elseif ( $chosen && $chosen !== $newsroom ) {
			$result = Assignment::move( $actor, array( $source_id ), $chosen );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! $result['moved'] ) {
				return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You do not manage this newsroom.', 'autonewshost' ) );
			}
			$newsroom = $chosen;
		}
		return Feeds::save( $source_id, $newsroom, $url );
	}

	/**
	 * Address of a source: search terms stand for the address of a search.
	 *
	 * @param string $type    Source type.
	 * @param string $query   Search terms.
	 * @param string $address Entered address.
	 */
	public static function address( string $type, string $query, string $address ): string {
		return 'search' === WebSource::type( $type ) && '' !== $query ? self::search_address( $query ) : $address;
	}

	/**
	 * Address that stands for a search source (unique per search terms, never fetched).
	 *
	 * @param string $query Search terms.
	 */
	public static function search_address( string $query ): string {
		return 'https://yep.com/search?q=' . rawurlencode( $query );
	}

	/**
	 * Whether the current user may manage a source. Default: administrators only.
	 *
	 * @param int $source_id Source post id.
	 */
	public static function can_manage_source( int $source_id ): bool {
		/**
		 * Filters whether the current user may manage a source.
		 *
		 * @param bool $allowed   Default: manage_options.
		 * @param int  $source_id Source post id.
		 */
		return (bool) apply_filters( 'anh_nd_manage_source', current_user_can( 'manage_options' ), $source_id );
	}

	/**
	 * The classification to store, null without a change, or why it is refused.
	 *
	 * @param int                 $id    Source id.
	 * @param array<string,mixed> $input Fields.
	 * @return array{0:string,1:string}|\WP_Error|null
	 */
	private static function check_classification( int $id, array $input ) {
		if ( ! isset( $input['reliability'] ) && ! isset( $input['reliability_note'] ) ) {
			return null;
		}
		$old    = (string) get_post_meta( $id, 'anh_nd_reliability', true );
		$old    = '' === $old ? 'normal' : $old;
		$reason = (string) get_post_meta( $id, 'anh_nd_reliability_note', true );
		$to     = self::text( $input['reliability'] ?? $old );
		$note   = trim( sanitize_text_field( self::text( $input['reliability_note'] ?? $reason ) ) );
		if ( $to === $old && $note === $reason ) {
			return null;
		}
		if ( ! current_user_can( 'manage_options' ) || ! self::can_manage_source( $id ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'Only administrators can change the classification.', 'autonewshost' ) );
		}
		if ( ! isset( SourcePostType::reliability_options()[ $to ] ) ) {
			return NewsroomGuard::invalid( array( __( 'Unknown classification.', 'autonewshost' ) ) );
		}
		if ( 'secured' === $to && '' === $note ) {
			return NewsroomGuard::invalid( array( __( 'A reason is required to classify a source as secured.', 'autonewshost' ) ) );
		}
		return array( $to, $note );
	}

	/**
	 * Stores a reliability change (administrators only, "secured" needs a reason) and logs it.
	 *
	 * @param int    $post_id Source id.
	 * @param string $to      New value.
	 * @param string $note    Reason.
	 * @return bool False when "secured" lacked a reason.
	 */
	public static function set_reliability( int $post_id, string $to, string $note ): bool {
		if ( ! current_user_can( 'manage_options' ) || ! isset( SourcePostType::reliability_options()[ $to ] ) ) {
			return true;
		}
		if ( 'secured' === $to && '' === trim( $note ) ) {
			return false;
		}
		$from     = (string) get_post_meta( $post_id, 'anh_nd_reliability', true ) ?: 'normal';
		$old_note = (string) get_post_meta( $post_id, 'anh_nd_reliability_note', true );
		if ( $from === $to && $old_note === $note ) {
			return true;
		}
		update_post_meta( $post_id, 'anh_nd_reliability', $to );
		update_post_meta( $post_id, 'anh_nd_reliability_note', wp_slash( $note ) );
		$log   = array_filter( (array) get_post_meta( $post_id, 'anh_nd_reliability_log', true ) );
		$log[] = array(
			'at'   => time(),
			'user' => get_current_user_id(),
			'from' => $from,
			'to'   => $to,
			'note' => $note,
		);
		update_post_meta( $post_id, 'anh_nd_reliability_log', wp_slash( array_slice( $log, -50 ) ) );
		return true;
	}

	/**
	 * A scalar as string, true as "1".
	 *
	 * @param mixed $value Value.
	 */
	private static function text( mixed $value ): string {
		return NewsroomGuard::text( $value );
	}
}
