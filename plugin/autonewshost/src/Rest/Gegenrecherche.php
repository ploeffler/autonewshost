<?php
/**
 * REST routes of the counter research: the switches, lists and limit of a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Check\ResearchSettings;
use Autonewshost\Newsdesk\Connections\Currency;
use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\DeepSearch;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * Everybody who sees the newsroom reads them, who manages it changes them.
 */
final class Gegenrecherche extends Controller {

	private const PATH = '/redaktion/(?P<id>\d+)/gegenrecherche';

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		return array(
			array( 'GET', self::PATH, Capabilities::VIEW, 'show' ),
			array( 'POST', self::PATH, Capabilities::MANAGE_NEWSROOMS, 'update' ),
		);
	}

	/**
	 * Settings of one newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$id    = self::id( $request );
		$error = self::refused( $actor, $id, Capabilities::VIEW );
		return $error ? $error : self::data( $actor, $id );
	}

	/**
	 * Changes the fields that are given: enabled, drafts, allow, block, daily_cost.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update( Actor $actor, \WP_REST_Request $request ) {
		$id    = self::id( $request );
		$error = self::refused( $actor, $id, Capabilities::MANAGE_NEWSROOMS );
		if ( $error ) {
			return $error;
		}
		$saved = ResearchSettings::save( $id, self::input( $request ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		NewsroomGuard::log( $actor, 'newsroom', $id, 'research_saved', array() );
		return self::data( $actor, $id );
	}

	/**
	 * Why the newsroom is out of reach, null if it is not.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Newsroom id.
	 * @param string $cap   Capability.
	 */
	private static function refused( Actor $actor, int $id, string $cap ): ?\WP_Error {
		if ( ! isset( NewsroomGuard::newsrooms()[ $id ] ) ) {
			return self::missing();
		}
		return NewsroomGuard::deny( $actor, $cap, $id ) ?? self::newsdesk_error();
	}

	/**
	 * The virtual member that searches for the newsroom, or why there is none.
	 *
	 * @param int $id Newsroom id.
	 * @return array{name:string,active:bool}|null Null if the newsroom never had one.
	 */
	private static function researcher( int $id ): ?array {
		$member = DeepSearch::member( $id ) ?? Repository::staff( $id, Roles::DEEP_SEARCH, false )[0] ?? null;
		return $member ? array(
			'name'   => $member->name,
			'active' => $member->active,
		) : null;
	}

	/**
	 * Settings with what the form shows around them. Amounts are in the currency of the website.
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Newsroom id.
	 * @return array<string,mixed>
	 */
	private static function data( Actor $actor, int $id ): array {
		$settings = ResearchSettings::get( $id );
		return $settings + array(
			// Why it cannot be switched on, "" when it can.
			'unavailable'      => ResearchSettings::unavailable(),
			'total_daily_cost' => Budget::evidence_daily_limit()['cost'],
			'currency'         => Currency::code(),
			'researcher'       => self::researcher( $id ),
			'can'              => array( 'edit' => Matrix::allowed( $actor, Capabilities::MANAGE_NEWSROOMS, $id ) ),
		);
	}
}
