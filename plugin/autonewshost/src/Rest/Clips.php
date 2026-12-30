<?php
/**
 * REST routes for the area "Clips": the clips of an episode, their pictures and making one again.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Approval\Episode;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Render\Avatar\Clips as Service;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * An order names the price that was shown; if it has changed since, it is refused.
 */
final class Clips extends Controller {

	/**
	 * Routes. The id is that of an episode, the clip counts from 1.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$episode = '/clips/(?P<id>\d+)';
		return array(
			array( 'GET', $episode, Capabilities::VIEW, 'index' ),
			array( 'GET', $episode . '/(?P<clip>\d+)/frames', Capabilities::VIEW, 'frames' ),
			array( 'POST', $episode . '/(?P<clip>\d+)', Capabilities::APPROVE_EPISODES, 'again' ),
		);
	}

	/**
	 * All clips of an episode.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::VIEW );
		return is_wp_error( $found ) ? $found : self::item( $actor, $found[0], $found[1] );
	}

	/**
	 * Some pictures of a clip.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{frames:string[]}|\WP_Error
	 */
	public static function frames( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::VIEW );
		return is_wp_error( $found ) ? $found : array( 'frames' => Service::frames( $found[0]->id, self::id( $request, 'clip' ) ) );
	}

	/**
	 * Orders a clip again. Fields `round` and `price` as they were shown.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error All clips.
	 */
	public static function again( Actor $actor, \WP_REST_Request $request ) {
		$found = self::find( $actor, self::id( $request ), Capabilities::APPROVE_EPISODES );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$input = self::input( $request );
		$round = $input['round'] ?? null;
		$price = $input['price'] ?? null;
		// Without a price nobody has agreed to one.
		$asked = is_numeric( $round ) && is_numeric( $price )
			? Service::again( $found[0]->id, self::id( $request, 'clip' ), (int) $round, (float) $price )
			: new \WP_Error( Service::STALE, __( 'The clip or its price has changed. Please look at it again.', 'autonewshost' ) );
		return is_wp_error( $asked ) ? $asked : self::item( $actor, $found[0], $found[1] );
	}

	/**
	 * An episode in a newsroom where the actor holds a right.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Episode.
	 * @param string $cap   Capability.
	 * @return array{0:Episode,1:array<string,mixed>}|\WP_Error Episode and show.
	 */
	private static function find( Actor $actor, int $id, string $cap ) {
		$episode = Episode::load( $id );
		if ( ! $episode ) {
			return self::missing();
		}
		$show = self::show_for( $actor, $episode->show_id, $cap );
		return is_wp_error( $show ) ? $show : array( $episode, $show );
	}

	/**
	 * The clips as this person may see them: costs only with the right to them.
	 *
	 * @param Actor               $actor   Who asks.
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @return array<string,mixed>
	 */
	private static function item( Actor $actor, Episode $episode, array $show ): array {
		$newsroom = (int) $show['newsroom_id'];
		$again    = Matrix::allowed( $actor, Capabilities::APPROVE_EPISODES, $newsroom );
		$costs    = $again || Matrix::allowed( $actor, Capabilities::VIEW_COSTS, $newsroom );
		$item     = Service::of( $episode->id );
		if ( ! $costs ) {
			unset( $item['paid'] );
			foreach ( $item['clips'] as $number => $clip ) {
				$item['clips'][ $number ] = array_diff_key( $clip, array_flip( array( 'paid', 'price' ) ) );
			}
		}
		return array(
			'id'    => $episode->id,
			'title' => (string) $show['title'],
			'can'   => array(
				'again' => $again,
				'costs' => $costs,
			),
		) + $item;
	}
}
