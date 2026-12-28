<?php
/**
 * The single steps of the takeover from Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Migration;

use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\Repository as Connectors;
use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Fetch\Drivers;
use Autonewshost\Newsdesk\Mirror;
use Autonewshost\Newsdesk\Publish\Image;
use Autonewshost\Newsdesk\Sources\Exporter;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsroom\Seeder;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- copies whole tables; the taxonomies and types are not registered meanwhile.
// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- names come from Names and SHOW COLUMNS, lists of ids are cast to int.

/**
 * Reads the data of Cross-Source Fact Check and writes copies; it never changes the originals.
 * Every step can be repeated. Until the newsdesk has started, its data is nothing but a copy, so
 * a repeated run brings the copies to the state of the originals: otherwise an event published
 * there in the meantime would be published here a second time. What was entered here stays.
 */
final class Copy {

	/**
	 * A step returns this when it has nothing left to do, else the cursor to go on from.
	 */
	public const DONE = -1;

	/**
	 * Post or term field with the id of the original.
	 */
	public const ORIGIN = '_anh_nd_taken_from';

	/**
	 * Post field: id of a further source there with the address of this source.
	 */
	public const TWIN = '_anh_nd_taken_twin';

	/**
	 * Term field: the term existed here before.
	 */
	private const REUSED = '_anh_nd_taken_reused';

	private const ROWS    = 1000;
	private const POSTS   = 300;
	private const SOURCES = 20;
	private const TERMS   = 100;

	/**
	 * Fields starting with "fc_" or "_fc_".
	 */
	private const THEIR_KEYS = "( %s LIKE 'fc\\_%%' OR %s LIKE '\\_fc\\_%%' )";
	private const OUR_KEYS   = "( %s LIKE 'anh\\_nd\\_%%' OR %s LIKE '\\_anh\\_nd\\_%%' )";

	/**
	 * Steps in the order needed: terms and sources first, because the rest refers to them.
	 *
	 * @return string[]
	 */
	public static function steps(): array {
		$tables = array_map( static fn( string $name ): string => 'table:' . $name, array_keys( Names::TABLES ) );
		return array_merge( array( 'prepare', 'terms', 'sources' ), $tables, array( 'fields', 'relations', 'options', 'connections', 'connectors', 'theme' ) );
	}

	/**
	 * Runs one part of a step.
	 *
	 * @param string              $step   One of steps().
	 * @param int                 $cursor 0 at the start, else the last return value.
	 * @param array<string,mixed> $report Report, see Takeover::report().
	 * @return int Cursor or DONE.
	 * @throws \RuntimeException When something could not be written.
	 */
	public static function run( string $step, int $cursor, array &$report ): int {
		if ( str_starts_with( $step, 'table:' ) ) {
			return self::table( substr( $step, 6 ), $cursor );
		}
		switch ( $step ) {
			case 'prepare':
				return self::prepare();
			case 'terms':
				return self::terms( $cursor );
			case 'sources':
				return self::sources( $cursor, $report );
			case 'fields':
				return self::fields( $cursor );
			case 'relations':
				return self::relations( $cursor );
			case 'options':
				return self::options( $report );
			case 'connections':
				return self::connections( $report );
			case 'connectors':
				return self::connectors( $report );
			case 'theme':
				return self::theme();
		}
		throw new \RuntimeException( 'Unknown step: ' . esc_html( $step ) );
	}

	/**
	 * Table of Cross-Source Fact Check with prefix.
	 *
	 * @param string $name Name without prefix.
	 */
	public static function their_table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'fc_' . $name;
	}

	/**
	 * Columns of a table, empty if it does not exist.
	 *
	 * @param string $table Table with prefix.
	 * @return string[]
	 */
	public static function columns( string $table ): array {
		global $wpdb;
		$before  = $wpdb->suppress_errors();
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
		$wpdb->suppress_errors( $before );
		return array_map( 'strval', $columns );
	}

	/**
	 * Condition for the fields of one of the two plugins.
	 *
	 * @param string $column Column with the field name.
	 * @param bool   $ours   Fields of the newsdesk instead of the originals.
	 */
	public static function keys( string $column, bool $ours = false ): string {
		return sprintf( $ours ? self::OUR_KEYS : self::THEIR_KEYS, $column, $column );
	}

	/**
	 * Sources there that count: not the ones in the trash.
	 *
	 * @return int[]
	 */
	public static function source_ids(): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) ORDER BY ID", Names::SOURCE ) ) );
	}

	/**
	 * Which source here stands for which source there.
	 *
	 * @param bool $twins With sources left out because their address existed already.
	 * @return array<int,int> Id there => id here.
	 */
	public static function source_map( bool $twins = true ): array {
		global $wpdb;
		$map  = array();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.meta_value, m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = %s AND m.meta_key IN ( %s, %s ) ORDER BY m.meta_id",
				SourcePostType::NAME,
				self::ORIGIN,
				$twins ? self::TWIN : self::ORIGIN
			)
		);
		foreach ( $rows as $row ) {
			$map[ (int) $row->meta_value ] = (int) $row->post_id;
		}
		return $map;
	}

	/**
	 * Which term here stands for which term there.
	 *
	 * @param string $taxonomy Taxonomy here.
	 * @return array<int,array{id:int,reused:bool}> Id there => term here.
	 */
	public static function term_map( string $taxonomy ): array {
		global $wpdb;
		$map  = array();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.meta_value, m.term_id, r.meta_id AS reused FROM {$wpdb->termmeta} m INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = m.term_id AND x.taxonomy = %s LEFT JOIN {$wpdb->termmeta} r ON r.term_id = m.term_id AND r.meta_key = %s WHERE m.meta_key = %s",
				$taxonomy,
				self::REUSED,
				self::ORIGIN
			)
		);
		foreach ( $rows as $row ) {
			$map[ (int) $row->meta_value ] = array(
				'id'     => (int) $row->term_id,
				'reused' => null !== $row->reused,
			);
		}
		return $map;
	}

	/**
	 * Options there with their names here.
	 *
	 * @return array<string,array{name:string,autoload:bool}> Name there => name here.
	 */
	public static function option_names(): array {
		global $wpdb;
		$names = array();
		foreach ( $wpdb->get_results( "SELECT option_name, autoload FROM {$wpdb->options} WHERE option_name LIKE 'factchecker\\_%' OR option_name LIKE 'widget\\_factchecker\\_%' ORDER BY option_id" ) as $row ) {
			$name = Names::option( (string) $row->option_name );
			if ( null !== $name ) {
				$names[ (string) $row->option_name ] = array(
					'name'     => $name,
					'autoload' => ! in_array( $row->autoload, array( 'no', 'off', 'auto-off' ), true ),
				);
			}
		}
		return $names;
	}

	/**
	 * Theme settings of all themes.
	 *
	 * @return array<string,array<string,mixed>> Option => settings there.
	 */
	public static function theme_mods(): array {
		global $wpdb;
		$found = array();
		foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'theme\\_mods\\_%'" ) as $option ) {
			$mods = array_intersect_key( (array) get_option( $option, array() ), array_flip( Names::THEME_MODS ) );
			if ( $mods ) {
				$found[ $option ] = $mods;
			}
		}
		return $found;
	}

	/**
	 * Entries of an option that holds a list with ids.
	 *
	 * @param string $option Option there.
	 * @return array<string,array<string,mixed>> Id => entry.
	 */
	public static function entries( string $option ): array {
		$list = array();
		foreach ( (array) get_option( $option, array() ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['id'] ) ) {
				$list[ (string) $row['id'] ] = $row;
			}
		}
		return $list;
	}

	/**
	 * Tables and the newsroom for the sources.
	 */
	private static function prepare(): int {
		Schema::maybe_install();
		if ( ! Feeds::default_newsroom() ) {
			Seeder::maybe_seed();
		}
		if ( ! Feeds::default_newsroom() ) {
			throw new \RuntimeException( esc_html__( 'There is no newsroom for the sources. Create one and try again.', 'autonewshost' ) );
		}
		return self::DONE;
	}

	/**
	 * Terms of one taxonomy, parents first.
	 *
	 * @param int $cursor Number of the taxonomy.
	 */
	private static function terms( int $cursor ): int {
		global $wpdb;
		$theirs   = (string) array_keys( Names::TAXONOMIES )[ $cursor ];
		$taxonomy = Names::TAXONOMIES[ $theirs ];
		$map      = self::term_map( $taxonomy );
		$open     = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, t.term_group, x.description, x.parent FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy = %s ORDER BY t.term_id", $theirs ) ) as $row ) {
			$open[ (int) $row->term_id ] = $row;
		}
		$own  = array();
		$kept = array();
		while ( $open ) {
			$ready = array_filter( $open, static fn( $row ): bool => ! isset( $open[ (int) $row->parent ] ) );
			// A circle of parents: take the terms as they are.
			foreach ( $ready ? $ready : $open as $id => $row ) {
				$map[ $id ] = self::term( $row, $taxonomy, $map[ (int) $row->parent ]['id'] ?? 0, $map[ $id ] ?? null );
				if ( $map[ $id ]['reused'] ) {
					$kept[ $id ] = $map[ $id ]['id'];
				} else {
					$own[ $id ] = $map[ $id ]['id'];
				}
				unset( $open[ $id ] );
			}
		}
		self::sync_meta( 'term', $own, true );
		self::sync_meta( 'term', $kept, false );
		if ( $map ) {
			clean_term_cache( array_column( $map, 'id' ), $taxonomy );
		}
		delete_option( $taxonomy . '_children' );
		return $cursor + 1 < count( Names::TAXONOMIES ) ? $cursor + 1 : self::DONE;
	}

	/**
	 * Creates or updates one term. A term with the same address part that exists here is used as it is.
	 *
	 * @param object                          $row      Term there.
	 * @param string                          $taxonomy Taxonomy here.
	 * @param int                             $above    Parent term here.
	 * @param array{id:int,reused:bool}|null $known    Term here from an earlier run.
	 * @return array{id:int,reused:bool}
	 */
	private static function term( object $row, string $taxonomy, int $above, ?array $known ): array {
		global $wpdb;
		if ( $known && $known['reused'] ) {
			return $known;
		}
		$term  = array(
			'name'       => $row->name,
			'slug'       => $row->slug,
			'term_group' => (int) $row->term_group,
		);
		$place = array(
			'description' => $row->description,
			'parent'      => $above,
		);
		if ( $known ) {
			self::ok( $wpdb->update( $wpdb->terms, $term, array( 'term_id' => $known['id'] ) ) );
			self::ok(
				$wpdb->update(
					$wpdb->term_taxonomy,
					$place,
					array(
						'term_id'  => $known['id'],
						'taxonomy' => $taxonomy,
					)
				)
			);
			return $known;
		}
		$id     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE x.taxonomy = %s AND t.slug = %s", $taxonomy, $row->slug ) );
		$reused = $id > 0;
		if ( ! $reused ) {
			self::ok( $wpdb->insert( $wpdb->terms, $term ) );
			$id = (int) $wpdb->insert_id;
			self::ok(
				$wpdb->insert(
					$wpdb->term_taxonomy,
					$place + array(
						'term_id'  => $id,
						'taxonomy' => $taxonomy,
					)
				)
			);
		}
		foreach ( $reused ? array( self::REUSED, self::ORIGIN ) : array( self::ORIGIN ) as $key ) {
			self::ok(
				$wpdb->insert(
					$wpdb->termmeta,
					array(
						'term_id'    => $id,
						'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery -- a new row.
						'meta_value' => (string) $row->term_id, // phpcs:ignore WordPress.DB.SlowDBQuery
					)
				)
			);
		}
		return array(
			'id'     => $id,
			'reused' => $reused,
		);
	}

	/**
	 * Sources with their fields and folders, all into the default newsroom.
	 *
	 * @param int                 $cursor Last source id.
	 * @param array<string,mixed> $report Report.
	 */
	private static function sources( int $cursor, array &$report ): int {
		$ids  = array_slice( array_filter( self::source_ids(), static fn( int $id ): bool => $id > $cursor ), 0, self::SOURCES );
		$map  = self::source_map( false );
		$last = self::DONE;
		foreach ( $ids as $id ) {
			self::source( $id, $map[ $id ] ?? 0, $report );
			$last = $id;
		}
		return count( $ids ) < self::SOURCES ? self::DONE : $last;
	}

	/**
	 * One source.
	 *
	 * @param int                 $id     Source there.
	 * @param int                 $copy   Source here, 0 if it is new.
	 * @param array<string,mixed> $report Report.
	 */
	private static function source( int $id, int $copy, array &$report ): void {
		$post  = get_post( $id );
		$url   = (string) get_post_meta( $id, 'fc_feed_url', true );
		$owner = Feeds::owner( $url );
		if ( $owner && $owner['source_id'] !== $copy ) {
			// Only the address counts; the source that has it keeps its settings.
			if ( ! in_array( (string) $id, get_post_meta( $owner['source_id'], self::TWIN, false ), true ) ) {
				add_post_meta( $owner['source_id'], self::TWIN, (string) $id );
			}
			if ( $copy ) {
				$url = (string) get_post_meta( $copy, Feeds::URL_META, true );
			}
			$report['duplicates'][ $id ] = array(
				'title'  => $post->post_title,
				'url'    => Exporter::clean_url( (string) get_post_meta( $id, 'fc_feed_url', true ) ),
				'kept'   => get_post_field( 'post_title', $owner['source_id'], 'raw' ),
				'exists' => $copy > 0,
			);
			if ( ! $copy ) {
				return;
			}
		}
		$fields = array(
			'post_type'     => SourcePostType::NAME,
			'post_status'   => $post->post_status,
			'post_title'    => $post->post_title,
			'post_name'     => $post->post_name,
			'post_content'  => $post->post_content,
			'post_excerpt'  => $post->post_excerpt,
			'post_author'   => (int) $post->post_author,
			'post_date'     => $post->post_date,
			'post_date_gmt' => $post->post_date_gmt,
		);
		if ( $copy ) {
			$here = get_post( $copy );
			if ( $here->post_title !== $post->post_title || $here->post_status !== $post->post_status ) {
				self::post( array( 'ID' => $copy ) + $fields );
			}
		} else {
			$copy = self::post( $fields + array( 'meta_input' => array( self::ORIGIN => (string) $id ) ) );
		}
		self::sync_meta( 'post', array( $id => $copy ), true, array( Feeds::URL_META ) );
		self::folders( $id, $copy );
		$newsroom = Feeds::newsroom_of( $copy );
		$saved    = Feeds::save( $copy, $newsroom ? $newsroom : Feeds::default_newsroom(), $url );
		if ( is_wp_error( $saved ) ) {
			throw new \RuntimeException( esc_html( $post->post_title . ': ' . $saved->get_error_message() ) );
		}
	}

	/**
	 * Saves a post with unslashed fields, its texts exactly as they are: without a user, as in
	 * WP-CLI, WordPress would filter them.
	 *
	 * @param array<string,mixed> $fields Fields.
	 */
	private static function post( array $fields ): int {
		global $wpdb;
		$id = wp_insert_post( wp_slash( $fields ), true );
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( esc_html( $fields['post_title'] . ': ' . $id->get_error_message() ) );
		}
		self::ok( $wpdb->update( $wpdb->posts, array_intersect_key( $fields, array_flip( array( 'post_title', 'post_content', 'post_excerpt' ) ) ), array( 'ID' => $id ) ) );
		clean_post_cache( $id );
		return (int) $id;
	}

	/**
	 * Folders of one source.
	 *
	 * @param int $id   Source there.
	 * @param int $copy Source here.
	 */
	private static function folders( int $id, int $copy ): void {
		global $wpdb;
		$folders = self::term_map( Names::TAXONOMIES['fc_folder'] );
		$select  = "SELECT x.term_id, x.term_taxonomy_id FROM {$wpdb->term_relationships} r INNER JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id WHERE r.object_id = %d AND x.taxonomy = %s";
		$want    = array();
		foreach ( $wpdb->get_col( $wpdb->prepare( $select, $id, 'fc_folder' ) ) as $term ) {
			$want[] = $folders[ (int) $term ]['id'] ?? 0;
		}
		$have = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( $select, $copy, Names::TAXONOMIES['fc_folder'] ) ) as $row ) {
			$have[ (int) $row->term_id ] = (int) $row->term_taxonomy_id;
		}
		$changed = array();
		foreach ( array_diff( array_filter( $want ), array_keys( $have ) ) as $term ) {
			$changed[] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s", $term, Names::TAXONOMIES['fc_folder'] ) );
			self::ok(
				$wpdb->insert(
					$wpdb->term_relationships,
					array(
						'object_id'        => $copy,
						'term_taxonomy_id' => end( $changed ),
					)
				)
			);
		}
		foreach ( array_diff( array_keys( $have ), $want ) as $term ) {
			$changed[] = $have[ $term ];
			self::ok(
				$wpdb->delete(
					$wpdb->term_relationships,
					array(
						'object_id'        => $copy,
						'term_taxonomy_id' => $have[ $term ],
					)
				)
			);
		}
		array_map( array( self::class, 'recount' ), $changed );
	}

	/**
	 * Rows of one table with the same ids. Source ids are translated.
	 *
	 * @param string $name   Table.
	 * @param int    $cursor Last id.
	 */
	private static function table( string $name, int $cursor ): int {
		global $wpdb;
		$from = self::their_table( $name );
		$to   = Schema::table( $name );
		$cols = array_intersect( self::columns( $to ), self::columns( $from ) );
		if ( ! $cols ) {
			return self::DONE;
		}
		$keys = Names::TABLES[ $name ];
		$list = '`' . implode( '`, `', $cols ) . '`';
		// Where the source is part of the key, two sources must not become one row.
		$map    = self::source_map( ! in_array( 'source_id', $keys, true ) );
		$values = implode( ', ', array_map( static fn( string $col ): string => in_array( $col, Names::SOURCE_COLUMNS, true ) ? self::translated( $col, $map ) : "o.`{$col}`", $cols ) );
		if ( array( 'id' ) !== $keys ) {
			self::query( "DELETE FROM `{$to}`" );
			self::query( "INSERT INTO `{$to}` ({$list}) SELECT {$values} FROM `{$from}` o" );
			return self::DONE;
		}
		if ( 0 === $cursor ) {
			self::query( "DELETE n FROM `{$to}` n LEFT JOIN `{$from}` o ON o.id = n.id WHERE o.id IS NULL" );
		}
		$end   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$from}` WHERE id > %d ORDER BY id LIMIT 1 OFFSET %d", $cursor, self::ROWS - 1 ) );
		$until = $end ? " AND o.id <= {$end}" : '';
		self::query( "REPLACE INTO `{$to}` ({$list}) SELECT {$values} FROM `{$from}` o WHERE o.id > {$cursor}{$until}" );
		return $end ? $end : self::DONE;
	}

	/**
	 * SQL for a source id here; an id without a source stays.
	 *
	 * @param string         $column Column.
	 * @param array<int,int> $map    Id there => id here.
	 */
	private static function translated( string $column, array $map ): string {
		if ( ! $map ) {
			return "o.`{$column}`";
		}
		return "COALESCE( CAST( ELT( FIELD( o.`{$column}`, " . implode( ',', array_keys( $map ) ) . ' ), ' . implode( ',', $map ) . " ) AS UNSIGNED ), o.`{$column}` )";
	}

	/**
	 * Fields of posts and media.
	 *
	 * @param int $cursor Last post id.
	 */
	private static function fields( int $cursor ): int {
		global $wpdb;
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT m.post_id ' . self::fields_from() . ' AND m.post_id > %d ORDER BY m.post_id LIMIT %d', $cursor, self::POSTS ) ) );
		if ( $ids ) {
			$sources = self::source_map();
			self::sync_meta(
				'post',
				array_combine( $ids, $ids ),
				true,
				array(),
				static fn( string $key, string $value ): string => '_anh_nd_lead_source' === $key ? (string) ( $sources[ (int) $value ] ?? $value ) : $value
			);
		}
		return count( $ids ) < self::POSTS ? self::DONE : (int) end( $ids );
	}

	/**
	 * FROM and WHERE for the fields of everything but sources, alias m.
	 */
	public static function fields_from(): string {
		global $wpdb;
		return "FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type <> '" . Names::SOURCE . "' AND " . str_replace( '%', '%%', self::keys( 'm.meta_key' ) );
	}

	/**
	 * Terms of posts.
	 *
	 * @param int $cursor Last term id here.
	 */
	private static function relations( int $cursor ): int {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT n.term_id, n.term_taxonomy_id AS here, o.term_taxonomy_id AS there, u.meta_id AS reused ' . self::pairs_from() . ' AND n.term_id > %d ORDER BY n.term_id LIMIT %d', $cursor, self::TERMS ) );
		foreach ( $rows as $row ) {
			$here   = (int) $row->here;
			$there  = (int) $row->there;
			$cursor = (int) $row->term_id;
			if ( null === $row->reused ) {
				self::query( "DELETE r FROM {$wpdb->term_relationships} r LEFT JOIN {$wpdb->term_relationships} o ON o.object_id = r.object_id AND o.term_taxonomy_id = {$there} WHERE r.term_taxonomy_id = {$here} AND o.object_id IS NULL" );
			}
			self::query( "INSERT IGNORE INTO {$wpdb->term_relationships} ( object_id, term_taxonomy_id, term_order ) SELECT object_id, {$here}, term_order FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = {$there}" );
			self::recount( $here );
		}
		return count( $rows ) < self::TERMS ? self::DONE : $cursor;
	}

	/**
	 * FROM and WHERE for the terms of posts here (n) with their originals (o).
	 */
	public static function pairs_from(): string {
		global $wpdb;
		$taxonomies = array_diff_key( Names::TAXONOMIES, array( 'fc_folder' => true ) );
		$here       = "'" . implode( "', '", $taxonomies ) . "'";
		$there      = "'" . implode( "', '", array_keys( $taxonomies ) ) . "'";
		return "FROM {$wpdb->term_taxonomy} n
			INNER JOIN {$wpdb->termmeta} m ON m.term_id = n.term_id AND m.meta_key = '" . self::ORIGIN . "'
			INNER JOIN {$wpdb->term_taxonomy} o ON o.term_id = CAST( m.meta_value AS UNSIGNED ) AND o.taxonomy = ELT( FIELD( n.taxonomy, {$here} ), {$there} )
			LEFT JOIN {$wpdb->termmeta} u ON u.term_id = n.term_id AND u.meta_key = '" . self::REUSED . "'
			WHERE n.taxonomy IN ( {$here} )";
	}

	/**
	 * Counts the published posts of a term.
	 *
	 * @param int $id Id of term and taxonomy.
	 */
	private static function recount( int $id ): void {
		global $wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} r INNER JOIN {$wpdb->posts} p ON p.ID = r.object_id WHERE r.term_taxonomy_id = %d AND p.post_status = 'publish'", $id ) );
		self::ok( $wpdb->update( $wpdb->term_taxonomy, array( 'count' => $count ), array( 'term_taxonomy_id' => $id ) ) );
	}

	/**
	 * Settings, counters and widgets. A setting made here stays.
	 *
	 * @param array<string,mixed> $report Report.
	 */
	private static function options( array &$report ): int {
		$missing = new \stdClass();
		foreach ( self::option_names() as $theirs => $option ) {
			$name  = $option['name'];
			$value = get_option( $theirs );
			$hash  = md5( (string) maybe_serialize( $value ) );
			$here  = get_option( $name, $missing );
			if ( $here === $missing ) {
				add_option( $name, $value, '', $option['autoload'] );
			} elseif ( md5( (string) maybe_serialize( $here ) ) !== $hash ) {
				if ( md5( (string) maybe_serialize( $here ) ) !== ( $report['options'][ $name ] ?? '' ) ) {
					continue;
				}
				update_option( $name, $value, $option['autoload'] );
			}
			$report['options'][ $name ] = $hash;
		}
		return self::DONE;
	}

	/**
	 * Connections with their keys, encrypted. A connection entered here stays.
	 *
	 * @param array<string,mixed> $report Report.
	 */
	private static function connections( array &$report ): int {
		// The drivers know which fields are secret; while the newsdesk is off, nobody else adds them.
		add_filter( 'anh_nd_connection_drivers', array( self::class, 'drivers' ) );
		try {
			$before = (array) ( $report['connections'] ?? array() );
			$rows   = self::entries( Names::CONNECTIONS );
			$taken  = array();
			foreach ( $rows as $id => $row ) {
				if ( Connections::get( $id ) && ! in_array( $id, $before, true ) ) {
					$report['kept'][ $id ] = (string) ( $row['label'] ?? $id );
					continue;
				}
				$row['settings'] = array_map( static fn( $value ): string => Mirror\Vault::reveal( (string) $value ), (array) ( $row['settings'] ?? array() ) );
				Connections::save( Connection::from_array( $row ) );
				$taken[] = $id;
			}
			foreach ( array_diff( $before, array_keys( $rows ) ) as $id ) {
				Connections::delete( (string) $id );
			}
			$report['connections'] = $taken;
			self::merge_list( Names::CONNECTIONS_MIGRATED, Connections::MIGRATED_OPTION );
		} finally {
			remove_filter( 'anh_nd_connection_drivers', array( self::class, 'drivers' ) );
		}
		return self::DONE;
	}

	/**
	 * Connectors with their tokens, encrypted. Sign-ins are not taken over: the return address
	 * registered with the service is the one of Cross-Source Fact Check.
	 *
	 * @param array<string,mixed> $report Report.
	 */
	private static function connectors( array &$report ): int {
		$before            = (array) ( $report['connectors'] ?? array() );
		$rows              = self::entries( Names::CONNECTORS );
		$oauth             = array_filter( (array) get_option( Names::OAUTH, array() ), static fn( $entry ): bool => is_array( $entry ) && '' !== (string) ( $entry['client_id'] ?? '' ) );
		$taken             = array();
		$report['sign_in'] = array();
		foreach ( $rows as $id => $row ) {
			if ( Connectors::get( $id ) && ! in_array( $id, $before, true ) ) {
				$report['kept'][ $id ] = (string) ( $row['label'] ?? $id );
				continue;
			}
			$row['token'] = Mirror\Vault::reveal( (string) ( $row['token'] ?? '' ) );
			$connector    = Connector::from_array( $row );
			Connectors::save( $connector );
			$taken[] = $id;
			if ( isset( $oauth[ $id ] ) ) {
				$report['sign_in'][] = '' !== $connector->label ? $connector->label : $id;
			}
		}
		foreach ( array_diff( $before, array_keys( $rows ) ) as $id ) {
			Connectors::delete( (string) $id );
		}
		$report['connectors'] = $taken;
		self::merge_list( Names::CONNECTORS_MIGRATED, Connectors::MIGRATED_OPTION );
		return self::DONE;
	}

	/**
	 * Filters anh_nd_connection_drivers during the takeover.
	 *
	 * @param array<string,string> $drivers Driver id => class.
	 * @return array<string,string>
	 */
	public static function drivers( $drivers ): array {
		foreach ( array_merge( array_values( Registry::providers() ), array( Drivers\Yep::class, Drivers\Tavily::class, Drivers\Apify::class, Image\Fal::class, Image\OpenAIImage::class, Image\Commons::class, Mirror\Display::class, Mirror\Puller::class ) ) as $driver ) {
			if ( is_subclass_of( $driver, \Autonewshost\Newsdesk\Connections\Driver::class ) ) {
				$drivers[ $driver::id() ] = $driver;
			}
		}
		return $drivers;
	}

	/**
	 * Adds what was adopted there to the list here, so nothing is adopted a second time.
	 * "_sealed" says that the keys there are encrypted and does not count here.
	 *
	 * @param string $theirs Option there.
	 * @param string $ours   Option here.
	 */
	private static function merge_list( string $theirs, string $ours ): void {
		$list = array_merge( (array) get_option( $ours, array() ), array_diff( (array) get_option( $theirs, array() ), array( '_sealed' ) ) );
		update_option( $ours, array_values( array_unique( $list ) ), false );
	}

	/**
	 * Choices for the home page and the single post, in every theme.
	 */
	private static function theme(): int {
		foreach ( self::theme_mods() as $option => $mods ) {
			$all = (array) get_option( $option );
			foreach ( $mods as $name => $value ) {
				$all[ (string) Names::option( $name ) ] = $value;
			}
			update_option( $option, $all );
		}
		return self::DONE;
	}

	/**
	 * Brings the copied fields of posts or terms to the state of the originals.
	 *
	 * @param string         $type  post or term.
	 * @param array<int,int> $ids   Id there => id here.
	 * @param bool           $exact Replace and remove what differs; else only add missing fields.
	 * @param string[]       $skip  Fields here that are left alone.
	 * @param callable|null  $value Translates a value: fn( string $key, string $value ): string.
	 */
	private static function sync_meta( string $type, array $ids, bool $exact, array $skip = array(), ?callable $value = null ): void {
		global $wpdb;
		$table  = 'term' === $type ? $wpdb->termmeta : $wpdb->postmeta;
		$column = $type . '_id';
		foreach ( array_chunk( $ids, self::POSTS, true ) as $part ) {
			$want = array();
			foreach ( $wpdb->get_results( "SELECT {$column} AS id, meta_key, meta_value FROM {$table} WHERE {$column} IN (" . implode( ',', array_keys( $part ) ) . ') AND ' . self::keys( 'meta_key' ) . ' ORDER BY meta_id' ) as $row ) {
				$key = (string) Names::meta( (string) $row->meta_key );
				if ( ! in_array( $key, $skip, true ) ) {
					$want[ $part[ (int) $row->id ] ][ $key ][] = $value ? $value( $key, (string) $row->meta_value ) : (string) $row->meta_value;
				}
			}
			$old = array();
			foreach ( $wpdb->get_results( "SELECT meta_id, {$column} AS id, meta_key, meta_value FROM {$table} WHERE {$column} IN (" . implode( ',', $part ) . ') AND ' . self::keys( 'meta_key', true ) ) as $row ) {
				$id  = (int) $row->id;
				$key = (string) $row->meta_key;
				if ( in_array( $key, $skip, true ) || str_starts_with( $key, '_anh_nd_taken_' ) ) {
					continue;
				}
				$same = array_search( (string) $row->meta_value, $want[ $id ][ $key ] ?? array(), true );
				if ( false !== $same ) {
					unset( $want[ $id ][ $key ][ $same ] );
				} elseif ( $exact ) {
					$old[] = (int) $row->meta_id;
				} else {
					unset( $want[ $id ][ $key ] );
				}
			}
			$new = array();
			foreach ( $want as $id => $fields ) {
				foreach ( $fields as $key => $values ) {
					foreach ( $values as $text ) {
						$new[] = $wpdb->prepare( '( %d, %s, %s )', $id, $key, $text );
					}
				}
			}
			if ( $old ) {
				self::query( "DELETE FROM {$table} WHERE meta_id IN (" . implode( ',', $old ) . ')' );
			}
			foreach ( array_chunk( $new, 100 ) as $rows ) {
				self::query( "INSERT INTO {$table} ( {$column}, meta_key, meta_value ) VALUES " . implode( ', ', $rows ) );
			}
			wp_cache_delete_multiple( array_values( $part ), $type . '_meta' );
		}
	}

	/**
	 * Runs a statement or stops.
	 *
	 * @param string $sql Statement without values from outside.
	 */
	private static function query( string $sql ): void {
		global $wpdb;
		self::ok( $wpdb->query( $sql ) );
	}

	/**
	 * Stops after a failed write.
	 *
	 * @param int|bool $result Result of $wpdb.
	 */
	private static function ok( $result ): void {
		global $wpdb;
		if ( false === $result ) {
			throw new \RuntimeException( esc_html( $wpdb->last_error ? $wpdb->last_error : __( 'The database refused to save.', 'autonewshost' ) ) );
		}
	}
}
