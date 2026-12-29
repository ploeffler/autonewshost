<?php
/**
 * Admin page "Social channels".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Redaktion\Address;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * Settings and connection test per channel. The posts and their decisions are in the workspace.
 */
final class Page {

	public const SAVE = 'anh_social_save';
	public const TEST = 'anh_social_test';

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
		$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked by the actions.
		$result = self::TEST === $action ? Actions::test( $actor, $target ) : Actions::save( $actor, $target, $input );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array(), $action );
		wp_safe_redirect( Backend::url( Backend::WEBSITE, 'social' ) );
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
		echo '<h3>' . esc_html( $channel->label() ) . '</h3>';
		self::form_start( self::SAVE, $id );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Publishing', 'autonewshost' ) . '</th><td><label><input type="checkbox" name="enabled" value="1"' . checked( $config['enabled'], true, false ) . '> '
			. esc_html__( 'Publish on this channel', 'autonewshost' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="anh-so-' . esc_attr( $id ) . '-level">' . esc_html__( 'Approval level', 'autonewshost' ) . '</label></th><td><select id="anh-so-' . esc_attr( $id ) . '-level" name="level">';
		foreach ( Config::level_labels() as $value => $label ) {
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
		self::newsrooms( $channel );
	}

	/**
	 * Which newsroom uses which connection, switch and level.
	 *
	 * @param Channel $channel Driver.
	 */
	private static function newsrooms( Channel $channel ): void {
		$rooms = NewsroomGuard::newsrooms();
		if ( ! $rooms ) {
			return;
		}
		$own_note = ' (' . __( 'own setting', 'autonewshost' ) . ')';
		echo '<h4>' . esc_html__( 'Newsrooms', 'autonewshost' ) . '</h4>';
		echo '<p>' . esc_html__( 'The settings above count for every newsroom without its own.', 'autonewshost' )
			. ' <a href="' . esc_url( Address::url( Module::AREA ) ) . '">' . esc_html__( 'Settings of a newsroom', 'autonewshost' ) . '</a></p>';
		echo '<div style="overflow-x:auto"><table class="widefat striped" style="max-width:60em"><thead><tr>';
		foreach ( array( __( 'Newsroom', 'autonewshost' ), __( 'Connection', 'autonewshost' ), __( 'Publishing', 'autonewshost' ), __( 'Approval level', 'autonewshost' ) ) as $title ) {
			echo '<th scope="col">' . esc_html( $title ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rooms as $id => $room ) {
			$c       = Config::connection( $channel->id(), $id );
			$problem = Config::problem( $channel, $c );
			$config  = Config::of( $channel->id(), $id );
			$own     = Config::own( $channel->id(), $id );
			$scope   = $c && null === $c->newsrooms ? ' (' . __( 'for all newsrooms', 'autonewshost' ) . ')' : '';
			echo '<tr><th scope="row">' . esc_html( $room['name'] ) . '</th>';
			echo '<td>' . esc_html( $c ? $c->label . $scope : '–' ) . ( null !== $problem ? '<br><span class="description">' . esc_html( $problem ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( ( $config['enabled'] ? __( 'On', 'autonewshost' ) : __( 'Off', 'autonewshost' ) ) . ( null !== $own['enabled'] ? $own_note : '' ) ) . '</td>';
			echo '<td>' . esc_html( Config::level_labels()[ $config['level'] ] . ( null !== $own['level'] ? $own_note : '' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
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
