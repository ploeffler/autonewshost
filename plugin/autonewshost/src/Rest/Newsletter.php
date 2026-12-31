<?php
/**
 * REST routes of the newsletter of a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Lang\Target;
use Autonewshost\Newsletter\Editions;
use Autonewshost\Newsletter\Feed;
use Autonewshost\Newsletter\Handover;
use Autonewshost\Newsletter\Settings;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Everything needs the right to look after the newsletter in the newsroom.
 */
final class Newsletter extends Controller {

	private const PATH    = '/redaktion/(?P<id>\d+)/newsletter';
	private const EDITION = self::PATH . '/(?P<edition>\d+)';

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		return array(
			array( 'GET', self::PATH, Capabilities::MANAGE_NEWSLETTER, 'show' ),
			array( 'POST', self::PATH, Capabilities::MANAGE_NEWSLETTER, 'update' ),
			array( 'POST', self::EDITION . '/freigeben', Capabilities::MANAGE_NEWSLETTER, 'release' ),
			array( 'POST', self::EDITION . '/verwerfen', Capabilities::MANAGE_NEWSLETTER, 'discard' ),
		);
	}

	/**
	 * Settings and the newest editions.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$id    = self::id( $request );
		$error = self::refused( $actor, $id );
		return $error ? $error : self::data( $id );
	}

	/**
	 * Changes the settings that are given.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update( Actor $actor, \WP_REST_Request $request ) {
		$id    = self::id( $request );
		$error = self::refused( $actor, $id );
		if ( $error ) {
			return $error;
		}
		Settings::save( $id, self::input( $request ) );
		NewsroomGuard::log( $actor, 'newsroom', $id, 'newsletter_saved', array() );
		return self::data( $id );
	}

	/**
	 * Releases a waiting edition. `version` names the content that was read.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function release( Actor $actor, \WP_REST_Request $request ) {
		$id      = self::id( $request );
		$edition = self::edition( $actor, $id, $request );
		if ( is_wp_error( $edition ) ) {
			return $edition;
		}
		$version = NewsroomGuard::text( self::input( $request )['version'] ?? '' );
		if ( '' === $version ) {
			return NewsroomGuard::invalid( array( __( 'The field "version" is missing.', 'autonewshost' ) ) );
		}
		$done = Editions::release( $edition, $actor, $version );
		return is_wp_error( $done ) ? $done : self::data( $id );
	}

	/**
	 * Discards a waiting edition.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function discard( Actor $actor, \WP_REST_Request $request ) {
		$id      = self::id( $request );
		$edition = self::edition( $actor, $id, $request );
		if ( is_wp_error( $edition ) ) {
			return $edition;
		}
		$done = Editions::discard( $edition, $actor );
		return is_wp_error( $done ) ? $done : self::data( $id );
	}

	/**
	 * The edition of the path, if it belongs to the newsroom.
	 *
	 * @param Actor            $actor    Who asks.
	 * @param int              $newsroom Newsroom id.
	 * @param \WP_REST_Request $request  Request.
	 * @return int|\WP_Error
	 */
	private static function edition( Actor $actor, int $newsroom, \WP_REST_Request $request ) {
		$error = self::refused( $actor, $newsroom );
		if ( $error ) {
			return $error;
		}
		$post = get_post( self::id( $request, 'edition' ) );
		return $post && Editions::POST_TYPE === $post->post_type && (int) $post->post_parent === $newsroom ? (int) $post->ID : self::missing();
	}

	/**
	 * Why the newsroom is out of reach, null if it is not.
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Newsroom id.
	 */
	private static function refused( Actor $actor, int $id ): ?\WP_Error {
		if ( ! isset( NewsroomGuard::newsrooms()[ $id ] ) ) {
			return self::missing();
		}
		return NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSLETTER, $id ) ?? self::newsdesk_error();
	}

	/**
	 * What the section of the workspace shows.
	 *
	 * @param int $id Newsroom id.
	 * @return array<string,mixed>
	 */
	private static function data( int $id ): array {
		return array(
			'settings'  => array_diff_key( Settings::get( $id ), array( 'since' => 0 ) ),
			'languages' => array_keys( Target::locales() ),
			'plugins'   => Handover::available(),
			'lists'     => Handover::lists(),
			'editions'  => self::editions( $id ),
			'skipped'   => Editions::skipped( $id ),
			'feed'      => Feed::url( $id ),
		);
	}

	/**
	 * The editions of a newsroom with what became of their hand-over.
	 *
	 * @param int $id Newsroom id.
	 * @return array<int,array<string,mixed>>
	 */
	private static function editions( int $id ): array {
		return array_map(
			static fn( \WP_Post $post ): array => Editions::data( $post ) + array( 'handover' => Handover::state( (int) $post->ID ) ),
			Editions::recent( $id )
		);
	}
}
