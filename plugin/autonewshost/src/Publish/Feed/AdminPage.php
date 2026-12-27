<?php
/**
 * Admin page "Feeds and archive".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Feed;

use Autonewshost\Roles\Capabilities;
use Autonewshost\Show\PostType as ShowPostType;

defined( 'ABSPATH' ) || exit;

/**
 * Feed addresses, the retention setting and a button that creates the archive page.
 */
final class AdminPage {

	public const SLUG = 'autonewshost-feeds';

	public const SAVE   = 'anh_save_feeds';
	public const CREATE = 'anh_create_archive';

	/**
	 * Filter `anh_admin_pages`.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ self::SLUG ] = array(
			'title'      => __( 'Feeds and archive', 'autonewshost' ),
			'capability' => Capabilities::MANAGE_DISTRIBUTION,
			'callback'   => array( self::class, 'render' ),
		);
		return $pages;
	}

	/**
	 * Stores the retention setting.
	 */
	public static function save(): void {
		self::guard( self::SAVE );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		Retention::save( isset( $_POST['keep_days'] ) ? absint( wp_unslash( $_POST['keep_days'] ) ) : 0 );
		self::back();
	}

	/**
	 * Creates the page with the archive shortcode.
	 */
	public static function create_archive(): void {
		self::guard( self::CREATE );
		if ( ! current_user_can( 'publish_pages' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		if ( ! self::archive_page() ) {
			wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => __( 'Episode archive', 'autonewshost' ),
					'post_content' => '<!-- wp:shortcode -->[' . Archive::SHORTCODE . ']<!-- /wp:shortcode -->',
				)
			);
		}
		self::back();
	}

	/**
	 * The first published page with the archive, 0 if there is none.
	 */
	public static function archive_page(): int {
		$pages = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				's'           => '[' . Archive::SHORTCODE,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		return (int) ( $pages[0] ?? 0 );
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_DISTRIBUTION ) ) {
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Feeds and archive', 'autonewshost' ) . '</h1>';

		echo '<h2>' . esc_html__( 'Feeds', 'autonewshost' ) . '</h2>';
		$rows = '';
		$ids  = get_posts(
			array(
				'post_type'   => ShowPostType::NAME,
				'post_status' => 'publish',
				'numberposts' => 100,
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$show = Rss::show( (int) $id );
			if ( ! $show ) {
				continue;
			}
			$rows .= '<tr><th scope="row">' . esc_html( $show['title'] ) . '</th>';
			foreach ( array( Rss::PODCAST, Rss::VIDEO ) as $kind ) {
				$url   = Rss::url( (int) $id, $kind );
				$rows .= '<td><a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a></td>';
			}
			$rows .= '</tr>';
		}
		if ( '' === $rows ) {
			echo '<p>' . esc_html__( 'No show has the distribution channel "feed".', 'autonewshost' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Show', 'autonewshost' ) . '</th><th>' . esc_html__( 'Podcast feed', 'autonewshost' )
				. '</th><th>' . esc_html__( 'Video feed', 'autonewshost' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo '<p>' . esc_html__( 'Feeds list episodes that are published on the site, so the show also needs the channel "website".', 'autonewshost' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'Retention', 'autonewshost' ) . '</h2>';
		self::form( self::SAVE );
		echo '<p><label>' . esc_html__( 'Days an episode stays in archive and feeds (0 = permanently)', 'autonewshost' )
			. ' <input type="number" min="0" name="keep_days" value="' . esc_attr( (string) Retention::days() ) . '"></label></p>';
		submit_button();
		echo '</form>';

		echo '<h2>' . esc_html__( 'Archive page', 'autonewshost' ) . '</h2>';
		$page = self::archive_page();
		if ( $page ) {
			echo '<p><a href="' . esc_url( (string) get_permalink( $page ) ) . '">' . esc_html( get_the_title( $page ) ) . '</a></p>';
		} else {
			self::form( self::CREATE );
			submit_button( __( 'Create archive page', 'autonewshost' ), 'secondary' );
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Opens a form for admin-post.php.
	 *
	 * @param string $action Action.
	 */
	private static function form( string $action ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
	}

	/**
	 * Capability and nonce.
	 *
	 * @param string $action Action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( Capabilities::MANAGE_DISTRIBUTION ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to the page.
	 */
	private static function back(): void {
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}
}
