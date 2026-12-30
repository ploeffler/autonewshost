<?php
/**
 * Admin page "Telegram".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Redaktion\Page as Workspace;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * Bot token, default chat and retention. The chat of a show and its messages are in the workspace.
 */
final class Page {

	public const SAVE = 'anh_telegram_save';

	/**
	 * Takes a form, checks nonce and rights, and redirects back with the result.
	 */
	public static function handle(): void {
		check_admin_referer( self::SAVE );
		$actor = Actor::current();
		if ( ! $actor ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked by the actions.
		$result = Actions::save( $actor, $input );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array() );
		wp_safe_redirect( Backend::url( Backend::WEBSITE, 'telegram' ) );
		exit;
	}

	/**
	 * Script of the button "Test Telegram".
	 */
	public static function assets(): void {
		Workspace::register_telegram_test();
		wp_enqueue_script( Workspace::TELEGRAM_TEST );
		wp_enqueue_style( 'wp-components' );
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, null ) ) {
			return;
		}
		$config = Config::all();
		$notice = NewsroomNotice::take();
		if ( $notice ) {
			foreach ( $notice['errors'] as $error ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
			}
			if ( ! $notice['errors'] ) {
				echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'autonewshost' ) . '</p></div>';
			}
		}
		echo '<p>' . esc_html__( 'Episodes of a show are sent when the show has the distribution channel "Telegram" and a chat is set. The bot needs the right to post in the chat.', 'autonewshost' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '">';
		wp_nonce_field( self::SAVE );
		echo '<table class="form-table" role="presentation">';
		$set     = '' !== Config::token() ? __( 'A token is stored. Leave empty to keep it.', 'autonewshost' ) : __( 'No token is stored.', 'autonewshost' );
		$central = Services::central( Services::TELEGRAM );
		echo '<tr><th scope="row"><label' . ( $central ? '' : ' for="anh-tg-token"' ) . '>' . esc_html__( 'Bot token', 'autonewshost' ) . '</label></th><td>';
		if ( $central ) {
			$set = '' !== Config::token() ? __( 'A token is stored.', 'autonewshost' ) : __( 'No token is stored.', 'autonewshost' );
			echo '<p>' . esc_html( $set ) . ' ';
			Services::hint();
			echo '</p></td></tr>';
		} else {
			self::token_field( $set );
		}
		echo '<tr><th scope="row"><label for="anh-tg-chat">' . esc_html__( 'Default chat', 'autonewshost' ) . '</label></th><td>';
		echo '<input type="text" id="anh-tg-chat" name="chat" class="regular-text" value="' . esc_attr( (string) $config['chat'] ) . '">';
		echo '<div data-anh-telegram-test="/autonewshost/v1/telegram/test" data-field="anh-tg-chat"></div></td></tr>';
		echo '<tr><th scope="row"><label for="anh-tg-hours">' . esc_html__( 'Delete messages after (hours)', 'autonewshost' ) . '</label></th><td>';
		echo '<input type="number" id="anh-tg-hours" name="hours" min="0" max="47" value="' . esc_attr( (string) Config::hours() ) . '">';
		echo '<p class="description">' . esc_html__( '0 keeps them. Telegram lets a bot delete messages for 48 hours only.', 'autonewshost' ) . '</p></td></tr>';
		echo '</table>';
		submit_button();
		echo '</form>';
	}

	/**
	 * Field for the token, while the page "Connections" does not exist.
	 *
	 * @param string $state Whether a token is stored.
	 */
	private static function token_field( string $state ): void {
		echo '<input type="password" id="anh-tg-token" name="token" class="regular-text" autocomplete="off">';
		echo '<p class="description">' . esc_html( $state ) . '</p>';
		echo '<label><input type="checkbox" name="remove_token" value="1"> ' . esc_html__( 'Remove the token', 'autonewshost' ) . '</label></td></tr>';
	}
}
