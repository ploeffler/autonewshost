<?php
/**
 * The page "Shows": player, playlist, stories and news.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

use Autonewshost\Newsroom\Repository;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Block `autonewshost/sendungen` and shortcode `[anh_sendungen]`. Without JavaScript the
 * entries are links that open the same page with another entry in the player.
 */
final class Broadcasts {

	public const BLOCK     = 'autonewshost/sendungen';
	public const SHORTCODE = 'anh_sendungen';
	public const ASSET     = 'anh-broadcasts';

	/**
	 * Query argument with the key of the entry in the player.
	 */
	public const ARG = 'anh_play';

	/**
	 * Option with the page made by create_page().
	 */
	private const PAGE = 'anh_shows_page';

	private const NEWS = 30;

	/**
	 * Registers assets, block and shortcode. Called on `init`, after the player's assets.
	 */
	public static function register(): void {
		wp_register_style( self::ASSET, plugins_url( 'assets/broadcasts.css', ANH_FILE ), array( Blocks::STYLE ), ANH_VERSION );
		wp_register_script( self::ASSET, plugins_url( 'assets/broadcasts.js', ANH_FILE ), array( Blocks::SCRIPT ), ANH_VERSION, true );
		if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK ) ) {
			register_block_type( ANH_DIR . 'blocks/sendungen', array( 'render_callback' => array( self::class, 'render_block' ) ) );
		}
		add_shortcode( self::SHORTCODE, array( self::class, 'render' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_choices' ) );
	}

	/**
	 * Names of newsrooms and shows for the settings of the block. A show names its newsroom,
	 * so that the editor offers only the shows of the chosen newsroom.
	 */
	public static function editor_choices(): void {
		$shows = get_posts(
			array(
				'post_type'   => \Autonewshost\Show\PostType::NAME,
				'post_status' => 'publish',
				'numberposts' => 100,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		$data  = array(
			'newsrooms' => array_map(
				static fn( $room ): array => array(
					'value' => $room->id,
					'label' => $room->name,
				),
				Repository::all()
			),
			'shows'     => array_map(
				static fn( \WP_Post $show ): array => array(
					'value'    => $show->ID,
					'label'    => $show->post_title,
					'newsroom' => (int) ( Template::get( $show->ID )['newsroom_id'] ?? 0 ),
				),
				$shows
			),
		);
		wp_add_inline_script( Blocks::EDITOR, 'window.anhShowChoices = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * The block, with the classes of its alignment.
	 *
	 * @param array<string,mixed> $atts Attributes.
	 */
	public static function render_block( $atts ): string {
		return '<div ' . get_block_wrapper_attributes() . '>' . self::render( $atts ) . '</div>';
	}

	/**
	 * The page.
	 *
	 * @param array<string,mixed>|string $atts Attributes newsroom, show, limit and reels.
	 */
	public static function render( $atts ): string {
		$settings         = Playlist::settings( is_array( $atts ) ? $atts : array() );
		$settings['lang'] = self::language();
		$entries          = Playlist::entries( $settings );
		$wanted           = isset( $_GET[ self::ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- chooses what is shown.
		// The page opens with an episode, even if a short video is newer.
		$episodes = array_values( array_filter( $entries, static fn( array $entry ): bool => ! $entry['reel'] ) );
		$current  = ( '' !== $wanted ? Playlist::find( $wanted ) : null ) ?? $episodes[0] ?? null;
		$uid      = wp_unique_id( 'anh-broadcasts-' );
		$parts    = self::parts( $entries, $current['key'] ?? '', (string) get_permalink() );

		wp_enqueue_style( self::ASSET );
		wp_enqueue_script( self::ASSET );
		$api = add_query_arg(
			array_map( 'rawurlencode', array_map( 'strval', array( 'reels' => (int) $settings['reels'] ) + array_filter( $settings ) + array( 'locale' => determine_locale() ) ) ),
			rest_url( Api::BASE . Api::PATH )
		);
		/* translators: %s: title of an episode or a short video. */
		$playing = __( 'Now in the player: %s', 'autonewshost' );
		/* translators: %s: title of an episode or a short video. */
		$added = __( 'New in the list: %s', 'autonewshost' );
		return '<div class="anh-broadcasts" id="' . esc_attr( $uid ) . '" data-anh-api="' . esc_url( $api ) . '" data-anh-item="' . esc_url( rest_url( Api::BASE . Api::PATH . '/' ) )
			. '" data-anh-locale="' . esc_attr( determine_locale() ) . '" data-anh-current="' . esc_attr( $current['key'] ?? '' ) . '" data-anh-version="' . esc_attr( $parts['version'] )
			. '" data-anh-playing="' . esc_attr( $playing ) . '" data-anh-added="' . esc_attr( $added ) . '">'
			. '<p class="anh-broadcasts-status" role="status"></p>'
			. '<div class="anh-broadcasts-top"><section class="anh-broadcasts-stage" aria-label="' . esc_attr__( 'Player', 'autonewshost' ) . '">' . ( $current ? self::stage( $current, $uid ) : '' ) . '</section>'
			. '<section class="anh-broadcasts-list" aria-labelledby="' . esc_attr( $uid ) . '-list"><h2 id="' . esc_attr( $uid ) . '-list">' . esc_html__( 'Playlist', 'autonewshost' ) . '</h2>'
			. '<div class="anh-broadcasts-entries">' . $parts['list'] . '</div></section></div>'
			. '<div class="anh-broadcasts-news">' . $parts['news'] . '</div></div>';
	}

	/**
	 * What changes when a new episode appears.
	 *
	 * @param array<int,array<string,mixed>> $entries Result of Playlist::entries().
	 * @param string                         $current Key of the entry in the player.
	 * @param string                         $base    Address of the page, empty for links to the episodes.
	 * @return array{list:string,news:string,version:string}
	 */
	public static function parts( array $entries, string $current = '', string $base = '' ): array {
		$list = self::list_html( $entries, $current, $base );
		$news = self::news( $entries );
		return array(
			'list'    => $list,
			'news'    => $news,
			// Does not depend on the entry in the player.
			'version' => md5( self::list_html( $entries, '', '' ) . $news ),
		);
	}

	/**
	 * Title and player of an entry.
	 *
	 * @param array<string,mixed> $entry Result of Playlist::entry().
	 * @param string              $uid   Id of the page, so that ids stay unique.
	 */
	public static function stage( array $entry, string $uid ): string {
		return '<h2 class="anh-broadcasts-title">' . esc_html( $entry['title'] ) . '</h2>'
			. '<p class="anh-broadcasts-meta">' . esc_html( self::kind( $entry ) ) . ' · ' . self::time_html( $entry['time'] ) . '</p>'
			. View::player(
				$entry['record'],
				$entry['post_id'],
				array(
					'id'       => $uid . '-' . $entry['key'],
					'contents' => true,
				)
			);
	}

	/**
	 * Makes a page with the block as a draft, once. Callers check capability and nonce.
	 *
	 * @return int|\WP_Error The page, also one that exists already.
	 */
	public static function create_page(): int|\WP_Error {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		// Two clicks must not make two pages.
		if ( ! \WP_Upgrader::create_lock( self::PAGE, MINUTE_IN_SECONDS ) ) {
			return new \WP_Error( 'anh_page_busy', __( 'The page is just being created.', 'autonewshost' ) );
		}
		try {
			$page = self::existing_page();
			if ( ! $page ) {
				$page = wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'draft',
						'post_title'   => __( 'Shows', 'autonewshost' ),
						'post_content' => '<!-- wp:' . self::BLOCK . ' {"align":"wide"} /-->',
					),
					true
				);
			}
			if ( ! is_wp_error( $page ) ) {
				update_option( self::PAGE, $page, false );
			}
			return $page;
		} finally {
			\WP_Upgrader::release_lock( self::PAGE );
		}
	}

	/**
	 * A page that has the block or the shortcode, 0 if there is none.
	 */
	private static function existing_page(): int {
		$known = (int) get_option( self::PAGE );
		if ( $known && 'page' === get_post_type( $known ) && 'trash' !== get_post_status( $known ) ) {
			return $known;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WP_Query cannot search for a block.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ('publish', 'draft', 'pending', 'private', 'future')
				AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY ID LIMIT 1",
				'%' . $wpdb->esc_like( '<!-- wp:' . self::BLOCK . ' ' ) . '%',
				'%' . $wpdb->esc_like( '[' . self::SHORTCODE ) . '%'
			)
		);
	}

	/**
	 * The playlist.
	 *
	 * @param array<int,array<string,mixed>> $entries Entries.
	 * @param string                         $current Key of the entry in the player.
	 * @param string                         $base    Address of the page, may be empty.
	 */
	private static function list_html( array $entries, string $current, string $base ): string {
		if ( ! $entries ) {
			return '<p class="anh-episodes-empty">' . esc_html__( 'No episodes found.', 'autonewshost' ) . '</p>';
		}
		$html = '';
		foreach ( $entries as $entry ) {
			$url   = '' === $base ? (string) get_permalink( $entry['post_id'] ) : add_query_arg( self::ARG, $entry['key'], $base );
			$html .= '<li><a class="anh-entry" data-anh-key="' . esc_attr( $entry['key'] ) . '" href="' . esc_url( $url ) . '"' . ( $entry['key'] === $current ? ' aria-current="true"' : '' ) . '>'
				. '<span class="anh-entry-image"><img src="' . esc_url( PreviewImage::url( $entry['post_id'], 'medium' ) ) . '" alt="" loading="lazy" />'
				. ( $entry['seconds'] ? '<span class="anh-entry-length"><span class="screen-reader-text">' . esc_html__( 'Length:', 'autonewshost' ) . ' </span>' . esc_html( View::time( $entry['seconds'] ) ) . '</span>' : '' ) . '</span>'
				. '<span class="anh-entry-text"><span class="anh-entry-title">' . esc_html( $entry['title'] ) . '</span> '
				. '<span class="anh-entry-meta">' . esc_html( self::kind( $entry ) ) . ' · ' . self::time_html( $entry['time'] ) . '</span> '
				. '<span class="anh-entry-label">' . esc_html( $entry['label']['overlay'] ) . '</span></span></a></li>';
		}
		return '<ol>' . $html . '</ol>';
	}

	/**
	 * The news posts of the episodes in the list, each with its places in them.
	 *
	 * @param array<int,array<string,mixed>> $entries Entries.
	 */
	private static function news( array $entries ): string {
		$places = array();
		$titles = array();
		foreach ( $entries as $entry ) {
			foreach ( $entry['reel'] ? array() : $entry['record']['stories'] as $story ) {
				$id = View::public_post( (int) $story['post_id'] );
				if ( $id && ( isset( $places[ $id ] ) || count( $places ) < self::NEWS ) ) {
					$places[ $id ][ $entry['post_id'] ] = Mentions::link( $entry['post_id'], $entry['time'], $story['start'] );
					$titles[ $id ]                    ??= (string) $story['title'];
				}
			}
		}
		if ( ! $places ) {
			return '';
		}
		$html = '';
		foreach ( $places as $id => $links ) {
			$html .= '<li><a class="anh-news-title" href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( $titles[ $id ] ) . '</a> '
				. '<span class="anh-in-show">' . implode( ' ', $links ) . '</span></li>';
		}
		return '<h2>' . esc_html__( 'News from the shows', 'autonewshost' ) . '</h2><ul>' . $html . '</ul>';
	}

	/**
	 * Video, audio or short video.
	 *
	 * @param array<string,mixed> $entry Entry.
	 */
	private static function kind( array $entry ): string {
		if ( $entry['reel'] ) {
			return __( 'Short video', 'autonewshost' );
		}
		if ( $entry['text'] ) {
			return __( 'Text', 'autonewshost' );
		}
		return $entry['video'] ? __( 'Video', 'autonewshost' ) : __( 'Audio', 'autonewshost' );
	}

	/**
	 * A time, with the date.
	 *
	 * @param int $time Unix time.
	 */
	private static function time_html( int $time ): string {
		return '<time datetime="' . esc_attr( (string) wp_date( 'c', $time ) ) . '">' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) . '</time>';
	}

	/**
	 * Language of the page in Polylang or WPML, else empty.
	 */
	private static function language(): string {
		if ( function_exists( 'pll_current_language' ) ) {
			return sanitize_key( (string) pll_current_language() );
		}
		return sanitize_key( (string) apply_filters( 'wpml_current_language', '' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- hook of WPML.
	}
}
