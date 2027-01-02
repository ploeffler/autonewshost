<?php
/**
 * Routes of the partner newsrooms.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Sources\Feeds;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Rest\Controller;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * The partners of a newsroom, the sources that come from them and the inbox of what they delivered.
 * Reading asks for `anh_view` in the newsroom, changing a partner for `anh_manage_staff`, and a
 * decision about a text for `anh_edit_scripts`: a decision brings a draft into the newsroom.
 */
final class Api extends Controller {

	/**
	 * Routes: method, path, capability, method of this class.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		return array(
			array( 'GET', '/partner', Capabilities::VIEW, 'index' ),
			array( 'GET', '/partner/eingang', Capabilities::VIEW, 'inbox' ),
			array( 'POST', '/partner/eingang/(?P<id>\d+)', Capabilities::EDIT_SCRIPTS, 'decide' ),
			array( 'GET', '/partner/quellen', Capabilities::VIEW, 'sources' ),
			array( 'POST', '/partner', Capabilities::MANAGE_STAFF, 'create' ),
			array( 'GET', '/partner/(?P<id>\d+)', Capabilities::VIEW, 'one' ),
			array( 'POST', '/partner/(?P<id>\d+)', Capabilities::MANAGE_STAFF, 'update' ),
			array( 'POST', '/partner/(?P<id>\d+)/quellen', Capabilities::MANAGE_STAFF, 'assign' ),
		);
	}

	/**
	 * The partners of one newsroom, or of all newsrooms the person sees.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$rooms  = self::newsrooms( $actor );
		$chosen = (int) self::filter( $request, 'newsroom' );
		if ( $chosen && ! isset( $rooms[ $chosen ] ) ) {
			return self::forbidden();
		}
		$partners = array();
		foreach ( $chosen ? array( $chosen ) : array_keys( $rooms ) as $id ) {
			foreach ( Repository::all( $id ) as $partner ) {
				$partners[] = self::row( $actor, $partner );
			}
		}
		return self::slice( $request, $partners );
	}

	/**
	 * The sources of a newsroom, so that the page can say which of them come from a partner.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function sources( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = (int) self::filter( $request, 'newsroom' );
		$denied   = NewsroomGuard::deny( $actor, Capabilities::VIEW, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$rows = array();
		foreach ( Feeds::sources_of( $newsroom ) as $source_id ) {
			$partner = Repository::of_source( $source_id );
			$rows[]  = array(
				'id'         => $source_id,
				'name'       => wp_strip_all_tags( (string) get_the_title( $source_id ) ),
				'feed'       => esc_url_raw( (string) get_post_meta( $source_id, 'anh_nd_feed_url', true ) ),
				'partner_id' => (int) ( $partner['id'] ?? 0 ),
			);
		}
		return self::slice( $request, $rows );
	}

	/**
	 * Creates a partner.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create( Actor $actor, \WP_REST_Request $request ) {
		if ( $actor->is_virtual() ) {
			return self::forbidden();
		}
		$input    = self::input( $request );
		$newsroom = (int) ( $input['newsroom_id'] ?? 0 );
		$denied   = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$input['newsroom_id'] = $newsroom;
		$id                   = Repository::save( $input );
		return is_wp_error( $id ) ? $id : self::partner( $actor, (int) $id );
	}

	/**
	 * One partner with the sources that come from it.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function one( Actor $actor, \WP_REST_Request $request ) {
		$partner = self::for_actor( $actor, self::id( $request ), Capabilities::VIEW );
		return is_wp_error( $partner ) ? $partner : self::row( $actor, $partner );
	}

	/**
	 * Changes a partner: name, address, contact, use, note, pictures and whether it counts.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update( Actor $actor, \WP_REST_Request $request ) {
		$partner = self::for_actor( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $partner ) ) {
			return $partner;
		}
		if ( $actor->is_virtual() ) {
			return self::forbidden();
		}
		$input  = self::switches( self::input( $request ), array( 'active', 'confirms', 'images' ) );
		$fields = array_merge( $partner, array_intersect_key( $input, Partner::defaults() ) );
		$saved  = Repository::save( $fields );
		return is_wp_error( $saved ) ? $saved : self::partner( $actor, (int) $saved );
	}

	/**
	 * Sets which sources of the newsroom come from a partner.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function assign( Actor $actor, \WP_REST_Request $request ) {
		$partner = self::for_actor( $actor, self::id( $request ), Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $partner ) ) {
			return $partner;
		}
		if ( $actor->is_virtual() ) {
			return self::forbidden();
		}
		$input = self::input( $request );
		$saved = Repository::assign_sources( (int) $partner['id'], is_array( $input['sources'] ?? null ) ? $input['sources'] : array() );
		return is_wp_error( $saved ) ? $saved : self::partner( $actor, (int) $partner['id'] );
	}

	/**
	 * What the partners of a newsroom delivered, with the state the newsroom gave it.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function inbox( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = (int) self::filter( $request, 'newsroom' );
		$denied   = NewsroomGuard::deny( $actor, Capabilities::VIEW, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$state = sanitize_key( self::filter( $request, 'state' ) );
		$rows  = array();
		foreach ( Inbox::items( $newsroom, $state ) as $item ) {
			$rows[] = self::item( $actor, $item );
		}
		return self::slice( $request, $rows );
	}

	/**
	 * Decides about one text of a partner: take it over, work it in, link to it or leave it.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function decide( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = (int) self::filter( $request, 'newsroom' );
		$denied   = NewsroomGuard::deny( $actor, Capabilities::EDIT_SCRIPTS, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( $actor->is_virtual() ) {
			return self::forbidden();
		}
		$input = self::input( $request );
		$item  = Inbox::decide(
			$newsroom,
			self::id( $request ),
			sanitize_key( (string) ( $input['action'] ?? '' ) ),
			array(
				'note'      => $input['note'] ?? '',
				'author'    => $input['author'] ?? '',
				'license'   => $input['license'] ?? '',
				'image_url' => $input['image_url'] ?? '',
			),
			get_current_user_id()
		);
		return is_wp_error( $item ) ? $item : self::item( $actor, $item );
	}

	/**
	 * A partner in a newsroom where the actor holds a right.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Partner post id.
	 * @param string $cap   Capability.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function for_actor( Actor $actor, int $id, string $cap ) {
		$partner = Repository::get( $id );
		if ( ! $partner ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, $cap, (int) $partner['newsroom_id'] );
		return $denied ? $denied : $partner;
	}

	/**
	 * A partner as the pages get it.
	 *
	 * @param Actor               $actor   Who asks.
	 * @param int                 $id      Partner post id.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function partner( Actor $actor, int $id ) {
		$partner = Repository::get( $id );
		return $partner ? self::row( $actor, $partner ) : self::missing();
	}

	/**
	 * One row of the list of partners.
	 *
	 * @param Actor               $actor   Who asks.
	 * @param array<string,mixed> $partner Partner.
	 * @return array<string,mixed>
	 */
	private static function row( Actor $actor, array $partner ): array {
		$newsroom = (int) $partner['newsroom_id'];
		$sources  = array();
		foreach ( Repository::sources_of( (int) $partner['id'] ) as $source_id ) {
			$sources[] = array(
				'id'   => $source_id,
				'name' => wp_strip_all_tags( (string) get_the_title( $source_id ) ),
			);
		}
		return array(
			'id'              => (int) $partner['id'],
			'newsroom_id'     => $newsroom,
			'name'            => (string) $partner['name'],
			'site'            => (string) $partner['site'],
			'contact'         => (string) $partner['contact'],
			'use'             => (string) $partner['use'],
			'use_label'       => Partner::use_label( (string) $partner['use'] ),
			'note'            => (string) $partner['note'],
			'active'          => (bool) $partner['active'],
			'confirms'        => (bool) $partner['confirms'],
			'images'          => (bool) $partner['images'],
			'image_credit'    => (string) $partner['image_credit'],
			'agreement_until' => (int) $partner['agreement_until'],
			'agreed'          => Partner::agreed( $partner ),
			'sources'         => $sources,
			'can'             => self::can( $actor, $newsroom, array( 'edit' => Capabilities::MANAGE_STAFF ) ),
		);
	}

	/**
	 * One row of the inbox.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $item  Text of a partner.
	 * @return array<string,mixed>
	 */
	private static function item( Actor $actor, array $item ): array {
		$newsroom     = (int) $item['newsroom_id'];
		$item['text'] = wp_trim_words( wp_strip_all_tags( (string) $item['text'] ), 60, ' …' );
		$item['can']  = self::can( $actor, $newsroom, array( 'decide' => Capabilities::EDIT_SCRIPTS ) );
		return $item;
	}
}
