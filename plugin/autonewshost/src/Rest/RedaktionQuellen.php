<?php
/**
 * REST routes for the area "Redaktion": the sources of the newsrooms.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Fetch\Fetcher;
use Autonewshost\Newsdesk\Fetch\WebSource;
use Autonewshost\Newsdesk\Publish\Categories;
use Autonewshost\Newsdesk\Publish\Images;
use Autonewshost\Newsdesk\Sources\Assignment;
use Autonewshost\Newsdesk\Sources\Catalog;
use Autonewshost\Newsdesk\Sources\Editor;
use Autonewshost\Newsdesk\Sources\Exporter;
use Autonewshost\Newsdesk\Sources\FailCount;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\Folders;
use Autonewshost\Newsdesk\Sources\Importer;
use Autonewshost\Newsdesk\Sources\SourceList;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsdesk\Sources\SourceSections;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Checks and changes are in Newsdesk\Sources\{Editor,Importer,Exporter,Assignment}.
 */
final class RedaktionQuellen extends Controller {

	/**
	 * Filters of the list that compare one meta field.
	 */
	private const META_FILTERS = array(
		'country'  => 'anh_nd_country',
		'language' => 'anh_nd_language',
		'genre'    => 'anh_nd_genre',
		'type'     => 'anh_nd_source_type',
	);

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$base   = '/redaktion/quellen';
		$source = $base . '/(?P<id>\d+)';
		return array(
			array( 'GET', $base, Capabilities::VIEW, 'index' ),
			array( 'GET', $base . '/auswahl', Capabilities::VIEW, 'choices' ),
			array( 'GET', $base . '/export', Capabilities::MANAGE_NEWSROOMS, 'export' ),
			array( 'GET', $source, Capabilities::VIEW, 'show' ),
			array( 'POST', $base, Capabilities::MANAGE_NEWSROOMS, 'create' ),
			array( 'POST', $source, Capabilities::MANAGE_NEWSROOMS, 'update' ),
			array( 'DELETE', $source, Capabilities::MANAGE_NEWSROOMS, 'trash' ),
			array( 'POST', $source . '/abrufen', Capabilities::MANAGE_NEWSROOMS, 'fetch' ),
			array( 'POST', $base . '/vorschau', Capabilities::MANAGE_NEWSROOMS, 'preview' ),
			array( 'POST', $base . '/import', Capabilities::MANAGE_NEWSROOMS, 'import' ),
			array( 'GET', $base . '/pakete', Capabilities::MANAGE_NEWSROOMS, 'packages' ),
			array( 'POST', $base . '/pakete', Capabilities::MANAGE_NEWSROOMS, 'import_packages' ),
			array( 'POST', $base . '/verschieben', Capabilities::MANAGE_NEWSROOMS, 'move' ),
		);
	}

	/**
	 * List of sources. Filters: newsroom, state (active, inactive, error, stale), folder, country,
	 * language, genre, type, section (with those below it), search.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$args = self::query( $actor, static fn( string $name ): string => self::filter( $request, $name ) );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		list( $limit, $offset ) = self::paging( $request );

		$query = new \WP_Query(
			array(
				'posts_per_page' => $limit,
				'offset'         => $offset,
			) + $args
		);
		return self::page( $request, array_map( static fn( \WP_Post $post ): array => self::data( $actor, $post, false ), $query->posts ), (int) $query->found_posts );
	}

	/**
	 * Query for the sources an actor sees and that match the filters of index().
	 *
	 * @param Actor    $actor  Who asks.
	 * @param callable $filter Takes the name of a filter, returns its sanitised value or an empty string.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function query( Actor $actor, callable $filter ) {
		$rooms  = self::newsrooms( $actor );
		$chosen = (int) $filter( 'newsroom' );
		if ( $chosen && ! isset( $rooms[ $chosen ] ) ) {
			return self::forbidden();
		}
		$args = array(
			'post_type'   => SourcePostType::NAME,
			'post_status' => 'publish',
			'orderby'     => array(
				'title' => 'ASC',
				'ID'    => 'ASC',
			),
			's'           => $filter( 'search' ),
			'meta_query'  => SourceList::view_meta_query( $filter( 'state' ), time() ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- as in the list of the admin pages.
		);
		// Administrators also see sources that belong to no newsroom yet.
		if ( $chosen || ! user_can( $actor->user_id, 'manage_options' ) ) {
			$ids              = array_merge( array(), ...array_map( array( Feeds::class, 'sources_of' ), $chosen ? array( $chosen ) : array_keys( $rooms ) ) );
			$args['post__in'] = $ids ? $ids : array( 0 );
		}
		foreach ( self::META_FILTERS as $name => $key ) {
			$value = $filter( $name );
			if ( '' === $value ) {
				continue;
			}
			$match = array(
				'key'   => $key,
				'value' => 'country' === $name ? strtoupper( $value ) : $value,
			);
			// A source without the field has its default.
			$args['meta_query'][] = SourcePostType::fields()[ $key ][1] === $value ? array(
				'relation' => 'OR',
				$match,
				array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				),
			) : $match;
		}
		$section = $filter( 'section' );
		if ( '' !== $section ) {
			$below                = array_filter( Categories::paths( Categories::tree_with_fallback() ), static fn( string $path ): bool => str_starts_with( $path, $section . ' > ' ) );
			$args['meta_query'][] = array(
				'key'     => 'anh_nd_section',
				'value'   => array_merge( array( $section ), array_values( $below ) ),
				'compare' => 'IN',
			);
		}
		$folder = (int) $filter( 'folder' );
		if ( $folder ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- filter of a list.
				array(
					'taxonomy' => Folders::TAXONOMY,
					'terms'    => $folder,
				),
			);
		}
		return $args;
	}

	/**
	 * Labels for the choices of the form, the folders, and the countries and languages of the
	 * sources there are. Filter: newsroom, for the latter two; with it `used_sections` has the
	 * sections its sources and stories really have, which `sections` need not contain.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function choices( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$rooms  = array_keys( self::newsrooms( $actor ) );
		$chosen = (int) self::filter( $request, 'newsroom' );
		if ( $chosen && ! in_array( $chosen, $rooms, true ) ) {
			return self::forbidden();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => Folders::TAXONOMY,
				'hide_empty' => false,
			)
		);
		return array(
			'state'         => SourceList::view_labels(),
			'type'          => SourceList::type_labels(),
			'countries'     => self::values( 'anh_nd_country', $chosen ? array( $chosen ) : $rooms ),
			'languages'     => self::values( 'anh_nd_language', $chosen ? array( $chosen ) : $rooms ),
			'sections'      => Categories::paths( Categories::tree_with_fallback() ),
			'used_sections' => $chosen ? SourceSections::used( $chosen ) : array(),
			'role'          => SourcePostType::role_options(),
			'cap_severity'  => SourcePostType::cap_severity_options(),
			'reliability'   => SourcePostType::reliability_options(),
			'financing'     => SourcePostType::financing_options(),
			'genre'         => SourcePostType::genre_options(),
			'press_council' => SourcePostType::press_council_options(),
			'image_rights'  => Editor::image_rights_options(),
			'folders'       => array_map(
				static fn( \WP_Term $term ): array => array(
					'id'     => $term->term_id,
					'name'   => $term->name,
					'parent' => $term->parent,
				),
				is_array( $terms ) ? $terms : array()
			),
			// Only administrators change the classification, see Editor.
			'can'           => array( 'classify' => user_can( $actor->user_id, 'manage_options' ) ),
		);
	}

	/**
	 * Values of a field among the sources of newsrooms, with the default for those without it.
	 *
	 * @param string $key   Meta key.
	 * @param int[]  $rooms Newsroom ids.
	 * @return string[]
	 */
	private static function values( string $key, array $rooms ): array {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( $rooms ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders -- own table; $marks holds one %d per id.
		return $rooms ? $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT COALESCE(m.meta_value, %s) AS value FROM %i f INNER JOIN {$wpdb->posts} p ON p.ID = f.source_id AND p.post_status = 'publish' LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE f.newsroom_id IN ({$marks}) HAVING value <> '' ORDER BY value",
				array_merge( array( SourcePostType::fields()[ $key ][1], Schema::table( 'feeds' ), $key ), $rooms )
			)
		) : array();
		// phpcs:enable
	}

	/**
	 * A source in a newsroom the actor sees or, for a change, manages.
	 *
	 * @param Actor $actor  Who asks.
	 * @param int   $id     Source id.
	 * @param bool  $change Whether it is to be changed.
	 * @return \WP_Post|\WP_Error
	 */
	private static function source_for( Actor $actor, int $id, bool $change ) {
		$error = self::newsdesk_error();
		$post  = get_post( $id );
		if ( $error ) {
			return $error;
		}
		if ( ! $post || SourcePostType::NAME !== $post->post_type || 'publish' !== $post->post_status ) {
			return self::missing();
		}
		if ( $change ) {
			$denied = Editor::deny( $actor, $id );
			return $denied ? $denied : $post;
		}
		$newsroom = Feeds::newsroom_of( $id );
		$sees     = $newsroom ? NewsroomGuard::sees( $actor, $newsroom ) : user_can( $actor->user_id, 'manage_options' );
		return $sees ? $post : self::forbidden();
	}

	/**
	 * One source with all fields.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		return self::done( $actor, self::id( $request ) );
	}

	/**
	 * The source after a change, or the error.
	 *
	 * @param Actor         $actor  Who asks.
	 * @param int|\WP_Error $result Source id.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function done( Actor $actor, $result ) {
		$post = is_wp_error( $result ) ? $result : self::source_for( $actor, $result, false );
		return is_wp_error( $post ) ? $post : self::data( $actor, $post, true );
	}

	/**
	 * Error message with nothing but the server of the addresses in it.
	 *
	 * @param string $message Message of the last fetch.
	 */
	private static function without_credentials( string $message ): string {
		return (string) preg_replace_callback(
			'#https?://[^\s"\'<>]+#i',
			static function ( array $m ): string {
				$host = (string) wp_parse_url( $m[0], PHP_URL_HOST );
				return '' !== $host ? $host : '…';
			},
			$message
		);
	}

	/**
	 * Data of one source.
	 *
	 * @param Actor    $actor Who asks.
	 * @param \WP_Post $post  Source.
	 * @param bool     $all   With the fields that only the form needs.
	 * @return array<string,mixed>
	 */
	private static function data( Actor $actor, \WP_Post $post, bool $all ): array {
		$fields = array();
		foreach ( SourcePostType::fields() as $key => $field ) {
			$value = metadata_exists( 'post', $post->ID, $key ) ? get_post_meta( $post->ID, $key, true ) : $field[1];
			settype( $value, $field[0] );
			$fields[ substr( $key, strlen( 'anh_nd_' ) ) ] = $value;
		}
		$fails   = FailCount::of( $post->ID );
		$folders = wp_get_object_terms( $post->ID, Folders::TAXONOMY, array( 'fields' => 'ids' ) );
		$data    = array(
			'id'          => $post->ID,
			'title'       => $post->post_title,
			'newsroom_id' => Feeds::newsroom_of( $post->ID ),
			'state'       => SourceList::state( $fields['active'], $fields['last_fetch'], $fields['last_error'], time(), $fails ),
			'folder'      => is_array( $folders ) ? (int) ( $folders[0] ?? 0 ) : 0,
			'can'         => array( 'edit' => null === Editor::deny( $actor, $post->ID ) ),
		);
		if ( ! $data['can']['edit'] ) {
			// Addresses may contain a token or a password.
			$fields['feed_url']   = Exporter::clean_url( (string) $fields['feed_url'] );
			$fields['site_url']   = Exporter::clean_url( (string) $fields['site_url'] );
			$fields['last_error'] = self::without_credentials( (string) $fields['last_error'] );
		}
		if ( ! $all ) {
			return $data + array_intersect_key( $fields, array_flip( array( 'feed_url', 'site_url', 'source_type', 'language', 'country', 'genre', 'section', 'active', 'reliability', 'last_fetch', 'last_error', 'last_new' ) ) );
		}
		$rights = (string) get_post_meta( $post->ID, Images::RIGHTS_META, true );
		return $data + $fields + array( 'image_rights' => isset( Editor::image_rights_options()[ $rights ] ) ? $rights : 'unknown' );
	}

	/**
	 * Creates a source: `newsroom_id`, `feed_url` and the fields of the source.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		return self::done( $actor, $error ? $error : Importer::add( $actor, self::input( $request ) ) );
	}

	/**
	 * Changes a source; fields that are left out stay.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update( Actor $actor, \WP_REST_Request $request ) {
		$post = self::source_for( $actor, self::id( $request ), true );
		return self::done( $actor, is_wp_error( $post ) ? $post : Editor::update( $actor, $post->ID, self::input( $request ) ) );
	}

	/**
	 * Moves a source to the trash.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{deleted:int}|\WP_Error
	 */
	public static function trash( Actor $actor, \WP_REST_Request $request ) {
		$post    = self::source_for( $actor, self::id( $request ), true );
		$trashed = is_wp_error( $post ) ? $post : Editor::trash( $actor, $post->ID );
		return is_wp_error( $trashed ) ? $trashed : array( 'deleted' => $trashed );
	}

	/**
	 * Fetches a source now; the answer has the new state and the number of new reports.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function fetch( Actor $actor, \WP_REST_Request $request ) {
		$post = self::source_for( $actor, self::id( $request ), true );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$result = Fetcher::fetch_source( $post, time() );
		return array(
			'new'     => (int) $result['new'],
			'updated' => (int) $result['updated'],
			'source'  => self::data( $actor, $post, true ),
		);
	}

	/**
	 * What a source without a feed would find: `type`, `address`, `rules`, `query`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function preview( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$config = Importer::web_config( self::input( $request ) );
		if ( ! WebSource::is_web( $config['type'] ) || '' === $config['address'] ) {
			return NewsroomGuard::invalid( array( __( 'Choose a source type and enter an address or search terms.', 'autonewshost' ) ) );
		}
		return WebSource::preview( $config );
	}

	/**
	 * Imports a file (content of an OPML or JSON file in `file`) and addresses (`urls`) into
	 * `newsroom_id`; further `folder` (name), `fulltext`, `overwrite`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function import( Actor $actor, \WP_REST_Request $request ) {
		$input    = self::switches( self::input( $request ), array( 'fulltext', 'overwrite' ) );
		$newsroom = self::target( $actor, $input );
		if ( is_wp_error( $newsroom ) ) {
			return $newsroom;
		}
		if ( strlen( NewsroomGuard::text( $input['file'] ?? '' ) ) > Importer::MAX_BYTES ) {
			return NewsroomGuard::invalid( array( __( 'The file is too large.', 'autonewshost' ) ) );
		}
		return Importer::import( $newsroom, $input );
	}

	/**
	 * The sources of one newsroom as a file that import() reads. Query: `newsroom`, `format`
	 * (json or opml), and the filters of index().
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{name:string,type:string,content:string,sources:int,cleaned:int}|\WP_Error
	 *         `cleaned`: sources that lost credentials in an address.
	 */
	public static function export( Actor $actor, \WP_REST_Request $request ) {
		$error    = self::newsdesk_error();
		$newsroom = (int) self::filter( $request, 'newsroom' );
		$format   = self::filter( $request, 'format' );
		if ( $error ) {
			return $error;
		}
		if ( ! $newsroom ) {
			return NewsroomGuard::invalid( array( __( 'Choose a newsroom.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( ! in_array( $format, array( 'json', 'opml' ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'The format must be json or opml.', 'autonewshost' ) ) );
		}
		$filter = array();
		foreach ( self::filters() as $name ) {
			$filter[ $name ] = self::filter( $request, $name );
		}
		$ids = self::find( $actor, $filter );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$sources = Exporter::entries( $ids );
		$clean   = Exporter::without_credentials( $sources );
		$opml    = 'opml' === $format;
		return array(
			'name'    => sanitize_file_name( 'sources-' . sanitize_title( self::newsrooms( $actor )[ $newsroom ]['name'] ?? '' ) . '-' . wp_date( 'Y-m-d' ) . '.' . $format ),
			'type'    => $opml ? 'text/x-opml' : 'application/json',
			'content' => $opml ? Exporter::to_opml( $clean, ANH_ND_VERSION, time() ) : Exporter::to_json( $clean, ANH_ND_VERSION, time() ),
			'sources' => count( $clean ),
			'cleaned' => count( array_filter( $sources, static fn( array $source ): bool => Exporter::any_sensitive( array( $source ) ) ) ),
		);
	}

	/**
	 * Names of the filters of index().
	 *
	 * @return string[]
	 */
	private static function filters(): array {
		return array_merge( array( 'newsroom', 'state', 'folder', 'section', 'search' ), array_keys( self::META_FILTERS ) );
	}

	/**
	 * Newsroom that gets new sources.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $input `newsroom_id`; may be left out if there is only one newsroom.
	 * @return int|\WP_Error
	 */
	private static function target( Actor $actor, array $input ) {
		$error = self::newsdesk_error();
		return $error ? $error : Importer::newsroom( $actor, absint( NewsroomGuard::text( $input['newsroom_id'] ?? 0 ) ) );
	}

	/**
	 * Ready-made lists with their regions, and a notice where terms of use limit the feeds.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function packages(): array {
		$lists = array();
		foreach ( Catalog::labels() as $id => $label ) {
			$limited = array_filter( Catalog::entries( $id ), array( Catalog::class, 'non_commercial' ) );
			$lists[] = array(
				'id'      => $id,
				'notice'  => $limited ? Catalog::license_notice() : '',
				'sources' => count( Catalog::entries( $id ) ),
				'regions' => Catalog::regions( array( $id ) ),
			) + $label;
		}
		return $lists;
	}

	/**
	 * Imports ready-made lists: `newsroom_id`, `lists`, `regions` (empty for all), `fulltext`
	 * (left out: as the lists say).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function import_packages( Actor $actor, \WP_REST_Request $request ) {
		$input    = self::switches( self::input( $request ), array( 'fulltext' ) );
		$newsroom = self::target( $actor, $input );
		return is_wp_error( $newsroom ) ? $newsroom : Importer::catalog( $newsroom, $input );
	}

	/**
	 * Moves sources to `newsroom_id`: those in `ids`, or all that match `filter`, which takes the
	 * filters of index(). Sources of newsrooms the actor does not manage stay (`denied`).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{moved:int,denied:int}|\WP_Error
	 */
	public static function move( Actor $actor, \WP_REST_Request $request ) {
		$error = self::newsdesk_error();
		if ( $error ) {
			return $error;
		}
		$input  = self::input( $request );
		$filter = is_array( $input['filter'] ?? null ) ? array_map( static fn( $value ): string => sanitize_text_field( NewsroomGuard::text( $value ) ), $input['filter'] ) : array();
		$ids    = isset( $input['ids'] ) ? array_map( 'intval', array_filter( (array) $input['ids'], 'is_scalar' ) ) : self::find( $actor, $filter );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		if ( ! $ids ) {
			return NewsroomGuard::invalid( array( __( 'No sources were chosen.', 'autonewshost' ) ) );
		}
		return Assignment::move( $actor, $ids, absint( NewsroomGuard::text( $input['newsroom_id'] ?? 0 ) ) );
	}

	/**
	 * Ids of all sources that match filters.
	 *
	 * @param Actor                $actor  Who asks.
	 * @param array<string,string> $filter Name => value, names as in index(); others are refused, so
	 *                                     that a typing error never moves more than was meant.
	 * @return int[]|\WP_Error Empty without any filter.
	 */
	private static function find( Actor $actor, array $filter ) {
		$filter = array_filter( $filter, static fn( string $value ): bool => '' !== $value );
		if ( array_diff( array_keys( $filter ), self::filters() ) ) {
			return NewsroomGuard::invalid( array( __( 'Unknown filter.', 'autonewshost' ) ) );
		}
		$args = $filter ? self::query( $actor, static fn( string $name ): string => $filter[ $name ] ?? '' ) : array();
		if ( ! $args || is_wp_error( $args ) ) {
			return $args;
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'posts_per_page'   => -1,
					'fields'           => 'ids',
					'suppress_filters' => false,
				) + $args
			)
		);
	}
}
