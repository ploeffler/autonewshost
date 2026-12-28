<?php
/**
 * Screens of the studios: list and wizard.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Disclosure\Label;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Studio\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * The wizard is one form in four steps with a live preview. Without JavaScript all
 * steps are shown one after another.
 */
final class StudioPages {

	public const SLUG = 'anh-studios';

	/**
	 * Address of a screen.
	 *
	 * @param array<string,int|string> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Prints the screen the query asks for.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::VIEW, null ) ) {
			return;
		}
		$studio = isset( $_GET['studio'] ) ? sanitize_key( wp_unslash( $_GET['studio'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects what is shown.
		if ( '' !== $studio ) {
			self::wizard( $actor, (int) $studio );
		} else {
			self::index( $actor );
		}
		NewsroomForm::end();
	}

	/**
	 * All studios, the standard studio first.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function index( Actor $actor ): void {
		$may_add = Matrix::allowed( $actor, Capabilities::MANAGE_STUDIO, null );
		NewsroomForm::start( __( 'Studios', 'autonewshost' ), $may_add ? self::url( array( 'studio' => 'new' ) ) : '', __( 'Add studio', 'autonewshost' ) );
		$shows = Repository::shows();
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Name', 'autonewshost' ), __( 'Shows', 'autonewshost' ), __( 'Actions', 'autonewshost' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$studios = Repository::all();
		$names   = static function ( int $studio ) use ( $shows, $studios, $actor ): string {
			$list = array();
			foreach ( $shows as $show ) {
				$used = isset( $studios[ (int) $show['studio_id'] ] ) ? (int) $show['studio_id'] : 0;
				if ( $used === $studio && NewsroomGuard::sees( $actor, (int) $show['newsroom_id'] ) ) {
					$list[] = $show['title'];
				}
			}
			return $list ? implode( ', ', $list ) : '–';
		};
		echo '<tr><td><strong>' . esc_html__( 'Standard studio', 'autonewshost' ) . '</strong><br><span class="description">' . esc_html__( 'Built in. Used by every show without its own studio.', 'autonewshost' ) . '</span></td>';
		echo '<td>' . esc_html( $names( 0 ) ) . '</td><td></td></tr>';
		foreach ( $studios as $id => $studio ) {
			echo '<tr><td><strong><a href="' . esc_url( self::url( array( 'studio' => $id ) ) ) . '">' . esc_html( $studio['title'] ) . '</a></strong></td>';
			echo '<td>' . esc_html( $names( $id ) ) . '</td><td>';
			if ( ! StudioActions::deny( $actor, $id ) ) {
				NewsroomForm::button( StudioActions::TRASH, $id, __( 'Move to trash', 'autonewshost' ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Editor of one studio, new ($id 0) or existing.
	 *
	 * @param Actor $actor Who looks.
	 * @param int   $id    Studio id.
	 */
	private static function wizard( Actor $actor, int $id ): void {
		$studio  = $id ? Repository::get( $id ) : Repository::defaults();
		$visible = $id ? (bool) $studio : Matrix::allowed( $actor, Capabilities::MANAGE_STUDIO, null );
		NewsroomForm::start( $visible && $id ? $studio['title'] : __( 'Studio', 'autonewshost' ) );
		if ( ! $visible ) {
			echo '<p>' . esc_html__( 'Not found, or you have no access.', 'autonewshost' ) . '</p>';
			return;
		}
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'All studios', 'autonewshost' ) . '</a></p>';
		$editable = ! StudioActions::deny( $actor, $id );
		$shows    = StudioActions::shows( $actor );
		$assigned = $id ? array_keys( array_filter( $shows, static fn( array $s ): bool => (int) $s['studio_id'] === $id ) ) : array();
		$values   = NewsroomForm::values( StudioActions::SAVE . '_' . $id, $studio + array( 'shows' => $assigned ), array( 'shows' ) );
		// A rejected form may hold anything; the preview needs the usual shape.
		$values = array_merge( $values, array_diff_key( Repository::sanitize( $values ), array( 'title' => '' ) ) );

		echo '<div class="anh-studio">';
		echo '<form class="anh-studio-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		if ( $editable ) {
			printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d">', esc_attr( StudioActions::SAVE ), (int) $id );
			wp_nonce_field( StudioActions::SAVE . '_' . $id );
		}
		echo '<fieldset' . ( $editable ? '' : ' disabled' ) . '>';

		self::step( __( '1. Name and colours', 'autonewshost' ) );
		NewsroomForm::input( 'title', __( 'Name', 'autonewshost' ), $values['title'] ?? '' );
		NewsroomForm::input( 'station_name', __( 'Station name', 'autonewshost' ), $values['station_name'], __( 'Shown in the picture at the top. May stay empty.', 'autonewshost' ) );
		NewsroomForm::input( 'background_color', __( 'Background colour', 'autonewshost' ), $values['background_color'], '', 'color' );
		NewsroomForm::input( 'accent_color', __( 'Accent colour', 'autonewshost' ), $values['accent_color'], '', 'color' );
		self::step_end();

		self::step( __( '2. Pictures, intro and sounds', 'autonewshost' ) );
		NewsroomForm::select(
			'logo_mode',
			__( 'Logo', 'autonewshost' ),
			$values['logo_mode'],
			array(
				'plugin' => __( 'Autonewshost logo', 'autonewshost' ),
				'own'    => __( 'Own logo (chosen below)', 'autonewshost' ),
				'none'   => __( 'No logo', 'autonewshost' ),
			)
		);
		foreach ( Repository::slot_labels() as $slot => $label ) {
			self::media_row( $slot, $label, $values['media'][ $slot ] );
		}
		self::step_end();

		self::step( __( '3. Layout', 'autonewshost' ) );
		NewsroomForm::select(
			'presenter_position',
			__( 'Place of the presenter', 'autonewshost' ),
			$values['presenter_position'],
			array(
				'left'   => __( 'Left', 'autonewshost' ),
				'center' => __( 'Centre', 'autonewshost' ),
				'right'  => __( 'Right', 'autonewshost' ),
			)
		);
		NewsroomForm::select(
			'source_position',
			__( 'Sources', 'autonewshost' ),
			$values['source_position'],
			array(
				'bottom_left' => __( 'Bottom left', 'autonewshost' ),
				'top_left'    => __( 'Top left', 'autonewshost' ),
			),
			__( 'The bottom right corner belongs to the AI disclosure.', 'autonewshost' )
		);
		NewsroomForm::select(
			'subtitle_position',
			__( 'Subtitles', 'autonewshost' ),
			$values['subtitle_position'],
			array(
				'bottom' => __( 'Bottom', 'autonewshost' ),
				'top'    => __( 'Top', 'autonewshost' ),
			)
		);
		self::step_end( __( 'With OpenHands everything is used. The renderer on this server shows neither presenter nor sources. Intro and outro are part of videos only, up to 30 seconds each; short videos have neither them nor the jingle.', 'autonewshost' ) );

		self::step( __( '4. Shows', 'autonewshost' ) );
		if ( $shows ) {
			NewsroomForm::checkboxes( 'shows', __( 'Use this studio for', 'autonewshost' ), array_map( 'strval', (array) $values['shows'] ), array_map( static fn( array $s ): string => $s['title'], $shows ) );
		} else {
			echo '<tr><td colspan="2">' . esc_html__( 'There is no show you can assign.', 'autonewshost' ) . '</td></tr>';
		}
		self::step_end();

		echo '</fieldset>';
		if ( $editable ) {
			echo '<p class="submit"><button type="button" class="button anh-studio-back" hidden>' . esc_html__( 'Back', 'autonewshost' ) . '</button> ';
			echo '<button type="button" class="button anh-studio-next" hidden>' . esc_html__( 'Next', 'autonewshost' ) . '</button> ';
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Save studio', 'autonewshost' ) . '</button></p>';
		}
		echo '</form>';
		self::preview( $values );
		echo '</div>';
	}

	/**
	 * Start of a step.
	 *
	 * @param string $title Heading.
	 */
	private static function step( string $title ): void {
		echo '<section class="anh-studio-step"><h2>' . esc_html( $title ) . '</h2><table class="form-table" role="presentation">';
	}

	/**
	 * End of a step.
	 *
	 * @param string $note Explanation below the fields.
	 */
	private static function step_end( string $note = '' ): void {
		echo '</table>';
		if ( '' !== $note ) {
			echo '<p class="description">' . esc_html( $note ) . '</p>';
		}
		echo '</section>';
	}

	/**
	 * One media: file, source and rights.
	 *
	 * @param string              $slot  Slot.
	 * @param string              $label Name.
	 * @param array<string,mixed> $entry id, source, rights.
	 */
	private static function media_row( string $slot, string $label, array $entry ): void {
		$id   = (int) $entry['id'];
		$url  = $id ? (string) wp_get_attachment_url( $id ) : '';
		$type = strtok( Repository::SLOTS[ $slot ][0], '/' );
		$base = 'media[' . $slot . ']';
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td class="anh-studio-media" data-slot="' . esc_attr( $slot ) . '" data-type="' . esc_attr( (string) $type ) . '" data-url="' . esc_url( $url ) . '">';
		printf(
			'<label>%s <input type="number" class="small-text anh-media-id" name="%s[id]" value="%d" min="0"></label> ',
			esc_html__( 'Media ID (0: none)', 'autonewshost' ),
			esc_attr( $base ),
			(int) $id
		);
		/* translators: %s: name of the media. */
		echo '<button type="button" class="button anh-media-pick" hidden data-title="' . esc_attr( sprintf( __( 'Choose: %s', 'autonewshost' ), $label ) ) . '">' . esc_html__( 'Choose file', 'autonewshost' ) . '</button> ';
		echo '<button type="button" class="button-link anh-media-clear" hidden>' . esc_html__( 'Remove', 'autonewshost' ) . '</button>';
		echo '<span class="anh-media-name">' . esc_html( $url ? basename( $url ) : '' ) . '</span>';
		printf(
			'<label class="anh-studio-meta">%s <input type="text" class="regular-text" name="%s[source]" value="%s" maxlength="300"></label>',
			esc_html__( 'Source', 'autonewshost' ),
			esc_attr( $base ),
			esc_attr( (string) $entry['source'] )
		);
		printf(
			'<label class="anh-studio-meta">%s <input type="text" class="regular-text" name="%s[rights]" value="%s" maxlength="300"></label>',
			esc_html__( 'Rights of use', 'autonewshost' ),
			esc_attr( $base ),
			esc_attr( (string) $entry['rights'] )
		);
		echo '<p class="description">' . esc_html__( 'Source and rights are required for every file.', 'autonewshost' ) . '</p></td></tr>';
	}

	/**
	 * Sketch of the picture, updated by the script while typing.
	 *
	 * @param array<string,mixed> $values Studio.
	 */
	private static function preview( array $values ): void {
		$logo       = plugins_url( 'assets/studio/logo-on-dark.png', ANH_FILE );
		$own        = (int) $values['media']['logo']['id'];
		$own        = $own ? (string) wp_get_attachment_url( $own ) : '';
		$shown      = array(
			'plugin' => $logo,
			'own'    => $own,
		)[ $values['logo_mode'] ] ?? '';
		$background = (int) $values['media']['background']['id'];
		$background = $background ? (string) wp_get_attachment_url( $background ) : '';
		$label      = Label::for( Label::KIND_EPISODE, array( 'language' => str_starts_with( get_locale(), 'de' ) ? 'de' : 'en' ) );

		echo '<div class="anh-studio-preview-box"><h2>' . esc_html__( 'Preview', 'autonewshost' ) . '</h2>';
		printf(
			'<div class="anh-studio-preview" data-plugin-logo="%s" data-presenter="%s" data-sources="%s" data-subtitles="%s" style="--anh-bg:%s;--anh-accent:%s">',
			esc_url( $logo ),
			esc_attr( $values['presenter_position'] ),
			esc_attr( $values['source_position'] ),
			esc_attr( $values['subtitle_position'] ),
			esc_attr( sanitize_hex_color( $values['background_color'] ) ?: '#13243a' ),
			esc_attr( sanitize_hex_color( $values['accent_color'] ) ?: '#19b9b0' )
		);
		echo '<img class="anh-pv-background" alt="" src="' . esc_url( $background ) . '"' . ( $background ? '' : ' hidden' ) . '>';
		echo '<span class="anh-pv-accent"></span>';
		echo '<span class="anh-pv-station">' . esc_html( $values['station_name'] ) . '</span>';
		echo '<img class="anh-pv-logo" alt="" src="' . esc_url( $shown ) . '"' . ( $shown ? '' : ' hidden' ) . '>';
		echo '<span class="anh-pv-headline">' . esc_html__( 'Headline of a story', 'autonewshost' ) . '</span>';
		echo '<span class="anh-pv-presenter">' . esc_html__( 'Presenter', 'autonewshost' ) . '</span>';
		echo '<span class="anh-pv-sources">' . esc_html__( 'Sources: example.org', 'autonewshost' ) . '</span>';
		echo '<span class="anh-pv-subtitles">' . esc_html__( 'Subtitle text', 'autonewshost' ) . '</span>';
		echo '<span class="anh-pv-disclosure">' . esc_html( $label['overlay'] ) . '</span>';
		echo '</div><p class="description">' . esc_html__( 'A sketch, not the rendered picture.', 'autonewshost' ) . '</p></div>';
	}
}
