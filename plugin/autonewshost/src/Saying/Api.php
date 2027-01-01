<?php
/**
 * Routes of the sayings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Rest\Controller;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * The settings of a show of this type, its collection, the import and the release of a saying. The
 * settings belong to a show and ask for `anh_manage_shows` in its newsroom. The collection belongs
 * to all newsrooms together, as the studios do; only a person releases a saying, never a virtual
 * account.
 */
final class Api extends Controller {

	/**
	 * Routes: method, path, capability, method of this class.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		return array(
			array( 'GET', '/sprueche/(?P<id>\d+)', Capabilities::VIEW, 'settings' ),
			array( 'POST', '/sprueche/(?P<id>\d+)', Capabilities::MANAGE_SHOWS, 'save' ),
			array( 'GET', '/sprueche/(?P<id>\d+)/vorrat', Capabilities::VIEW, 'stock' ),
			array( 'POST', '/sprueche/(?P<id>\d+)/import', Capabilities::MANAGE_SHOWS, 'import' ),
			array( 'POST', '/sprueche/sammlung/(?P<id>\d+)', Capabilities::MANAGE_SHOWS, 'release' ),
		);
	}

	/**
	 * Settings, the offer of sources and what the collection holds.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function settings( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ) );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$counts = array();
		foreach ( Settings::SOURCES as $source ) {
			$counts[ $source ] = Store::count( $source );
		}
		return array(
			'show'     => array(
				'id'    => (int) $show['id'],
				'title' => (string) $show['title'],
			),
			'settings' => Settings::get( (int) $show['id'] ),
			'can'      => array( 'edit' => self::may_edit( $actor, $show ) ),
			'offer'    => array(
				'sources'   => self::sources(),
				'selection' => Pick::SELECTIONS,
				'dialects'  => Settings::DIALECTS,
				'styles'    => Settings::STYLES,
			),
			'stock'    => array(
				'counts'  => $counts,
				'waiting' => Store::waiting(),
				'used'    => Used::last( (int) $show['id'] ),
			),
		);
	}

	/**
	 * Stores the settings of the show.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		if ( $actor->is_virtual() ) {
			return self::forbidden();
		}
		$saved = Settings::save( (int) $show['id'], self::switches( self::input( $request ), array( 'explanation', 'ai', 'derb_confirmed' ) ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return array( 'settings' => $saved );
	}

	/**
	 * What the collection holds, for the list in the workspace.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function stock( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ) );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$source  = sanitize_key( self::filter( $request, 'quelle' ) );
		$sayings = '' === $source ? Store::sayings() : Store::sayings( array( 'source' => $source ) );
		// A page shows at most 300 sayings, so that the answer stays small.
		return array(
			'can'     => array( 'edit' => self::may_edit( $actor, $show ) ),
			'sayings' => array_map( array( self::class, 'row' ), array_slice( $sayings, 0, 300 ) ),
			'total'   => count( $sayings ),
			'waiting' => Store::waiting(),
		);
	}

	/**
	 * Takes a text, CSV or fortune file over. The rights are entered once for the whole file, and
	 * its sayings wait for a person unless the import releases them.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function import( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		if ( $actor->is_virtual() ) {
			return self::forbidden();
		}
		$input = self::switches( self::input( $request ), array( 'approved' ) );
		$read  = Import::parse( (string) ( $input['file'] ?? '' ), sanitize_key( (string) ( $input['format'] ?? 'text' ) ) );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$rights = sanitize_textarea_field( (string) ( $input['rights'] ?? '' ) );
		if ( '' === trim( $rights ) ) {
			return new \WP_Error( 'anh_saying_rights', __( 'Enter the rights of use first, once for the whole file.', 'autonewshost' ) );
		}
		$kind = sanitize_key( (string) ( $input['kind'] ?? Saying::KIND_PROVERB ) );
		if ( ! in_array( $kind, Saying::KINDS, true ) || Saying::KIND_AI === $kind ) {
			$kind = Saying::KIND_PROVERB;
		}
		$written = Import::store(
			$read['items'],
			array(
				'source'   => 'fortune' === sanitize_key( (string) ( $input['source'] ?? '' ) ) ? 'fortune' : 'list',
				'kind'     => $kind,
				'origin'   => sanitize_text_field( (string) ( $input['origin'] ?? '' ) ),
				'rights'   => $rights,
				'approved' => ! empty( $input['approved'] ),
				'language' => 'de',
			)
		);
		return array(
			'added'   => $written['added'],
			'known'   => $written['known'],
			'skipped' => (int) $read['skipped'],
			'waiting' => Store::waiting(),
		);
	}

	/**
	 * Releases a saying, takes the release back, or takes it out of use.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function release( Actor $actor, \WP_REST_Request $request ) {
		$id     = self::id( $request );
		$saying = Store::find( $id );
		if ( ! $saying ) {
			return self::missing();
		}
		if ( $actor->is_virtual() ) {
			return self::forbidden();
		}
		$input = self::switches( self::input( $request ), array( 'approved', 'blocked' ) );
		if ( array_key_exists( 'approved', $input ) ) {
			Store::approve( $id, (bool) $input['approved'] );
		}
		if ( array_key_exists( 'blocked', $input ) ) {
			Store::block( $id, (bool) $input['blocked'] );
		}
		$again = Store::find( $id );
		return array(
			'id'       => $id,
			'approved' => (bool) ( $again?->approved ),
			'blocked'  => (bool) ( $again?->blocked ),
			'waiting'  => Store::waiting(),
		);
	}

	/**
	 * One saying for the list.
	 *
	 * @param Saying $saying Saying.
	 * @return array<string,mixed>
	 */
	public static function row( Saying $saying ): array {
		return array(
			'id'       => $saying->id,
			'text'     => $saying->text,
			'kind'     => $saying->kind,
			'origin'   => $saying->origin,
			'rights'   => $saying->rights,
			'day'      => $saying->day,
			'source'   => $saying->source,
			'approved' => $saying->approved,
			'blocked'  => $saying->blocked,
			'used_at'  => $saying->used_at,
		);
	}

	/**
	 * The sources with their names.
	 *
	 * @return array<int,array{id:string,label:string}>
	 */
	public static function sources(): array {
		$labels = array(
			'bauernregeln' => __( 'Farm rules of the day (bauernregeln-api.de)', 'autonewshost' ),
			'list'         => __( 'Own collection', 'autonewshost' ),
			'fortune'      => __( 'Imported fortune file', 'autonewshost' ),
			'insult'       => __( 'Dialect source (beleidigungs-api.de)', 'autonewshost' ),
			'ai'           => __( 'Written by a model', 'autonewshost' ),
		);
		$offer  = array();
		foreach ( Settings::SOURCES as $id ) {
			$offer[] = array(
				'id'    => $id,
				'label' => $labels[ $id ] ?? $id,
			);
		}
		return $offer;
	}

	/**
	 * Whether the person may change these settings.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $show  Show.
	 */
	private static function may_edit( Actor $actor, array $show ): bool {
		return ! $actor->is_virtual()
		&& ! is_wp_error( NewsroomGuard::deny( $actor, Capabilities::MANAGE_SHOWS, (int) ( $show['newsroom_id'] ?? 0 ) ) );
	}
}
