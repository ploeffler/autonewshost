<?php
/**
 * When the last tick ran, and the admin page that shows it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Schedule;

use Autonewshost\Admin\Backend;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Health check of the tick.
 */
final class Health {

	public const OPTION = 'anh_tick_health';
	public const ACTION = 'anh_new_tick_key';

	/**
	 * Seconds without a tick after which the page warns.
	 */
	public const STALE_AFTER = 600;

	/**
	 * Remembers a tick.
	 *
	 * @param string $via Trigger.
	 * @param int    $now Unix time.
	 */
	public static function record( string $via, int $now ): void {
		update_option(
			self::OPTION,
			array(
				'at'  => $now,
				'via' => sanitize_key( $via ),
			),
			false
		);
	}

	/**
	 * State of the tick.
	 *
	 * @param int|null $now Unix time.
	 * @return array{at:int,via:string,stale:bool}
	 */
	public static function status( ?int $now = null ): array {
		$saved = get_option( self::OPTION, array() );
		$at    = (int) ( is_array( $saved ) ? ( $saved['at'] ?? 0 ) : 0 );
		return array(
			'at'    => $at,
			'via'   => $at ? (string) ( $saved['via'] ?? '' ) : '',
			'stale' => ( $now ?? time() ) - $at > self::STALE_AFTER,
		);
	}

	/**
	 * Hooks the button.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'renew_key' ) );
	}

	/**
	 * Replaces the key of the REST route.
	 */
	public static function renew_key(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		delete_option( Triggers::KEY_OPTION );
		Triggers::key();
		wp_safe_redirect( Backend::url( Backend::RUN, 'trigger' ) );
		exit;
	}

	/**
	 * Prints the health check. The address with the key is shown to those who manage settings only.
	 */
	public static function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SCHEDULE ) ) {
			return;
		}
		$status = self::status();
		$names  = array(
			'hint' => __( 'Cross-Source Fact Check run', 'autonewshost' ),
			'cron' => 'WP-Cron',
			'cli'  => 'WP-CLI',
			'rest' => __( 'external address', 'autonewshost' ),
		);
		if ( $status['stale'] ) {
			/* translators: %d: minutes. */
			$warning = sprintf( __( 'No tick for more than %d minutes. Set up a system cron running "wp cron event run --due-now" every minute, or have a cron service call the address below.', 'autonewshost' ), self::STALE_AFTER / 60 );
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $warning ) . '</p></div>';
		}
		$last = $status['at']
			/* translators: 1: date and time, 2: trigger. */
			? sprintf( __( 'Last tick: %1$s via %2$s.', 'autonewshost' ), wp_date( 'Y-m-d H:i:s T', $status['at'] ), $names[ $status['via'] ] ?? $status['via'] )
			: __( 'No tick has run yet.', 'autonewshost' );
		echo '<p>' . esc_html( $last ) . '</p>';
		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			echo '<p>' . esc_html__( 'Address for an external cron service (keep it secret):', 'autonewshost' ) . '<br><code>' . esc_html( Triggers::url() ) . '</code></p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
			wp_nonce_field( self::ACTION );
			submit_button( __( 'Create a new key', 'autonewshost' ), 'secondary', 'submit', false );
			echo '</form>';
		}
	}
}
