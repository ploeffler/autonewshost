<?php
/**
 * Section "Station style" of the admin page.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Style;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Data\Log;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Render\Avatar\Config as AvatarConfig;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Render\Avatar\Voiceover;
use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

/**
 * Form for draft and active style, preview of the prompt, and the versions. For administrators
 * only. The preview reads and shows; it stores nothing and asks no service.
 */
final class Page {

	public const SAVE       = 'anh_style_save';
	public const RESTORE    = 'anh_style_restore';
	public const CAPABILITY = 'manage_options';

	/**
	 * Takes the form: "Save draft" or "Apply".
	 */
	public static function handle_save(): void {
		self::guard( self::SAVE );
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- guard() checks the nonce, Store::sanitize() cleans every field.
		$input = isset( $_POST['style'] ) && is_array( $_POST['style'] ) ? wp_unslash( $_POST['style'] ) : array();
		$apply = isset( $_POST['apply'] );
		// phpcs:enable
		$before = Store::active_version();
		$result = $apply ? Store::publish( $input ) : Store::save_draft( $input );
		self::done( $result, $apply ? 'apply' : 'draft', $before, $input );
	}

	/**
	 * Takes the button "Use this version again" of a version.
	 */
	public static function handle_restore(): void {
		self::guard( self::RESTORE );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checks the nonce.
		$version = isset( $_POST['version'] ) ? absint( wp_unslash( $_POST['version'] ) ) : 0;
		$before  = Store::active_version();
		self::done( Store::restore( $version ), 'apply', $before );
	}

	/**
	 * Stops without nonce or right.
	 *
	 * @param string $action Action of the form.
	 */
	private static function guard( string $action ): void {
		check_admin_referer( $action );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Logs a new version, keeps the message and goes back to the section.
	 *
	 * @param int|true|\WP_Error  $result Result of the store.
	 * @param string              $form   What was asked for.
	 * @param int                 $before Active version before.
	 * @param array<string,mixed> $input  Entered values, shown again after an error.
	 */
	private static function done( $result, string $form, int $before, array $input = array() ): void {
		if ( is_wp_error( $result ) ) {
			NewsroomNotice::keep( array( $result->get_error_message() ), $form, $input ? Store::sanitize( $input ) : array() );
		} else {
			$new = is_int( $result ) && $result !== $before;
			if ( $new ) {
				Log::add( 'station_style', $result, 'applied', Log::REAL, get_current_user_id() );
			}
			NewsroomNotice::keep( array(), 'apply' === $form && ! $new ? 'same' : $form );
		}
		wp_safe_redirect( Backend::url( Backend::WEBSITE, 'style' ) );
		exit;
	}

	/**
	 * Script and styles of the section.
	 */
	public static function assets(): void {
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'anh-style', plugins_url( 'assets/style/admin.css', ANH_FILE ), array( 'anh-nd-admin' ), ANH_VERSION );
		wp_enqueue_script( 'anh-style', plugins_url( 'assets/style/admin.js', ANH_FILE ), array( 'jquery', 'wp-color-picker' ), ANH_VERSION, true );
	}

	/**
	 * Prints the section.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$notice = NewsroomNotice::take();
		$draft  = Store::draft();
		$style  = $draft ?? Store::active();
		if ( $notice ) {
			foreach ( $notice['errors'] as $error ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $error ) . ' ' . esc_html__( 'Nothing was saved.', 'autonewshost' ) . '</p></div>';
			}
			if ( ! $notice['errors'] ) {
				echo '<div class="notice notice-success"><p>' . esc_html( self::message( $notice['form'] ) ) . '</p></div>';
			} elseif ( $notice['input'] ) {
				$style = Store::sanitize( $notice['input'] );
			}
		}
		echo '<p>' . esc_html__( 'The style belongs to the whole website. It goes into the prompts for new pictures and videos; what exists already stays as it is. Every field is optional.', 'autonewshost' ) . '</p>';
		echo '<p>' . esc_html__( 'It concerns the look only. Checked content, ratings and the AI disclosure cannot be changed here.', 'autonewshost' ) . '</p>';
		self::form( $style, null !== $draft );
		self::preview( $draft );
		self::versions();
	}

	/**
	 * Message after a form without errors.
	 *
	 * @param string $form What was done.
	 */
	private static function message( string $form ): string {
		switch ( $form ) {
			case 'draft':
				return __( 'Draft saved. Prompts still use the active version.', 'autonewshost' );
			case 'same':
				return __( 'This is the active style already, so there is no new version.', 'autonewshost' );
			default:
				/* translators: %d: number of the version. */
				return sprintf( __( 'Version %d is active.', 'autonewshost' ), Store::active_version() );
		}
	}

	/**
	 * The form.
	 *
	 * @param array<string,mixed> $style     Values.
	 * @param bool                $has_draft Whether a draft is stored.
	 */
	private static function form( array $style, bool $has_draft ): void {
		$active = Store::active_version();
		echo '<p><strong>';
		if ( $active ) {
			/* translators: %d: number of the version. */
			echo esc_html( sprintf( __( 'Active: version %d.', 'autonewshost' ), $active ) );
		} else {
			esc_html_e( 'No style is active yet.', 'autonewshost' );
		}
		echo '</strong>' . ( $has_draft ? ' ' . esc_html__( 'The form shows a draft that is not active.', 'autonewshost' ) : '' ) . '</p>';

		self::open( self::SAVE );
		echo '<table class="form-table" role="presentation">';
		self::text( 'name', __( 'Name', 'autonewshost' ), $style['name'], __( 'Name of the station as it may appear in pictures.', 'autonewshost' ) . ' ' . __( 'The newsroom also shows it, once the style is applied.', 'autonewshost' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Colours', 'autonewshost' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Colours', 'autonewshost' ) . '</legend><div class="anh-style-colors">';
		for ( $i = 0; $i < Store::MAX_COLORS; $i++ ) {
			printf(
				'<div><label for="anh-style-color-%1$d">%2$s</label><input type="text" id="anh-style-color-%1$d" class="anh-style-color" name="style[colors][]" value="%3$s" maxlength="7" size="8" placeholder="#13243a"></div>',
				(int) $i,
				/* translators: %d: number of the colour. */
				esc_html( sprintf( __( 'Colour %d', 'autonewshost' ), $i + 1 ) ),
				esc_attr( $style['colors'][ $i ] ?? '' )
			);
		}
		echo '</div></fieldset><p class="description">' . esc_html__( 'Two to five colours. The colours of a studio go first for its shows.', 'autonewshost' ) . '</p></td></tr>';
		self::text( 'fonts', __( 'Typefaces', 'autonewshost' ), $style['fonts'], __( 'Names only, as a hint for the prompt. No files are loaded.', 'autonewshost' ) );
		self::logo( (int) $style['logo'] );
		self::pictures( is_array( $style['images'] ) ? $style['images'] : array() );
		self::area( 'imagery', __( 'Visual language', 'autonewshost' ), $style['imagery'], __( 'For example: calm, bright rooms, natural light, real materials.', 'autonewshost' ) );
		self::area( 'rules', __( 'Basic rules', 'autonewshost' ), $style['rules'], __( 'For example: plenty of space around people, one accent colour per picture.', 'autonewshost' ) );
		self::area( 'bans', __( 'Bans', 'autonewshost' ), $style['bans'], __( 'One per line. They always apply, whatever a newsroom, show, studio or person says.', 'autonewshost' ) );
		self::voice( (string) $style['voice'] );
		echo '</table><p class="submit">';
		submit_button( __( 'Apply', 'autonewshost' ), 'primary', 'apply', false );
		echo ' ';
		submit_button( __( 'Save draft', 'autonewshost' ), 'secondary', 'draft', false );
		echo '</p></form>';
	}

	/**
	 * Row for the voice of the station. Without a voice service the stored choice is kept.
	 *
	 * @param string $chosen Voice.
	 */
	private static function voice( string $chosen ): void {
		$driver = AvatarConfig::driver();
		$voices = Voiceover::ready() && $driver instanceof SoundDriver ? $driver->speech()['voices'] : array();
		echo '<tr><th scope="row"><label for="anh-style-voice">' . esc_html__( 'Voice of the station', 'autonewshost' ) . '</label></th><td>';
		if ( ! $voices ) {
			echo '<input type="hidden" name="style[voice]" value="' . esc_attr( $chosen ) . '"><p class="description">' . esc_html__( 'Voices are offered once a voice service is set up and switched on. Until then this server speaks the announcement.', 'autonewshost' ) . '</p></td></tr>';
			return;
		}
		echo '<select id="anh-style-voice" name="style[voice]" aria-describedby="anh-style-voice-hint"><option value="">' . esc_html__( 'No voice of its own', 'autonewshost' ) . '</option>';
		foreach ( $voices as $voice => $name ) {
			echo '<option value="' . esc_attr( (string) $voice ) . '"' . selected( $chosen, $voice, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select><p class="description" id="anh-style-voice-hint">' . esc_html__( 'It speaks the announcement of the shows that have it switched on, and every text it speaks costs money. The voice of a presenter is not changed by it. Do not choose a voice that imitates a real person.', 'autonewshost' ) . '</p></td></tr>';
	}

	/**
	 * Row with one line of text.
	 *
	 * @param string $key   Field.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $hint  Hint.
	 */
	private static function text( string $key, string $label, string $value, string $hint ): void {
		printf(
			'<tr><th scope="row"><label for="anh-style-%1$s">%2$s</label></th><td><input type="text" id="anh-style-%1$s" name="style[%1$s]" class="regular-text" maxlength="%3$d" value="%4$s" aria-describedby="anh-style-%1$s-hint"><p class="description" id="anh-style-%1$s-hint">%5$s</p></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			(int) Store::LENGTHS[ $key ],
			esc_attr( $value ),
			esc_html( $hint )
		);
	}

	/**
	 * Row with several lines of text.
	 *
	 * @param string $key   Field.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $hint  Hint.
	 */
	private static function area( string $key, string $label, string $value, string $hint ): void {
		printf(
			'<tr><th scope="row"><label for="anh-style-%1$s">%2$s</label></th><td><textarea id="anh-style-%1$s" name="style[%1$s]" class="large-text" rows="4" maxlength="%3$d" aria-describedby="anh-style-%1$s-hint">%4$s</textarea><p class="description" id="anh-style-%1$s-hint">%5$s</p></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			(int) Store::LENGTHS[ $key ],
			esc_textarea( $value ),
			esc_html( $hint )
		);
	}

	/**
	 * Row for the reference pictures. The script opens the media library for each of them.
	 *
	 * @param int[] $ids Attachments.
	 */
	private static function pictures( array $ids ): void {
		echo '<tr><th scope="row">' . esc_html__( 'Reference pictures', 'autonewshost' ) . '</th><td>';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Reference pictures', 'autonewshost' ) . '</legend><div class="anh-style-look">';
		for ( $i = 0; $i < Store::MAX_IMAGES; $i++ ) {
			$id = (int) ( $ids[ $i ] ?? 0 );
			echo '<div class="anh-style-image">';
			echo '<input type="hidden" name="style[images][]" value="' . esc_attr( (string) $id ) . '">';
			// The preview area carries the class of the logo, so that its styles apply.
			echo '<div class="anh-style-logo-preview">' . ( $id ? wp_get_attachment_image( $id, 'medium' ) : '' ) . '</div>';
			printf(
				'<button type="button" class="button anh-style-image-pick" data-title="%1$s" data-use="%2$s">%1$s</button> <button type="button" class="button-link anh-style-image-clear"%3$s>%4$s</button>',
				esc_attr__( 'Choose picture', 'autonewshost' ),
				esc_attr__( 'Use this picture', 'autonewshost' ),
				$id ? '' : ' hidden',
				esc_html__( 'Remove', 'autonewshost' )
			);
			echo '</div>';
		}
		echo '</div></fieldset><p class="description">' . esc_html__( 'Up to four pictures that show the style, not the content. Orders that take template pictures get them, and a picture of a person or a studio comes first. They go to the chosen service, so use only pictures whose rights you hold.', 'autonewshost' ) . '</p></td></tr>';
	}

	/**
	 * Row for the logo. The script opens the media library.
	 *
	 * @param int $id Attachment, 0 for none.
	 */
	private static function logo( int $id ): void {
		echo '<tr><th scope="row">' . esc_html__( 'Logo', 'autonewshost' ) . '</th><td class="anh-style-logo">';
		echo '<input type="hidden" name="style[logo]" value="' . esc_attr( (string) $id ) . '">';
		echo '<div class="anh-style-logo-preview">' . ( $id ? wp_get_attachment_image( $id, 'medium' ) : '' ) . '</div>';
		printf(
			'<button type="button" class="button anh-style-logo-pick" data-title="%1$s" data-use="%2$s">%1$s</button> <button type="button" class="button-link anh-style-logo-clear"%3$s>%4$s</button>',
			esc_attr__( 'Choose logo', 'autonewshost' ),
			esc_attr__( 'Use this image', 'autonewshost' ),
			$id ? '' : ' hidden',
			esc_html__( 'Remove', 'autonewshost' )
		);
		echo '<p class="description">' . esc_html__( 'PNG, JPEG or WebP. The logo is not part of the prompt.', 'autonewshost' ) . '</p></td></tr>';
	}

	/**
	 * Preview: choose the levels, see the prompt and where each part comes from.
	 *
	 * @param array<string,mixed>|null $draft Stored draft.
	 */
	private static function preview( ?array $draft ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only selects what is shown.
		$chosen = array();
		foreach ( array( 'newsroom', 'show', 'person' ) as $key ) {
			$chosen[ $key ] = isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 0;
		}
		$use_draft = $draft && ! isset( $_GET['active'] );
		// phpcs:enable

		$newsrooms = array();
		$shows     = array();
		$people    = array();
		foreach ( Newsrooms::all() as $newsroom ) {
			$newsrooms[ $newsroom->id ] = $newsroom->name;
			foreach ( Newsrooms::staff( $newsroom->id, Roles::PRESENTER ) as $member ) {
				$people[ $newsroom->name ][ $member->id ] = $member->name;
			}
		}
		foreach ( Studios::shows() as $id => $show ) {
			if ( isset( $newsrooms[ $show['newsroom_id'] ] ) ) {
				$shows[ $newsrooms[ $show['newsroom_id'] ] ][ $id ] = $show['title'];
			}
		}

		echo '<h3 id="anh-style-preview">' . esc_html__( 'Preview of the prompt', 'autonewshost' ) . '</h3>';
		echo '<p>' . esc_html__( 'This is what a service would get. Nothing is sent. Save the draft first to see changes from the form.', 'autonewshost' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) . '#anh-style-preview' ) . '" class="anh-style-choice">';
		foreach ( array(
			'page'    => Backend::SLUG,
			'tab'     => Backend::WEBSITE,
			'section' => 'style',
		) as $name => $value ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $name ), esc_attr( $value ) );
		}
		self::select( 'newsroom', __( 'Newsroom', 'autonewshost' ), array( '' => $newsrooms ), $chosen['newsroom'] );
		self::select( 'show', __( 'Show', 'autonewshost' ), $shows, $chosen['show'] );
		self::select( 'person', __( 'Person', 'autonewshost' ), $people, $chosen['person'] );
		if ( $draft ) {
			echo '<label class="anh-style-active"><input type="checkbox" name="active" value="1"' . ( $use_draft ? '' : ' checked' ) . '> ' . esc_html__( 'Active version instead of the draft', 'autonewshost' ) . '</label>';
		}
		echo '<button type="submit" class="button">' . esc_html__( 'Show prompt', 'autonewshost' ) . '</button>';
		echo '</form>';

		$layers = Layers::of( $chosen['newsroom'], $chosen['show'], $chosen['person'], $use_draft ? $draft : null );
		if ( ( $chosen['show'] && ! isset( $layers[ Prompt::SHOW ] ) ) || ( $chosen['person'] && ! isset( $layers[ Prompt::PERSON ] ) ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The chosen show or person belongs to another newsroom and was left out.', 'autonewshost' ) . '</p></div>';
		}
		$style = $use_draft ? $draft : Store::active();
		if ( $style['colors'] || $style['logo'] || $style['images'] ) {
			self::look( $style );
		}
		$prompt = Prompt::compose( $layers );
		if ( ! $prompt['parts'] ) {
			echo '<p>' . esc_html__( 'There is nothing to show yet: no style is set and the chosen entries have no description.', 'autonewshost' ) . '</p>';
			return;
		}
		$levels = self::levels();
		echo '<table class="widefat striped anh-style-parts"><thead><tr><th scope="col">' . esc_html__( 'Comes from', 'autonewshost' ) . '</th><th scope="col">' . esc_html__( 'Text in the prompt', 'autonewshost' ) . '</th></tr></thead><tbody>';
		foreach ( $prompt['parts'] as $part ) {
			echo '<tr><th scope="row">' . esc_html( $levels[ $part['level'] ] );
			if ( $part['replaces'] ) {
				/* translators: %s: levels such as "Station, Newsroom". */
				echo '<span class="description">' . esc_html( sprintf( __( 'instead of: %s', 'autonewshost' ), implode( ', ', array_intersect_key( $levels, array_flip( $part['replaces'] ) ) ) ) ) . '</span>';
			}
			echo '</th><td>' . esc_html( $part['line'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><label for="anh-style-prompt">' . esc_html__( 'Whole prompt', 'autonewshost' ) . '</label></p>';
		echo '<textarea id="anh-style-prompt" class="large-text" rows="8" readonly>' . esc_textarea( $prompt['text'] ) . '</textarea>';
	}

	/**
	 * Names of the levels.
	 *
	 * @return array<string,string>
	 */
	private static function levels(): array {
		return array(
			Prompt::STATION  => __( 'Station', 'autonewshost' ),
			Prompt::NEWSROOM => __( 'Newsroom', 'autonewshost' ),
			Prompt::SHOW     => __( 'Show', 'autonewshost' ),
			Prompt::STUDIO   => __( 'Studio', 'autonewshost' ),
			Prompt::PERSON   => __( 'Person', 'autonewshost' ),
			Prompt::EPISODE  => __( 'Episode', 'autonewshost' ),
			Prompt::PLUGIN   => __( 'Always the same', 'autonewshost' ),
		);
	}

	/**
	 * One choice of the preview.
	 *
	 * @param string                          $name   Name of the parameter.
	 * @param string                          $label  Label.
	 * @param array<string,array<int,string>> $groups Entries by newsroom; the group "" has no heading.
	 * @param int                             $chosen Chosen entry.
	 */
	private static function select( string $name, string $label, array $groups, int $chosen ): void {
		printf( '<label>%1$s <select name="%2$s"><option value="0">%3$s</option>', esc_html( $label ), esc_attr( $name ), esc_html__( 'None', 'autonewshost' ) );
		foreach ( $groups as $group => $entries ) {
			echo '' === $group ? '' : '<optgroup label="' . esc_attr( $group ) . '">';
			foreach ( $entries as $id => $title ) {
				printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $id, $id === $chosen ? ' selected' : '', esc_html( $title ) );
			}
			echo '' === $group ? '' : '</optgroup>';
		}
		echo '</select></label>';
	}

	/**
	 * Fields in the colours of a style, with their values.
	 *
	 * @param string[] $colors Colours.
	 */
	private static function swatches( array $colors ): void {
		foreach ( $colors as $color ) {
			printf( '<span class="anh-style-swatch"><span style="background-color:%1$s"></span>%2$s</span>', esc_attr( $color ), esc_html( $color ) );
		}
	}

	/**
	 * Colours, logo and reference pictures of a style.
	 *
	 * @param array<string,mixed> $style Style or version.
	 */
	private static function look( array $style ): void {
		echo '<div class="anh-style-look">';
		self::swatches( $style['colors'] );
		echo ( $style['logo'] ? wp_get_attachment_image( $style['logo'], 'medium' ) : '' );
		foreach ( $style['images'] as $image ) {
			echo wp_get_attachment_image( $image, 'medium' );
		}
		echo '</div>';
	}

	/**
	 * The versions, newest first.
	 */
	private static function versions(): void {
		$versions = Store::versions();
		if ( ! $versions ) {
			return;
		}
		$active = Store::active_version();
		$labels = array(
			'name'    => __( 'Name', 'autonewshost' ),
			'fonts'   => __( 'Typefaces', 'autonewshost' ),
			'imagery' => __( 'Visual language', 'autonewshost' ),
			'rules'   => __( 'Basic rules', 'autonewshost' ),
			'bans'    => __( 'Bans', 'autonewshost' ),
		);
		echo '<h3>' . esc_html__( 'Versions', 'autonewshost' ) . '</h3>';
		/* translators: %d: number of versions. */
		echo '<p>' . esc_html( sprintf( __( 'A version never changes. Using an older one again adds a new version with its content. The last %d are kept, and all that an episode or picture was made with.', 'autonewshost' ), Store::MAX_VERSIONS ) ) . '</p>';
		foreach ( array_reverse( $versions, true ) as $number => $version ) {
			echo '<details class="anh-style-version"><summary>';
			/* translators: 1: number of the version, 2: date and time. */
			echo esc_html( sprintf( __( 'Version %1$d of %2$s', 'autonewshost' ), $number, wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $version['time'] ) ) );
			if ( $version['from'] ) {
				/* translators: %d: number of the version. */
				echo ' · ' . esc_html( sprintf( __( 'same as version %d', 'autonewshost' ), $version['from'] ) );
			}
			echo ( $number === $active ? ' · <strong>' . esc_html__( 'active', 'autonewshost' ) . '</strong>' : '' ) . '</summary>';
			self::look( $version['style'] );
			echo '<dl>';
			foreach ( $labels as $key => $label ) {
				if ( '' !== $version['style'][ $key ] ) {
					echo '<dt>' . esc_html( $label ) . '</dt><dd>' . nl2br( esc_html( $version['style'][ $key ] ) ) . '</dd>';
				}
			}
			echo '</dl>';
			if ( $number !== $active ) {
				self::open( self::RESTORE );
				echo '<input type="hidden" name="version" value="' . esc_attr( (string) $number ) . '">';
				echo '<button type="submit" class="button">' . esc_html__( 'Use this version again', 'autonewshost' ) . '</button></form>';
			}
			echo '</details>';
		}
	}

	/**
	 * Opens a form for admin-post.php with its nonce.
	 *
	 * @param string $action Action.
	 */
	private static function open( string $action ): void {
		printf( '<form method="post" action="%1$s"><input type="hidden" name="action" value="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $action ) );
		wp_nonce_field( $action );
	}
}
