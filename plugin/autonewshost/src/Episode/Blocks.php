<?php
/**
 * Blocks and shortcodes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks `autonewshost/episode` and `autonewshost/episodes`, shortcodes `[anh_episode]` and
 * `[anh_episodes]`, all rendered on the server.
 */
final class Blocks {

	public const STYLE  = 'anh-player';
	public const SCRIPT = 'anh-player';
	public const EDITOR = 'anh-episode-blocks';

	/**
	 * Registers assets, blocks and shortcodes.
	 */
	public static function register(): void {
		wp_register_style( self::STYLE, plugins_url( 'assets/player.css', ANH_FILE ), array(), ANH_VERSION );
		wp_register_script( self::SCRIPT, plugins_url( 'assets/player.js', ANH_FILE ), array(), ANH_VERSION, true );
		wp_register_script(
			self::EDITOR,
			plugins_url( 'assets/player-blocks.js', ANH_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			ANH_VERSION,
			true
		);
		wp_set_script_translations( self::EDITOR, 'autonewshost', ANH_DIR . 'languages' );

		$blocks = array(
			'episode'  => array( self::class, 'episode' ),
			'episodes' => array( self::class, 'episodes' ),
		);
		foreach ( $blocks as $name => $callback ) {
			if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'autonewshost/' . $name ) ) {
				register_block_type( ANH_DIR . 'blocks/' . $name, array( 'render_callback' => $callback ) );
			}
		}
		add_shortcode( 'anh_episode', array( self::class, 'episode' ) );
		add_shortcode( 'anh_episodes', array( self::class, 'episodes' ) );
		Broadcasts::register();
	}

	/**
	 * One published episode, placed anywhere.
	 *
	 * @param array<string,mixed>|string $atts Attribute id: post of the episode.
	 */
	public static function episode( $atts ): string {
		$id = (int) ( is_array( $atts ) ? ( $atts['id'] ?? 0 ) : 0 );
		// Its own page has the player already.
		if ( 'publish' !== get_post_status( $id ) || PostType::NAME !== get_post_type( $id ) || get_the_ID() === $id || post_password_required( $id ) ) {
			return '';
		}
		return View::episode( $id );
	}

	/**
	 * The archive.
	 *
	 * @param array<string,mixed>|string $atts Attributes limit and show.
	 */
	public static function episodes( $atts ): string {
		$atts = is_array( $atts ) ? $atts : array();
		return View::archive( (int) ( $atts['limit'] ?? 10 ), (int) ( $atts['show'] ?? 0 ) );
	}
}
