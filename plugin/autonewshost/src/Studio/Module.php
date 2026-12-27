<?php
/**
 * Wires the studios into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Admin\StudioActions;
use Autonewshost\Admin\StudioPages;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Post type, menu entry, forms, assets and the studio data of render jobs.
 */
final class Module {

	/**
	 * Hooks everything. Only logged-in requests reach the forms.
	 */
	public static function register(): void {
		add_action( 'init', array( PostType::class, 'register_post_type' ) );
		add_filter( 'anh_render_studio', array( self::class, 'render_studio' ), 10, 2 );
		add_filter( 'anh_admin_pages', array( self::class, 'pages' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_' . StudioActions::SAVE, array( StudioActions::class, 'handle' ) );
		add_action( 'admin_post_' . StudioActions::TRASH, array( StudioActions::class, 'handle' ) );
	}

	/**
	 * The studio of a show for its render job.
	 *
	 * @param mixed $studio Data set so far.
	 * @param mixed $show   Show template.
	 * @return mixed
	 */
	public static function render_studio( $studio, $show ) {
		return $studio ? $studio : RenderData::data( (int) ( $show['studio_id'] ?? 0 ) );
	}

	/**
	 * Adds "Studios" to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ StudioPages::SLUG ] = array(
			'title'      => __( 'Studios', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'callback'   => array( StudioPages::class, 'render' ),
		);
		return $pages;
	}

	/**
	 * Style and script of the studio screens.
	 */
	public static function assets(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects assets.
		if ( StudioPages::SLUG !== $page ) {
			return;
		}
		wp_enqueue_style( 'anh-admin-studio', plugins_url( 'assets/studio/admin-studio.css', ANH_FILE ), array(), ANH_VERSION );
		$deps = array();
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
			$deps[] = 'media-editor';
		}
		wp_enqueue_script( 'anh-admin-studio', plugins_url( 'assets/studio/admin-studio.js', ANH_FILE ), $deps, ANH_VERSION, true );
	}
}
