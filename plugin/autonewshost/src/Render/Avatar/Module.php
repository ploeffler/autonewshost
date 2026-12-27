<?php
/**
 * Wires the avatars into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Local\Host;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar fields of render jobs, the renderer for external services and its admin page.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		// After Staff\Module has chosen the speaker.
		add_filter( 'anh_render_presenter', array( Looks::class, 'presenter' ), 20, 3 );
		add_filter( 'anh_openhands_request', array( Looks::class, 'openhands' ) );
		add_filter( 'anh_renderers', array( self::class, 'renderers' ) );
		add_filter( 'anh_renderer_order', array( self::class, 'order' ), 10, 2 );
		add_action( 'anh_episode_rendered', array( self::class, 'forget' ) );
		add_action( 'anh_episode_render_failed', array( self::class, 'forget' ) );
		add_filter( 'anh_admin_pages', array( Page::class, 'pages' ) );
		add_action( 'admin_post_' . Page::SERVICE, array( Page::class, 'handle' ) );
		add_action( 'admin_post_' . Page::LOOK, array( Page::class, 'handle' ) );
	}

	/**
	 * Filter `anh_renderers`. A renderer that is not set up is not added at all, so that it
	 * never keeps a job waiting after all others have failed.
	 *
	 * @param mixed $renderers Renderers so far.
	 * @return array<int,mixed>
	 */
	public static function renderers( $renderers ): array {
		$renderers = is_array( $renderers ) ? $renderers : array();
		if ( '' === Config::missing() && ( new Host() )->features()['video'] ) {
			$renderers[] = new AvatarRenderer();
		}
		return $renderers;
	}

	/**
	 * Filter `anh_renderer_order`: a set up avatar service comes first for videos.
	 *
	 * @param mixed $order Ids.
	 * @param mixed $show  Show.
	 * @return mixed
	 */
	public static function order( $order, $show = array() ) {
		if ( '' !== Config::missing() || Availability::AUDIO === apply_filters( 'anh_render_format', Availability::VIDEO, $show ) ) {
			return $order;
		}
		return array_merge( array( AvatarRenderer::ID ), (array) $order );
	}

	/**
	 * The order of a finished episode is not needed any more.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function forget( $episode_id ): void {
		delete_option( AvatarRenderer::PREFIX . (int) $episode_id );
	}
}
