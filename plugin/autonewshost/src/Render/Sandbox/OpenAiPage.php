<?php
/**
 * Backend section of the OpenAI sandbox.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * Switch, connection, model and the limits.
 */
final class OpenAiPage {

	public const ACTION = 'anh_sandbox_openai';

	/** Id of the driver, for the buttons of PrepForm. */
	public const ID = OpenAi::ID;

	/**
	 * Takes the form, checks nonce and rights, and redirects back.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		$actor  = Actor::current();
		$result = $actor ? self::save( $actor, wp_unslash( $_POST ) ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked by save().
		if ( ! $actor || ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array() );
		wp_safe_redirect( Backend::url( Backend::CONNECTIONS, 'sandbox-openai' ) );
		exit;
	}

	/**
	 * Saves the settings.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input enabled, privacy, connection, model, max_run_usd, max_episode_usd, max_day_usd.
	 * @return true|\WP_Error
	 */
	public static function save( Actor $actor, array $input ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null );
		if ( $denied ) {
			return $denied;
		}
		$amounts = array();
		foreach ( array( 'max_run_usd', 'max_episode_usd', 'max_day_usd' ) as $key ) {
			$value = str_replace( ',', '.', trim( NewsroomGuard::text( $input[ $key ] ?? '' ) ) );
			if ( ! is_numeric( $value ) || (float) $value < 0 || ! is_finite( (float) $value ) ) {
				return NewsroomGuard::invalid( array( __( 'The limits are numbers of 0 or more.', 'autonewshost' ) ) );
			}
			$amounts[ $key ] = (float) $value;
		}
		$enabled    = ! empty( $input['enabled'] );
		$connection = sanitize_key( NewsroomGuard::text( $input['connection'] ?? '' ) );
		$model      = trim( NewsroomGuard::text( $input['model'] ?? '' ) );
		if ( '' !== $model && ! preg_match( '/^gpt-[a-z0-9.-]+$/D', $model ) ) {
			return NewsroomGuard::invalid( array( __( 'This is not the name of a GPT model.', 'autonewshost' ) ) );
		}
		if ( $enabled && empty( $input['privacy'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Confirm the data protection note to switch the service on.', 'autonewshost' ) ) );
		}
		if ( $enabled && ( '' === $connection || $amounts['max_run_usd'] < OpenAiConfig::MIN_RUN_USD || $amounts['max_run_usd'] > $amounts['max_episode_usd'] || $amounts['max_run_usd'] > $amounts['max_day_usd'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a connection. One run costs at least 0.40 US dollars, because of the container, and at most the limits per episode and per day.', 'autonewshost' ) ) );
		}
		OpenAiConfig::save( $enabled, $connection, $model, $amounts['max_run_usd'] );
		update_option(
			Limits::OPTION,
			array(
				'max_episode_usd' => $amounts['max_episode_usd'],
				'max_day_usd'     => $amounts['max_day_usd'],
			),
			false
		);
		NewsroomGuard::log( $actor, 'sandbox_service', 0, 'updated' );
		return true;
	}

	/**
	 * Prints the section.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, null ) ) {
			return;
		}
		$notice = NewsroomNotice::take();
		if ( $notice ) {
			$text = $notice['errors'] ? implode( ' ', $notice['errors'] ) : __( 'Saved.', 'autonewshost' );
			echo '<div class="notice notice-' . ( $notice['errors'] ? 'error' : 'success' ) . '"><p>' . esc_html( $text ) . '</p></div>';
		}
		$config = OpenAiConfig::all();
		$limits = Limits::all();
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Data protection: when the sandbox is on, the spoken text, the names, pictures, videos and sound of a show are sent to OpenAI in the United States, which builds the video there. The plugin deletes the session and its files afterwards. Check the terms of OpenAI and your contract for processing data before you switch it on. The AI disclosure is always put into the video.', 'autonewshost' ) . '</p></div>';
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Untried: this way has not yet run with a real OpenAI account. Watch the first video and its costs.', 'autonewshost' ) . '</p></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="anh-sbo-connection">' . esc_html__( 'OpenAI connection', 'autonewshost' ) . '</label></th><td><select id="anh-sbo-connection" name="connection"><option value="">–</option>';
		foreach ( OpenAiConfig::connections() as $c ) {
			echo '<option value="' . esc_attr( $c->id ) . '"' . selected( $config['connection'], $c->id, false ) . '>' . esc_html( $c->label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Its key is used and its daily limit applies as well.', 'autonewshost' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="anh-sbo-model">' . esc_html__( 'Model', 'autonewshost' ) . '</label></th><td><input type="text" id="anh-sbo-model" name="model" class="regular-text" value="' . esc_attr( $config['model'] ) . '">';
		echo '<p class="description">' . esc_html__( 'It only runs the render command, so a small model is enough.', 'autonewshost' ) . '</p></td></tr>';
		$fields = array(
			'max_run_usd'     => array( __( 'Most one run may cost (US dollars)', 'autonewshost' ), $config['max_run_usd'] ),
			'max_episode_usd' => array( __( 'Limit per episode (US dollars, all sandboxes)', 'autonewshost' ), $limits['max_episode_usd'] ),
			'max_day_usd'     => array( __( 'Limit per day (US dollars, all sandboxes)', 'autonewshost' ), $limits['max_day_usd'] ),
		);
		foreach ( $fields as $name => list( $label, $value ) ) {
			echo '<tr><th scope="row"><label for="anh-sbo-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" inputmode="decimal" id="anh-sbo-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"></td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Use the sandbox', 'autonewshost' ) . '</th><td>';
		echo '<label><input type="checkbox" name="privacy" value="1"' . checked( $config['enabled'], true, false ) . '> ' . esc_html__( 'I have read the data protection note.', 'autonewshost' ) . '</label><br>';
		echo '<label><input type="checkbox" name="enabled" value="1"' . checked( $config['enabled'], true, false ) . '> ' . esc_html__( 'Render videos in the OpenAI sandbox', 'autonewshost' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'If this server has no FFmpeg, this sandbox also cuts the videos of the avatar service and puts the AI disclosure into them, for episodes and test videos. This is still untested. The clips, the pictures and the sound then go to the provider of the sandbox as well.', 'autonewshost' ) . '</p></td></tr>';
		echo '</table>';
		submit_button( __( 'Save', 'autonewshost' ) );
		echo '</form>';
		PrepForm::render( self::ID, (bool) $config['enabled'], ( new EpisodeTask() )->ready() );
	}
}
