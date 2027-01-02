<?php
/**
 * REST routes for the ways to a video that a newsroom allows.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Clip\Way;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Core\Models;
use Autonewshost\Render\Core\Renderer;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\Ways;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Render\OpenHands\Renderer as OpenHandsRenderer;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Readiness;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * The list at the virtual member "Producer": which ways its newsroom allows, in which order, how
 * each way is now and whether it costs money. Changing it needs the right to manage staff,
 * switching on a way that costs money needs an administrator (Ways).
 */
final class Produktion extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$ways = '/redaktion/mitarbeiter/(?P<id>\d+)/wege';
		return array(
			array( 'GET', $ways, Capabilities::VIEW, 'show' ),
			array( 'POST', $ways, Capabilities::MANAGE_STAFF, 'save' ),
			array( 'POST', $ways . '/modelle', Capabilities::MANAGE_STAFF, 'save_models' ),
			array( 'POST', '/sendungen/(?P<id>\d+)/modelle', Capabilities::MANAGE_SHOWS, 'save_show_models' ),
		);
	}

	/**
	 * What the newsroom of the member allows, with the state of every way.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::VIEW );
		return is_wp_error( $member ) ? $member : self::data( $actor, $member );
	}

	/**
	 * Stores the choice of the newsroom; `ways` is the list of ids, an empty list removes it.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from show().
	 */
	public static function save( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		$input = self::input( $request );
		if ( ! isset( $input['ways'] ) || ! is_array( $input['ways'] ) ) {
			return NewsroomGuard::invalid( array( __( 'The field "ways" must be a list of ways to a video.', 'autonewshost' ) ) );
		}
		$saved = Ways::save_newsroom( $member->newsroom_id, $input['ways'], current_user_can( 'manage_options' ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		NewsroomGuard::log( $actor, 'newsroom', $member->newsroom_id, 'production_ways', array( 'ways' => Ways::of_newsroom( $member->newsroom_id ) ) );
		return self::data( $actor, $member );
	}

	/**
	 * Stores the model and the picture size that a newsroom uses for its ways (issue #589).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from show().
	 */
	public static function save_models( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		$input = self::input( $request );
		if ( ! isset( $input['models'] ) || ! is_array( $input['models'] ) ) {
			return NewsroomGuard::invalid( array( __( 'The field "models" must name a model for each way.', 'autonewshost' ) ) );
		}
		$saved = Models::save_newsroom( $member->newsroom_id, $input['models'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		NewsroomGuard::log( $actor, 'newsroom', $member->newsroom_id, 'production_models', array( 'models' => Models::of_newsroom( $member->newsroom_id ) ) );
		return self::data( $actor, $member );
	}

	/**
	 * Stores the model and the picture size that one show uses instead of its newsroom's.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error The state of this show, as in the list.
	 */
	public static function save_show_models( Actor $actor, \WP_REST_Request $request ) {
		$id   = (int) $request->get_param( 'id' );
		$show = Template::get( $id );
		if ( ! $show ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SHOWS, (int) $show['newsroom_id'] );
		if ( $denied ) {
			return $denied;
		}
		$input = self::input( $request );
		if ( ! isset( $input['models'] ) || ! is_array( $input['models'] ) ) {
			return NewsroomGuard::invalid( array( __( 'The field "models" must name a model for each way.', 'autonewshost' ) ) );
		}
		$saved = Models::save_show( $id, $input['models'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		NewsroomGuard::log( $actor, 'show', $id, 'production_models', array( 'models' => Models::of_show( $id ) ) );
		return array(
			'id'        => $id,
			'chosen'    => Models::of_show( $id ),
			'effective' => Models::chosen( $show ),
			'models'    => self::models( $actor, self::way_list( $id ), (int) $show['newsroom_id'], $id ),
		);
	}

	/**
	 * The model block of every way of a context: what it uses now, where that comes from and, for
	 * the avatar service, every model with its price (issue #589, points 2, 3 and 6).
	 *
	 * @param Actor                          $actor    Who asks.
	 * @param array<int,array<string,mixed>> $ways     Ways as the page shows them.
	 * @param int                            $newsroom Newsroom id.
	 * @param int                            $show     Show id, 0 for the newsroom itself.
	 * @return array<string,array<string,mixed>>
	 */
	private static function models( Actor $actor, array $ways, int $newsroom, int $show ): array {
		$template = $show > 0 ? Template::get( $show ) : array();
		$chosen   = $show > 0 ? Models::of_show( $show ) : Models::of_newsroom( $newsroom );
		$may      = Matrix::allowed( $actor, $show > 0 ? Capabilities::MANAGE_SHOWS : Capabilities::MANAGE_STAFF, $newsroom );
		$cards    = array();
		foreach ( $ways as $way ) {
			$id      = (string) $way['id'];
			$own     = $chosen[ $id ] ?? array();
			$applies = '' !== (string) ( $own['model'] ?? '' )
				? $own
				: ( $show > 0 ? Models::for_show( $template, $id ) : Models::for_newsroom( $newsroom, $id ) );
			$from    = '' !== (string) ( $applies['model'] ?? '' ) ? ( $own ? 'own' : 'newsroom' ) : 'website';
			$card    = Models::card( $id, $own, $applies, $from, $may, $newsroom );
			if ( Models::VIDEO === ( $card['kind'] ?? '' ) && $show > 0 ) {
				$card['estimate'] = Readiness::costs( $template, $applies );
			}
			$cards[ $id ] = $card;
		}
		return $cards;
	}

	/**
	 * The ways of a show, as the list shows them.
	 *
	 * @param int $show Show id.
	 * @return array<int,array<string,mixed>>
	 */
	private static function way_list( int $show ): array {
		$show = Template::get( $show );
		$ways = array();
		foreach ( self::order( Ways::chosen( $show ) ) as $renderer ) {
			$ways[] = array( 'id' => $renderer->id() );
		}
		return $ways;
	}

	/**
	 * The list, the choice and what the actor may do with it.
	 *
	 * @param Actor       $actor  Who asks.
	 * @param StaffMember $member Virtual member.
	 * @return array<string,mixed>
	 */
	private static function data( Actor $actor, StaffMember $member ): array {
		$newsroom = $member->newsroom_id;
		$chosen   = Ways::of_newsroom( $newsroom );
		$ways     = array();
		foreach ( self::order( $chosen ) as $id => $renderer ) {
			$ways[] = self::way( $renderer, $chosen );
		}
		return array(
			'newsroom' => $newsroom,
			'chosen'   => $chosen,
			'ways'     => $ways,
			'models'   => self::models( $actor, $ways, $newsroom, 0 ),
			'hint'     => Ways::hint( $newsroom ),
			'shows'    => self::show_list( $actor, $newsroom ),
			'can'      => array(
				'edit' => Matrix::allowed( $actor, Capabilities::MANAGE_STAFF, $newsroom ),
				'pay'  => current_user_can( 'manage_options' ),
			),
		);
	}

	/**
	 * The shows of this newsroom with the ways each one goes, for the accordion per show (issue #589):
	 * everything is here, so that the page needs one request. The choice of a show is changed with the
	 * route of that show, which asks for the right to manage shows (Sendungen::ways_save).
	 *
	 * @param Actor $actor    Who asks.
	 * @param int   $newsroom Newsroom id.
	 * @return array<int,array<string,mixed>>
	 */
	private static function show_list( Actor $actor, int $newsroom ): array {
		$may_edit = Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, $newsroom );
		$may_pay  = current_user_can( 'manage_options' );
		$shows    = array();
		foreach ( Repository::shows( $newsroom ) as $id ) {
			$show = Template::get( $id );
			if ( ! $show ) {
				continue;
			}
			$shows[] = array(
				'id'        => $id,
				'title'     => (string) $show['title'],
				'active'    => (bool) ( $show['active'] ?? false ),
				'chosen'    => Ways::of_show( $id ),
				'effective' => Ways::chosen( $show ),
				'models'    => self::models( $actor, self::way_list( $id ), $newsroom, $id ),
				'hint'      => Ways::hint( $newsroom, $id ),
				'can'       => array(
					'edit' => $may_edit,
					'pay'  => $may_pay,
				),
			);
		}
		return $shows;
	}

	/**
	 * One way with its state.
	 *
	 * @param Renderer $renderer Way.
	 * @param string[] $chosen   Choice of the newsroom.
	 * @return array<string,mixed>
	 */
	private static function way( Renderer $renderer, array $chosen ): array {
		$id        = $renderer->id();
		$available = $renderer->available();
		$cost      = Ways::cost( $id );
		return array(
			'id'        => $id,
			'label'     => self::label( $id ),
			'cost'      => $cost,
			'clips'     => self::makes_clips( $id ),
			'chosen'    => in_array( $id, $chosen, true ),
			'available' => $available->ok,
			'reason'    => $available->reason,
			// A way of this server still speaks with a paid voice if one is set up (issue #498).
			'note'      => Ways::FREE === $cost ? __( 'The voice may still come from the paid speech service.', 'autonewshost' ) : '',
		);
	}

	/**
	 * All ways, the chosen ones first, in the order of the choice.
	 *
	 * @param string[] $chosen Choice of the newsroom.
	 * @return array<string,Renderer>
	 */
	private static function order( array $chosen ): array {
		$all = Renderers::all();
		$out = Ways::only( $all, $chosen );
		foreach ( $all as $id => $renderer ) {
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = $renderer;
			}
		}
		return $out;
	}

	/**
	 * Name of a way, as the page "Connections" names it.
	 *
	 * @param string $id Renderer id.
	 */
	private static function label( string $id ): string {
		$names = array(
			AvatarRenderer::ID    => __( 'Avatar service', 'autonewshost' ),
			OpenHandsRenderer::ID => 'OpenHands',
			LocalRenderer::ID     => __( 'This server', 'autonewshost' ),
			'sandbox-anthropic'   => __( 'Anthropic sandbox (untested)', 'autonewshost' ),
			'sandbox-openai'      => __( 'OpenAI sandbox (untested)', 'autonewshost' ),
		);
		return (string) ( $names[ $id ] ?? $id );
	}

	/**
	 * Whether a way can make a short video or a clip.
	 *
	 * @param string $id Renderer id.
	 */
	private static function makes_clips( string $id ): bool {
		return Way::AVATAR === $id || in_array( $id, Way::clip_ids(), true );
	}

	/**
	 * The member of the route, if the actor holds the right in its newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $cap     Capability.
	 * @return StaffMember|\WP_Error
	 */
	private static function member( Actor $actor, \WP_REST_Request $request, string $cap ) {
		$member = Repository::member( self::id( $request ) );
		if ( ! $member ) {
			return self::missing();
		}
		return NewsroomGuard::deny( $actor, $cap, $member->newsroom_id ) ?? $member;
	}
}
