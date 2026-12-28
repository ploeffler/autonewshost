<?php
/**
 * Admin page "Avatars".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Admin\NewsroomForm;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * The external service (who may manage settings) and the appearance of each presenter
 * (who may manage staff of the newsroom).
 */
final class Page {

	public const SLUG    = 'autonewshost-avatars';
	public const SERVICE = 'anh_avatar_service';
	public const LOOK    = 'anh_avatar_look';

	/**
	 * Adds the page to the menu.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ self::SLUG ] = array(
			'title'      => __( 'Avatars', 'autonewshost' ),
			'capability' => Capabilities::VIEW,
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
		$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked by the methods.
		$result = self::LOOK === $action ? self::save_look( $actor, $id, $input ) : self::save_service( $actor, $input );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array() );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Saves the settings of the service.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input enabled, driver, key, remove_key, max_day_usd, usd_per_minute, privacy.
	 *                                   Without "driver", provider and key stay as they are.
	 * @return true|\WP_Error
	 */
	public static function save_service( Actor $actor, array $input ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null );
		if ( $denied ) {
			return $denied;
		}
		$amounts = array();
		foreach ( array( 'max_day_usd', 'usd_per_minute' ) as $field ) {
			$value = str_replace( ',', '.', trim( NewsroomGuard::text( $input[ $field ] ?? '' ) ) );
			$value = '' === $value ? '0' : $value;
			if ( ! is_numeric( $value ) || (float) $value < 0 || ! is_finite( (float) $value ) ) {
				return NewsroomGuard::invalid( array( __( 'Limit and price are numbers of 0 or more.', 'autonewshost' ) ) );
			}
			$amounts[] = (float) $value;
		}
		$enabled = ! empty( $input['enabled'] );
		$own     = isset( $input['driver'] );
		$driver  = $own ? sanitize_key( NewsroomGuard::text( $input['driver'] ) ) : Config::provider();
		if ( $enabled && empty( $input['privacy'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Confirm the data protection note to switch the service on.', 'autonewshost' ) ) );
		}
		if ( $enabled && ( ! isset( Config::drivers()[ $driver ] ) || $amounts[0] <= 0 || $amounts[1] <= 0 ) ) {
			return NewsroomGuard::invalid( array( __( 'The service needs a driver, a daily limit and a price per minute.', 'autonewshost' ) ) );
		}
		if ( ! $own ) {
			Config::save_use( $enabled, $driver, $amounts[0], $amounts[1] );
		} elseif ( ! Config::save( $enabled, $driver, trim( NewsroomGuard::text( $input['key'] ?? '' ) ), $amounts[0], $amounts[1], ! empty( $input['remove_key'] ) ) ) {
			return NewsroomGuard::invalid( array( __( 'This server cannot encrypt the key.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'avatar_service', 0, 'updated' );
		return true;
	}

	/**
	 * Saves the appearance of a presenter.
	 *
	 * @param Actor               $actor Who acts.
	 * @param int                 $id    Staff id.
	 * @param array<string,mixed> $input look, mouth[x|y|width|height].
	 * @return true|\WP_Error
	 */
	public static function save_look( Actor $actor, int $id, array $input ) {
		$member = Repository::member( $id );
		if ( ! $member || Roles::PRESENTER !== $member->role ) {
			return NewsroomGuard::invalid( array( __( 'This presenter does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $member->newsroom_id );
		if ( $denied ) {
			return $denied;
		}
		$mouth = is_array( $input['mouth'] ?? null ) ? $input['mouth'] : array();
		if ( ! Looks::save( $id, NewsroomGuard::text( $input['look'] ?? '' ), $mouth ) ) {
			return NewsroomGuard::invalid( array( __( 'The mouth is given as shares of the picture between 0 and 1: width below 0.5, height below 0.2.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'staff', $id, 'avatar_updated' );
		return true;
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::VIEW, null ) ) {
			return;
		}
		NewsroomForm::start( __( 'Avatars', 'autonewshost' ) );
		if ( Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, null ) ) {
			self::service();
		}
		echo '<h2>' . esc_html__( 'Appearance in videos', 'autonewshost' ) . '</h2>';
		echo '<p>' . esc_html__( 'A figure or an own picture moves its mouth with the speech. This applies to videos of the render scripts (OpenHands). An own picture is the first picture of the presenter; give the centre and size of the mouth as shares of the picture.', 'autonewshost' ) . '</p>';
		foreach ( NewsroomGuard::newsrooms() as $id => $newsroom ) {
			if ( ! $newsroom['active'] || ! Matrix::allowed( $actor, Capabilities::MANAGE_STAFF, $id ) ) {
				continue;
			}
			echo '<h3>' . esc_html( $newsroom['name'] ) . '</h3>';
			foreach ( Repository::staff( $id, Roles::PRESENTER, false ) as $member ) {
				self::look( $member->id, $member->name );
			}
		}
		NewsroomForm::end();
	}

	/**
	 * Form of the service.
	 */
	private static function service(): void {
		$config  = Config::all();
		$drivers = Config::drivers();
		echo '<h2>' . esc_html__( 'External avatar service', 'autonewshost' ) . '</h2>';
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Data protection: when the service is on, the whole spoken text, the title of the show, the name and voice of the virtual presenter and, if set, their picture are sent to the chosen provider. Check its terms and your contract for processing data before you switch it on. The AI disclosure is always put into the video.', 'autonewshost' ) . '</p></div>';
		if ( ! $drivers ) {
			echo '<p>' . esc_html__( 'No driver of an avatar service is installed. Autonewshost brings none; an extension can add one.', 'autonewshost' ) . '</p>';
			return;
		}
		self::form( self::SERVICE, 0 );
		echo '<table class="form-table" role="presentation">';
		if ( Services::central( Services::AVATAR ) ) {
			$provider = $drivers[ Config::provider() ] ?? null;
			echo '<tr><th scope="row">' . esc_html__( 'Provider and key', 'autonewshost' ) . '</th><td><p>'
				. esc_html( $provider ? $provider->label() : __( 'No provider is chosen.', 'autonewshost' ) ) . ' ';
			Services::hint();
			echo '</p>';
			self::privacy_links( $drivers );
			if ( $config['enabled'] && Config::provider() !== $config['driver'] ) {
				echo '<p class="description">' . esc_html__( 'The provider has changed. Nothing is ordered until you confirm the data protection note and save.', 'autonewshost' ) . '</p>';
				$config['enabled'] = false;
			}
			echo '</td></tr>';
		} else {
			self::provider_fields( $drivers, (string) $config['driver'] );
		}
		echo '<tr><th scope="row"><label for="anh-av-limit">' . esc_html__( 'Daily limit (US dollars)', 'autonewshost' ) . '</label></th><td><input type="text" inputmode="decimal" id="anh-av-limit" name="max_day_usd" value="' . esc_attr( (string) $config['max_day_usd'] ) . '">';
		echo '<p class="description">' . esc_html__( 'Without a limit above 0 nothing is ordered. The daily limit of each show applies as well.', 'autonewshost' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="anh-av-price">' . esc_html__( 'Price per minute of video (US dollars)', 'autonewshost' ) . '</label></th><td><input type="text" inputmode="decimal" id="anh-av-price" name="usd_per_minute" value="' . esc_attr( (string) $config['usd_per_minute'] ) . '">';
		echo '<p class="description">' . esc_html__( 'From the price list of the provider. The costs are estimated with it from the length of the text.', 'autonewshost' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Use the service', 'autonewshost' ) . '</th><td>';
		echo '<label><input type="checkbox" name="privacy" value="1"' . checked( $config['enabled'], true, false ) . '> ' . esc_html__( 'I have read the data protection note.', 'autonewshost' ) . '</label><br>';
		echo '<label><input type="checkbox" name="enabled" value="1"' . checked( $config['enabled'], true, false ) . '> ' . esc_html__( 'Order videos from this service', 'autonewshost' ) . '</label></td></tr>';
		echo '</table>';
		submit_button( __( 'Save service', 'autonewshost' ) );
		echo '</form>';
	}

	/**
	 * Fields for provider and key, while the page "Connections" does not exist.
	 *
	 * @param array<string,Driver> $drivers Drivers.
	 * @param string               $chosen  Stored driver id.
	 */
	private static function provider_fields( array $drivers, string $chosen ): void {
		echo '<tr><th scope="row"><label for="anh-av-driver">' . esc_html__( 'Provider', 'autonewshost' ) . '</label></th><td><select id="anh-av-driver" name="driver">';
		foreach ( $drivers as $id => $driver ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $chosen, $id, false ) . '>' . esc_html( $driver->label() ) . '</option>';
		}
		echo '</select>';
		self::privacy_links( $drivers );
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="anh-av-key">' . esc_html__( 'Key', 'autonewshost' ) . '</label></th><td><input type="password" id="anh-av-key" name="key" class="regular-text" autocomplete="off">';
		echo '<p class="description">' . esc_html( '' !== Config::key() ? __( 'A key is stored. Leave empty to keep it.', 'autonewshost' ) : __( 'No key is stored.', 'autonewshost' ) ) . '</p>';
		echo '<label><input type="checkbox" name="remove_key" value="1"> ' . esc_html__( 'Remove the key', 'autonewshost' ) . '</label></td></tr>';
	}

	/**
	 * Privacy policies of the providers.
	 *
	 * @param array<string,Driver> $drivers Drivers.
	 */
	private static function privacy_links( array $drivers ): void {
		foreach ( $drivers as $driver ) {
			echo '<p class="description">' . esc_html( $driver->label() ) . ': <a href="' . esc_url( $driver->privacy_url() ) . '" rel="noopener noreferrer" target="_blank">' . esc_html__( 'Privacy policy', 'autonewshost' ) . '</a></p>';
		}
	}

	/**
	 * Form of one presenter.
	 *
	 * @param int    $id   Staff id.
	 * @param string $name Name.
	 */
	private static function look( int $id, string $name ): void {
		$choice  = Looks::get( $id );
		$options = array( '' => __( 'No avatar (still picture)', 'autonewshost' ) );
		foreach ( Looks::FIGURES as $figure ) {
			/* translators: %s: name of a figure. */
			$options[ $figure ] = sprintf( __( 'Figure "%s"', 'autonewshost' ), ucfirst( $figure ) );
		}
		$options[ Looks::PICTURE ] = __( 'Own picture', 'autonewshost' );

		self::form( self::LOOK, $id );
		echo '<p><label><strong>' . esc_html( $name ) . '</strong> <select name="look">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $choice['look'], (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> ';
		$fields = array(
			'x'      => __( 'Mouth from left', 'autonewshost' ),
			'y'      => __( 'Mouth from top', 'autonewshost' ),
			'width'  => __( 'Mouth width', 'autonewshost' ),
			'height' => __( 'Mouth height', 'autonewshost' ),
		);
		foreach ( $fields as $key => $label ) {
			echo '<label>' . esc_html( $label ) . ' <input type="text" inputmode="decimal" size="4" name="mouth[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $choice['mouth'][ $key ] ) . '"></label> ';
		}
		submit_button( __( 'Save', 'autonewshost' ), 'secondary small', 'submit', false );
		echo '</p></form>';
	}

	/**
	 * Opens a form with action, id and nonce.
	 *
	 * @param string $action Action.
	 * @param int    $id     Object id.
	 */
	private static function form( string $action, int $id ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="id" value="' . (int) $id . '">';
		wp_nonce_field( $action . '_' . $id );
	}
}
