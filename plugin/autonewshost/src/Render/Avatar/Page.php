<?php
/**
 * Admin page "Avatars".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Sandbox\Editor;
use Autonewshost\Render\Local\Process;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * Use and limit of the external service. The appearance of each presenter is set in the workspace.
 */
final class Page {

	public const SERVICE = 'anh_avatar_service';

	/**
	 * Takes a form, checks nonce and rights, and redirects back with the result.
	 */
	public static function handle(): void {
		check_admin_referer( self::SERVICE );
		$actor = Actor::current();
		if ( ! $actor ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked by the methods.
		$result = self::save_service( $actor, $input );
		if ( is_wp_error( $result ) && NewsroomGuard::FORBIDDEN === $result->get_error_code() ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		NewsroomNotice::keep( is_wp_error( $result ) ? array( $result->get_error_message() ) : array() );
		wp_safe_redirect( Backend::url( Backend::CONNECTIONS, 'avatar-service' ) );
		exit;
	}

	/**
	 * Saves the settings of the service.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input enabled, driver, key, remove_key, max_day_usd, usd_per_minute, privacy;
	 *                                   for a SoundDriver model, sizes, prices, usd_per_1000, voices, voice_settings and quality; reserve_usd
	 *                                   (stays if it is left out).
	 *                                   Without "driver", provider and key stay as they are.
	 * @return true|\WP_Error
	 */
	public static function save_service( Actor $actor, array $input ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null );
		if ( $denied ) {
			return $denied;
		}
		$enabled = ! empty( $input['enabled'] );
		$own     = isset( $input['driver'] );
		$driver  = $own ? sanitize_key( NewsroomGuard::text( $input['driver'] ) ) : Config::provider();
		$chosen  = Config::drivers()[ $driver ] ?? null;
		$sound   = $chosen instanceof SoundDriver ? self::sound_input( $chosen, $input ) : array();
		$limit   = self::amount( $input['max_day_usd'] ?? '' );
		$price   = self::amount( $input['usd_per_minute'] ?? '' );
		if ( is_wp_error( $sound ) ) {
			return $sound;
		}
		if ( null === $limit || null === $price || null === $sound ) {
			return NewsroomGuard::invalid( array( __( 'Limit and price are numbers of 0 or more.', 'autonewshost' ) ) );
		}
		$reserve = self::amount( $input['reserve_usd'] ?? Config::all()['reserve_usd'] );
		if ( null === $reserve || ( isset( $input['reserve_usd'] ) && $reserve > $limit ) ) {
			return NewsroomGuard::invalid( array( __( 'The amount for breaking news is a number of 0 or more and at most the daily limit.', 'autonewshost' ) ) );
		}
		$sound  += array( 'reserve_usd' => $reserve );
		$quality = isset( $sound['model'] ) && is_array( $input['quality'] ?? null ) ? Quality::read( $input['quality'] ) : array();
		if ( null === $quality ) {
			return NewsroomGuard::invalid( array( __( 'A limit of the clip check is not usable. Percentages are between 1 and 100, all others above 0.', 'autonewshost' ) ) );
		}
		$sound += array_filter( compact( 'quality' ) );
		if ( $enabled && empty( $input['privacy'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Confirm the data protection note to switch the service on.', 'autonewshost' ) ) );
		}
		if ( $enabled && $chosen instanceof SoundDriver ) {
			if ( ! isset( $sound['model'] ) ) {
				return NewsroomGuard::invalid( array( __( 'Save the provider first. After that this page shows its models, prices and voices.', 'autonewshost' ) ) );
			}
			$chosen_size = ( $sound['sizes'] ?? array() )[ $sound['model'] ] ?? '';
			$first       = (string) array_key_first( $chosen->models()[ $sound['model'] ]['sizes'] ?? array() );
			$price       = $sound['prices'][ Config::price_key( $sound['model'], $first === $chosen_size ? '' : $chosen_size ) ] ?? 0.0;
		}
		if ( $enabled && ( ! $chosen || $limit <= 0 || $price <= 0 ) ) {
			return NewsroomGuard::invalid( array( __( 'The service needs a driver, a daily limit and a price per minute.', 'autonewshost' ) ) );
		}
		if ( ! $own ) {
			Config::save_use( $enabled, $driver, $limit, $price, $sound );
		} elseif ( ! Config::save( $enabled, $driver, trim( NewsroomGuard::text( $input['key'] ?? '' ) ), $limit, $price, ! empty( $input['remove_key'] ), $sound ) ) {
			return NewsroomGuard::invalid( array( __( 'This server cannot encrypt the key.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'avatar_service', 0, 'updated' );
		return true;
	}

	/**
	 * An amount of money, null if it is none.
	 *
	 * @param mixed $value Input.
	 */
	private static function amount( mixed $value ): ?float {
		$value = str_replace( ',', '.', trim( NewsroomGuard::text( $value ) ) );
		$value = '' === $value ? '0' : $value;
		return is_numeric( $value ) && (float) $value >= 0 && is_finite( (float) $value ) ? (float) $value : null;
	}

	/**
	 * Model, prices and voices for Config::save_use(). Unknown models and voices are dropped.
	 *
	 * @param SoundDriver         $driver Service.
	 * @param array<string,mixed> $input  Input.
	 * @return array<string,mixed>|\WP_Error|null Empty if the form did not have these fields, null if a price is no
	 *                                            number, an error if a setting of a voice is not allowed.
	 */
	private static function sound_input( SoundDriver $driver, array $input ): array|\WP_Error|null {
		$model = NewsroomGuard::text( $input['model'] ?? '' );
		if ( ! isset( $driver->models()[ $model ] ) ) {
			return array();
		}
		$given  = is_array( $input['prices'] ?? null ) ? $input['prices'] : array();
		$wanted = is_array( $input['sizes'] ?? null ) ? $input['sizes'] : array();
		$sizes  = Config::all()['sizes'];
		$prices = array();
		foreach ( $driver->models() as $id => $entry ) {
			foreach ( self::keys( $id, $entry ) as $key ) {
				$prices[ $key ] = self::amount( $given[ $key ] ?? '' );
			}
			$size = NewsroomGuard::text( $wanted[ $id ] ?? '' );
			if ( isset( $entry['sizes'][ $size ] ) ) {
				$sizes[ $id ] = $size;
			}
		}
		$speech = self::amount( $input['usd_per_1000'] ?? '' );
		if ( null === $speech || in_array( null, $prices, true ) ) {
			return null;
		}
		$voices = array();
		foreach ( is_array( $input['voices'] ?? null ) ? $input['voices'] : array() as $id => $voice ) {
			$voice = NewsroomGuard::text( $voice );
			if ( (int) $id > 0 && isset( $driver->speech()['voices'][ $voice ] ) ) {
				$voices[ (int) $id ] = $voice;
			}
		}
		$settings = Config::all()['voice_settings'];
		foreach ( is_array( $input['voice_settings'] ?? null ) ? $input['voice_settings'] : array() as $id => $given ) {
			if ( (int) $id <= 0 || ! is_array( $given ) ) {
				continue;
			}
			$settings[ (int) $id ] = PersonVoice::read( $driver, (int) $id, $given );
			if ( null === $settings[ (int) $id ] ) {
				return NewsroomGuard::invalid( array( PersonVoice::refusal( $driver ) ) );
			}
		}
		return array(
			'model'          => $model,
			'sizes'          => $sizes,
			'prices'         => $prices,
			'usd_per_1000'   => $speech,
			'voices'         => $voices,
			'voice_settings' => array_filter( $settings ),
		);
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
		// Without a mouth the stored one stays.
		$mouth = isset( $input['mouth'] ) ? (array) $input['mouth'] : null;
		if ( ! Looks::save( $id, NewsroomGuard::text( $input['look'] ?? '' ), $mouth ) ) {
			return NewsroomGuard::invalid( array( __( 'The mouth is given as shares of the picture between 0 and 1: width below 0.5, height below 0.2.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'staff', $id, 'avatar_updated' );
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
		self::service();
	}

	/**
	 * Form of the service.
	 */
	private static function service(): void {
		$config  = Config::all();
		$drivers = Config::drivers();
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Data protection: when the service is on, the whole spoken text, the title of the show, the name and voice of the virtual presenter and, if set, their picture are sent to the chosen provider. fal.ai gets the spoken text or a sound file made from it, the picture of the presenter and a description of the movements; it passes them to the company behind the chosen model. Anyone who knows the address of an uploaded file can open it until fal deletes it after a day. Check its terms and your contract for processing data before you switch it on. The AI disclosure is always put into the video.', 'autonewshost' ) . '</p></div>';
		if ( Editor::driver( new Host() ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'FFmpeg is missing on this server, so a sandbox cuts the videos and puts the AI disclosure into them. This way is still untested.', 'autonewshost' ) . '</p></div>';
		}
		if ( ! $drivers ) {
			echo '<p>' . esc_html__( 'No driver of an avatar service is installed.', 'autonewshost' ) . '</p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::SERVICE ) . '">';
		wp_nonce_field( self::SERVICE );
		echo '<table class="form-table" role="presentation">';
		$central  = Services::central( Services::AVATAR );
		$provider = $drivers[ $central ? Config::provider() : (string) $config['driver'] ] ?? null;
		if ( $central ) {
			echo '<tr><th scope="row">' . esc_html__( 'Provider and key', 'autonewshost' ) . '</th><td><p>'
				. esc_html( $provider ? $provider->label() : __( 'No provider is chosen.', 'autonewshost' ) ) . ' ';
			Services::hint();
			echo '</p>';
			self::key_source( Config::provider() );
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
		echo '<tr><th scope="row"><label for="anh-av-reserve">' . esc_html__( 'Held back for breaking news (US dollars)', 'autonewshost' ) . '</label></th><td><input type="text" inputmode="decimal" id="anh-av-reserve" name="reserve_usd" value="' . esc_attr( (string) $config['reserve_usd'] ) . '">';
		echo '<p class="description">' . esc_html__( 'This part of the daily limit can only be used by breaking news shows that stay ready. The daily limit itself does not rise. 0 holds nothing back.', 'autonewshost' ) . '</p></td></tr>';
		if ( $provider instanceof SoundDriver ) {
			self::sound_fields( $provider, $config );
		} else {
			echo '<tr><th scope="row"><label for="anh-av-price">' . esc_html__( 'Price per minute of video (US dollars)', 'autonewshost' ) . '</label></th><td><input type="text" inputmode="decimal" id="anh-av-price" name="usd_per_minute" value="' . esc_attr( (string) $config['usd_per_minute'] ) . '">';
			echo '<p class="description">' . esc_html__( 'From the price list of the provider. The costs are estimated with it from the length of the text.', 'autonewshost' ) . '</p></td></tr>';
		}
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
		$stored = '' !== ( Services::settings( Services::AVATAR )['key'] ?? '' );
		echo '<p class="description">' . esc_html( $stored ? __( 'A key is stored. Leave empty to keep it.', 'autonewshost' ) : __( 'No key is stored.', 'autonewshost' ) ) . '</p>';
		self::key_source( $chosen );
		echo '<label><input type="checkbox" name="remove_key" value="1"> ' . esc_html__( 'Remove the key', 'autonewshost' ) . '</label></td></tr>';
	}

	/**
	 * Says which key is used for fal.ai.
	 *
	 * @param string $provider Driver id.
	 */
	private static function key_source( string $provider ): void {
		if ( FalDriver::ID !== $provider ) {
			return;
		}
		$borrowed = Config::borrowed();
		if ( $borrowed ) {
			/* translators: %s: name of a connection. */
			$text = sprintf( __( 'The avatar service has no key of its own. The key of the connection “%s” is used, and its limit applies as well.', 'autonewshost' ), $borrowed->label );
		} elseif ( '' !== ( Services::settings( Services::AVATAR )['key'] ?? '' ) ) {
			$text = __( 'The key of the avatar service is used.', 'autonewshost' );
		} else {
			$text = __( 'There is no key, neither here nor in a fal connection that is switched on. Nothing is ordered.', 'autonewshost' );
		}
		echo '<p class="description">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Fields for model, prices and voices.
	 *
	 * @param SoundDriver         $driver Service.
	 * @param array<string,mixed> $config Config::all().
	 */
	private static function sound_fields( SoundDriver $driver, array $config ): void {
		$models = $driver->models();
		$speech = $driver->speech();
		$date   = wp_date( (string) get_option( 'date_format' ), (int) strtotime( $driver->prices_from() . ' 12:00 UTC' ) );
		$chosen = isset( $models[ $config['model'] ] ) ? $config['model'] : array_key_first( $models );
		echo '<tr><th scope="row"><label for="anh-av-model">' . esc_html__( 'Model', 'autonewshost' ) . '</label></th><td><select id="anh-av-model" name="model">';
		foreach ( $models as $id => $model ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $chosen, $id, false ) . '>' . esc_html( self::model_name( $model ) ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'If an episode is longer than the model allows, or its presenter does not appear with their own picture, nothing is ordered and the next way of making videos takes over.', 'autonewshost' ) . '</p>';
		if ( array_filter( array_column( $models, 'untested' ) ) ) {
			echo '<p class="description">' . esc_html__( 'A model marked “untested” has never been ordered with this plugin: whether lips, German speech and face are good enough is open. Watch a test video first. It is a general video model; long texts are cut into more clips.', 'autonewshost' ) . '</p>';
		}
		echo '</td></tr>';
		self::size_fields( $models );
		echo '<tr><th scope="row">' . esc_html__( 'Price per minute of video (US dollars)', 'autonewshost' ) . '</th><td>';
		$number = 0;
		foreach ( $models as $id => $model ) {
			foreach ( self::keys( $id, $model ) as $size => $key ) {
				$field = 'anh-av-price-' . ( ++$number );
				$list  = (float) ( $model['sizes'][ $size ]['usd_per_minute'] ?? $model['usd_per_minute'] );
				$label = self::model_name( $model ) . ( isset( $model['sizes'] ) ? ', ' . $model['sizes'][ $size ]['label'] : '' );
				echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label><br><input type="text" inputmode="decimal" id="' . esc_attr( $field ) . '" name="prices[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) ( $config['prices'][ $key ] ?? $list ) ) . '"></p><p class="description">';
				/* translators: 1: price in US dollars, 2: date. */
				echo esc_html( sprintf( __( 'List price: %1$s per minute, as of %2$s.', 'autonewshost' ), number_format_i18n( $list, 2 ), $date ) ) . ' ';
				/* translators: %d: number of seconds. */
				echo esc_html( sprintf( $model['max_known'] ? __( 'At most %d seconds.', 'autonewshost' ) : __( 'At most %d seconds (a careful value; the provider names no limit).', 'autonewshost' ), $model['max_seconds'] ) ) . '</p>';
			}
		}
		echo '<p class="description">' . esc_html__( 'Prices can change at any time. Compare them with the price list of the provider: the costs are calculated from these values and the length of the sound before anything is ordered.', 'autonewshost' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="anh-av-speech">' . esc_html__( 'Price of 1000 spoken characters (US dollars)', 'autonewshost' ) . '</label></th><td><input type="text" inputmode="decimal" id="anh-av-speech" name="usd_per_1000" value="' . esc_attr( (string) ( $config['prices'] ? $config['usd_per_1000'] : $speech['usd_per_1000'] ) ) . '"><p class="description">';
		/* translators: 1: price in US dollars, 2: date. */
		echo esc_html( sprintf( __( 'List price: %1$s, as of %2$s. Only counts when the service speaks.', 'autonewshost' ), number_format_i18n( $speech['usd_per_1000'], 2 ), $date ) ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Voices of the service', 'autonewshost' ) . '</th><td><p class="description">';
		$process = new Process();
		$server  = PersonVoice::server_speaks( new Host( $process ), $process );
		echo esc_html( $server ? __( 'Whoever has a voice of the service speaks with it, in all videos and audio versions, and every text is paid. This server (Piper) stands in if the service cannot.', 'autonewshost' ) : __( 'This server cannot speak by itself (Piper is missing). Nothing is ordered for presenters without a voice.', 'autonewshost' ) ) . '</p>';
		self::voice_notes( $driver );
		foreach ( Repository::all() as $newsroom ) {
			foreach ( Repository::staff( $newsroom->id, Roles::PRESENTER ) as $member ) {
				$field = 'anh-av-voice-' . $member->id;
				echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html( $member->name . ' (' . $newsroom->name . ')' ) . '</label><br><select id="' . esc_attr( $field ) . '" name="voices[' . esc_attr( (string) $member->id ) . ']"><option value="">' . esc_html__( 'No voice', 'autonewshost' ) . '</option>';
				foreach ( $speech['voices'] as $voice => $name ) {
					echo '<option value="' . esc_attr( $voice ) . '"' . selected( $config['voices'][ $member->id ] ?? '', $voice, false ) . '>' . esc_html( $name ) . '</option>';
				}
				echo '</select></p>';
				self::voice_fields( $driver, $member->id, $member->name, $server );
			}
		}
		echo '</td></tr>';
		self::quality_fields();
	}

	/**
	 * Name of a model for the form.
	 *
	 * @param array<string,mixed> $model Entry of SoundDriver::models().
	 */
	private static function model_name( array $model ): string {
		/* translators: %s: name of a model. */
		return empty( $model['untested'] ) ? $model['label'] : sprintf( __( '%s (untested)', 'autonewshost' ), $model['label'] );
	}

	/**
	 * Names of the prices of a model, by size.
	 *
	 * @param string              $id    Model.
	 * @param array<string,mixed> $model Entry of SoundDriver::models().
	 * @return array<string,string> Size id => key in `prices`; one entry with an empty id for a model without sizes.
	 */
	private static function keys( string $id, array $model ): array {
		$keys  = array();
		$first = (string) array_key_first( $model['sizes'] ?? array() );
		foreach ( array_keys( $model['sizes'] ?? array( '' => array() ) ) as $size ) {
			$keys[ $size ] = Config::price_key( $id, (string) $size === $first ? '' : (string) $size );
		}
		return $keys;
	}

	/**
	 * Picture size of each model: a choice if it has several, else a text.
	 *
	 * @param array<string,array<string,mixed>> $models SoundDriver::models().
	 */
	private static function size_fields( array $models ): void {
		echo '<tr><th scope="row">' . esc_html__( 'Picture size', 'autonewshost' ) . '</th><td>';
		$number = 0;
		foreach ( $models as $id => $model ) {
			$sizes = $model['sizes'] ?? array();
			$name  = self::model_name( $model );
			if ( count( $sizes ) > 1 ) {
				$field  = 'anh-av-size-' . ( ++$number );
				$stored = Config::size( $id );
				echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html( $name ) . '</label><br><select id="' . esc_attr( $field ) . '" name="sizes[' . esc_attr( $id ) . ']">';
				foreach ( $sizes as $size => $entry ) {
					/* translators: 1: picture size, 2: price in US dollars. */
					$text = sprintf( __( '%1$s, list price %2$s per minute', 'autonewshost' ), $entry['label'], number_format_i18n( $entry['usd_per_minute'], 2 ) );
					echo '<option value="' . esc_attr( $size ) . '"' . selected( '' === $stored ? (string) array_key_first( $sizes ) : $stored, $size, false ) . '>' . esc_html( $text ) . '</option>';
				}
				echo '</select></p>';
			} elseif ( $sizes ) {
				/* translators: 1: name of a model, 2: picture size. */
				echo '<p>' . esc_html( sprintf( __( '%1$s: %2$s, smaller is not possible.', 'autonewshost' ), $name, reset( $sizes )['label'] ) ) . '</p>';
			} else {
				/* translators: %s: name of a model. */
				echo '<p>' . esc_html( sprintf( __( '%s: the size cannot be chosen.', 'autonewshost' ), $name ) ) . '</p>';
			}
		}
		echo '<p class="description">' . esc_html__( 'A smaller size is cheaper only if its price is lower. The finished video is at least 720 pixels on its shorter side, so that writing stays readable.', 'autonewshost' ) . '</p></td></tr>';
	}

	/**
	 * What the settings of a voice mean, and that the service costs money.
	 *
	 * @param SoundDriver $driver Service.
	 */
	private static function voice_notes( SoundDriver $driver ): void {
		if ( $driver instanceof Expressive ) {
			$limits = $driver->voice_limits();
			/* translators: 1: lowest speed, 2: highest speed, 3: lowest pitch, 4: highest pitch. */
			$text = sprintf( __( 'Speed %1$s to %2$s, 1 is normal; slower speech makes videos longer and more expensive. Pitch %3$d to %4$d, 0 is normal. Speed, pitch and mood only change the voice of the service, not Piper.', 'autonewshost' ), number_format_i18n( $limits['speed'][0], 1 ), number_format_i18n( $limits['speed'][1], 1 ), $limits['pitch'][0], $limits['pitch'][1] );
			echo '<p class="description">' . esc_html( $text ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'Every text spoken by the service costs the price above, in addition to the video. ElevenLabs voices have no speed, pitch or mood.', 'autonewshost' ) . '</p>';
	}

	/**
	 * Settings of the voice of a person and who speaks now.
	 *
	 * @param SoundDriver $driver Service.
	 * @param int         $id     Staff id.
	 * @param string      $name   Name of the person.
	 * @param bool        $server Whether this server can speak.
	 */
	private static function voice_fields( SoundDriver $driver, int $id, string $name, bool $server ): void {
		$voice = PersonVoice::of( $id );
		$field = 'anh-av-voice-' . $id;
		$input = 'voice_settings[' . $id . ']';
		if ( $driver instanceof Expressive ) {
			$voice  = PersonVoice::for_order( $id, $driver ) + PersonVoice::DEFAULTS + $voice;
			$limits = $driver->voice_limits();
			$moods  = array(
				'neutral'   => __( 'Neutral', 'autonewshost' ),
				'happy'     => __( 'Happy', 'autonewshost' ),
				'sad'       => __( 'Sad', 'autonewshost' ),
				'angry'     => __( 'Angry', 'autonewshost' ),
				'fearful'   => __( 'Fearful', 'autonewshost' ),
				'disgusted' => __( 'Disgusted', 'autonewshost' ),
				'surprised' => __( 'Surprised', 'autonewshost' ),
			);
			echo '<p role="group" aria-label="' . esc_attr( $name ) . '"><label for="' . esc_attr( $field . '-speed' ) . '">' . esc_html__( 'Speed', 'autonewshost' ) . '</label> <input type="text" inputmode="decimal" class="small-text" id="' . esc_attr( $field . '-speed' ) . '" name="' . esc_attr( $input . '[speed]' ) . '" value="' . esc_attr( (string) $voice['speed'] ) . '"> ';
			echo '<label for="' . esc_attr( $field . '-pitch' ) . '">' . esc_html__( 'Pitch', 'autonewshost' ) . '</label> <input type="number" step="1" min="' . esc_attr( (string) $limits['pitch'][0] ) . '" max="' . esc_attr( (string) $limits['pitch'][1] ) . '" class="small-text" id="' . esc_attr( $field . '-pitch' ) . '" name="' . esc_attr( $input . '[pitch]' ) . '" value="' . esc_attr( (string) $voice['pitch'] ) . '"> ';
			echo '<label for="' . esc_attr( $field . '-emotion' ) . '">' . esc_html__( 'Mood', 'autonewshost' ) . '</label> <select id="' . esc_attr( $field . '-emotion' ) . '" name="' . esc_attr( $input . '[emotion]' ) . '">';
			foreach ( $limits['emotions'] as $mood ) {
				echo '<option value="' . esc_attr( $mood ) . '"' . selected( $voice['emotion'], $mood, false ) . '>' . esc_html( $moods[ $mood ] ?? $mood ) . '</option>';
			}
			echo '</select></p>';
		}
		$speaker = PersonVoice::speaker( $id, $driver, $server );
		if ( PersonVoice::SERVER === $speaker ) {
			$text = __( 'Speaks now: this server (Piper), free of charge.', 'autonewshost' );
		} elseif ( PersonVoice::SERVICE === $speaker ) {
			/* translators: %s: name of the service. */
			$text = sprintf( __( 'Speaks now: %s, paid for every text.', 'autonewshost' ), $driver->label() );
		} else {
			$text = __( 'Speaks now: nobody. A voice of the service or the price of the speech is missing, so nothing is ordered.', 'autonewshost' );
		}
		echo '<p class="description"><strong>' . esc_html( $text ) . '</strong></p>';
	}

	/**
	 * Limits of the check of each clip.
	 */
	private static function quality_fields(): void {
		$labels = array(
			'black'   => __( 'Black picture: at most seconds in a row', 'autonewshost' ),
			'frozen'  => __( 'Frozen picture: at most seconds in a row', 'autonewshost' ),
			'flicker' => __( 'Flicker: at most jumps in brightness in one second', 'autonewshost' ),
			'missing' => __( 'Too short: at most seconds missing at the end', 'autonewshost' ),
			'sound'   => __( 'Sound: at least percent match with the ordered sound', 'autonewshost' ),
			'offset'  => __( 'Lips too early or too late: at most seconds', 'autonewshost' ),
			'lips'    => __( 'Lips: at least percent match of movement and loudness', 'autonewshost' ),
			'face'    => __( 'Face: at least percent match with the start picture', 'autonewshost' ),
		);
		echo '<tr><th scope="row">' . esc_html__( 'Check of each clip', 'autonewshost' ) . '</th><td><p class="description">'
			. esc_html__( 'Every clip is measured on this server before the episode is cut. If it is beyond a limit set to “Replace”, the still picture of the person is shown instead, with the same sound. Nothing is ordered again without a click. Lips and face are only measured if the clip starts with the picture whose mouth is marked.', 'autonewshost' ) . ' '
			. esc_html__( 'While the avatar service is in use the mouth cannot be marked. Without a mark for the current first picture, lips and face show as not checked.', 'autonewshost' ) . '</p>';
		foreach ( Quality::settings() as $name => $setting ) {
			$field = 'anh-av-quality-' . $name;
			$limit = round( $setting['limit'] * ( Quality::FEATURES[ $name ][3] ? 100 : 1 ), 2 );
			echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html( $labels[ $name ] ) . '</label><br><input type="text" inputmode="decimal" class="small-text" id="' . esc_attr( $field ) . '" name="quality[' . esc_attr( $name ) . '][limit]" value="' . esc_attr( (string) $limit ) . '"> ';
			/* translators: %s: what is checked. */
			echo '<select name="quality[' . esc_attr( $name ) . '][mode]" aria-label="' . esc_attr( sprintf( __( 'If the limit is exceeded: %s', 'autonewshost' ), $labels[ $name ] ) ) . '">';
			echo '<option value="' . esc_attr( Quality::REPLACE ) . '"' . selected( $setting['mode'], Quality::REPLACE, false ) . '>' . esc_html__( 'Replace the clip', 'autonewshost' ) . '</option>';
			echo '<option value="' . esc_attr( Quality::SHOW ) . '"' . selected( $setting['mode'], Quality::SHOW, false ) . '>' . esc_html__( 'Only show it', 'autonewshost' ) . '</option></select></p>';
		}
		echo '</td></tr>';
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
}
