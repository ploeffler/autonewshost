<?php
/**
 * Admin page "Social channels".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Settings and connection test per channel, and the posts with their decisions.
 */
final class Page {

	public const SLUG   = 'autonewshost-social';
	public const SAVE   = 'anh_social_save';
	public const TEST   = 'anh_social_test';
	public const DECIDE = 'anh_social_decide';

	/**
	 * Adds the page to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ self::SLUG ] = array(
			'title'      => __( 'Social channels', 'autonewshost' ),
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
		$target = isset( $_POST['target'] ) ? sanitize_key( wp_unslash( $_POST['target'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked below.
		check_admin_referer( $action . '_' . $target );
		$actor = Actor::current();
		if ( ! $actor ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		$input = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked by the actions.
		if ( self::SAVE === $action ) {
			$result = Actions::save( $actor, $target, $input );
		} elseif ( self::TEST === $action ) {
			$result = Actions::test( $actor, $target );
		} else {
			$result = Actions::decide( $actor, sanitize_key( NewsroomGuard::text( $input['what'] ?? '' ) ), $target, sanitize_key( NewsroomGuard::text( $input['digest'] ?? '' ) ) );
		}
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array(), $action );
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
		echo '<div class="wrap"><h1>' . esc_html__( 'Social channels', 'autonewshost' ) . '</h1>';
		$notice = NewsroomNotice::take();
		if ( $notice ) {
			foreach ( $notice['errors'] as $error ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
			}
			if ( ! $notice['errors'] ) {
				$done = self::TEST === $notice['form'] ? __( 'The connection works.', 'autonewshost' ) : __( 'Saved.', 'autonewshost' );
				echo '<div class="notice notice-success"><p>' . esc_html( $done ) . '</p></div>';
			}
		}
		echo '<p>' . esc_html__( 'Posts go out only for approved episodes of shows with the distribution channel "Social media".', 'autonewshost' ) . '</p>';
		if ( Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, null ) ) {
			$channels = Channels::all();
			if ( ! $channels ) {
				echo '<p>' . esc_html__( 'No channel is installed yet.', 'autonewshost' ) . '</p>';
			}
			foreach ( $channels as $channel ) {
				self::channel( $channel );
			}
		}
		self::posts( $actor );
		echo '</div>';
	}

	/**
	 * Settings form of one channel. Secret values are never printed.
	 *
	 * @param Channel $channel Driver.
	 */
	private static function channel( Channel $channel ): void {
		$id          = $channel->id();
		$config      = Config::of( $id );
		$credentials = Config::credentials( $channel );
		echo '<h2>' . esc_html( $channel->label() ) . '</h2>';
		self::form_start( self::SAVE, $id );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Publishing', 'autonewshost' ) . '</th><td><label><input type="checkbox" name="enabled" value="1"' . checked( $config['enabled'], true, false ) . '> '
			. esc_html__( 'Publish on this channel', 'autonewshost' ) . '</label></td></tr>';
		$levels = array(
			Config::MANUAL          => __( 'A person releases every post', 'autonewshost' ),
			Config::PERSON_APPROVED => __( 'Automatically if a person approved the episode', 'autonewshost' ),
			Config::AUTO            => __( 'Automatically for every approved episode', 'autonewshost' ),
		);
		echo '<tr><th scope="row"><label for="anh-so-' . esc_attr( $id ) . '-level">' . esc_html__( 'Approval level', 'autonewshost' ) . '</label></th><td><select id="anh-so-' . esc_attr( $id ) . '-level" name="level">';
		foreach ( $levels as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $config['level'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		$central = Services::central( Services::channel( $id ) );
		if ( $central ) {
			$state = Config::complete( $channel ) ? __( 'The credentials are stored.', 'autonewshost' ) : __( 'Required credentials are missing.', 'autonewshost' );
			echo '<tr><th scope="row">' . esc_html__( 'Credentials', 'autonewshost' ) . '</th><td><p>' . esc_html( $state ) . ' ';
			Services::hint();
			echo '</p></td></tr>';
		}
		foreach ( $central ? array() : $channel->fields() as $key => $field ) {
			$secret = ! empty( $field['secret'] );
			$input  = 'anh-so-' . $id . '-' . $key;
			echo '<tr><th scope="row"><label for="' . esc_attr( $input ) . '">' . esc_html( $field['label'] ) . '</label></th><td>';
			echo '<input type="' . ( $secret ? 'password' : 'text' ) . '" id="' . esc_attr( $input ) . '" name="fields[' . esc_attr( $key ) . ']" class="regular-text" autocomplete="off" value="'
				. esc_attr( $secret ? '' : $credentials->get( $key ) ) . '">';
			if ( ! empty( $field['help'] ) ) {
				echo '<p class="description">' . esc_html( $field['help'] ) . '</p>';
			}
			if ( $secret ) {
				$set = '' !== $credentials->get( $key ) ? __( 'A value is stored. Leave empty to keep it.', 'autonewshost' ) : __( 'No value is stored.', 'autonewshost' );
				echo '<p class="description">' . esc_html( $set ) . '</p><label><input type="checkbox" name="remove[' . esc_attr( $key ) . ']" value="1"> ' . esc_html__( 'Remove', 'autonewshost' ) . '</label>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
		submit_button( __( 'Save', 'autonewshost' ), 'primary', 'submit', false );
		echo '</form> ';
		self::form_start( self::TEST, $id );
		submit_button( __( 'Test connection', 'autonewshost' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Table of the newest posts with what can be done with them.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function posts( Actor $actor ): void {
		$states = array(
			Ledger::WAITING   => __( 'Waiting for release', 'autonewshost' ),
			Ledger::QUEUED    => __( 'Released', 'autonewshost' ),
			Ledger::SENDING   => __( 'Being sent', 'autonewshost' ),
			Ledger::PUBLISHED => __( 'Published', 'autonewshost' ),
			Ledger::FAILED    => __( 'Refused by the channel', 'autonewshost' ),
			Ledger::UNKNOWN   => __( 'Unclear: check the channel before sending again', 'autonewshost' ),
			Ledger::REJECTED  => __( 'Rejected', 'autonewshost' ),
			Ledger::CANCELLED => __( 'Not sent: approval gone or too late', 'autonewshost' ),
			Ledger::WITHDRAWN => __( 'Deleted', 'autonewshost' ),
			Ledger::KEPT      => __( 'Still online: delete it by hand', 'autonewshost' ),
		);
		$rows   = '';
		foreach ( Ledger::recent( 50 ) as $name => $record ) {
			$row  = Episodes::get( (int) $record['episode_id'] );
			$show = $row ? Template::get( $row['show_id'] ) : array();
			if ( ! Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, $show ? (int) $show['newsroom_id'] : null ) ) {
				continue;
			}
			$channel = Channels::get( (string) $record['channel'] );
			$title   = ( $show['title'] ?? '' ) . ' #' . $record['episode_id'] . ' · ' . ( $channel ? $channel->label() : $record['channel'] );
			$rows   .= '<tr><td>' . esc_html( $title ) . '</td><td style="white-space:pre-wrap">' . esc_html( $record['text'] . ( $record['link'] ? "\n" . $record['link'] : '' ) ) . '</td><td>'
				. esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $record['at'] ) ) . '</td><td>'
				. esc_html( ( $states[ $record['state'] ] ?? '' ) . ( empty( $record['error'] ) ? '' : ' – ' . $record['error'] ) );
			if ( ! empty( $record['url'] ) ) {
				$rows .= '<br><a href="' . esc_url( $record['url'] ) . '" rel="noopener noreferrer">' . esc_html__( 'Open post', 'autonewshost' ) . '</a>';
			}
			$rows   .= '</td><td>';
			$buttons = match ( $record['state'] ) {
				Ledger::WAITING => array(
					'release' => __( 'Release', 'autonewshost' ),
					'reject'  => __( 'Reject', 'autonewshost' ),
				),
				Ledger::QUEUED => array( 'reject' => __( 'Reject', 'autonewshost' ) ),
				Ledger::FAILED, Ledger::UNKNOWN => array( 'retry' => __( 'Send again', 'autonewshost' ) ),
				Ledger::PUBLISHED, Ledger::KEPT => array( 'withdraw' => __( 'Delete at the channel', 'autonewshost' ) ),
				default => array(),
			};
			foreach ( $buttons as $what => $label ) {
				ob_start();
				self::form_start( self::DECIDE, $name );
				echo '<input type="hidden" name="what" value="' . esc_attr( $what ) . '"><input type="hidden" name="digest" value="' . esc_attr( Publisher::digest( $record ) ) . '">';
				submit_button( $label, 'secondary small', 'submit', false );
				echo '</form>';
				$rows .= ob_get_clean();
			}
			$rows .= '</td></tr>';
		}
		if ( '' === $rows ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Posts', 'autonewshost' ) . '</h2><table class="widefat striped"><tbody>';
		echo $rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '</tbody></table>';
	}

	/**
	 * Opens a form with nonce.
	 *
	 * @param string $action admin-post action.
	 * @param string $target Channel or record.
	 */
	private static function form_start( string $action, string $target ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="target" value="' . esc_attr( $target ) . '">';
		wp_nonce_field( $action . '_' . $target );
	}
}
