<?php
/**
 * Screens of the show templates.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Formats;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * List and editor. People see only the shows of their newsrooms; what they may
 * not change is shown read-only.
 */
final class ShowPages {

	public const SLUG = 'anh-shows';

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
		$show = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects what is shown.
		if ( '' !== $show ) {
			self::edit( $actor, (int) $show );
		} else {
			self::index( $actor );
		}
		NewsroomForm::end();
	}

	/**
	 * Active newsrooms in which the actor may manage shows.
	 *
	 * @param Actor $actor Who acts.
	 * @return array<int,string> Id => name.
	 */
	private static function choices( Actor $actor ): array {
		$choices = array();
		foreach ( NewsroomGuard::newsrooms() as $id => $newsroom ) {
			if ( $newsroom['active'] && Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, $id ) ) {
				$choices[ $id ] = $newsroom['name'];
			}
		}
		return $choices;
	}

	/**
	 * Translated approval levels.
	 *
	 * @return array<string,string>
	 */
	private static function approvals(): array {
		return array(
			'auto'           => __( 'Fully automatic', 'autonewshost' ),
			'auto_rules'     => __( 'Automatic with check rules', 'autonewshost' ),
			'human_draft'    => __( 'Draft for people', 'autonewshost' ),
			'human_required' => __( 'Approval by a person required', 'autonewshost' ),
		);
	}

	/**
	 * All shows the actor sees.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function index( Actor $actor ): void {
		NewsroomForm::start( __( 'Shows', 'autonewshost' ), self::choices( $actor ) ? self::url( array( 'show' => 'new' ) ) : '', __( 'Add show', 'autonewshost' ) );
		$newsrooms = NewsroomGuard::newsrooms();
		$formats   = Formats::load();
		$approvals = self::approvals();
		$posts     = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Title', 'autonewshost' ), __( 'Newsroom', 'autonewshost' ), __( 'Format', 'autonewshost' ), __( 'Approval', 'autonewshost' ), __( 'State', 'autonewshost' ), __( 'Actions', 'autonewshost' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$rows = 0;
		foreach ( $posts as $post ) {
			$show     = Template::get( (int) $post->ID );
			$newsroom = (int) ( $show['newsroom_id'] ?? 0 );
			if ( ! $show || ! NewsroomGuard::sees( $actor, $newsroom ) ) {
				continue;
			}
			++$rows;
			$active = 'publish' === $post->post_status;
			echo '<tr><td><strong><a href="' . esc_url( self::url( array( 'show' => (int) $post->ID ) ) ) . '">' . esc_html( $show['title'] ) . '</a></strong></td>';
			echo '<td>' . esc_html( $newsrooms[ $newsroom ]['name'] ?? '–' ) . '</td>';
			echo '<td>' . esc_html( isset( $formats[ $show['format'] ] ) ? Formats::label( $formats[ $show['format'] ] ) : $show['format'] ) . '</td>';
			echo '<td>' . esc_html( $approvals[ $show['approval'] ] ?? $show['approval'] ) . '</td>';
			echo '<td>' . esc_html( $active ? __( 'Active', 'autonewshost' ) : __( 'Deactivated', 'autonewshost' ) ) . '</td><td>';
			if ( Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, $newsroom ) ) {
				NewsroomForm::button(
					'anh_show_state',
					(int) $post->ID,
					$active ? __( 'Deactivate', 'autonewshost' ) : __( 'Activate', 'autonewshost' ),
					array( 'active' => $active ? '' : '1' )
				);
			}
			echo '</td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No shows yet.', 'autonewshost' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Editor of one show, new ($id 0) or existing.
	 *
	 * @param Actor $actor Who looks.
	 * @param int   $id    Show id.
	 */
	private static function edit( Actor $actor, int $id ): void {
		$show     = $id ? Template::get( $id ) : Template::defaults();
		$choices  = self::choices( $actor );
		$newsroom = (int) ( $show['newsroom_id'] ?? 0 );
		$visible  = $id ? $show && NewsroomGuard::sees( $actor, $newsroom ) : (bool) $choices;
		NewsroomForm::start( $visible && $id ? $show['title'] : __( 'Show', 'autonewshost' ) );
		if ( ! $visible ) {
			echo '<p>' . esc_html__( 'Not found, or you have no access.', 'autonewshost' ) . '</p>';
			return;
		}
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'All shows', 'autonewshost' ) . '</a></p>';
		$editable = ! $id || Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, $newsroom );
		if ( $newsroom && ! isset( $choices[ $newsroom ] ) ) {
			$choices[ $newsroom ] = NewsroomGuard::newsrooms()[ $newsroom ]['name'] ?? '–';
		}

		$stored             = $show;
		$stored['sections'] = array_map( static fn( array $s ): string => $s['section'] . ':' . $s['weight'], $show['sections'] );
		$values             = NewsroomForm::values( 'anh_save_show_' . $id, $stored, array( 'include_contradictory', 'include_unverifiable', 'channels' ) );
		$release            = Matrix::allowed( $actor, Capabilities::APPROVE_EPISODES, $id ? $newsroom : (int) array_key_first( $choices ) );

		$formats = array_map( array( Formats::class, 'label' ), Formats::load() );
		NewsroomForm::open( 'anh_save_show', $id, $editable );
		NewsroomForm::input( 'title', __( 'Title', 'autonewshost' ), $values['title'] );
		NewsroomForm::select( 'newsroom_id', __( 'Newsroom', 'autonewshost' ), $values['newsroom_id'], $choices );
		NewsroomForm::select( 'format', __( 'Format', 'autonewshost' ), $values['format'], $formats );
		NewsroomForm::input( 'length', __( 'Length in seconds', 'autonewshost' ), $values['length'], __( '0 takes the length of the format.', 'autonewshost' ), 'number' );
		NewsroomForm::input( 'max_items', __( 'Maximum number of stories', 'autonewshost' ), $values['max_items'], __( '0 takes the number of the format.', 'autonewshost' ), 'number' );
		NewsroomForm::textarea( 'sections', __( 'Sections and weights', 'autonewshost' ), $values['sections'], __( 'One per line, "name" or "name:weight" (1 to 100). Empty means all sections of the newsroom.', 'autonewshost' ) );
		NewsroomForm::textarea( 'blocked_sources', __( 'Blocked sources', 'autonewshost' ), $values['blocked_sources'], __( 'One domain per line.', 'autonewshost' ) );
		NewsroomForm::textarea( 'blocked_terms', __( 'Blocked terms', 'autonewshost' ), $values['blocked_terms'], __( 'One per line.', 'autonewshost' ) );
		NewsroomForm::input( 'language', __( 'Language', 'autonewshost' ), $values['language'], __( 'Code such as de or en_US. Empty takes the language of the newsroom.', 'autonewshost' ) );
		NewsroomForm::checkboxes(
			'channels',
			__( 'Distribution channels', 'autonewshost' ),
			$values['channels'],
			array(
				'website'  => __( 'Website', 'autonewshost' ),
				'feed'     => __( 'Feed', 'autonewshost' ),
				'telegram' => __( 'Telegram', 'autonewshost' ),
				'social'   => __( 'Social media', 'autonewshost' ),
			)
		);
		// Release rules: read-only, and therefore not sent, without the right to approve.
		echo '</table><h2>' . esc_html__( 'Release rules', 'autonewshost' ) . '</h2>';
		if ( ! $release ) {
			echo '<p class="description">' . esc_html__( 'Only people who may approve episodes can change the release rules of a show.', 'autonewshost' ) . '</p>';
		}
		echo '<table class="form-table" role="presentation">';
		$fields = array( 'approval', 'min_rating', 'include_contradictory', 'include_unverifiable' );
		if ( ! $release ) {
			// Unchanged values travel as hidden fields; the server compares them again.
			foreach ( $fields as $field ) {
				if ( $stored[ $field ] ) {
					printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $field ), esc_attr( true === $stored[ $field ] ? '1' : (string) $stored[ $field ] ) );
				}
				$values[ $field ] = $stored[ $field ];
			}
			echo '</table><fieldset disabled><table class="form-table" role="presentation">';
		}
		$prefix = $release ? '' : 'locked_';
		NewsroomForm::select( $prefix . 'approval', __( 'Approval', 'autonewshost' ), $values['approval'], self::approvals() );
		NewsroomForm::select(
			$prefix . 'min_rating',
			__( 'Minimum rating', 'autonewshost' ),
			$values['min_rating'],
			array(
				'single'   => __( 'One source', 'autonewshost' ),
				'multiple' => __( 'Several sources', 'autonewshost' ),
				'official' => __( 'Officially confirmed', 'autonewshost' ),
			)
		);
		NewsroomForm::checkbox( $prefix . 'include_contradictory', __( 'Contradictory', 'autonewshost' ), $values['include_contradictory'], __( 'Also use events with contradictory sources', 'autonewshost' ) );
		NewsroomForm::checkbox( $prefix . 'include_unverifiable', __( 'Not verifiable', 'autonewshost' ), $values['include_unverifiable'], __( 'Also use events that cannot be verified', 'autonewshost' ) );
		if ( ! $release ) {
			echo '</table></fieldset><table class="form-table" role="presentation">';
		}
		NewsroomForm::close( $editable, __( 'Save show', 'autonewshost' ) );
	}
}
