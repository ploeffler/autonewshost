<?php
/**
 * REST routes for the area "Redaktion": newsrooms, their virtual staff and their people.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomActions;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\PreviewActions;
use Autonewshost\Admin\StaffActions;
use Autonewshost\Anchor\Lora;
use Autonewshost\Anchor\Missing;
use Autonewshost\Anchor\Wizard;
use Autonewshost\Approval\Policy;
use Autonewshost\Fal\Loras;
use Autonewshost\Fal\LoraSource;
use Autonewshost\Fal\Module as FalModule;
use Autonewshost\Fal\Shelf\People;
use Autonewshost\Fal\Shelf\Rooms;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Fal\Shelf\Statement;
use Autonewshost\I18n\Voices;
use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Newsdesk\Publish\Categories;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Newsroom;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Publish\Telegram\Actions as TelegramActions;
use Autonewshost\Publish\Telegram\Config as Telegram;
use Autonewshost\Publish\Telegram\Route;
use Autonewshost\Render\Avatar\Config as AvatarConfig;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Render\Avatar\Module as AvatarModule;
use Autonewshost\Render\Avatar\Page as Avatars;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Definitions;
use Autonewshost\Roles\Grants;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Access;
use Autonewshost\Staff\Presenters;
use Autonewshost\Style\Styles;
use Autonewshost\Writing\Draft;
use Autonewshost\Writing\Persons;
use Autonewshost\Writing\Preview;
use Autonewshost\Writing\Sample;
use Autonewshost\Writing\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Checks and changes are in NewsroomActions and StaffActions. The list of people is only for
 * those who manage the newsroom.
 */
final class Redaktion extends Controller {

	/**
	 * Pictures the render scripts can use.
	 */
	private const IMAGES = array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'webp'     => 'image/webp',
	);

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$newsroom = '/redaktion/(?P<id>\d+)';
		$staff    = '/redaktion/mitarbeiter';
		$anchors  = '/redaktion/anchor';
		$anchor   = $anchors . '/(?P<draft>[0-9a-f-]{36})';
		return array(
			array( 'GET', '/redaktion', Capabilities::VIEW, 'index' ),
			array( 'GET', '/redaktion/auswahl', Capabilities::VIEW, 'choices' ),
			array( 'GET', $newsroom, Capabilities::VIEW, 'show' ),
			array( 'POST', '/redaktion', Capabilities::MANAGE_NEWSROOMS, 'create' ),
			array( 'POST', $newsroom, Capabilities::MANAGE_NEWSROOMS, 'update' ),
			array( 'DELETE', $newsroom, Capabilities::MANAGE_NEWSROOMS, 'delete' ),
			array( 'POST', $newsroom . '/status', Capabilities::MANAGE_NEWSROOMS, 'status' ),
			array( 'POST', $newsroom . '/freigaberegeln', Capabilities::MANAGE_NEWSROOMS, 'release_rules' ),
			array( 'POST', $newsroom . '/telegram', Capabilities::MANAGE_DISTRIBUTION, 'telegram' ),
			array( 'GET', $newsroom . '/ablage', Capabilities::MANAGE_SETTINGS, 'collections' ),
			array( 'POST', $newsroom . '/ablage', Capabilities::MANAGE_SETTINGS, 'assign_collection' ),
			array( 'GET', $newsroom . '/personen', Capabilities::MANAGE_NEWSROOMS, 'people' ),
			array( 'POST', $newsroom . '/personen', Capabilities::MANAGE_NEWSROOMS, 'save_person' ),
			array( 'DELETE', $newsroom . '/personen/(?P<user>\d+)', Capabilities::MANAGE_NEWSROOMS, 'remove_person' ),
			array( 'POST', $newsroom . '/rollenvergabe', Capabilities::MANAGE_NEWSROOMS, 'delegate_roles' ),
			array( 'GET', $newsroom . '/schreibhilfe', Capabilities::MANAGE_NEWSROOMS, 'help' ),
			array( 'POST', $newsroom . '/schreibhilfe/entwurf', Capabilities::MANAGE_NEWSROOMS, 'draft' ),
			array( 'POST', $newsroom . '/schreibhilfe/vorschau', Capabilities::MANAGE_NEWSROOMS, 'preview' ),
			array( 'POST', $newsroom . '/schreibhilfe/hoerprobe', Capabilities::MANAGE_NEWSROOMS, 'sample' ),
			array( 'GET', $staff, Capabilities::VIEW, 'staff' ),
			array( 'POST', $staff, Capabilities::MANAGE_STAFF, 'create_member' ),
			array( 'GET', $staff . '/(?P<id>\d+)', Capabilities::VIEW, 'member' ),
			array( 'POST', $staff . '/(?P<id>\d+)', Capabilities::MANAGE_STAFF, 'update_member' ),
			array( 'POST', $staff . '/(?P<id>\d+)/status', Capabilities::MANAGE_STAFF, 'member_status' ),
			array( 'POST', $staff . '/(?P<id>\d+)/aussehen', Capabilities::MANAGE_STAFF, 'member_look' ),
			array( 'POST', $staff . '/(?P<id>\d+)/figur', Capabilities::MANAGE_STAFF, 'member_figure' ),
			array( 'POST', $staff . '/(?P<id>\d+)/bild', Capabilities::MANAGE_STAFF, 'add_image' ),
			array( 'POST', $staff . '/(?P<id>\d+)/lora', Capabilities::MANAGE_STAFF, 'save_lora' ),
			array( 'DELETE', $staff . '/(?P<id>\d+)/lora', Capabilities::MANAGE_STAFF, 'remove_lora' ),
			array( 'POST', $staff . '/(?P<id>\d+)/ablage', Capabilities::MANAGE_STAFF, 'member_shelf' ),
			array( 'POST', $staff . '/(?P<id>\d+)/herkunft', Capabilities::MANAGE_STAFF, 'member_statement' ),
			array( 'GET', $staff . '/(?P<id>\d+)/schreibhilfe', Capabilities::MANAGE_STAFF, 'member_help' ),
			array( 'POST', $staff . '/(?P<id>\d+)/schreibhilfe/entwurf', Capabilities::MANAGE_STAFF, 'member_draft' ),
			array( 'POST', $staff . '/(?P<id>\d+)/schreibhilfe/vorschau', Capabilities::MANAGE_STAFF, 'member_preview' ),
			array( 'POST', $staff . '/(?P<id>\d+)/schreibhilfe/hoerprobe', Capabilities::MANAGE_STAFF, 'member_sample' ),
			array( 'GET', $anchors, Capabilities::MANAGE_STAFF, 'anchors' ),
			array( 'POST', $anchors, Capabilities::MANAGE_STAFF, 'start_anchor' ),
			array( 'GET', $anchor, Capabilities::MANAGE_STAFF, 'anchor' ),
			array( 'POST', $anchor, Capabilities::MANAGE_STAFF, 'save_anchor' ),
			array( 'DELETE', $anchor, Capabilities::MANAGE_STAFF, 'discard_anchor' ),
			array( 'POST', $anchor . '/preis', Capabilities::MANAGE_STAFF, 'price_anchor' ),
			array( 'POST', $anchor . '/bilder', Capabilities::MANAGE_STAFF, 'order_anchor' ),
			array( 'POST', $anchor . '/bilder/(?P<job>[0-9a-f-]{36})', Capabilities::MANAGE_STAFF, 'fetch_anchor' ),
			array( 'POST', $anchor . '/ausschnitt', Capabilities::MANAGE_STAFF, 'cut_anchor' ),
			array( 'POST', $anchor . '/hochladen', Capabilities::MANAGE_STAFF, 'upload_anchor' ),
			array( 'POST', $anchor . '/lora', Capabilities::MANAGE_STAFF, 'save_anchor_lora' ),
			array( 'DELETE', $anchor . '/lora', Capabilities::MANAGE_STAFF, 'remove_anchor_lora' ),
			array( 'POST', $anchor . '/hoerprobe', Capabilities::MANAGE_STAFF, 'speak_anchor' ),
			array( 'POST', $anchor . '/video', Capabilities::MANAGE_STAFF, 'film_anchor' ),
			array( 'GET', $anchor . '/video', Capabilities::MANAGE_STAFF, 'anchor_video' ),
			array( 'POST', $anchor . '/uebernehmen', Capabilities::MANAGE_STAFF, 'adopt_anchor' ),
		);
	}

	/**
	 * List of newsrooms. Filter: active.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ): \WP_REST_Response {
		$active = self::filter( $request, 'active' );
		$rooms  = array_filter( self::newsrooms( $actor ), static fn( array $room ): bool => '' === $active || rest_sanitize_boolean( $active ) === $room['active'] );
		return self::slice( $request, $rooms, static fn( array $room ): array => self::data( $actor, $room ) );
	}

	/**
	 * Labels for the choices of the forms.
	 *
	 * @return array<string,mixed>
	 */
	public static function choices(): array {
		$roles  = Roles::all();
		$access = array();
		foreach ( Definitions::all() as $key => $role ) {
			$access[ $key ] = $roles[ $key ] ?? $role['name'];
		}
		return array(
			'role'            => $roles,
			'access_role'     => $access,
			'figures'         => Looks::FIGURES,
			// Only yes or no, also for who may not see the settings of the service.
			'lips_by_service' => AvatarModule::ready(),
			// By language, the default of each one first.
			'voices'          => Voices::all(),
		);
	}

	/**
	 * One newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		return self::done( $actor, self::id( $request ) );
	}

	/**
	 * Data of a newsroom, for whoever sees it.
	 *
	 * @param Actor         $actor  Who asks.
	 * @param int|\WP_Error $result Newsroom id, or the error of a change.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function done( Actor $actor, $result ) {
		$room = is_wp_error( $result ) ? $result : self::newsroom_for( $actor, $result, Capabilities::VIEW );
		return is_wp_error( $room ) ? $room : self::data( $actor, $room );
	}

	/**
	 * A newsroom in which the actor holds a right.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Newsroom id.
	 * @param string $cap   Capability.
	 * @return array{id:int,name:string,active:bool}|\WP_Error
	 */
	private static function newsroom_for( Actor $actor, int $id, string $cap ) {
		$room = NewsroomGuard::newsrooms()[ $id ] ?? null;
		if ( ! $room ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, $cap, $id );
		return $denied ? $denied : $room;
	}

	/**
	 * Data of one newsroom. A deactivated one has only id, name and state.
	 *
	 * @param Actor                                 $actor Who asks.
	 * @param array{id:int,name:string,active:bool} $room  Newsroom.
	 * @return array<string,mixed>
	 */
	private static function data( Actor $actor, array $room ): array {
		$id       = $room['id'];
		$newsroom = Repository::find( $id );
		return $room + ( $newsroom ? array(
			'key'         => $newsroom->key,
			'description' => $newsroom->description,
			'ressorts'    => $newsroom->ressorts,
			'language'    => $newsroom->language,
			'style'       => $newsroom->style,
		) : array() ) + array(
			// The default newsroom takes over the sources of deleted ones and always stays.
			'default'  => Seeder::DEFAULT_KEY === get_post_meta( $id, Repository::META_KEY, true ),
			'release'  => Policy::newsroom( $id ),
			'telegram' => self::telegram_data( $actor, $id ),
			'shelf'    => self::shelf_data( $actor, $id, null !== $newsroom ),
			'can'      => array(
				'release' => PreviewActions::may_release( $actor, Capabilities::MANAGE_NEWSROOMS, $id ),
			) + self::can(
				$actor,
				$id,
				array(
					'edit'       => Capabilities::MANAGE_NEWSROOMS,
					'staff'      => Capabilities::MANAGE_STAFF,
					'newsletter' => Capabilities::MANAGE_NEWSLETTER,
				)
			),
		);
	}

	/**
	 * The Telegram connection that applies to a newsroom: name and state, never credentials.
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Newsroom id.
	 * @return array<string,mixed>|null Null for those who manage neither newsroom nor distribution.
	 */
	private static function telegram_data( Actor $actor, int $id ): ?array {
		$edit = Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, $id );
		if ( ! $edit && ! Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, $id ) ) {
			return null;
		}
		$c      = Telegram::connection( $id );
		$status = $c ? StatusStore::get( $c->id ) : null;
		$state  = $status ? $status->state : Status::UNCHECKED;
		$state  = $c && ! $c->enabled ? 'off' : $state;
		return array(
			'connection' => $c ? array(
				'name'        => $c->label,
				'own'         => null !== $c->newsrooms,
				'state'       => $state,
				'state_label' => ConnectionsPage::state_text( $state ),
			) : null,
			'problem'    => (string) ( Route::connection_problem( $c ) ?? ( Status::ERROR === $state ? Secrets::mask( (string) $status->error, $c ) : '' ) ),
			'chat'       => (string) ( Telegram::all()['newsroom_chats'][ $id ] ?? '' ),
			// The chat for all newsrooms counts only together with the connection for all.
			'default'    => null === $c?->newsrooms && '' !== (string) Telegram::all()['chat'],
			'can_edit'   => $edit,
		);
	}

	/**
	 * The collection of a newsroom at fal and the people kept there.
	 *
	 * @param Actor $actor  Who asks.
	 * @param int   $id     Newsroom id.
	 * @param bool  $active Whether the newsroom is active.
	 * @return array<string,mixed>|null Null for those who do not manage the newsroom, and if nothing is or was kept at fal.
	 */
	private static function shelf_data( Actor $actor, int $id, bool $active ): ?array {
		if ( ! Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, $id ) ) {
			return null;
		}
		$collection = $active ? Rooms::data( $id ) : null;
		$kept       = count( People::kept( $id ) );
		return $collection || $kept ? array(
			'collection' => $collection,
			'kept'       => $kept,
			'can_assign' => user_can( $actor->user_id, FalModule::CAPABILITY ),
		) : null;
	}

	/**
	 * Collections of the fal account that can be assigned to a newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<int,array{id:string,name:string}>|\WP_Error
	 */
	public static function collections( Actor $actor, \WP_REST_Request $request ) {
		$room = self::newsroom_for_fal( $actor, $request );
		return is_wp_error( $room ) ? $room : Rooms::choices();
	}

	/**
	 * A newsroom for those who may see the collections of the fal account: administrators only,
	 * because the account can hold those of other projects.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{id:int,name:string,active:bool}|\WP_Error
	 */
	private static function newsroom_for_fal( Actor $actor, \WP_REST_Request $request ) {
		return user_can( $actor->user_id, FalModule::CAPABILITY ) ? self::newsroom_for( $actor, self::id( $request ), Capabilities::MANAGE_NEWSROOMS ) : self::forbidden();
	}

	/**
	 * Assigns a collection of the fal account to a newsroom: `collection`, empty for its own one.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function assign_collection( Actor $actor, \WP_REST_Request $request ) {
		$room = self::newsroom_for_fal( $actor, $request );
		if ( is_wp_error( $room ) ) {
			return $room;
		}
		$collection = self::input( $request )['collection'] ?? null;
		if ( ! is_string( $collection ) ) {
			/* translators: %s: name of a field. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The field "%s" is missing.', 'autonewshost' ), 'collection' ) ) );
		}
		return self::done( $actor, Rooms::assign( $actor, $room['id'], $collection ) ?? $room['id'] );
	}

	/**
	 * Telegram chat of a newsroom: `chat`, empty for the general one.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function telegram( Actor $actor, \WP_REST_Request $request ) {
		$room = self::newsroom_for( $actor, self::id( $request ), Capabilities::MANAGE_DISTRIBUTION );
		if ( is_wp_error( $room ) ) {
			return $room;
		}
		$chat = self::input( $request )['chat'] ?? null;
		if ( ! is_string( $chat ) ) {
			/* translators: %s: name of a field. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The field "%s" is missing.', 'autonewshost' ), 'chat' ) ) );
		}
		$saved = TelegramActions::save( $actor, array( 'newsroom_chats' => array( $room['id'] => $chat ) ) );
		return self::done( $actor, is_wp_error( $saved ) ? $saved : $room['id'] );
	}

	/**
	 * Creates a newsroom: `name`, `description`, `ressorts`, `language`, `style`, `virtual_staff`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create( Actor $actor, \WP_REST_Request $request ) {
		return self::done( $actor, NewsroomActions::save_newsroom( $actor, self::switches( self::input( $request ), array( 'virtual_staff' ) ) ) );
	}

	/**
	 * Changes a newsroom; fields that are left out stay.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update( Actor $actor, \WP_REST_Request $request ) {
		$id   = self::id( $request );
		$room = self::newsroom_for( $actor, $id, Capabilities::MANAGE_NEWSROOMS );
		if ( is_wp_error( $room ) ) {
			return $room;
		}
		$input  = self::input( $request );
		$stored = Repository::find( $id );
		if ( $stored ) {
			// The repository keeps the fields of the style that are left out; a tone that was not
			// sent must not count as confirmed.
			$input += array( 'style' => array() ) + get_object_vars( $stored );
		}
		return self::done( $actor, NewsroomActions::save_newsroom( $actor, $input, $id ) );
	}

	/**
	 * Deletes a newsroom with its virtual staff: `confirmed` must be true. Its sources go to the
	 * default newsroom. Entries at fal always stay; `fal` tells whose there were.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{deleted:int,fal:array{names:string[],link:string}}|\WP_Error
	 */
	public static function delete( Actor $actor, \WP_REST_Request $request ) {
		$room = self::newsroom_for( $actor, self::id( $request ), Capabilities::MANAGE_NEWSROOMS );
		if ( is_wp_error( $room ) ) {
			return $room;
		}
		$input   = self::switches( self::input( $request ) + array( 'confirmed' => self::filter( $request, 'confirmed' ) ), array( 'confirmed' ) );
		$kept    = People::kept( $room['id'] );
		$deleted = NewsroomActions::delete_newsroom( $actor, $room['id'], $input['confirmed'] );
		return is_wp_error( $deleted ) ? $deleted : array(
			'deleted' => $deleted,
			'fal'     => array(
				'names' => $kept,
				'link'  => Shelf::LINK,
			),
		);
	}

	/**
	 * Activates or deactivates a newsroom: `active`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function status( Actor $actor, \WP_REST_Request $request ) {
		$room   = self::newsroom_for( $actor, self::id( $request ), Capabilities::MANAGE_NEWSROOMS );
		$active = is_wp_error( $room ) ? $room : self::active( $request );
		return self::done( $actor, is_wp_error( $active ) ? $active : NewsroomActions::set_newsroom_active( $actor, $room['id'], $active ) );
	}

	/**
	 * Strictest level of a newsroom: `level`, `breaking_level`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function release_rules( Actor $actor, \WP_REST_Request $request ) {
		$room = self::newsroom_for( $actor, self::id( $request ), Capabilities::MANAGE_NEWSROOMS );
		if ( is_wp_error( $room ) ) {
			return $room;
		}
		return self::done( $actor, PreviewActions::run( $actor, 'anh_newsroom_release', $room['id'], self::input( $request ) + Policy::newsroom( $room['id'] ) ) );
	}

	/**
	 * People assigned to a newsroom with their roles there, the roles the actor can give, why they
	 * cannot give any (`refusal`), and for administrators whether the editors-in-chief may.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{people:array<int,array<string,mixed>>,roles:string[],refusal:string,delegated:bool|null}|\WP_Error
	 */
	public static function people( Actor $actor, \WP_REST_Request $request ) {
		$room = self::newsroom_for( $actor, self::id( $request ), Capabilities::MANAGE_NEWSROOMS );
		if ( is_wp_error( $room ) ) {
			return $room;
		}
		$id = $room['id'];
		return array(
			'people'    => array_map(
				static function ( \WP_User $user ) use ( $actor, $id ): array {
					$refusal = Grants::refusal( $actor, $id, array(), (int) $user->ID );
					return array(
						'id'             => (int) $user->ID,
						'name'           => (string) $user->display_name,
						'login'          => (string) $user->user_login,
						'roles'          => Access::roles( (int) $user->ID, $id ),
						// Without a role somebody can still have rights from their WordPress account.
						'access'         => Matrix::user_allowed( (int) $user->ID, Capabilities::VIEW, $id ),
						'can_edit_roles' => '' === $refusal,
						'refusal'        => $refusal,
					);
				},
				Access::members( $id )
			),
			'roles'     => array_values( array_filter( array_keys( Definitions::all() ), static fn( string $role ): bool => '' === Grants::refusal( $actor, $id, array( $role ) ) ) ),
			'refusal'   => Grants::refusal( $actor, $id, array() ),
			'delegated' => user_can( $actor->user_id, 'manage_options' ) ? Grants::delegated( $id ) : null,
		);
	}

	/**
	 * Assigns a person or changes their roles: `login` or `user_id`, and `roles` for this newsroom,
	 * at least one.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save_person( Actor $actor, \WP_REST_Request $request ) {
		$room  = self::newsroom_for( $actor, self::id( $request ), Capabilities::MANAGE_NEWSROOMS );
		$saved = is_wp_error( $room ) ? $room : StaffActions::save_access( $actor, $room['id'], self::input( $request ) );
		return is_wp_error( $saved ) ? $saved : self::people( $actor, $request );
	}

	/**
	 * Takes a person out of a newsroom; the user stays.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function remove_person( Actor $actor, \WP_REST_Request $request ) {
		$room    = self::newsroom_for( $actor, self::id( $request ), Capabilities::MANAGE_NEWSROOMS );
		$removed = is_wp_error( $room ) ? $room : NewsroomActions::remove_user( $actor, $room['id'], self::id( $request, 'user' ) );
		return is_wp_error( $removed ) ? $removed : self::people( $actor, $request );
	}

	/**
	 * Whether the editors-in-chief of a newsroom may hand out roles: `active`. Only for administrators.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function delegate_roles( Actor $actor, \WP_REST_Request $request ) {
		$room   = self::newsroom_for( $actor, self::id( $request ), Capabilities::MANAGE_NEWSROOMS );
		$active = is_wp_error( $room ) ? $room : self::active( $request );
		$saved  = is_wp_error( $active ) ? $active : StaffActions::delegate_roles( $actor, $room['id'], $active );
		return is_wp_error( $saved ) ? $saved : self::people( $actor, $request );
	}

	/**
	 * List of virtual staff. Filters: newsroom, role, active.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function staff( Actor $actor, \WP_REST_Request $request ) {
		$rooms  = self::newsrooms( $actor );
		$chosen = (int) self::filter( $request, 'newsroom' );
		if ( $chosen && ! isset( $rooms[ $chosen ] ) ) {
			return self::forbidden();
		}
		$role   = self::filter( $request, 'role' );
		$active = self::filter( $request, 'active' );
		$staff  = array();
		foreach ( $chosen ? array( $chosen ) : array_keys( $rooms ) as $id ) {
			$staff = array_merge( $staff, Repository::staff( $id, null, false ) );
		}
		$staff = array_filter(
			$staff,
			static fn( StaffMember $member ): bool => ( '' === $role || $member->role === $role )
				&& ( '' === $active || rest_sanitize_boolean( $active ) === $member->active )
		);
		return self::slice( $request, $staff, static fn( StaffMember $member ): array => self::member_data( $actor, $member ) );
	}

	/**
	 * A virtual staff member in a newsroom where the actor holds a right.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Staff id.
	 * @param string $cap   Capability.
	 * @return StaffMember|\WP_Error
	 */
	private static function member_for( Actor $actor, int $id, string $cap ) {
		$member = Repository::member( $id );
		if ( ! $member ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, $cap, $member->newsroom_id );
		return $denied ? $denied : $member;
	}

	/**
	 * One virtual staff member.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function member( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::VIEW );
		return is_wp_error( $member ) ? $member : self::member_data( $actor, $member );
	}

	/**
	 * Data of one virtual staff member.
	 *
	 * @param Actor       $actor  Who asks.
	 * @param StaffMember $member Member.
	 * @return array<string,mixed>
	 */
	private static function member_data( Actor $actor, StaffMember $member ): array {
		$data               = get_object_vars( $member );
		$data['role_label'] = Roles::all()[ $member->role ] ?? $member->role;
		$data['image_urls'] = array_values( array_filter( array_map( static fn( int $image ): string => (string) wp_get_attachment_image_url( $image, 'medium' ), $member->images ) ) );
		$data['pictures']   = array();
		foreach ( $member->images as $image ) {
			$data['pictures'][] = array(
				'id'  => $image,
				'url' => (string) wp_get_attachment_image_url( $image, 'medium' ),
			);
		}
		$data['appearance']     = Presenters::appearance( $member->id );
		$data['speaking_style'] = Presenters::speaking_style( $member->id );
		$data['motion_prompt']  = Repository::motion_prompt( $member->id );
		$data['weekdays']       = Presenters::weekdays( $member->id );
		$data                  += Presenters::style( $member->id );
		$data['style_name']     = array_column( Styles::choices(), 'name', 'id' )[ $data['style'] ] ?? '';
		$data['avatar']         = Looks::get( $member->id );
		if ( Roles::PRESENTER === $member->role ) {
			$data['figure'] = self::figure_data( $member );
		}
		$data['can']['edit'] = null === NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $member->newsroom_id );
		if ( $data['can']['edit'] && Roles::PRESENTER === $member->role ) {
			$data['lora']      = Loras::describe( Lora::of_member( $member->id ) );
			$data['lora_form'] = Loras::form();
		}
		if ( $data['can']['edit'] ) {
			$data['shelf'] = People::data( $member );
		}
		$data['shows'] = Roles::PRESENTER === $member->role ? self::member_shows( $member ) : array();
		// What the person still needs, with the place where it is added, see Anchor\Missing.
		$data['missing'] = Roles::PRESENTER === $member->role ? Missing::of( (int) $member->id ) : array();
		return $data;
	}

	/**
	 * The digital figure of a presenter: the marked pictures, the voice, and what the chosen
	 * video model uses of it.
	 *
	 * @param StaffMember $member Presenter.
	 * @return array{roles:object,model:string,all:bool,ready:bool,voice:string,left_out:int}
	 */
	private static function figure_data( StaffMember $member ): array {
		$driver = AvatarConfig::driver();
		$model  = $driver instanceof SoundDriver ? ( $driver->models()[ AvatarConfig::model() ] ?? array() ) : array();
		$roles  = Figure::of( $member->id );
		$paid   = (string) ( AvatarConfig::all()['voices'][ $member->id ] ?? '' );
		$voice  = $driver instanceof SoundDriver ? (string) ( $driver->speech()['voices'][ $paid ] ?? '' ) : '';
		return array(
			'roles'    => $roles,
			'model'    => (string) ( $model['label'] ?? '' ),
			'all'      => Figure::capacity( $model ) > 1,
			'ready'    => AvatarModule::ready(),
			'voice'    => '' !== $voice ? $voice : $member->voice,
			'left_out' => count( $roles ) - count( Figure::usable( $member->id, $roles ) ),
		);
	}

	/**
	 * Marks the pictures of the digital figure: `front`, `side` and `full`, each a picture of the
	 * presenter or 0.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function member_figure( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		if ( Roles::PRESENTER !== $member->role ) {
			return NewsroomGuard::invalid( array( __( 'This presenter does not exist.', 'autonewshost' ) ) );
		}
		Figure::save( $member->id, self::input( $request ) );
		NewsroomGuard::log( $actor, 'staff', $member->id, 'figure_updated' );
		return self::member_data( $actor, $member );
	}

	/**
	 * Shows a presenter can be seen in.
	 *
	 * @param StaffMember $member Presenter.
	 * @return array<int,array{id:int,title:string}>
	 */
	private static function member_shows( StaffMember $member ): array {
		$shows = array();
		foreach ( Repository::shows( $member->newsroom_id ) as $show ) {
			$chosen = Presenters::of_show( $show )['ids'];
			if ( ! $chosen || in_array( $member->id, $chosen, true ) ) {
				$shows[] = array(
					'id'    => $show,
					'title' => Template::get( $show )['title'],
				);
			}
		}
		return $shows;
	}

	/**
	 * Imports a LoRA for a presenter: `source` (hub, url, file), `address` or the file `file`, `base`,
	 * `base_name`, `trigger`, `scale`, `licence`, `base_licence`, `confirmed`. Without `source` the
	 * details of the stored one are changed.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save_lora( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		$member = is_wp_error( $member ) ? $member : ( self::dropped( $request ) ?? $member );
		$saved  = is_wp_error( $member ) ? $member : Lora::save_member( $actor, $member, self::input( $request ), $request->get_file_params()['file'] ?? null );
		return is_wp_error( $saved ) ? $saved : self::member_data( $actor, $member );
	}

	/**
	 * Removes the LoRA of a presenter and its file here. Pictures stay.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function remove_lora( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		Lora::remove_member( $actor, $member );
		return self::member_data( $actor, $member );
	}

	/**
	 * Error for a file so large that PHP dropped the whole request body, with the fields in it.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private static function dropped( \WP_REST_Request $request ): ?\WP_Error {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
		$sent  = absint( $_SERVER['CONTENT_LENGTH'] ?? 0 );
		return $limit > 0 && $sent > $limit && ! self::input( $request ) ? NewsroomGuard::invalid( array( LoraSource::too_large() ) ) : null;
	}

	/**
	 * Creates a virtual staff member: `newsroom_id`, `name`, `role`, `biography`, `voice`, `images`,
	 * `duties`; presenters also `appearance`, `speaking_style`, `weekdays`, `style` and `style_text`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create_member( Actor $actor, \WP_REST_Request $request ) {
		return self::save_member( $actor, self::input( $request ), null );
	}

	/**
	 * Changes a virtual staff member; fields that are left out stay.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update_member( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		return is_wp_error( $member ) ? $member : self::save_member( $actor, self::input( $request ), $member );
	}

	/**
	 * Stores a virtual staff member.
	 *
	 * @param Actor               $actor  Who asks.
	 * @param array<string,mixed> $input  Fields sent.
	 * @param StaffMember|null    $member Member as stored, null for a new one.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function save_member( Actor $actor, array $input, ?StaffMember $member ) {
		$id     = $member ? $member->id : 0;
		$input += $member ? get_object_vars( $member ) : array();
		if ( is_array( $input['images'] ?? null ) ) {
			$input['images'] = implode( ',', array_filter( $input['images'], 'is_scalar' ) );
		}
		// Checked before anything is stored, so that a refused style leaves the other fields as they are.
		$errors = array();
		StaffActions::look( $input, Presenters::style( $id ), $errors );
		$saved = $errors ? NewsroomGuard::invalid( $errors ) : NewsroomActions::save_staff( $actor, $input, $id );
		if ( ! is_wp_error( $saved ) && Roles::PRESENTER === Repository::member( $saved )->role && array_intersect_key( $input, array_flip( array( 'appearance', 'speaking_style', 'motion_prompt', 'weekdays', 'style', 'style_text' ) ) ) ) {
			$input += array(
				'appearance' => Presenters::appearance( $saved ),
				'weekdays'   => Presenters::weekdays( $saved ),
				'voice'      => '',
			);
			$saved  = StaffActions::save_presenter( $actor, $saved, $input );
		}
		return is_wp_error( $saved ) ? $saved : self::member_data( $actor, Repository::member( $saved ) );
	}

	/**
	 * Activates or deactivates a virtual staff member: `active`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function member_status( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		$active = is_wp_error( $member ) ? $member : self::active( $request );
		$saved  = is_wp_error( $active ) ? $active : NewsroomActions::set_staff_active( $actor, $member->id, $active );
		return is_wp_error( $saved ) ? $saved : self::member_data( $actor, Repository::member( $saved ) );
	}

	/**
	 * How a presenter appears in videos: `look` (empty, a figure or "picture") and `mouth`
	 * (x, y, width, height as shares of the first picture). What is left out stays.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function member_look( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		$saved  = is_wp_error( $member ) ? $member : Avatars::save_look( $actor, $member->id, self::input( $request ) + array( 'look' => Looks::get( $member->id )['look'] ) );
		return is_wp_error( $saved ) ? $saved : self::member_data( $actor, $member );
	}

	/**
	 * Transfers a person to fal again or settles a difference: `action` (check, anh, fal, new),
	 * `version` (of the entry at fal, for anh and fal), `confirmed` (right of use, for fal).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function member_shelf( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		$error  = is_wp_error( $member ) ? $member : People::decide( $actor, $member, self::input( $request ) );
		return $error ?? self::member_data( $actor, Repository::member( $member->id ) );
	}

	/**
	 * Whether a person is invented or real: `kind` (invented, real), `consent` (of a real person,
	 * which also covers the transfer of the pictures to fal).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function member_statement( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		$input = self::switches( self::input( $request ) + array( 'consent' => false ), array( 'consent' ) );
		$kind  = NewsroomGuard::text( $input['kind'] ?? '' );
		if ( ! in_array( $kind, array( Statement::INVENTED, Statement::REAL ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Say whether the person is invented or real.', 'autonewshost' ) ) );
		}
		Statement::save( $actor, $member->id, $kind, $input['consent'] );
		NewsroomGuard::log( $actor, 'staff', $member->id, 'person_statement', array( 'kind' => $kind ) );
		return self::member_data( $actor, $member );
	}

	/**
	 * Adds a picture, sent as the file `file`, to a virtual staff member. Newsroom roles have no
	 * access to the media library; the right to manage staff is enough for this one use.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function add_image( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member_for( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$file = self::picture_file( $request );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$image = media_handle_sideload(
			array(
				'name'     => $file['name'],
				'tmp_name' => $file['tmp_name'],
				'size'     => (int) filesize( $file['tmp_name'] ),
				'error'    => UPLOAD_ERR_OK,
			),
			0,
			$member->name
		);
		if ( is_wp_error( $image ) ) {
			return NewsroomGuard::invalid( array( $image->get_error_message() ) );
		}
		$saved = self::save_member( $actor, array( 'images' => array_merge( $member->images, array( $image ) ) ), $member );
		if ( is_wp_error( $saved ) ) {
			// Uploaded a moment ago in this request, nothing uses it yet.
			wp_delete_attachment( $image, true );
		}
		return $saved;
	}

	/**
	 * The uploaded picture, checked by its content.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{name:string,tmp_name:string}|\WP_Error
	 */
	private static function picture_file( \WP_REST_Request $request ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = $request->get_file_params()['file'] ?? null;
		if ( ! is_array( $file ) || ! is_string( $file['tmp_name'] ?? null ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return NewsroomGuard::invalid( array( __( 'The picture did not arrive. It may be too large.', 'autonewshost' ) ) );
		}
		$name = sanitize_file_name( NewsroomGuard::text( $file['name'] ?? '' ) );
		$type = wp_check_filetype_and_ext( $file['tmp_name'], $name, self::IMAGES );
		if ( ! $type['type'] || ! wp_getimagesize( $file['tmp_name'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a picture in the format JPEG, PNG or WebP.', 'autonewshost' ) ) );
		}
		return array(
			'name'     => $type['proper_filename'] ? $type['proper_filename'] : $name,
			'tmp_name' => $file['tmp_name'],
		);
	}

	/**
	 * Id of a draft from the path, which the body cannot overrule.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private static function draft_id( \WP_REST_Request $request ): string {
		return (string) ( $request->get_url_params()['draft'] ?? '' );
	}

	/**
	 * Drafts of the assistant for presenters. Filter: newsroom, required.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function anchors( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::drafts( $actor, absint( self::filter( $request, 'newsroom' ) ) );
	}

	/**
	 * Imports the LoRA of a draft or changes its details, as save_lora().
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save_anchor_lora( Actor $actor, \WP_REST_Request $request ) {
		return self::dropped( $request ) ?? Wizard::save_lora( $actor, self::draft_id( $request ), self::input( $request ), $request->get_file_params()['file'] ?? null ) ?? self::missing();
	}

	/**
	 * Removes the LoRA of a draft.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function remove_anchor_lora( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::remove_lora( $actor, self::draft_id( $request ) ) ?? self::missing();
	}

	/**
	 * Starts a draft, or opens the one of a person.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function start_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::start( $actor, self::input( $request ) );
	}

	/**
	 * One draft.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::show( $actor, self::draft_id( $request ) ) ?? self::missing();
	}

	/**
	 * Saves a draft.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::save( $actor, self::draft_id( $request ), self::input( $request ) ) ?? self::missing();
	}

	/**
	 * Throws a draft away.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function discard_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::discard( $actor, self::draft_id( $request ) ) ?? self::missing();
	}

	/**
	 * Price of the next picture or of the test video.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function price_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::price( $actor, self::draft_id( $request ), self::input( $request ) ) ?? self::missing();
	}

	/**
	 * Orders a picture.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function order_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::order( $actor, self::draft_id( $request ), self::input( $request ) ) ?? self::missing();
	}

	/**
	 * Fetches the picture of a failed order again, free of charge.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function fetch_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::fetch_picture( $actor, self::draft_id( $request ), (string) ( $request->get_url_params()['job'] ?? '' ) ) ?? self::missing();
	}

	/**
	 * Cuts a proposal out of an overview.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function cut_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::cut( $actor, self::draft_id( $request ), self::input( $request ) ) ?? self::missing();
	}

	/**
	 * Adds an own picture, form field "file", with the confirmation in "confirmed".
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function upload_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::upload( $actor, self::draft_id( $request ), rest_sanitize_boolean( NewsroomGuard::text( self::input( $request )['confirmed'] ?? '' ) ), static fn() => self::picture_file( $request ) ) ?? self::missing();
	}

	/**
	 * Reads the test text in the voice of the draft.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function speak_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::sample( $actor, self::draft_id( $request ) ) ?? self::missing();
	}

	/**
	 * Orders the test video.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function film_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::film( $actor, self::draft_id( $request ), self::input( $request ) ) ?? self::missing();
	}

	/**
	 * The finished test video.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function anchor_video( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::video( $actor, self::draft_id( $request ) ) ?? self::missing();
	}

	/**
	 * Creates or changes the person from the draft.
	 *
	 * @param Actor            $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function adopt_anchor( Actor $actor, \WP_REST_Request $request ) {
		return Wizard::adopt( $actor, self::draft_id( $request ) ) ?? self::missing();
	}

	/**
	 * What the writing help can do for a newsroom: which AI service gets the answers, and whether
	 * this server can read a preview aloud.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function help( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = self::active_newsroom( $actor, self::id( $request ) );
		return is_wp_error( $newsroom ) ? $newsroom : self::help_data( $newsroom->id, $newsroom->language, '' );
	}

	/**
	 * Draft of the tone or the orientation: `area` (tone, orientation) and `answers`. Nothing is stored.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function draft( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = self::active_newsroom( $actor, self::id( $request ) );
		return is_wp_error( $newsroom ) ? $newsroom : self::write_draft( $request, $newsroom, array( Draft::TONE, Draft::ORIENTATION ) );
	}

	/**
	 * The invented story as the shows of a newsroom word it: with `tone` and `knowledge` as sent;
	 * what is left out is taken as stored. Nothing is stored.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function preview( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = self::active_newsroom( $actor, self::id( $request ) );
		if ( is_wp_error( $newsroom ) ) {
			return $newsroom;
		}
		$sent  = array_map( array( NewsroomGuard::class, 'text' ), array_intersect_key( self::input( $request ), array_flip( array( 'tone', 'knowledge' ) ) ) );
		$style = $newsroom->style;
		if ( isset( $sent['tone'] ) ) {
			$sent['tone'] = sanitize_text_field( $sent['tone'] );
			$label        = __( 'Tone', 'autonewshost' );
			$errors       = array_merge(
				NewsroomActions::too_long( $label, $sent['tone'], Repository::STYLE_FIELDS['tone'] ),
				Persons::errors( $label, $sent['tone'], $style['tone'] )
			);
			if ( $errors ) {
				return NewsroomGuard::invalid( $errors );
			}
			// As if the profile had been saved with it.
			$sent['tone_confirmed'] = '1';
		}
		if ( isset( $sent['knowledge'] ) && ! in_array( $sent['knowledge'], Repository::KNOWLEDGE, true ) ) {
			$sent['knowledge'] = '';
		}
		return self::write_preview( $newsroom->id, $sent + $style, '', $newsroom->language );
	}

	/**
	 * Reads a preview aloud in the default voice: `text`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{type:string,data:string}|\WP_Error
	 */
	public static function sample( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = self::active_newsroom( $actor, self::id( $request ) );
		return is_wp_error( $newsroom ) ? $newsroom : Sample::speak( NewsroomGuard::text( self::input( $request )['text'] ?? '' ), $newsroom->language, '' );
	}

	/**
	 * What the writing help can do for a virtual staff member.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function member_help( Actor $actor, \WP_REST_Request $request ) {
		$found = self::presenter_for( $actor, self::id( $request ) );
		return is_wp_error( $found ) ? $found : self::help_data( $found[1]->id, $found[1]->language, $found[0]->voice );
	}

	/**
	 * Draft of the way of speaking or the looks: `area` (speaking, looks) and `answers`. Nothing is stored.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function member_draft( Actor $actor, \WP_REST_Request $request ) {
		$found = self::presenter_for( $actor, self::id( $request ) );
		return is_wp_error( $found ) ? $found : self::write_draft( $request, $found[1], array( Draft::SPEAKING, Draft::LOOKS ) );
	}

	/**
	 * The invented story as a presenter reads it: with `speaking_style` as sent, else as stored,
	 * within the stored tone of the newsroom. Nothing is stored.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function member_preview( Actor $actor, \WP_REST_Request $request ) {
		$found = self::presenter_for( $actor, self::id( $request ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $member, $newsroom ) = $found;
		$stored                    = Presenters::speaking_style( $member->id );
		$speaking                  = sanitize_text_field( NewsroomGuard::text( self::input( $request )['speaking_style'] ?? $stored ) );
		$label                     = __( 'Way of speaking', 'autonewshost' );
		$errors                    = array_merge(
			NewsroomActions::too_long( $label, $speaking, Presenters::MAX_SPEAKING ),
			Persons::errors( $label, $speaking, $stored )
		);
		return $errors ? NewsroomGuard::invalid( $errors ) : self::write_preview( $newsroom->id, $newsroom->style, $speaking, $newsroom->language );
	}

	/**
	 * Reads a preview aloud in the voice of the presenter: `text`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{type:string,data:string}|\WP_Error
	 */
	public static function member_sample( Actor $actor, \WP_REST_Request $request ) {
		$found = self::presenter_for( $actor, self::id( $request ) );
		return is_wp_error( $found ) ? $found : Sample::speak( NewsroomGuard::text( self::input( $request )['text'] ?? '' ), $found[1]->language, $found[0]->voice );
	}

	/**
	 * A newsroom that works and that the actor manages.
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Newsroom id.
	 * @return Newsroom|\WP_Error
	 */
	private static function active_newsroom( Actor $actor, int $id ) {
		$room = self::newsroom_for( $actor, $id, Capabilities::MANAGE_NEWSROOMS );
		return is_wp_error( $room ) ? $room : Repository::find( $id ) ?? self::missing();
	}

	/**
	 * A presenter whom the actor manages, with the newsroom.
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Staff id.
	 * @return array{0:StaffMember,1:Newsroom}|\WP_Error
	 */
	private static function presenter_for( Actor $actor, int $id ) {
		$member = self::member_for( $actor, $id, Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		$newsroom = Repository::find( $member->newsroom_id );
		return $newsroom && Roles::PRESENTER === $member->role ? array( $member, $newsroom ) : self::missing();
	}

	/**
	 * State of the writing help.
	 *
	 * @param int    $newsroom Newsroom id.
	 * @param string $language Language of the newsroom.
	 * @param string $voice    Voice of the presenter.
	 * @return array{ai:array<string,mixed>,sample:bool}
	 */
	private static function help_data( int $newsroom, string $language, string $voice ): array {
		return array(
			'ai'     => Service::state( $newsroom ),
			'sample' => Sample::available( $language, $voice ),
		);
	}

	/**
	 * Lets the AI write a draft.
	 *
	 * @param \WP_REST_Request $request  Request with `area` and `answers`.
	 * @param Newsroom         $newsroom Newsroom.
	 * @param string[]         $areas    Areas this route may write.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function write_draft( \WP_REST_Request $request, Newsroom $newsroom, array $areas ) {
		$input = self::input( $request );
		$area  = NewsroomGuard::text( $input['area'] ?? '' );
		if ( ! in_array( $area, $areas, true ) ) {
			/* translators: %s: name of a field. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The field "%s" is missing.', 'autonewshost' ), 'area' ) ) );
		}
		$gateway = Service::gateway( $newsroom->id );
		if ( is_wp_error( $gateway ) ) {
			return $gateway;
		}
		// While the newsdesk rests there are no sections to choose from.
		$sections = Draft::ORIENTATION === $area && null === self::newsdesk_error()
			? array_values( array_filter( Categories::paths( Categories::tree_with_fallback() ), static fn( string $path ): bool => ! str_contains( $path, ' > ' ) ) )
			: array();
		return Draft::write( $gateway, $area, (array) ( $input['answers'] ?? array() ), $newsroom->language, $sections );
	}

	/**
	 * Lets the AI word the invented story.
	 *
	 * @param int                  $newsroom Newsroom id.
	 * @param array<string,string> $style    Style of the newsroom.
	 * @param string               $speaking Way of speaking.
	 * @param string               $language Language of the newsroom.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function write_preview( int $newsroom, array $style, string $speaking, string $language ) {
		$gateway = Service::gateway( $newsroom );
		return is_wp_error( $gateway ) ? $gateway : Preview::write( $gateway, $style, $speaking, $language );
	}
}
