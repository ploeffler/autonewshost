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
use Autonewshost\Render\Core\Renderer;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\Ways;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Render\OpenHands\Renderer as OpenHandsRenderer;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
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
