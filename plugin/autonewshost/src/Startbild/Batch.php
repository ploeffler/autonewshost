<?php
/**
 * The start pictures of a single episode, made before its video (issue #561, points 1, 4, 5 and 6).
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Anchor\Wardrobe;
use Autonewshost\Approval\Episode;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Core\RenderLimit;

defined( 'ABSPATH' ) || exit;

/**
 * One step between the script and the video: the outfit of this episode out of the wardrobe, then
 * only the scenes the script needs, all of them from that one outfit picture. Every order is
 * checked as a whole against all limits before the first one is paid, and an order carries a number
 * that follows from the episode, so a second attempt never pays for the same picture twice.
 *
 * Pictures are only used once a person has taken them. A picture that failed, an order that failed,
 * a price above the limit, a breaking episode and a show whose image service orders no picture all
 * lead to the fixed start pictures of the show, without an automatic second order.
 */
final class Batch {

	/**
	 * Beginning of the reason a job waits with; shares the beginning of Production::WAITS, so the
	 * episode shows it with the other pictures a person has to look at.
	 */
	public const WAITS = Production::WAITS . ' to look at';

	/**
	 * State of an episode. Uninstalling removes options with `anh_ep_`.
	 */
	private const PREFIX = 'anh_ep_startbild_batch_';

	/**
	 * What the own pictures of a show cost this month, so that the monthly limit of the show holds
	 * as well. Uninstalling removes options with `anh_startbild_`.
	 */
	private const MONTH = 'anh_startbild_month_';

	/**
	 * Pictures a person has taken, by outfit, scene and room, so that the next episode with the same
	 * outfit does not pay for them again.
	 */
	private const REUSE = 'anh_startbild_reuse_';

	/**
	 * How many pictures the reuse list of a show keeps.
	 */
	private const KEEP = 200;

	/**
	 * An order that fal has not answered yet.
	 */
	private const NEW = 'new';

	/**
	 * The picture is there and waits for a person to look at it.
	 */
	private const REVIEW = 'review';

	/**
	 * A person has taken it, or it came out of the wardrobe.
	 */
	private const TAKEN = 'taken';

	/**
	 * fal said no, or no picture came back.
	 */
	private const FAILED = 'failed';

	/**
	 * A person has not taken it; the next attempt drops it and orders a new one.
	 */
	private const REFUSED = 'refused';

	/**
	 * Seconds until the episode asks again while the image service is making a picture.
	 */
	private const POLL = 60;

	/**
	 * Seconds until the episode asks again while a person has to look at a picture. Taking one wakes the
	 * episode at once, so this only keeps the episode alive.
	 */
	private const LOOK = 300;

	/**
	 * State of an episode.
	 *
	 * @param int $episode Episode.
	 * @return array{outfit:array<string,mixed>,keys:array<string,array<string,mixed>>,taken:array<string,int>,usd:float,fallback:string,at:int}
	 */
	public static function state( int $episode ): array {
		$stored = $episode > 0 ? get_option( self::PREFIX . $episode ) : array();
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'outfit'   => array(
				'id'    => (string) ( $stored['outfit']['id'] ?? '' ),
				'name'  => (string) ( $stored['outfit']['name'] ?? '' ),
				'image' => (int) ( $stored['outfit']['image'] ?? 0 ),
				'usd'   => (float) ( $stored['outfit']['usd'] ?? 0.0 ),
			),
			'keys'     => is_array( $stored['keys'] ?? null ) ? $stored['keys'] : array(),
			'tries'    => is_array( $stored['tries'] ?? null ) ? array_map( 'intval', $stored['tries'] ) : array(),
			'taken'    => is_array( $stored['taken'] ?? null ) ? array_map( 'intval', $stored['taken'] ) : array(),
			'usd'      => (float) ( $stored['usd'] ?? 0.0 ),
			'fallback' => (string) ( $stored['fallback'] ?? '' ),
			'at'       => (int) ( $stored['at'] ?? 0 ),
		);
	}

	/**
	 * The picture step, once per attempt of an episode: pick the outfit, reuse what is there, pay
	 * nothing that is already paid, and wait while pictures are being made or have not been looked at.
	 *
	 * @param Episode                        $episode  Episode.
	 * @param array<string,mixed>            $show     Result of Show\Template::get().
	 * @param array<int,array<string,mixed>> $segments Blocks with scene and presenter.
	 * @param int[]                          $people   Staff ids by place.
	 * @return array<string,mixed> State; `fallback` holds the reason the episode keeps the fixed pictures.
	 * @throws RenderLimit While pictures are being made or wait for a person.
	 */
	public static function run( Episode $episode, array $show, array $segments, array $people ): array {
		$id    = (int) $episode->id;
		$state = self::state( $id );
		if ( ! Settings::per_episode( (int) $show['id'] ) || '' !== $state['fallback'] ) {
			return $state;
		}
		$keys = self::plan( $segments, $people );
		if ( ! $keys ) {
			return $state;
		}
		if ( 1 < count( array_unique( array_filter( array_map( 'intval', $people ) ) ) ) ) {
			return self::stop( $id, $state, __( 'This episode has more than one person speaking, so it keeps the fixed start pictures.', 'autonewshost' ) );
		}
		$state = self::dressed( $id, $show, $people, $state );
		if ( '' !== $state['fallback'] ) {
			return $state;
		}
		$state = self::reused( $id, $show, $keys, $state );
		$open  = array_values( array_diff( $keys, array_keys( array_filter( $state['taken'] ) ) ) );
		if ( ! $open ) {
			return $state;
		}
		if ( $episode->breaking ) {
			return self::stop( $id, $state, __( 'A breaking episode keeps the fixed start pictures, so that it does not wait.', 'autonewshost' ) );
		}
		$service = Pictures::service( $show );
		if ( is_wp_error( $service ) ) {
			return self::stop( $id, $state, $service->get_error_message() );
		}
		$state = self::polled( $id, $state );
		if ( '' !== $state['fallback'] ) {
			return $state;
		}
		$open = array_values( array_diff( $keys, array_keys( array_filter( $state['taken'] ) ) ) );
		if ( ! $open ) {
			return $state;
		}
		if ( self::has( $state, $open, self::NEW ) ) {
			// The image service is making it, so the episode asks again soon instead of sleeping through it.
			throw new RenderLimit( self::WAITS . ': ' . implode( ', ', self::names( $open ) ), self::POLL ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; the runner cleans it.
		}
		if ( self::has( $state, $open, self::REVIEW ) ) {
			throw new RenderLimit( self::WAITS . ': ' . implode( ', ', self::names( $open ) ), self::LOOK ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; the runner cleans it.
		}
		return self::order( $episode, $show, $open, $state );
	}

	/**
	 * Whether every picture the episode needs is taken.
	 *
	 * @param int                            $episode  Episode.
	 * @param array<string,mixed>            $show     Show.
	 * @param array<int,array<string,mixed>> $segments Blocks.
	 * @param int[]                          $people   Staff ids by place.
	 */
	public static function complete( int $episode, array $show, array $segments, array $people ): bool {
		if ( ! Settings::per_episode( (int) $show['id'] ) ) {
			return false;
		}
		$state = self::state( $episode );
		if ( '' !== $state['fallback'] ) {
			return false;
		}
		$keys = self::plan( $segments, $people );
		if ( ! $keys ) {
			return false;
		}
		foreach ( $keys as $key ) {
			if ( ! self::usable( (int) ( $state['taken'][ $key ] ?? 0 ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The picture of this episode for a person in a scene, 0 if the episode uses the fixed ones.
	 *
	 * @param int    $episode Episode.
	 * @param int    $show    Show.
	 * @param int    $person  Staff id.
	 * @param string $scene   Scene.
	 */
	public static function picture( int $episode, int $show, int $person, string $scene ): int {
		if ( $person <= 0 || ! Settings::per_episode( $show ) ) {
			return 0;
		}
		$state = self::state( $episode );
		if ( '' !== $state['fallback'] ) {
			return 0;
		}
		$image = (int) ( $state['taken'][ Needs::key( $person, $scene, Settings::LANDSCAPE ) ] ?? 0 );
		return self::usable( $image ) ? $image : 0;
	}

	/**
	 * What the workspace shows of one episode.
	 *
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @return array<string,mixed>
	 */
	public static function describe( int $episode, array $show ): array {
		$id = (int) $show['id'];
		// What fal answered by now, so that a made picture is on the page as soon as it is there, and not
		// only once the waiting episode asks again.
		$state   = self::polled( $episode, self::state( $episode ) );
		$parts   = array();
		$waiting = false;
		foreach ( $state['keys'] as $key => $order ) {
			if ( self::NEW === ( $order['state'] ?? '' ) ) {
				$waiting = true;
			}
			$parts[] = self::part( $key, $order, (int) ( $state['taken'][ $key ] ?? 0 ) );
		}
		foreach ( $state['taken'] as $key => $image ) {
			if ( ! isset( $state['keys'][ $key ] ) ) {
				$parts[] = self::part( $key, array(), (int) $image );
			}
		}
		$settings = Settings::get( $id );
		return array(
			'mode'        => $settings['mode'],
			'per_episode' => $settings['per_episode'],
			'usd'         => $state['usd'],
			'fallback'    => $state['fallback'],
			'waiting'     => $waiting,
			'outfit'      => array(
				'id'    => $state['outfit']['id'],
				'name'  => $state['outfit']['name'],
				'image' => self::preview( $state['outfit']['image'] ),
			),
			'pictures'    => $parts,
			'ready'       => '' === $state['fallback'] && $state['taken'] && ! $waiting,
		);
	}

	/**
	 * Takes a picture a person has looked at, or refuses it. A refused picture sends the whole
	 * episode to the fixed start pictures; nothing is ordered again by itself.
	 *
	 * @param Actor               $actor   Who decides.
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @param string              $key     Name of the picture (Needs::key()).
	 * @param int                 $image   Attachment the person has seen.
	 * @param bool                $take    Whether it is taken.
	 * @return true|\WP_Error
	 */
	public static function decide( Actor $actor, int $episode, array $show, string $key, int $image, bool $take ) {
		$state = self::state( $episode );
		$order = $state['keys'][ $key ] ?? array();
		if ( ! $order || (int) ( $order['image'] ?? 0 ) !== $image || ! self::usable( $image ) ) {
			return NewsroomGuard::invalid( array( __( 'This picture is not there any more. Load the page again.', 'autonewshost' ) ) );
		}
		if ( ! $take ) {
			$state['keys'][ $key ]['state'] = self::REFUSED;
			$state['at']                    = time();
			self::keep( $episode, $state );
			return self::refuse( $actor, $episode, $show, __( 'A picture was not taken, so this episode keeps the fixed start pictures.', 'autonewshost' ) );
		}
		$state['keys'][ $key ]['state'] = self::TAKEN;
		$state['taken'][ $key ]         = $image;
		$state['at']                    = time();
		self::keep( $episode, $state );
		self::remember( (int) $show['id'], self::slot( $show, $key, $state['outfit']['id'] ), $image );
		Production::wake( (int) $show['id'], $episode );
		NewsroomGuard::log(
			$actor,
			'episode',
			$episode,
			'start_picture_taken',
			array(
				'picture' => $key,
				'image'   => $image,
			)
		);
		return true;
	}

	/**
	 * Lets an episode try again after a fallback: what is already paid stays paid and is used first,
	 * pictures that failed are dropped from the list so that they get one new number, never two.
	 *
	 * @param Actor               $actor   Who asks.
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @return true|\WP_Error
	 */
	public static function again( Actor $actor, int $episode, array $show ) {
		if ( ! Settings::per_episode( (int) $show['id'] ) ) {
			return NewsroomGuard::invalid( array( __( 'This show keeps its start pictures. Turn "new pictures for every episode" on first.', 'autonewshost' ) ) );
		}
		$state = self::state( $episode );
		foreach ( $state['keys'] as $key => $order ) {
			if ( in_array( $order['state'] ?? '', array( self::FAILED, self::REFUSED ), true ) ) {
				// Every attempt of one picture has its own number, so an old order is never paid twice.
				$state['tries'][ $key ] = (int) ( $state['tries'][ $key ] ?? 0 ) + 1;
				unset( $state['keys'][ $key ] );
			}
		}
		$state['fallback'] = '';
		$state['at']       = time();
		self::keep( $episode, $state );
		NewsroomGuard::log( $actor, 'episode', $episode, 'start_pictures_again', array() );
		Production::wake( (int) $show['id'], $episode );
		return true;
	}

	/**
	 * Drops the state of an episode; a deleted episode takes it with it.
	 *
	 * @param int $episode Episode.
	 */
	public static function forget( int $episode ): void {
		delete_option( self::PREFIX . $episode );
	}

	/**
	 * What the own pictures of a show would cost: every scene the show has in 16:9, once per episode,
	 * and thirty episodes a month. Free: fal is only asked for its price.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array{pictures:int,usd:float|null,usd_month:float|null,limit:float,refusal:string}
	 */
	public static function estimate( array $show ): array {
		$keys = array();
		foreach ( Needs::of( $show ) as $key ) {
			$parts = Needs::parts( $key );
			if ( Settings::LANDSCAPE === $parts['format'] && 1 === count( $parts['people'] ) ) {
				$keys[] = $key;
			}
		}
		$estimate = array(
			'pictures'  => count( $keys ),
			'usd'       => null,
			'usd_month' => null,
			'limit'     => Settings::get( (int) $show['id'] )['per_episode'],
			'refusal'   => '',
		);
		if ( ! $keys ) {
			$estimate['refusal'] = __( 'This show has no scene with a person yet.', 'autonewshost' );
			return $estimate;
		}
		$requests = Actions::requests_for( $show, array( $keys[0] ) );
		if ( is_wp_error( $requests ) ) {
			$estimate['refusal'] = $requests->get_error_message();
			return $estimate;
		}
		$price = Actions::fal_price( $requests );
		$one   = $price['each'][ $keys[0] ] ?? null;
		if ( null === $one ) {
			$estimate['refusal'] = '' === $price['refusal'] ? __( 'fal does not tell the price of this picture in advance.', 'autonewshost' ) : $price['refusal'];
			return $estimate;
		}
		$estimate['usd']       = $one * $estimate['pictures'];
		$estimate['usd_month'] = $estimate['usd'] * 30;
		if ( $estimate['usd'] > $estimate['limit'] + 1e-9 ) {
			$estimate['refusal'] = __( 'The price of one episode is above its own limit.', 'autonewshost' );
		}
		return $estimate;
	}

	/**
	 * What the start pictures of a show cost this month in US dollars: the own pictures of its episodes
	 * and its fixed pictures, because one monthly limit of the show covers both.
	 *
	 * @param int $show Show.
	 */
	public static function spent( int $show ): float {
		return self::spent_own( $show ) + Pictures::spent( Pictures::all( $show ) );
	}

	/**
	 * What the own pictures of the episodes of a show cost this month, as far as they were ordered.
	 *
	 * @param int $show Show.
	 */
	public static function spent_own( int $show ): float {
		$stored = $show > 0 ? get_option( self::MONTH . $show ) : array();
		$stored = is_array( $stored ) ? $stored : array();
		return (string) ( $stored['month'] ?? '' ) === gmdate( 'Y-m' ) ? (float) ( $stored['usd'] ?? 0.0 ) : 0.0;
	}

	/**
	 * The pictures the episode needs, in the order the blocks come: only those whose scene the script
	 * really has.
	 *
	 * @param array<int,array<string,mixed>> $segments Blocks with scene and presenter.
	 * @param int[]                          $people   Staff ids by place.
	 * @return string[] Names from Needs::key().
	 */
	private static function plan( array $segments, array $people ): array {
		$keys = array();
		foreach ( $segments as $segment ) {
			$person = (int) ( $people[ (int) ( $segment['presenter'] ?? 0 ) ] ?? 0 );
			if ( $person > 0 && '' !== (string) ( $segment['scene'] ?? '' ) ) {
				$keys[] = Needs::key( $person, (string) $segment['scene'], Settings::LANDSCAPE );
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * The outfit of this episode, once: the next one out of the wardrobe of the person who speaks.
	 * An outfit without a picture is not ordered here; the wardrobe makes it.
	 *
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @param int[]               $people  Staff ids by place.
	 * @param array<string,mixed> $state   State.
	 * @return array<string,mixed>
	 */
	private static function dressed( int $episode, array $show, array $people, array $state ): array {
		if ( '' !== $state['outfit']['id'] ) {
			return $state;
		}
		$person = (int) ( array_values( array_filter( array_map( 'intval', $people ) ) )[0] ?? 0 );
		$entry  = $person > 0 ? Wardrobe::next( $person, '', '', (int) $show['id'] ) : null;
		if ( ! $entry || ! self::usable( (int) $entry['image'] ) ) {
			return self::stop( $episode, $state, __( 'The wardrobe has no outfit with a picture for the person who speaks, so this episode keeps the fixed start pictures.', 'autonewshost' ) );
		}
		$state['outfit'] = array(
			'id'    => (string) $entry['id'],
			'name'  => (string) ( $entry['name'] ?? '' ),
			'image' => (int) $entry['image'],
			'usd'   => 0.0,
		);
		$state['at']     = time();
		self::keep( $episode, $state );
		return $state;
	}

	/**
	 * Pictures a person has taken for the same outfit, scene and room, from an earlier episode.
	 *
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @param string[]            $keys    Names of the pictures.
	 * @param array<string,mixed> $state   State.
	 * @return array<string,mixed>
	 */
	private static function reused( int $episode, array $show, array $keys, array $state ): array {
		$index = self::index( (int) $show['id'] );
		$found = false;
		foreach ( $keys as $key ) {
			if ( self::usable( (int) ( $state['taken'][ $key ] ?? 0 ) ) ) {
				continue;
			}
			unset( $state['taken'][ $key ] );
			$image = (int) ( $index[ self::slot( $show, $key, $state['outfit']['id'] ) ] ?? 0 );
			if ( self::usable( $image ) ) {
				$state['taken'][ $key ] = $image;
				$found                  = true;
			}
		}
		if ( $found ) {
			$state['at'] = time();
			self::keep( $episode, $state );
		}
		return $state;
	}

	/**
	 * Reads what fal answered for the open orders of an episode.
	 *
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $state   State.
	 * @return array<string,mixed>
	 */
	private static function polled( int $episode, array $state ): array {
		$changed = false;
		foreach ( $state['keys'] as $key => $order ) {
			if ( in_array( $order['state'] ?? '', array( self::TAKEN, self::FAILED, self::REVIEW, self::REFUSED ), true ) ) {
				continue;
			}
			$job = ImageMaker::poll( (string) ( $order['id'] ?? '' ) );
			if ( ! $job ) {
				$state['keys'][ $key ]['state'] = self::FAILED;
				$changed                        = true;
				continue;
			}
			$done = (string) ( $job['state'] ?? '' );
			if ( in_array( $done, array( ImageMaker::FAILED, ImageMaker::UNCLEAR ), true ) ) {
				$state['keys'][ $key ]['state'] = self::FAILED;
				$state['keys'][ $key ]['error'] = (string) ( $job['error'] ?? '' );
				$changed                        = true;
				continue;
			}
			if ( ImageMaker::DONE === $done ) {
				$image                          = (int) ImageMaker::stored( (string) $order['id'] );
				$state['keys'][ $key ]['image'] = $image;
				$state['keys'][ $key ]['state'] = self::usable( $image ) ? self::REVIEW : self::FAILED;
				$changed                        = true;
			}
		}
		if ( $changed ) {
			$state['at'] = time();
			self::keep( $episode, $state );
		}
		foreach ( $state['keys'] as $key => $order ) {
			if ( self::FAILED === ( $order['state'] ?? '' ) ) {
				/* translators: %s: name of a picture, such as "Ada (desk)". */
				return self::stop( $episode, $state, sprintf( __( 'The picture %s could not be made, so this episode keeps the fixed start pictures.', 'autonewshost' ), self::label( $key ) ) );
			}
		}
		return $state;
	}

	/**
	 * Prices everything that is missing, checks it against every limit, and only then orders it.
	 *
	 * @param Episode                 $episode Episode.
	 * @param array<string,mixed>     $show    Show.
	 * @param string[]                $keys    Names of the pictures that are missing.
	 * @param array<string,mixed>     $state   State.
	 * @return array<string,mixed>
	 * @throws RenderLimit The pictures are being made.
	 */
	private static function order( Episode $episode, array $show, array $keys, array $state ): array {
		$id       = (int) $episode->id;
		$outfit   = (int) $state['outfit']['image'];
		$requests = Actions::requests_for( $show, $keys, $outfit );
		if ( is_wp_error( $requests ) ) {
			return self::stop( $id, $state, $requests->get_error_message() );
		}
		$price = Actions::fal_price( $requests );
		if ( is_wp_error( $price ) ) {
			return self::stop( $id, $state, $price->get_error_message() );
		}
		if ( '' !== $price['refusal'] || null === $price['usd'] ) {
			return self::stop( $id, $state, '' === $price['refusal'] ? __( 'fal does not tell the price of these pictures in advance, so they are not made.', 'autonewshost' ) : $price['refusal'] );
		}
		$settings = Settings::get( (int) $show['id'] );
		if ( $state['usd'] + $price['usd'] > $settings['per_episode'] + 1e-9 ) {
			/* translators: %s: amount in US dollars. */
			return self::stop( $id, $state, sprintf( __( 'The own pictures of this episode would cost more than %s US dollars, so it keeps the fixed start pictures.', 'autonewshost' ), number_format_i18n( $settings['per_episode'], 2 ) ) );
		}
		if ( self::spent( (int) $show['id'] ) + $price['usd'] > $settings['limit'] + 1e-9 ) {
			/* translators: %s: amount in US dollars. */
			return self::stop( $id, $state, sprintf( __( 'The monthly limit for start pictures of this show of %s US dollars would be exceeded, so this episode keeps the fixed start pictures.', 'autonewshost' ), number_format_i18n( $settings['limit'], 2 ) ) );
		}
		$user = get_current_user_id();
		foreach ( $keys as $key ) {
			$number = self::number( $id, 'bild|' . $key, (int) ( $state['tries'][ $key ] ?? 0 ) );
			$job    = ImageMaker::submit(
				$number,
				$requests[ $key ]['request'],
				(float) $price['each'][ $key ],
				$user,
				array(
					'startbild' => (int) $show['id'],
					'episode'   => $id,
					'cell'      => $key,
					'title'     => self::label( $key ),
				),
				$requests[ $key ]['style']
			);
			if ( is_wp_error( $job ) ) {
				return self::stop( $id, $state, $job->get_error_message() );
			}
			$state['keys'][ $key ] = array(
				'id'    => $number,
				'usd'   => (float) $price['each'][ $key ],
				'image' => 0,
				'state' => self::NEW,
			);
			$state['usd']         += (float) $price['each'][ $key ];
			// fal has it, so it is paid even if the next order of this run fails.
			self::keep( $id, $state );
			self::spend( (int) $show['id'], (float) $price['each'][ $key ] );
		}
		throw new RenderLimit( self::WAITS . ': ' . implode( ', ', self::names( $keys ) ), self::POLL ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; the runner cleans it.
	}

	/**
	 * A refused picture sends the episode to the fixed start pictures.
	 *
	 * @param Actor               $actor   Who decides.
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $show    Show.
	 * @param string              $reason  Why it keeps them.
	 * @return true|\WP_Error
	 */
	private static function refuse( Actor $actor, int $episode, array $show, string $reason ) {
		$state             = self::state( $episode );
		$state['fallback'] = $reason;
		$state['at']       = time();
		self::keep( $episode, $state );
		NewsroomGuard::log( $actor, 'episode', $episode, 'start_pictures_fallback', array( 'reason' => $reason ) );
		Production::wake( (int) $show['id'], $episode );
		return true;
	}

	/**
	 * Note that an episode keeps the fixed start pictures, with the reason.
	 *
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $state   State.
	 * @param string              $reason  Why it keeps them.
	 * @return array<string,mixed>
	 */
	private static function stop( int $episode, array $state, string $reason ): array {
		$state['fallback'] = $reason;
		$state['at']       = time();
		self::keep( $episode, $state );
		return $state;
	}

	/**
	 * Stores the state; an empty one is removed.
	 *
	 * @param int                 $episode Episode.
	 * @param array<string,mixed> $state   State.
	 */
	private static function keep( int $episode, array $state ): void {
		if ( $episode <= 0 ) {
			return;
		}
		update_option( self::PREFIX . $episode, $state, false );
	}

	/**
	 * Whether a state has an order of a kind among the pictures that are still missing.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string[]            $keys  Names of the missing pictures.
	 * @param string              $kind  NEW or REVIEW.
	 */
	private static function has( array $state, array $keys, string $kind ): bool {
		foreach ( $keys as $key ) {
			if ( ( $state['keys'][ $key ]['state'] ?? '' ) === $kind ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an attachment is a picture that can be used.
	 *
	 * @param int $image Attachment.
	 */
	private static function usable( int $image ): bool {
		return $image > 0 && wp_attachment_is_image( $image );
	}

	/**
	 * The number an order of a picture of an episode carries: the same on every attempt, so that
	 * Fal\ImageMaker finds the order that is there instead of paying a second time. A new attempt after
	 * a failure counts up, so that it is an order of its own.
	 *
	 * @param int    $episode Episode.
	 * @param string $slot    What is ordered.
	 * @param int    $attempt Attempt of this picture, 0 for the first.
	 */
	private static function number( int $episode, string $slot, int $attempt = 0 ): string {
		$hash = md5( 'anh-startbild-' . $episode . '|' . $slot . ( $attempt > 0 ? '|' . $attempt : '' ) );
		return substr( $hash, 0, 8 ) . '-' . substr( $hash, 8, 4 ) . '-4' . substr( $hash, 13, 3 ) . '-8' . substr( $hash, 17, 3 ) . '-' . substr( $hash, 20, 12 );
	}

	/**
	 * Name of a picture in the reuse list: outfit, scene, format and the room picture of the studio.
	 *
	 * @param array<string,mixed> $show    Show.
	 * @param string              $key     Name from Needs::key().
	 * @param string              $outfit  Id of the wardrobe outfit.
	 */
	private static function slot( array $show, string $key, string $outfit ): string {
		$parts = Needs::parts( $key );
		return md5( $outfit . '|' . $parts['scene'] . '|' . $parts['format'] . '|' . Material::scene( (int) $show['studio_id'], $parts['scene'] ) );
	}

	/**
	 * All pictures a person has taken, by slot.
	 *
	 * @param int $show Show.
	 * @return array<string,int>
	 */
	private static function index( int $show ): array {
		$stored = $show > 0 ? get_option( self::REUSE . $show ) : array();
		return is_array( $stored ) ? array_map( 'intval', $stored ) : array();
	}

	/**
	 * Remembers a picture a person has taken, so that the next episode with the same outfit reuses it.
	 *
	 * @param int    $show  Show.
	 * @param string $slot  Slot from slot().
	 * @param int    $image Attachment.
	 */
	private static function remember( int $show, string $slot, int $image ): void {
		$index = self::index( $show );
		unset( $index[ $slot ] );
		$index = array( $slot => $image ) + $index;
		$index = array_slice( $index, 0, self::KEEP, true );
		update_option( self::REUSE . $show, $index, false );
	}

	/**
	 * Notes what was ordered this month.
	 *
	 * @param int   $show Show.
	 * @param float $usd  Amount in US dollars.
	 */
	private static function spend( int $show, float $usd ): void {
		$month  = gmdate( 'Y-m' );
		$stored = get_option( self::MONTH . $show );
		$stored = is_array( $stored ) ? $stored : array();
		$spent  = (string) ( $stored['month'] ?? '' ) === $month ? (float) ( $stored['usd'] ?? 0.0 ) : 0.0;
		update_option(
			self::MONTH . $show,
			array(
				'month' => $month,
				'usd'   => $spent + $usd,
			),
			false
		);
	}

	/**
	 * What a picture shows, for a reason the workspace prints, such as "Ada (desk)".
	 *
	 * @param string $key Name from Needs::key().
	 */
	private static function label( string $key ): string {
		$parts = Needs::parts( $key );
		$name  = (string) Repository::member( $parts['person'] )?->name;
		return trim( $name . ' (' . $parts['scene'] . ')' );
	}

	/**
	 * The same for several pictures.
	 *
	 * @param string[] $keys Names from Needs::key().
	 * @return string[]
	 */
	private static function names( array $keys ): array {
		$names = array();
		foreach ( $keys as $key ) {
			$names[] = self::label( $key );
		}
		return $names;
	}

	/**
	 * One picture for the workspace.
	 *
	 * @param string              $key    Name from Needs::key().
	 * @param array<string,mixed> $order  Order of the picture.
	 * @param int                 $taken  Attachment a person has taken, 0 for none.
	 * @return array<string,mixed>
	 */
	private static function part( string $key, array $order, int $taken ): array {
		$parts = Needs::parts( $key );
		$image = $taken > 0 ? $taken : (int) ( $order['image'] ?? 0 );
		return array(
			'key'    => $key,
			'label'  => self::label( $key ),
			'person' => (string) Repository::member( $parts['person'] )?->name,
			'scene'  => $parts['scene'],
			'state'  => $taken > 0 ? self::TAKEN : (string) ( $order['state'] ?? '' ),
			'usd'    => (float) ( $order['usd'] ?? 0.0 ),
			'error'  => (string) ( $order['error'] ?? '' ),
			'image'  => $taken > 0 || in_array( $order['state'] ?? '', array( self::REVIEW, self::REFUSED ), true ) ? self::preview( $image ) : null,
		);
	}

	/**
	 * A picture with a small copy, for the workspace.
	 *
	 * @param int $image Attachment, 0 for none.
	 * @return array{id:int,preview:string}|null
	 */
	private static function preview( int $image ): ?array {
		if ( ! self::usable( $image ) ) {
			return null;
		}
		return array(
			'id'      => $image,
			'preview' => (string) wp_get_attachment_image_url( $image, 'medium' ),
		);
	}
}
