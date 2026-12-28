<?php
/**
 * Screens of newsrooms and virtual staff.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Membership;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Definitions;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * List, newsroom and staff screen. People see only their newsrooms; what they
 * may not change is shown read-only.
 */
final class NewsroomPages {

	public const SLUG = 'anh-newsrooms';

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
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only selects what is shown.
		$newsroom = isset( $_GET['newsroom'] ) ? sanitize_key( wp_unslash( $_GET['newsroom'] ) ) : '';
		$staff    = isset( $_GET['staff'] ) ? sanitize_key( wp_unslash( $_GET['staff'] ) ) : '';
		// phpcs:enable
		if ( '' !== $staff ) {
			self::member( $actor, (int) $staff, (int) $newsroom );
		} elseif ( 'new' === $newsroom ) {
			self::create( $actor );
		} elseif ( '' !== $newsroom ) {
			self::edit( $actor, (int) $newsroom );
		} else {
			self::index( $actor );
		}
		NewsroomForm::end();
	}

	/**
	 * All newsrooms the actor sees.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function index( Actor $actor ): void {
		$may_add = Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, null );
		NewsroomForm::start( __( 'Newsrooms', 'autonewshost' ), $may_add ? self::url( array( 'newsroom' => 'new' ) ) : '', __( 'Add newsroom', 'autonewshost' ) );
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Name', 'autonewshost' ), __( 'Active virtual staff', 'autonewshost' ), __( 'State', 'autonewshost' ), __( 'Actions', 'autonewshost' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$rows = 0;
		foreach ( NewsroomGuard::newsrooms() as $id => $newsroom ) {
			if ( ! NewsroomGuard::sees( $actor, $id ) ) {
				continue;
			}
			++$rows;
			echo '<tr><td><strong>';
			if ( $newsroom['active'] ) {
				echo '<a href="' . esc_url( self::url( array( 'newsroom' => $id ) ) ) . '">' . esc_html( $newsroom['name'] ) . '</a>';
			} else {
				echo esc_html( $newsroom['name'] );
			}
			echo '</strong></td><td>' . (int) count( Repository::staff( $id ) ) . '</td><td>';
			echo esc_html( $newsroom['active'] ? __( 'Active', 'autonewshost' ) : __( 'Deactivated', 'autonewshost' ) );
			echo '</td><td>';
			$is_default = Seeder::DEFAULT_KEY === get_post_meta( $id, Repository::META_KEY, true );
			if ( ! $is_default && Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, $id ) ) {
				NewsroomForm::button(
					'anh_newsroom_state',
					$id,
					$newsroom['active'] ? __( 'Deactivate', 'autonewshost' ) : __( 'Activate', 'autonewshost' ),
					array( 'active' => $newsroom['active'] ? '' : '1' )
				);
			}
			echo '</td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No newsroom is assigned to you.', 'autonewshost' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Assistant for a new newsroom.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function create( Actor $actor ): void {
		NewsroomForm::start( __( 'Add newsroom', 'autonewshost' ) );
		if ( ! Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, null ) ) {
			self::missing();
			return;
		}
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'A newsroom can run fully virtually: virtual staff fill every role. People are optional and can be assigned later.', 'autonewshost' ) . '</p></div>';
		$values = NewsroomForm::values(
			'anh_save_newsroom_0',
			array(
				'name'          => '',
				'description'   => '',
				'ressorts'      => array(),
				'language'      => substr( (string) get_locale(), 0, 2 ),
				'style'         => array(),
				'virtual_staff' => true,
			),
			array( 'virtual_staff' )
		);
		NewsroomForm::open( 'anh_save_newsroom', 0 );
		self::fields( $values );
		NewsroomForm::checkbox( 'virtual_staff', __( 'Virtual staff', 'autonewshost' ), $values['virtual_staff'], __( 'Create a virtual staff member for every role', 'autonewshost' ) );
		NewsroomForm::close( true, __( 'Create newsroom', 'autonewshost' ) );
	}

	/**
	 * One newsroom with its staff and real users.
	 *
	 * @param Actor $actor Who looks.
	 * @param int   $id    Newsroom id.
	 */
	private static function edit( Actor $actor, int $id ): void {
		$newsroom = NewsroomGuard::sees( $actor, $id ) ? Repository::find( $id ) : null;
		NewsroomForm::start( $newsroom ? $newsroom->name : __( 'Newsroom', 'autonewshost' ) );
		if ( ! $newsroom ) {
			self::missing();
			return;
		}
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'All newsrooms', 'autonewshost' ) . '</a></p>';
		$editable = Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, $id );
		NewsroomForm::open( 'anh_save_newsroom', $id, $editable );
		self::fields(
			NewsroomForm::values(
				'anh_save_newsroom_' . $id,
				array(
					'name'        => $newsroom->name,
					'description' => $newsroom->description,
					'ressorts'    => $newsroom->ressorts,
					'language'    => $newsroom->language,
					'style'       => $newsroom->style,
				)
			)
		);
		NewsroomForm::close( $editable, __( 'Save newsroom', 'autonewshost' ) );
		self::staff_list( $actor, $id );
		self::users( $id, $editable );
		if ( $editable && Seeder::DEFAULT_KEY !== $newsroom->key ) {
			self::delete_form( $id );
		}
	}

	/**
	 * Form that deletes a newsroom after a confirmation.
	 *
	 * @param int $id Newsroom id.
	 */
	private static function delete_form( int $id ): void {
		$sources = Feeds::ready() ? count( Feeds::sources_of( $id ) ) : 0;
		echo '<h2>' . esc_html__( 'Delete newsroom', 'autonewshost' ) . '</h2>';
		if ( Repository::shows( $id ) ) {
			echo '<p>' . esc_html__( 'This newsroom still has shows. Move them to another newsroom first, or deactivate the newsroom.', 'autonewshost' ) . '</p>';
			return;
		}
		$text = __( 'Delete this newsroom and its virtual staff for good', 'autonewshost' );
		if ( $sources ) {
			$text = sprintf(
				/* translators: 1: number of sources, 2: default newsroom. */
				_n( 'Delete this newsroom and its virtual staff for good; its %1$d source goes to "%2$s"', 'Delete this newsroom and its virtual staff for good; its %1$d sources go to "%2$s"', $sources, 'autonewshost' ),
				$sources,
				Feeds::name( Feeds::default_newsroom() )
			);
		}
		NewsroomForm::open( 'anh_delete_newsroom', $id );
		NewsroomForm::checkbox( 'confirm', __( 'Confirmation', 'autonewshost' ), false, $text );
		NewsroomForm::close( true, __( 'Delete newsroom', 'autonewshost' ) );
	}

	/**
	 * Fields of a newsroom.
	 *
	 * @param array<string,mixed> $values Values.
	 */
	private static function fields( array $values ): void {
		NewsroomForm::input( 'name', __( 'Name', 'autonewshost' ), $values['name'] );
		NewsroomForm::textarea( 'description', __( 'Description', 'autonewshost' ), $values['description'] );
		NewsroomForm::textarea( 'ressorts', __( 'Sections', 'autonewshost' ), $values['ressorts'], __( 'Sections of Cross-Source Fact Check, one per line. Empty means all.', 'autonewshost' ) );
		NewsroomForm::input( 'language', __( 'Language', 'autonewshost' ), $values['language'], __( 'Code such as de or en.', 'autonewshost' ) );
		$labels = array(
			'station_name' => __( 'Station name', 'autonewshost' ),
			'tone'         => __( 'Tone', 'autonewshost' ),
			'greeting'     => __( 'Greeting', 'autonewshost' ),
			'sign_off'     => __( 'Sign-off', 'autonewshost' ),
		);
		foreach ( Repository::STYLE_FIELDS as $field ) {
			NewsroomForm::input( 'style[' . $field . ']', $labels[ $field ], $values['style'][ $field ] ?? '' );
		}
	}

	/**
	 * Virtual staff grouped by role.
	 *
	 * @param Actor $actor    Who looks.
	 * @param int   $newsroom Newsroom id.
	 */
	private static function staff_list( Actor $actor, int $newsroom ): void {
		$editable = Matrix::allowed( $actor, Capabilities::MANAGE_STAFF, $newsroom );
		echo '<h2>' . esc_html__( 'Roles and virtual staff', 'autonewshost' ) . '</h2>';
		if ( $editable ) {
			echo '<p><a class="button" href="' . esc_url(
				self::url(
					array(
						'newsroom' => $newsroom,
						'staff'    => 'new',
					)
				)
			) . '">' . esc_html__( 'Add virtual staff member', 'autonewshost' ) . '</a></p>';
		}
		$staff = Repository::staff( $newsroom, null, false );
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Role', 'autonewshost' ) . '</th><th scope="col">' . esc_html__( 'Virtual staff', 'autonewshost' ) . '</th></tr></thead><tbody>';
		foreach ( Roles::all() as $role => $label ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
			$active = 0;
			foreach ( $staff as $member ) {
				if ( $member->role !== $role ) {
					continue;
				}
				$active += $member->active ? 1 : 0;
				echo '<div class="anh-member"><a href="' . esc_url( self::url( array( 'staff' => $member->id ) ) ) . '">' . esc_html( $member->name ) . '</a>';
				if ( ! $member->active ) {
					echo ' <em>(' . esc_html__( 'Deactivated', 'autonewshost' ) . ')</em>';
				}
				if ( $editable ) {
					NewsroomForm::button(
						'anh_staff_state',
						$member->id,
						$member->active ? __( 'Deactivate', 'autonewshost' ) : __( 'Activate', 'autonewshost' ),
						array( 'active' => $member->active ? '' : '1' )
					);
				}
				echo '</div>';
			}
			if ( ! $active ) {
				echo '<span class="anh-gap">' . esc_html__( 'No active virtual staff: this role is not covered without people.', 'autonewshost' ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Real users of a newsroom (optional).
	 *
	 * @param int  $newsroom Newsroom id.
	 * @param bool $editable Whether users can be added and removed.
	 */
	private static function users( int $newsroom, bool $editable ): void {
		echo '<h2>' . esc_html__( 'People (optional)', 'autonewshost' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'What a person may do here comes from their WordPress roles. Administrators have access to every newsroom.', 'autonewshost' ) . '</p>';
		$users = get_users(
			array(
				'meta_key' => Membership::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'  => 'display_name',
			)
		);
		$users = array_filter( $users, static fn( $user ): bool => Membership::has( (int) $user->ID, $newsroom ) );
		if ( ! $users ) {
			echo '<p>' . esc_html__( 'Nobody is assigned. The newsroom runs fully virtually.', 'autonewshost' ) . '</p>';
		} else {
			$roles = Definitions::all();
			echo '<table class="widefat striped"><tbody>';
			foreach ( $users as $user ) {
				$names = array();
				foreach ( $roles as $key => $role ) {
					if ( in_array( Definitions::slug( $key ), (array) $user->roles, true ) ) {
						$names[] = Roles::all()[ $key ] ?? $role['name'];
					}
				}
				echo '<tr><td>' . esc_html( $user->display_name ) . '</td><td>' . esc_html( implode( ', ', $names ) ) . '</td><td>';
				if ( $editable ) {
					NewsroomForm::button( 'anh_remove_user', $newsroom, __( 'Remove', 'autonewshost' ), array( 'user_id' => (int) $user->ID ) );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( $editable ) {
			NewsroomForm::open( 'anh_add_user', $newsroom );
			NewsroomForm::input( 'login', __( 'User name or e-mail address', 'autonewshost' ), '' );
			NewsroomForm::close( true, __( 'Assign user', 'autonewshost' ) );
		}
	}

	/**
	 * One virtual staff member, new ($id 0) or existing.
	 *
	 * @param Actor $actor    Who looks.
	 * @param int   $id       Staff id.
	 * @param int   $newsroom Newsroom of a new member.
	 */
	private static function member( Actor $actor, int $id, int $newsroom ): void {
		$member   = $id ? Repository::member( $id ) : null;
		$newsroom = $member ? $member->newsroom_id : $newsroom;
		$editable = Matrix::allowed( $actor, Capabilities::MANAGE_STAFF, $newsroom );
		$visible  = ( ! $id || $member ) && NewsroomGuard::sees( $actor, $newsroom ) && Repository::find( $newsroom ) && ( $id || $editable );
		NewsroomForm::start( $visible && $member ? $member->name : __( 'Virtual staff member', 'autonewshost' ) );
		if ( ! $visible ) {
			self::missing();
			return;
		}
		echo '<p><a href="' . esc_url( self::url( array( 'newsroom' => $newsroom ) ) ) . '">' . esc_html__( 'Back to the newsroom', 'autonewshost' ) . '</a></p>';
		$values = NewsroomForm::values(
			'anh_save_staff_' . $id,
			array(
				'name'      => $member ? $member->name : '',
				'role'      => $member ? $member->role : Roles::EDITOR,
				'biography' => $member ? $member->biography : '',
				'voice'     => $member ? $member->voice : '',
				'images'    => $member ? implode( ', ', $member->images ) : '',
				'duties'    => $member ? $member->duties : array(),
			)
		);
		NewsroomForm::open( 'anh_save_staff', $id, $editable );
		if ( ! $id ) {
			printf( '<input type="hidden" name="newsroom_id" value="%d">', (int) $newsroom );
		}
		NewsroomForm::input( 'name', __( 'Name', 'autonewshost' ), $values['name'] );
		NewsroomForm::select( 'role', __( 'Role', 'autonewshost' ), $values['role'], Roles::all() );
		NewsroomForm::textarea( 'biography', __( 'Biography', 'autonewshost' ), $values['biography'] );
		NewsroomForm::input( 'voice', __( 'Voice identifier', 'autonewshost' ), $values['voice'] );
		NewsroomForm::input( 'images', __( 'Images', 'autonewshost' ), $values['images'], __( 'Ids of images in the media library, separated by commas.', 'autonewshost' ) );
		if ( $editable && current_user_can( 'upload_files' ) ) {
			echo '<tr><th></th><td><button type="button" class="button" id="anh-pick-images" data-title="' . esc_attr__( 'Choose images', 'autonewshost' ) . '">' . esc_html__( 'Choose from media library', 'autonewshost' ) . '</button></td></tr>';
		}
		NewsroomForm::textarea( 'duties', __( 'Responsibilities', 'autonewshost' ), $values['duties'], __( 'One per line.', 'autonewshost' ) );
		NewsroomForm::close( $editable, __( 'Save staff member', 'autonewshost' ) );
	}

	/**
	 * Message for something that does not exist or is not the actor's.
	 */
	private static function missing(): void {
		echo '<p>' . esc_html__( 'Not found, or you have no access.', 'autonewshost' ) . '</p>';
	}
}
