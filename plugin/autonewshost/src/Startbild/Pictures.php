<?php
/**
 * The start pictures of a show: what is there, what was ordered, and what was spent.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsdesk\Publish\Image\Fal;
use Autonewshost\Newsdesk\Publish\ImageService;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * One meta entry of the show with an entry for each picture (Needs::key()):
 *
 *  - image, state, at: the picture in use and the templates it was made of
 *  - next: a finished or uploaded picture that waits for a person to take it (image, state, at)
 *  - order: number, price and state of the templates of an order at fal (id, usd, state, at)
 *  - text: the person's own text with building blocks
 *
 * `spent` has the price of every order by its number. An order is noted here before anything
 * is sent, so the same click never orders twice.
 */
final class Pictures {

	public const META = '_anh_startbild_liste';

	/**
	 * States of a picture in the list.
	 */
	public const PRESENT = 'present';
	public const MISSING = 'missing';
	public const STALE   = 'stale';
	public const WORKING = 'working';
	public const REVIEW  = 'review'; // A new picture waits to be taken.
	public const FAILED  = 'failed';

	private const TRIES = 8;

	/**
	 * Seconds until a noted order that never reached ImageMaker is forgotten. A click for many
	 * pictures takes a while.
	 */
	private const LOST = 900;

	/**
	 * Everything stored for a show.
	 *
	 * @param int $show Show.
	 * @return array{round:int,cells:array<string,array<string,mixed>>,spent:array<string,array{at:int,usd:float}>}
	 */
	public static function all( int $show ): array {
		$meta = $show > 0 ? get_post_meta( $show, self::META, true ) : array();
		return ( is_array( $meta ) ? $meta : array() ) + array(
			'round' => 0,
			'cells' => array(),
			'spent' => array(),
		);
	}

	/**
	 * Changes the entry. Requests that come at the same time do not undo each other.
	 *
	 * @param int                          $show   Show.
	 * @param \Closure(array):(array|null) $change Gets everything and returns it changed, or null to leave it.
	 * @return array<string,mixed>|null Null if $change left it, or others were always faster.
	 */
	public static function change( int $show, \Closure $change ): ?array {
		for ( $i = 0; $i < self::TRIES; $i++ ) {
			wp_cache_delete( $show, 'post_meta' );
			$stored = get_post_meta( $show, self::META, true );
			$data   = self::all( $show );
			$next   = $change( $data );
			if ( ! is_array( $next ) ) {
				return null;
			}
			$next['round'] = $data['round'] + 1;
			$done          = is_array( $stored )
				? update_post_meta( $show, self::META, wp_slash( $next ), $stored )
				: add_post_meta( $show, self::META, wp_slash( $next ), true );
			if ( $done ) {
				return $next;
			}
		}
		return null;
	}

	/**
	 * The picture in use, if its file can still be used.
	 *
	 * @param int    $show   Show.
	 * @param int    $person Staff id.
	 * @param string $scene  Scene.
	 * @param string $format One of Settings::FORMATS.
	 * @return int Attachment, 0 if it is missing.
	 */
	public static function picture( int $show, int $person, string $scene, string $format = Settings::LANDSCAPE ): int {
		return self::image( $show, Needs::key( $person, $scene, $format ) );
	}

	/**
	 * The picture in use behind a name from Needs::key() or Needs::pair_key(), if its file can still
	 * be used.
	 *
	 * @param int    $show Show.
	 * @param string $key  Name of the picture.
	 * @return int Attachment, 0 if it is missing.
	 */
	public static function image( int $show, string $key ): int {
		$image = (int) ( self::all( $show )['cells'][ $key ]['image'] ?? 0 );
		return '' === Looks::picture( $image ) ? 0 : $image;
	}

	/**
	 * The picture in use of two presenters together. The renderer needs it to let the right person
	 * speak: the lower staff id stands on the left, the higher on the right.
	 *
	 * @param int    $show   Show.
	 * @param int    $one    Staff id, on the left.
	 * @param int    $two    Staff id, on the right.
	 * @param string $scene  Scene.
	 * @param string $format One of Settings::FORMATS.
	 * @return int Attachment, 0 if it is missing.
	 */
	public static function pair_image( int $show, int $one, int $two, string $scene, string $format = Settings::LANDSCAPE ): int {
		$key = Needs::pair_key( $one, $two, $scene, $format );
		return '' === $key ? 0 : self::image( $show, $key );
	}

	/**
	 * The picture for a scene and format of a show, also for those who do not know the person:
	 * then that of the presenter the show has for this scene.
	 *
	 * @param array<string,mixed> $show   Result of Show\Template::get().
	 * @param string              $scene  Scene.
	 * @param string              $format One of Settings::FORMATS.
	 * @param int                 $person Staff id, 0 for whoever the show has.
	 * @return array{person:int,image:int,state:string} State: present, stale (can still be used) or
	 *                                                  missing; then `image` is 0.
	 */
	public static function find( array $show, string $scene, string $format, int $person = 0 ): array {
		$id     = (int) $show['id'];
		$people = $person ? array( $person ) : array_keys( array_filter( Needs::people( $show ), static fn( array $scenes ): bool => in_array( $scene, $scenes, true ) ) );
		foreach ( $people as $one ) {
			$image = self::picture( $id, $one, $scene, $format );
			if ( $image ) {
				$cell = self::all( $id )['cells'][ Needs::key( $one, $scene, $format ) ];
				return array(
					'person' => $one,
					'image'  => $image,
					'state'  => Material::changed( (array) $cell['state'], Material::state( $show, $one, $scene, $cell, $format ) ) ? self::STALE : self::PRESENT,
				);
			}
		}
		return array(
			'person' => $people[0] ?? 0,
			'image'  => 0,
			'state'  => self::MISSING,
		);
	}

	/**
	 * Takes finished pictures over as `next` and forgets orders that were never sent. Orders
	 * nothing.
	 *
	 * @param int $show Show.
	 * @return array<string,mixed> As from all().
	 */
	public static function sync( int $show ): array {
		$all  = self::all( $show );
		$done = array();
		$lost = array();
		$free = array();
		foreach ( $all['cells'] as $key => $cell ) {
			$order = $cell['order'] ?? null;
			if ( ! $order ) {
				continue;
			}
			$job   = ImageMaker::poll( $order['id'] );
			$image = $job ? (int) ( $job['image']['id'] ?? 0 ) : ImageMaker::stored( $order['id'] );
			if ( $image ) {
				$done[ $key ] = array( $order['id'], $image );
			} elseif ( ! $job && $order['at'] < time() - self::LOST ) {
				$lost[ $key ] = $order['id'];
			} elseif ( $job && ImageMaker::FAILED === $job['state'] && ! $job['again'] && isset( $all['spent'][ $order['id'] ] ) ) {
				$free[] = $order['id']; // The service has not taken it.
			}
		}
		if ( ! $done && ! $lost && ! $free ) {
			return $all;
		}
		return self::change(
			$show,
			static function ( array $all ) use ( $done, $lost, $free ): array {
				foreach ( $done as $key => list( $id, $image ) ) {
					$order = $all['cells'][ $key ]['order'] ?? array();
					if ( ( $order['id'] ?? '' ) === $id ) {
						$all['cells'][ $key ]['next'] = array(
							'image' => $image,
							'state' => $order['state'],
							'at'    => time(),
						);
						unset( $all['cells'][ $key ]['order'] );
					}
				}
				return self::without( $all, $lost, $free );
			}
		) ?? self::all( $show );
	}

	/**
	 * Takes notes of orders back.
	 *
	 * @param array<string,mixed>  $all    Everything of a show.
	 * @param array<string,string> $orders Order by picture.
	 * @param string[]             $free   More orders that cost nothing.
	 * @return array<string,mixed>
	 */
	public static function without( array $all, array $orders, array $free = array() ): array {
		foreach ( $orders as $key => $id ) {
			if ( ( $all['cells'][ $key ]['order']['id'] ?? '' ) === $id ) {
				unset( $all['cells'][ $key ]['order'] );
			}
		}
		$all['spent'] = array_diff_key( $all['spent'], array_flip( array( ...array_values( $orders ), ...$free ) ) );
		return $all;
	}

	/**
	 * Whether fal works on a picture, or is about to.
	 *
	 * @param array<string,mixed> $cell Entry of a picture.
	 */
	public static function open( array $cell ): bool {
		if ( empty( $cell['order'] ) ) {
			return false;
		}
		$job = ImageMaker::poll( $cell['order']['id'] );
		return ! $job || $job['open'] || ImageMaker::DONE === $job['state'];
	}

	/**
	 * Spent on start pictures of a show this month in US dollars, open orders included.
	 *
	 * @param array<string,mixed> $all Result of all().
	 */
	public static function spent( array $all ): float {
		$since = Budget::month_start();
		return array_sum( array_map( static fn( array $order ): float => $order['at'] >= $since ? (float) $order['usd'] : 0.0, $all['spent'] ) );
	}

	/**
	 * Whether the image service of a show may make its start pictures, and why not (issue #563, part B).
	 *
	 * Start pictures are made with fal. A show without a choice of its own keeps fal, as before. A show
	 * whose newsroom orders no picture orders none, and one whose newsroom chose another service cannot
	 * have start pictures made, because that service does not build them.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return true|\WP_Error
	 */
	public static function service( array $show ) {
		$newsroom = (int) ( $show['newsroom_id'] ?? 0 );
		$id       = (int) ( $show['id'] ?? 0 );
		$choice   = ImageService::choice( array( $newsroom ), $id );
		if ( ImageService::NONE === $choice ) {
			return NewsroomGuard::invalid( array( __( 'This show orders no pictures: the image service of its newsroom is set to "none".', 'autonewshost' ) ) );
		}
		if ( '' === $choice ) {
			return true;
		}
		$connection = ImageService::chosen_for( array( $newsroom ), $id );
		if ( ! $connection ) {
			return NewsroomGuard::invalid( array( __( 'The image service of this show does not exist any more. Choose one under Connections.', 'autonewshost' ) ) );
		}
		if ( Fal::id() !== $connection->driver ) {
			/* translators: %s: name of the connection. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The image service “%s” does not make start pictures. Choose one that does, or "as the website".', 'autonewshost' ), $connection->label ) ) );
		}
		$why = ImageService::blocker_of( $connection );
		return null === $why ? true : NewsroomGuard::invalid( array( $why ) );
	}
}
