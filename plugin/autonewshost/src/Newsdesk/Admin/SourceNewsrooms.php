<?php
/**
 * Newsroom of the sources in the admin: choice in the forms, column and filter of the list,
 * bulk action and the form that moves sources by folder, country or section.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Admin;

use Autonewshost\Newsdesk\Publish\Categories;
use Autonewshost\Newsdesk\Sources\Assignment;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsdesk\Sources\Folders;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * With a single newsroom nothing of this is shown.
 */
final class SourceNewsrooms {

	public const FIELD  = 'anh_nd_newsroom';
	public const FILTER = 'anh_nd_in_newsroom';
	private const BULK  = 'anh_nd_move_';

	/**
	 * Hooks list and form.
	 */
	public static function register(): void {
		$type = SourcePostType::NAME;
		add_filter( "manage_{$type}_posts_columns", array( self::class, 'columns' ), 11 );
		add_action( "manage_{$type}_posts_custom_column", array( self::class, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'filter' ), 12 );
		add_action( 'pre_get_posts', array( self::class, 'filter_query' ) );
		add_filter( "bulk_actions-edit-{$type}", array( self::class, 'bulk_actions' ), 11 );
		add_filter( "handle_bulk_actions-edit-{$type}", array( self::class, 'handle_bulk' ), 11, 3 );
		add_action( 'admin_post_anh_nd_move_sources', array( self::class, 'action_move' ) );
	}

	/**
	 * Active newsrooms the current user manages: id => name.
	 *
	 * @return array<int,string>
	 */
	private static function manageable(): array {
		$actor  = Actor::current();
		$result = array();
		foreach ( Repository::all() as $newsroom ) {
			if ( Assignment::may( $actor, $newsroom->id ) ) {
				$result[ $newsroom->id ] = $newsroom->name;
			}
		}
		return $result;
	}

	/**
	 * Whether there is only one newsroom, so nobody has to choose.
	 */
	private static function single(): bool {
		return 0 !== Feeds::pick( 0 );
	}

	/**
	 * Select element with newsrooms.
	 *
	 * @param string            $name     Field name.
	 * @param string            $id       Element id.
	 * @param array<int,string> $options  Newsrooms.
	 * @param int               $current  Chosen newsroom.
	 * @param string            $none     Text of the empty choice.
	 * @param bool              $required Whether a choice is needed.
	 */
	private static function select( string $name, string $id, array $options, int $current, string $none, bool $required ): void {
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '"' . ( $required ? ' required' : '' ) . '><option value="">' . esc_html( $none ) . '</option>';
		foreach ( $options as $key => $label ) {
			echo '<option value="' . (int) $key . '"' . selected( $current, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Required choice in the forms that create sources.
	 *
	 * @param string $id Element id.
	 */
	public static function field( string $id ): void {
		if ( self::single() ) {
			return;
		}
		echo '<p><label for="' . esc_attr( $id ) . '"><strong>' . esc_html__( 'Newsroom', 'autonewshost' ) . '</strong></label><br>';
		self::select( self::FIELD, $id, self::manageable(), 0, __( '– choose –', 'autonewshost' ), true );
		echo '<br><span class="description">' . esc_html__( 'All sources of this form go to this newsroom.', 'autonewshost' ) . '</span></p>';
	}

	/**
	 * Row of the edit box.
	 *
	 * @param \WP_Post $post Source.
	 */
	public static function box_row( \WP_Post $post ): void {
		$current = Feeds::newsroom_of( $post->ID );
		if ( self::single() && ( ! $current || Feeds::pick( 0 ) === $current ) ) {
			return;
		}
		echo '<tr><th><label for="anh_nd_newsroom">' . esc_html__( 'Newsroom', 'autonewshost' ) . '</label></th><td>';
		if ( $current && ! Assignment::may( Actor::current(), $current ) ) {
			echo esc_html( Feeds::name( $current ) );
		} else {
			$options = self::manageable();
			if ( $current ) {
				$options += array( $current => Feeds::name( $current ) );
			}
			self::select( self::FIELD, 'anh_nd_newsroom', $options, $current, __( '– choose –', 'autonewshost' ), true );
		}
		echo '<p class="description">' . esc_html__( 'A feed belongs to exactly one newsroom. That newsroom gets the events this source reports on; events are still checked against all sources.', 'autonewshost' ) . '</p></td></tr>';
	}

	/**
	 * Saves newsroom and address of a source.
	 *
	 * @param int    $source_id Source id.
	 * @param int    $chosen    Newsroom id, 0 to leave it as it is.
	 * @param string $url       Address.
	 * @return true|\WP_Error Nothing is changed on an error.
	 */
	public static function save( int $source_id, int $chosen, string $url ) {
		$taken = Feeds::taken( $url, $source_id );
		if ( $taken ) {
			return $taken;
		}
		$newsroom = Feeds::newsroom_of( $source_id );
		if ( ! $newsroom ) {
			$newsroom = Assignment::for_new( Actor::current(), $chosen );
			if ( is_wp_error( $newsroom ) ) {
				return $newsroom;
			}
		} elseif ( $chosen && $chosen !== $newsroom ) {
			$result = Assignment::move( Actor::current(), array( $source_id ), $chosen );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! $result['moved'] ) {
				return new \WP_Error( 'anh_forbidden', __( 'You do not manage this newsroom.', 'autonewshost' ) );
			}
			$newsroom = $chosen;
		}
		return Feeds::save( $source_id, $newsroom, $url );
	}

	/**
	 * One line of the import report: address and newsroom that has it.
	 *
	 * @param string $url Address.
	 */
	public static function taken( string $url ): string {
		$owner = Feeds::owner( $url );
		return $url . ( $owner ? ' (' . Feeds::name( $owner['newsroom_id'] ) . ')' : '' );
	}

	/**
	 * Adds the column.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function columns( array $columns ): array {
		if ( self::single() ) {
			return $columns;
		}
		$position = (int) array_search( 'title', array_keys( $columns ), true ) + 1;
		return array_slice( $columns, 0, $position, true ) + array( self::FIELD => __( 'Newsroom', 'autonewshost' ) ) + $columns;
	}

	/**
	 * Prints the column.
	 *
	 * @param string $column    Column.
	 * @param int    $source_id Source id.
	 */
	public static function column( string $column, int $source_id ): void {
		if ( self::FIELD === $column ) {
			$name = Feeds::name( Feeds::newsroom_of( $source_id ) );
			echo esc_html( '' !== $name ? $name : '–' );
		}
	}

	/**
	 * Filter above the list.
	 *
	 * @param string $post_type Post type of the list.
	 */
	public static function filter( string $post_type ): void {
		if ( SourcePostType::NAME === $post_type && ! self::single() ) {
			self::select( self::FILTER, self::FILTER, self::names(), self::filtered(), __( 'All newsrooms', 'autonewshost' ), false );
		}
	}

	/**
	 * Applies the filter to the list.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function filter_query( \WP_Query $query ): void {
		if ( is_admin() && $query->is_main_query() && SourcePostType::NAME === $query->get( 'post_type' ) && self::filtered() ) {
			$ids = Feeds::sources_of( self::filtered() );
			$query->set( 'post__in', $ids ? $ids : array( 0 ) );
		}
	}

	/**
	 * Newsroom chosen in the filter.
	 */
	private static function filtered(): int {
		return isset( $_GET[ self::FILTER ] ) ? absint( $_GET[ self::FILTER ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
	}

	/**
	 * All active newsrooms: id => name.
	 *
	 * @return array<int,string>
	 */
	private static function names(): array {
		return array_column( Repository::all(), 'name', 'id' );
	}

	/**
	 * One bulk action per newsroom.
	 *
	 * @param array<string,string> $actions Actions.
	 * @return array<string,string>
	 */
	public static function bulk_actions( array $actions ): array {
		foreach ( self::single() ? array() : self::manageable() as $id => $name ) {
			/* translators: %s: newsroom. */
			$actions[ self::BULK . $id ] = sprintf( __( 'Move to newsroom: %s', 'autonewshost' ), $name );
		}
		return $actions;
	}

	/**
	 * Moves the selected sources. WordPress has checked the nonce.
	 *
	 * @param string $redirect Redirect address.
	 * @param string $action   Action.
	 * @param int[]  $ids      Selected ids.
	 */
	public static function handle_bulk( string $redirect, string $action, array $ids ): string {
		if ( ! str_starts_with( $action, self::BULK ) ) {
			return $redirect;
		}
		$message = self::report( Assignment::move( Actor::current(), $ids, (int) substr( $action, strlen( self::BULK ) ) ) );
		set_transient( 'anh_nd_source_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
		return $redirect;
	}

	/**
	 * Result of a move in words.
	 *
	 * @param array{moved:int,denied:int}|\WP_Error $result Result of Assignment::move().
	 */
	private static function report( $result ): string {
		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}
		/* translators: %d: number of sources. */
		$message = sprintf( _n( '%d source moved.', '%d sources moved.', $result['moved'], 'autonewshost' ), $result['moved'] );
		if ( $result['denied'] ) {
			/* translators: %d: number of sources. */
			$message .= ' ' . sprintf( _n( '%d source stays, because you do not manage its newsroom.', '%d sources stay, because you do not manage their newsroom.', $result['denied'], 'autonewshost' ), $result['denied'] );
		}
		return $message;
	}

	/**
	 * Form on the import page that moves many sources at once.
	 */
	public static function render_move_form(): void {
		if ( self::single() ) {
			return;
		}
		global $wpdb;
		$countries = $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'anh_nd_country' AND meta_value <> '' ORDER BY meta_value LIMIT 300" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- choices of a form.
		echo '<h2 id="move">' . esc_html__( 'Move sources to another newsroom', 'autonewshost' ) . '</h2>';
		echo '<p>' . esc_html__( 'Moves every source that matches all chosen criteria.', 'autonewshost' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'anh_nd_move_sources' );
		echo '<input type="hidden" name="action" value="anh_nd_move_sources"><p><label for="anh_nd_move_from">' . esc_html__( 'Current newsroom', 'autonewshost' ) . '</label> ';
		self::select( 'from', 'anh_nd_move_from', self::manageable(), 0, __( 'All newsrooms', 'autonewshost' ), false );
		echo '</p><p><label for="anh_nd_move_folder">' . esc_html__( 'Folder', 'autonewshost' ) . '</label> ';
		wp_dropdown_categories(
			array(
				'taxonomy'        => Folders::TAXONOMY,
				'name'            => 'folder',
				'id'              => 'anh_nd_move_folder',
				'show_option_all' => __( 'All folders', 'autonewshost' ),
				'hide_empty'      => false,
				'hierarchical'    => true,
			)
		);
		echo '</p><p><label for="anh_nd_move_country">' . esc_html__( 'Country', 'autonewshost' ) . '</label> <select name="country" id="anh_nd_move_country"><option value="">' . esc_html__( 'All countries', 'autonewshost' ) . '</option>';
		foreach ( $countries as $country ) {
			echo '<option value="' . esc_attr( $country ) . '">' . esc_html( $country ) . '</option>';
		}
		echo '</select></p><p><label for="anh_nd_move_section">' . esc_html__( 'Fixed section', 'autonewshost' ) . '</label> <select name="section" id="anh_nd_move_section"><option value="">' . esc_html__( 'All sections', 'autonewshost' ) . '</option>';
		foreach ( Categories::paths( Categories::tree_with_fallback() ) as $path ) {
			echo '<option value="' . esc_attr( $path ) . '">' . esc_html( $path ) . '</option>';
		}
		echo '</select></p><p><label for="anh_nd_move_to"><strong>' . esc_html__( 'New newsroom', 'autonewshost' ) . '</strong></label> ';
		self::select( self::FIELD, 'anh_nd_move_to', self::manageable(), 0, __( '– choose –', 'autonewshost' ), true );
		echo '</p>';
		submit_button( __( 'Move sources', 'autonewshost' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Handles the form.
	 */
	public static function action_move(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html_x( 'You are not allowed to do this.', 'newsdesk', 'autonewshost' ), 403 );
		}
		check_admin_referer( 'anh_nd_move_sources' );
		$criteria = array(
			'newsroom' => isset( $_POST['from'] ) ? absint( $_POST['from'] ) : 0,
			'folder'   => isset( $_POST['folder'] ) ? absint( $_POST['folder'] ) : 0,
			'country'  => isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '',
			'section'  => isset( $_POST['section'] ) ? sanitize_text_field( wp_unslash( $_POST['section'] ) ) : '',
		);
		$to       = isset( $_POST[ self::FIELD ] ) ? absint( $_POST[ self::FIELD ] ) : 0;
		$message  = array_filter( $criteria )
			? self::report( Assignment::move( Actor::current(), Assignment::find( $criteria ), $to ) )
			: __( 'Choose at least one criterion.', 'autonewshost' );
		SourcesAdmin::finish( $message );
	}
}
