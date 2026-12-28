<?php
/**
 * Which newsroom a source belongs to, and the one place that keeps feed addresses unique.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Sources;

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table, no object cache layer.

/**
 * Table anh_nd_feeds: source, newsroom and a unique key of the normalized address. The unique
 * key decides between simultaneous requests; every write of the address passes through here,
 * because the meta field is guarded. Callers check rights, see Assignment.
 */
final class Feeds {

	public const URL_META  = 'anh_nd_feed_url';
	public const DUPLICATE = 'anh_nd_duplicate_feed';
	public const HOMELESS  = 'anh_nd_no_newsroom';
	public const BACKFILL  = 'anh_nd_feeds_assigned';

	/**
	 * Hooks the guard of the address field, the clean-up and the first assignment.
	 */
	public static function register(): void {
		add_filter( 'add_post_metadata', array( self::class, 'guard' ), 10, 4 );
		add_filter( 'update_post_metadata', array( self::class, 'guard' ), 10, 4 );
		add_action( 'deleted_post_meta', array( self::class, 'on_address_deleted' ), 10, 3 );
		add_action( 'deleted_post', array( self::class, 'release' ) );
		// After the default newsroom has been created.
		add_action( 'init', array( self::class, 'assign_existing' ), 30 );
	}

	/**
	 * Whether the table exists. It can be missing while Cross-Source Fact Check is active.
	 */
	public static function ready(): bool {
		return version_compare( (string) get_option( Schema::OPTION, '0' ), '14', '>=' );
	}

	/**
	 * Address in the form that counts for uniqueness: without scheme, "www.", default port,
	 * trailing slash and fragment, host in lower case. Path and query stay as they are.
	 *
	 * @param string $url Address.
	 * @return string Empty without a host.
	 */
	public static function normalize( string $url ): string {
		$parts = wp_parse_url( trim( $url ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		$host = str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		$user = isset( $parts['user'] ) ? $parts['user'] . ( isset( $parts['pass'] ) ? ':' . $parts['pass'] : '' ) . '@' : '';
		$port = isset( $parts['port'] ) && ! in_array( $parts['port'], array( 80, 443 ), true ) ? ':' . $parts['port'] : '';
		return $user . $host . $port . rtrim( $parts['path'] ?? '', '/' ) . ( '' !== ( $parts['query'] ?? '' ) ? '?' . $parts['query'] : '' );
	}

	/**
	 * Stores the newsroom and the address of a source. Nothing changes on an error.
	 *
	 * @param int    $source_id Source id.
	 * @param int    $newsroom  Newsroom id.
	 * @param string $url       Address, empty for none yet.
	 * @return true|\WP_Error
	 */
	public static function save( int $source_id, int $newsroom, string $url ) {
		$url    = esc_url_raw( $url );
		$result = self::claim( $source_id, $newsroom, $url );
		if ( true === $result ) {
			update_post_meta( $source_id, self::URL_META, wp_slash( $url ) );
		}
		return $result;
	}

	/**
	 * Reserves an address for a source, in one atomic step.
	 *
	 * @param int    $source_id Source id.
	 * @param int    $newsroom  Newsroom id.
	 * @param string $url       Address.
	 * @return true|\WP_Error
	 */
	private static function claim( int $source_id, int $newsroom, string $url ) {
		global $wpdb;
		if ( $source_id < 1 || $newsroom < 1 ) {
			return new \WP_Error( self::HOMELESS, __( 'Choose the newsroom this source belongs to.', 'autonewshost' ) );
		}
		$table = Schema::table( 'feeds' );
		$plain = self::normalize( esc_url_raw( $url ) );
		$key   = '' !== $plain ? hash( 'sha256', $plain ) : '';
		// IGNORE: an address that is taken leaves the row as it is.
		$wpdb->query( $wpdb->prepare( "UPDATE IGNORE %i SET newsroom_id = %d, feed_key = NULLIF(%s, '') WHERE source_id = %d", $table, $newsroom, $key, $source_id ) );
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (source_id, newsroom_id, feed_key) VALUES (%d, %d, NULLIF(%s, ''))", $table, $source_id, $newsroom, $key ) );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT newsroom_id, feed_key FROM %i WHERE source_id = %d', $table, $source_id ) );
		if ( $row && (int) $row->newsroom_id === $newsroom && (string) $row->feed_key === $key ) {
			return true;
		}
		return self::duplicate( $url );
	}

	/**
	 * Error that names the newsroom which has an address already.
	 *
	 * @param string $url Address.
	 */
	private static function duplicate( string $url ): \WP_Error {
		$owner = self::owner( $url );
		if ( ! $owner ) {
			return new \WP_Error( self::DUPLICATE, __( 'The source could not be saved. Please try again.', 'autonewshost' ) );
		}
		$name = self::name( $owner['newsroom_id'] );
		$text = 'trash' === get_post_status( $owner['source_id'] )
			/* translators: 1: feed address, 2: newsroom, 3: source. */
			? __( 'The feed %1$s already belongs to the newsroom "%2$s" (source "%3$s", in the trash).', 'autonewshost' )
			/* translators: 1: feed address, 2: newsroom, 3: source. */
			: __( 'The feed %1$s already belongs to the newsroom "%2$s" (source "%3$s").', 'autonewshost' );
		return new \WP_Error( self::DUPLICATE, sprintf( $text, $url, $name, get_post_field( 'post_title', $owner['source_id'], 'raw' ) ), $owner );
	}

	/**
	 * Error if another source has an address, null if it can be used. Only a preview for a clear
	 * message; save() decides.
	 *
	 * @param string $url       Address.
	 * @param int    $source_id Source that wants it, 0 for a new one.
	 */
	public static function taken( string $url, int $source_id = 0 ): ?\WP_Error {
		$owner = self::owner( $url );
		return $owner && $owner['source_id'] !== $source_id ? self::duplicate( $url ) : null;
	}

	/**
	 * Source and newsroom that have an address, null if it is free.
	 *
	 * @param string $url Address.
	 * @return array{source_id:int,newsroom_id:int}|null
	 */
	public static function owner( string $url ): ?array {
		global $wpdb;
		$plain = self::normalize( esc_url_raw( $url ) );
		if ( '' === $plain ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT source_id, newsroom_id FROM %i WHERE feed_key = %s', Schema::table( 'feeds' ), hash( 'sha256', $plain ) ) );
		return $row ? array(
			'source_id'   => (int) $row->source_id,
			'newsroom_id' => (int) $row->newsroom_id,
		) : null;
	}

	/**
	 * Newsroom of a source, 0 if it has none yet.
	 *
	 * @param int $source_id Source id.
	 */
	public static function newsroom_of( int $source_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT newsroom_id FROM %i WHERE source_id = %d', Schema::table( 'feeds' ), $source_id ) );
	}

	/**
	 * Sources of a newsroom.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return int[]
	 */
	public static function sources_of( int $newsroom ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT source_id FROM %i WHERE newsroom_id = %d ORDER BY source_id', Schema::table( 'feeds' ), $newsroom ) ) );
	}

	/**
	 * Moves one source; its address stays.
	 *
	 * @param int $source_id Source id.
	 * @param int $newsroom  New newsroom.
	 * @return bool Whether something changed.
	 */
	public static function move( int $source_id, int $newsroom ): bool {
		global $wpdb;
		return $newsroom > 0 && 0 < (int) $wpdb->update( Schema::table( 'feeds' ), array( 'newsroom_id' => $newsroom ), array( 'source_id' => $source_id ), '%d', '%d' );
	}

	/**
	 * Moves all sources of a newsroom.
	 *
	 * @param int $from Newsroom that gives them up.
	 * @param int $to   Newsroom that gets them.
	 * @return int Sources moved.
	 */
	public static function move_all( int $from, int $to ): int {
		global $wpdb;
		return $from > 0 && $to > 0 ? (int) $wpdb->update( Schema::table( 'feeds' ), array( 'newsroom_id' => $to ), array( 'newsroom_id' => $from ), '%d', '%d' ) : 0;
	}

	/**
	 * Newsrooms whose sources report on events. Derived from the reports each time, so a moved
	 * source counts for its new newsroom at once.
	 *
	 * @param int[] $event_ids Event ids.
	 * @return array<int,int[]> Every asked event id => newsroom ids, ascending.
	 */
	public static function newsrooms_of_events( array $event_ids ): array {
		global $wpdb;
		$event_ids = array_values( array_unique( array_map( 'intval', $event_ids ) ) );
		if ( ! $event_ids ) {
			return array();
		}
		$result = array_fill_keys( $event_ids, array() );
		$marks  = implode( ',', array_fill( 0, count( $event_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders -- $marks holds one %d per id.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT a.event_id, f.newsroom_id FROM %i a INNER JOIN %i f ON f.source_id = a.source_id WHERE a.event_id IN ({$marks}) ORDER BY f.newsroom_id",
				array_merge( array( Schema::table( 'articles' ), Schema::table( 'feeds' ) ), $event_ids )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders
		foreach ( (array) $rows as $row ) {
			$result[ (int) $row->event_id ][] = (int) $row->newsroom_id;
		}
		return $result;
	}

	/**
	 * The chosen newsroom if it is active; without a choice the only one there is.
	 *
	 * @param int $chosen Newsroom id, 0 for no choice.
	 * @return int 0 when a choice is needed or wrong.
	 */
	public static function pick( int $chosen ): int {
		if ( $chosen > 0 ) {
			return Repository::find( $chosen ) ? $chosen : 0;
		}
		$all = Repository::all();
		return 1 === count( $all ) ? $all[0]->id : 0;
	}

	/**
	 * The default newsroom, which takes over sources; without it the first one.
	 */
	public static function default_newsroom(): int {
		$newsroom = Repository::find( Seeder::DEFAULT_KEY ) ?? Repository::all()[0] ?? null;
		return $newsroom ? $newsroom->id : 0;
	}

	/**
	 * Name of a newsroom, also of a deactivated one.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function name( int $newsroom ): string {
		return $newsroom ? (string) get_post_field( 'post_title', $newsroom, 'raw' ) : '';
	}

	/**
	 * Filters add_post_metadata and update_post_metadata: no address is stored that another
	 * source has, or without a newsroom. Covers REST and other plugins.
	 *
	 * @param mixed  $check     Null lets WordPress write.
	 * @param int    $source_id Post id.
	 * @param string $key       Meta key.
	 * @param mixed  $value     New value, unslashed.
	 * @return mixed
	 */
	public static function guard( $check, $source_id, $key, $value ) {
		if ( null !== $check || self::URL_META !== $key || SourcePostType::NAME !== get_post_type( (int) $source_id ) || ! self::ready() ) {
			return $check;
		}
		$newsroom = self::newsroom_of( (int) $source_id );
		$result   = self::claim( (int) $source_id, $newsroom ? $newsroom : self::pick( 0 ), (string) $value );
		return true === $result ? $check : false;
	}

	/**
	 * The address field was removed: the address is free again, the newsroom stays.
	 *
	 * @param int[]  $meta_ids  Meta ids.
	 * @param int    $source_id Post id.
	 * @param string $key       Meta key.
	 */
	public static function on_address_deleted( $meta_ids, $source_id, $key ): void {
		global $wpdb;
		if ( self::URL_META === $key && self::ready() ) {
			$wpdb->update( Schema::table( 'feeds' ), array( 'feed_key' => null ), array( 'source_id' => (int) $source_id ), null, '%d' );
		}
	}

	/**
	 * A source was deleted for good. One in the trash keeps its address.
	 *
	 * @param int $source_id Post id.
	 */
	public static function release( $source_id ): void {
		global $wpdb;
		if ( self::ready() ) {
			$wpdb->delete( Schema::table( 'feeds' ), array( 'source_id' => (int) $source_id ), '%d' );
		}
	}

	/**
	 * Once: gives sources from before this table to the default newsroom. Of several sources with
	 * the same address the oldest keeps it; the others are deactivated, not deleted.
	 */
	public static function assign_existing(): void {
		global $wpdb;
		if ( get_option( self::BACKFILL ) || ! self::ready() ) {
			return;
		}
		$newsroom = self::default_newsroom();
		if ( ! $newsroom ) {
			return;
		}
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN %i f ON f.source_id = p.ID WHERE p.post_type = %s AND p.post_status <> 'auto-draft' AND f.source_id IS NULL ORDER BY p.ID",
				Schema::table( 'feeds' ),
				SourcePostType::NAME
			)
		);
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$url    = (string) get_post_meta( $id, self::URL_META, true );
			$result = self::claim( $id, $newsroom, $url );
			if ( is_wp_error( $result ) ) {
				self::claim( $id, $newsroom, '' );
				update_post_meta( $id, 'anh_nd_active', false );
				update_post_meta( $id, 'anh_nd_last_error', wp_slash( $result->get_error_message() ) );
			}
		}
		update_option( self::BACKFILL, '1' );
	}
}
