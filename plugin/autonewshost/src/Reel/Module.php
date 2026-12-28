<?php
/**
 * Wires the reels into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Menu entry, the request form and the background run. Short videos are only made when
 * someone asks for them.
 */
final class Module {

	public const ACTION = 'anh_reel_request';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_admin_pages', array( self::class, 'pages' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'anh_ticked', array( self::class, 'schedule' ), 10, 0 );
		add_action( Runner::HOOK, array( self::class, 'run' ), 10, 0 );
		Dispatch::register();
	}

	/**
	 * Adds "Reels" to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ Page::SLUG ] = array(
			'title'      => __( 'Reels', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
			'callback'   => array( Page::class, 'render' ),
		);
		return $pages;
	}

	/**
	 * Schedules a background run.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( Runner::HOOK ) ) {
			wp_schedule_single_event( time(), Runner::HOOK );
		}
	}

	/**
	 * Works off due jobs.
	 */
	public static function run(): void {
		Runner::create()?->run();
	}

	/**
	 * Takes the form, checks nonce and rights, and redirects back with the result.
	 */
	public static function handle(): void {
		$episode_id = isset( $_POST['episode'] ) ? absint( $_POST['episode'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below.
		$event_id   = isset( $_POST['event'] ) ? absint( $_POST['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below.
		check_admin_referer( self::ACTION . '_' . $episode_id . '_' . $event_id );
		$actor  = Actor::current();
		$runner = Runner::create();
		$result = $actor && $runner
			? Page::request( $actor, $runner, $episode_id, $event_id )
			: new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array() );
		wp_safe_redirect( Page::url() );
		exit;
	}
}
