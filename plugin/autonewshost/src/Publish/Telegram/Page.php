<?php
/**
 * Admin page "Telegram".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Bot token, chats, retention and the state of the last messages.
 */
final class Page {

	public const SLUG  = 'autonewshost-telegram';
	public const SAVE  = 'anh_telegram_save';
	public const RETRY = 'anh_telegram_retry';

	/**
	 * Adds the page to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ self::SLUG ] = array(
			'title'      => __( 'Telegram', 'autonewshost' ),
			'capability' => Capabilities::MANAGE_DISTRIBUTION,
			'callback'   => array( self::class, 'render' ),
		);
		return $pages;
	}

	/**
	 * Takes a form, checks nonce and rights, and redirects back with the result.
	 */
	public static function handle(): void {
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below.
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below.
		check_admin_referer( $action . '_' . $id );
		$actor = Actor::current();
		if ( ! $actor ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked by the actions.
		$result = self::RETRY === $action ? Actions::retry( $actor, $id ) : Actions::save( $actor, $input );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array() );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! current_user_can( Capabilities::MANAGE_DISTRIBUTION ) ) {
			return;
		}
		$general = Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, null );
		$config  = Config::all();
		echo '<div class="wrap"><h1>' . esc_html__( 'Telegram', 'autonewshost' ) . '</h1>';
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

		self::form_start( self::SAVE, 0 );
		echo '<table class="form-table" role="presentation">';
		if ( $general ) {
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
			echo '<input type="text" id="anh-tg-chat" name="chat" class="regular-text" value="' . esc_attr( (string) $config['chat'] ) . '"></td></tr>';
			echo '<tr><th scope="row"><label for="anh-tg-hours">' . esc_html__( 'Delete messages after (hours)', 'autonewshost' ) . '</label></th><td>';
			echo '<input type="number" id="anh-tg-hours" name="hours" min="0" max="47" value="' . esc_attr( (string) Config::hours() ) . '">';
			echo '<p class="description">' . esc_html__( '0 keeps them. Telegram lets a bot delete messages for 48 hours only.', 'autonewshost' ) . '</p></td></tr>';
		}
		foreach ( get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		) as $post ) {
			$show = Template::get( $post->ID );
			if ( ! $show || ! in_array( 'telegram', (array) $show['channels'], true )
				|| ! Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, (int) $show['newsroom_id'] ) ) {
				continue;
			}
			echo '<tr><th scope="row"><label for="anh-tg-show-' . (int) $post->ID . '">' . esc_html( sprintf( /* translators: %s: show. */ __( 'Chat of "%s"', 'autonewshost' ), $show['title'] ) ) . '</label></th><td>';
			echo '<input type="text" id="anh-tg-show-' . (int) $post->ID . '" name="show_chats[' . (int) $post->ID . ']" class="regular-text" value="' . esc_attr( (string) ( $config['show_chats'][ $post->ID ] ?? '' ) ) . '">';
			echo '<p class="description">' . esc_html__( 'Empty: the default chat.', 'autonewshost' ) . '</p></td></tr>';
		}
		echo '</table>';
		submit_button();
		echo '</form>';
		self::history( $actor );
		echo '</div>';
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

	/**
	 * Table of the last messages.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function history( Actor $actor ): void {
		$states = array(
			Ledger::SENDING   => __( 'Being sent', 'autonewshost' ),
			Ledger::SENT      => __( 'Sent', 'autonewshost' ),
			Ledger::FAILED    => __( 'Refused by Telegram', 'autonewshost' ),
			Ledger::UNKNOWN   => __( 'Unclear: check the chat before sending again', 'autonewshost' ),
			Ledger::WITHDRAWN => __( 'Deleted: episode taken back', 'autonewshost' ),
			Ledger::EXPIRED   => __( 'Deleted after the retention time', 'autonewshost' ),
			Ledger::KEPT      => __( 'Stays in the chat', 'autonewshost' ),
		);
		$rows   = '';
		foreach ( Ledger::recent( 20 ) as $episode_id => $record ) {
			$row  = Episodes::get( $episode_id );
			$show = $row ? Template::get( $row['show_id'] ) : array();
			if ( ! $show || ! Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, (int) $show['newsroom_id'] ) ) {
				continue;
			}
			$rows .= '<tr><td>' . esc_html( $show['title'] . ' #' . $episode_id ) . '</td><td>'
				. esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $record['at'] ) ) . '</td><td>'
				. esc_html( ( $states[ $record['state'] ] ?? '' ) . ( empty( $record['error'] ) ? '' : ' – ' . $record['error'] ) ) . '</td><td>';
			if ( in_array( $record['state'], array( Ledger::FAILED, Ledger::UNKNOWN ), true ) ) {
				ob_start();
				self::form_start( self::RETRY, $episode_id );
				submit_button( __( 'Send again', 'autonewshost' ), 'secondary small', 'submit', false );
				echo '</form>';
				$rows .= ob_get_clean();
			}
			$rows .= '</td></tr>';
		}
		if ( '' === $rows ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Last messages', 'autonewshost' ) . '</h2><table class="widefat striped"><tbody>';
		echo $rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '</tbody></table>';
	}

	/**
	 * Opens a form with action, id and nonce.
	 *
	 * @param string $action Action.
	 * @param int    $id     Object id.
	 */
	private static function form_start( string $action, int $id ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="id" value="' . (int) $id . '">';
		wp_nonce_field( $action . '_' . $id );
	}
}
