<?php
/**
 * What people do with the start pictures of a show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Admin\CostsActions;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Anchor\Pictures as Anchor;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\Library;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Core\Media;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Formats;
use Autonewshost\Studio\Files;
use Autonewshost\Studio\Kind;
use Autonewshost\Studio\Repository as Studios;
use Autonewshost\Studio\Room;
use Autonewshost\Studio\Seating;

defined( 'ABSPATH' ) || exit;

/**
 * Callers have checked the right to manage the show (Rest\Startbilder). Orders go through
 * Fal\ImageMaker, one for each picture; several together are first checked as a whole against
 * the price that was shown and against all limits.
 */
final class Actions {

	/**
	 * Whether the avatar service that uses start pictures is set up, so that new shows should
	 * have them.
	 */
	public static function suggested(): bool {
		return InPicture::possible();
	}

	/**
	 * The list of a show with everything the workspace shows.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $show  Result of Show\Template::get().
	 * @return array<string,mixed>
	 */
	public static function data( Actor $actor, array $show ): array {
		$id     = (int) $show['id'];
		$all    = Pictures::sync( $id );
		$studio = (int) $show['studio_id'];
		$title  = $studio ? (string) ( Studios::get( $studio )['title'] ?? '' ) : '';
		$cells  = array();
		$people = array();
		foreach ( Needs::of( $show ) as $key ) {
			$cell    = self::cell( $show, $key, $all['cells'][ $key ] ?? array() );
			$cells[] = $cell;

			foreach ( $cell['people'] as $one ) {
				$people[ $one ] ??= array(
					'id'      => $one,
					'name'    => (string) Repository::member( $one )?->name,
					'picture' => self::file( Material::person( $one, $id )['image'] ),
				);
			}
		}
		return array(
			'id'             => $id,
			'title'          => (string) $show['title'],
			'settings'       => Settings::get( $id ) + array( 'spent' => Batch::spent_own( $id ) + Pictures::spent( $all ) ),
			'service'        => self::suggested(),
			'fal'            => Anchor::connected(),
			'studio'         => array(
				'id'    => '' === $title ? 0 : $studio,
				'title' => $title,
			),
			'people'         => array_values( $people ),
			'cells'          => $cells,
			'waiting'        => count( Production::waiting( $id ) ),
			'pairs_missing'  => Production::pairs_missing( $show ),
			'groups_missing' => Production::groups_missing( $show ),
			'usual'          => Prompts::TEXT,
			'usual_pair'     => Prompts::TEXT_PAIR,
			'usual_group'    => Prompts::TEXT_GROUP,
			'rooms'          => array_map(
				static fn( string $slot, int $image ): array => array(
					'slot'    => $slot,
					'preview' => (string) wp_get_attachment_image_url( $image, 'medium' ),
				),
				array_keys( Poses::rooms( $studio ) ),
				array_values( Poses::rooms( $studio ) )
			),
			'can'            => array(
				'limit'  => CostsActions::may_limit( $actor, (int) $show['newsroom_id'] ),
				'studio' => Matrix::allowed( $actor, Capabilities::MANAGE_STUDIO, (int) $show['newsroom_id'] ),
			),
		);
	}

	/**
	 * How far the pictures of a show are, for its page.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array{on:bool,total:int,ready:int,stale:int,waits:bool,in_picture:string,possible:bool,missing:string,ways:array<int,array<string,mixed>>}
	 *         `waits`: whether episodes would wait, because the avatar service makes them and one in
	 *         16:9 is missing. `in_picture`: InPicture::SCENE or EMBEDDED. `possible`: whether the
	 *         avatar service is set up. `missing`: what it still lacks. `ways`: what each video way
	 *         makes of the moderation.
	 */
	public static function summary( array $show ): array {
		$summary = array(
			'on'         => Settings::get( (int) $show['id'] )['on'],
			'total'      => 0,
			'ready'      => 0,
			'stale'      => 0,
			'waits'      => false,
			'in_picture' => InPicture::of( (int) $show['id'] ),
			'possible'   => InPicture::possible(),
			'missing'    => InPicture::missing(),
			'ways'       => InPicture::ways( $show ),
			'groups'     => Production::groups_missing( $show ),
		);
		if ( $summary['on'] ) {
			$cells = Pictures::all( (int) $show['id'] )['cells'];
			foreach ( Needs::of( $show ) as $key ) {
				$parts = Needs::parts( $key );
				++$summary['total'];
				if ( Pictures::image( (int) $show['id'], $key ) ) {
					++$summary['ready'];
					$summary['stale'] += Material::changed( (array) $cells[ $key ]['state'], self::state_of( $show, $parts, $cells[ $key ] ?? array() ) ) ? 1 : 0;
				} elseif ( Settings::LANDSCAPE === $parts['format'] && count( $parts['people'] ) < 2 ) {
					// Pair and group pictures never hold an episode up.
					$summary['waits'] = self::suggested();
				}
			}
		}
		return $summary;
	}

	/**
	 * The state of the templates of one picture, for one person or for two together.
	 *
	 * @param array<string,mixed> $show  Show.
	 * @param array<string,mixed> $parts Result of Needs::parts().
	 * @param array<string,mixed> $cell   Entry of the picture.
	 * @param int                 $outfit Picture of the person in this outfit, for one episode; 0 for the outfit of the show.
	 * @return array<string,mixed> As from Material::state().
	 */
	private static function state_of( array $show, array $parts, array $cell, int $outfit = 0 ): array {
		$state = count( $parts['people'] ) > 1
			? Material::group_state( $show, $parts['people'], $parts['scene'], $cell, $parts['format'] )
			: Material::state( $show, $parts['person'], $parts['scene'], $cell, $parts['format'] );
		if ( $outfit > 0 ) {
			$state['picture'] = $outfit;
			$state['outfit']  = $outfit;
		}
		return $state;
	}

	/**
	 * The pictures an order is made of: the people one by one, then the room.
	 *
	 * @param array<string,mixed> $show  Show.
	 * @param array<string,mixed> $parts Result of Needs::parts().
	 * @param array<string,mixed> $state Result of state_of().
	 * @return int[] Attachments, 0 where one is missing.
	 */
	private static function templates( array $show, array $parts, array $state ): array {
		if ( count( $parts['people'] ) > 1 ) {
			$look = Material::group( $parts['people'], (int) $show['id'] );
			return array( ...array_map( static fn( array $one ): int => (int) $one['image'], $look ), (int) $state['scene'] );
		}
		return array( (int) $state['picture'], (int) $state['scene'] );
	}

	/**
	 * One picture of the list.
	 *
	 * @param array<string,mixed> $show Show.
	 * @param string              $key  Name from Needs::key().
	 * @param array<string,mixed> $cell Its entry in Pictures.
	 * @return array<string,mixed>
	 */
	private static function cell( array $show, string $key, array $cell ): array {
		$parts   = Needs::parts( $key );
		$now     = self::state_of( $show, $parts, $cell );
		$image   = Pictures::image( (int) $show['id'], $key );
		$changed = $image ? Material::changed( (array) $cell['state'], $now ) : array();
		$order   = $cell['order'] ?? null;
		$job     = $order ? ImageMaker::poll( $order['id'] ) : null;
		$state   = $image ? ( $changed ? Pictures::STALE : Pictures::PRESENT ) : Pictures::MISSING;
		if ( Pictures::open( $cell ) ) {
			$state = Pictures::WORKING;
		} elseif ( $order ) {
			$state = Pictures::FAILED;
		} elseif ( ! empty( $cell['next'] ) ) {
			$state = Pictures::REVIEW;
		}
		$people = $parts['people'];
		$group  = count( $people ) > 1;
		$look   = $group ? Material::group( $people, (int) $show['id'] ) : array();
		$names  = array_values( array_filter( array_map( static fn( int $one ): string => (string) Repository::member( $one )?->name, $people ) ) );
		$ready  = $group && count( array_filter( array_map( static fn( array $one ): int => (int) $one['image'], $look ) ) ) === count( $look );
		return $parts + array(
			'key'            => $key,
			'state'          => $state,
			'changed'        => $changed,
			'image'          => $image ? self::file( $image ) + array( 'at' => (int) $cell['at'] ) : null,
			'next'           => empty( $cell['next'] ) ? null : self::file( (int) $cell['next']['image'] ),
			'order'          => $order ? array(
				'id'    => $order['id'],
				'usd'   => (float) $order['usd'],
				'state' => $job['state'] ?? ImageMaker::QUEUED,
				'error' => (string) ( $job['error'] ?? '' ),
				'again' => (bool) ( $job['again'] ?? false ),
			) : null,
			'text'           => (string) ( $cell['text'] ?? '' ),
			// Its own choice, empty for that of the show.
			'pose'           => (string) ( $cell['pose'] ?? '' ),
			'own'            => (string) ( $cell['own'] ?? '' ),
			'nodesk'         => ! empty( $cell['nodesk'] ),
			'room'           => (string) ( $cell['room'] ?? '' ),
			'place'          => (string) ( $cell['place'] ?? '' ),
			'pose_image'     => (int) ( $cell['pose_image'] ?? 0 ),
			'pose_source'    => (string) ( $cell['pose_source'] ?? '' ),
			'pose_picture'   => empty( $cell['pose_image'] ) ? null : self::file( (int) $cell['pose_image'] ),
			// Who stands where, for a picture with two presenters, and who is in it, for a group.
			'group'          => count( $people ) > 2,
			'names'          => count( $people ) > 2 ? $names : array(),
			'left'           => 2 === count( $people ) ? (string) Repository::member( $parts['person'] )?->name : '',
			'right'          => 2 === count( $people ) ? (string) Repository::member( $parts['partner'] )?->name : '',
			// What an order would be made of.
			'person_picture' => (bool) ( $group ? $ready : $now['picture'] ),
			'studio_picture' => self::file( (int) $now['scene'] ),
		);
	}

	/**
	 * A picture with a smaller copy.
	 *
	 * @param int $id Attachment, 0 for none.
	 * @return array{id:int,name:string,url:string,preview:string}
	 */
	private static function file( int $id ): array {
		return Files::describe( $id ) + array( 'preview' => $id ? (string) wp_get_attachment_image_url( $id, 'large' ) : '' );
	}

	/**
	 * Switches start pictures on or off and sets formats and the monthly limit.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $show  Show.
	 * @param array<string,mixed> $input on, landscape, portrait, limit, mode, per_episode, pose, own, nodesk, room, place; what is left out stays.
	 * @return true|\WP_Error
	 */
	public static function save( Actor $actor, array $show, array $input ) {
		$id     = (int) $show['id'];
		$values = array_map( static fn( $value ): bool => filter_var( $value, FILTER_VALIDATE_BOOLEAN ), array_intersect_key( $input, array_flip( array( 'on', ...Settings::FORMATS ) ) ) );
		if ( isset( $input['limit'] ) ) {
			$limit = str_replace( ',', '.', trim( NewsroomGuard::text( $input['limit'] ) ) );
			if ( ! is_numeric( $limit ) || ! is_finite( (float) $limit ) || (float) $limit < 0 ) {
				return NewsroomGuard::invalid( array( __( 'The limit must be a number of 0 or more.', 'autonewshost' ) ) );
			}
			if ( Settings::get( $id )['limit'] !== (float) $limit ) {
				if ( ! CostsActions::may_limit( $actor, (int) $show['newsroom_id'] ) ) {
					return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
				}
				$values['limit'] = (float) $limit;
			}
		}
		if ( isset( $input['mode'] ) ) {
			$mode = sanitize_key( is_string( $input['mode'] ) ? NewsroomGuard::text( $input['mode'] ) : '' );
			if ( ! in_array( $mode, Settings::MODES, true ) ) {
				return NewsroomGuard::invalid( array( __( 'Choose whether the start pictures stay as they are or are made anew for every episode.', 'autonewshost' ) ) );
			}
			if ( Settings::EPISODE === $mode ) {
				$why = self::why_not_per_episode( $show );
				if ( '' !== $why ) {
					return NewsroomGuard::invalid( array( $why ) );
				}
			}
			$values['mode'] = $mode;
		}
		if ( isset( $input['per_episode'] ) ) {
			$per = str_replace( ',', '.', trim( NewsroomGuard::text( $input['per_episode'] ) ) );
			if ( ! is_numeric( $per ) || ! is_finite( (float) $per ) || (float) $per < 0 ) {
				return NewsroomGuard::invalid( array( __( 'The limit for one episode must be a number of 0 or more.', 'autonewshost' ) ) );
			}
			if ( Settings::get( $id )['per_episode'] !== (float) $per ) {
				if ( ! CostsActions::may_limit( $actor, (int) $show['newsroom_id'] ) ) {
					return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
				}
				$values['per_episode'] = (float) $per;
			}
		}
		$choice = Poses::check( $input, (int) $show['studio_id'], true, Settings::get( $id ) );
		if ( is_wp_error( $choice ) ) {
			return $choice;
		}
		$place = Places::check( $input, true );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		$values += $choice + $place;
		$next    = $values + Settings::get( $id );
		if ( $next['on'] && ! $next[ Settings::LANDSCAPE ] && ! $next[ Settings::PORTRAIT ] ) {
			return NewsroomGuard::invalid( array( __( 'Choose at least one format.', 'autonewshost' ) ) );
		}
		if ( Settings::EPISODE === $next['mode'] && ! $next[ Settings::LANDSCAPE ] ) {
			return NewsroomGuard::invalid( array( __( 'New pictures for every episode need 16:9 start pictures to fall back on.', 'autonewshost' ) ) );
		}
		Settings::save( $id, $values );
		NewsroomGuard::log( $actor, 'show', $id, 'start_pictures_saved', $values );
		Production::wake( $id );
		return true;
	}

	/**
	 * Why a show cannot make new pictures for every episode, or an empty string. The moderation has
	 * to stand in the scene, the avatar service has to be set up, and the image service of the show
	 * has to make start pictures at all (#561, #645).
	 *
	 * @param array<string,mixed> $show Show.
	 */
	private static function why_not_per_episode( array $show ): string {
		if ( InPicture::SCENE !== InPicture::of( (int) $show['id'] ) ) {
			return __( 'New pictures for every episode need the moderation in the scene.', 'autonewshost' );
		}
		if ( ! InPicture::possible() ) {
			return InPicture::missing();
		}
		$service = Pictures::service( $show );
		return is_wp_error( $service ) ? $service->get_error_message() : '';
	}

	/**
	 * Where the moderation stands in the picture: in front of the studio (as before) or in the
	 * scene, which is the switch of the start pictures in 16:9 and nothing else. Existing pictures
	 * stay, and 9:16 stays as it was.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $show  Show.
	 * @param array<string,mixed> $input `picture`: InPicture::EMBEDDED or SCENE.
	 * @return int|\WP_Error Id of the show.
	 */
	public static function in_picture( Actor $actor, array $show, array $input ) {
		$id     = (int) $show['id'];
		$chosen = sanitize_key( is_string( $input['picture'] ?? null ) ? NewsroomGuard::text( $input['picture'] ) : '' );
		if ( ! in_array( $chosen, InPicture::CHOICES, true ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose whether the moderation stands in front of the studio or in the scene.', 'autonewshost' ) ) );
		}
		$settings = Settings::get( $id );
		if ( InPicture::SCENE === $chosen ) {
			if ( ! InPicture::possible() ) {
				/* translators: %s: reason why the avatar service cannot be used. */
				return NewsroomGuard::invalid( array( sprintf( __( 'Nobody can be in the scene: %s', 'autonewshost' ), InPicture::missing() ) ) );
			}
			$values = array(
				'on'                => true,
				Settings::LANDSCAPE => true,
			);
		} else {
			$values = array( Settings::LANDSCAPE => false );
			if ( ! $settings[ Settings::PORTRAIT ] ) {
				$values['on'] = false;
			}
		}
		Settings::save( $id, $values );
		NewsroomGuard::log( $actor, 'show', $id, 'start_pictures_saved', $values );
		Production::wake( $id );
		return $id;
	}

	/**
	 * Price of one or several pictures together. Free, and nothing is ordered.
	 *
	 * @param array<string,mixed> $show  Show.
	 * @param array<string,mixed> $input `cells`: names of pictures; `fix`: sentence that corrects one picture.
	 * @return array{count:int,usd:float|null,refusal:string}|\WP_Error
	 */
	public static function price( array $show, array $input ) {
		$requests = self::requests( $show, array_values( array_filter( (array) ( $input['cells'] ?? array() ), 'is_string' ) ), $input );
		if ( is_wp_error( $requests ) ) {
			return $requests;
		}
		$total = self::total( (int) $show['id'], $requests );
		return array(
			'count'   => count( $requests ),
			'usd'     => $total['usd'],
			'refusal' => $total['refusal'],
		);
	}

	/**
	 * What the own pictures of one episode would cost, without ordering anything and without knowing
	 * the script yet: every scene of the show in 16:9, from one outfit of the wardrobe (#561). The
	 * kinds of scene are cheaper in practice, because a script has only some of them.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array<string,mixed>
	 */
	public static function estimate( array $show ): array {
		return Batch::estimate( $show );
	}

	/**
	 * Orders one or several pictures, all or none: the price must not be higher than the one
	 * that was shown, and every limit must have room for all of them.
	 *
	 * @param Actor               $actor Who orders.
	 * @param array<string,mixed> $show  Show.
	 * @param array<string,mixed> $input `orders`: number (UUID) by name of the picture; `usd`: the price that was
	 *                                   shown; `fix` as for price().
	 * @return true|\WP_Error
	 */
	public static function order( Actor $actor, array $show, array $input ) {
		$id      = (int) $show['id'];
		$numbers = array_map( static fn( $number ): string => strtolower( NewsroomGuard::text( $number ) ), (array) ( $input['orders'] ?? array() ) );
		if ( ! $numbers || array_filter( $numbers, static fn( string $number ): bool => ! wp_is_uuid( $number ) ) || count( array_unique( $numbers ) ) < count( $numbers ) ) {
			return NewsroomGuard::invalid( array( __( 'This order has no valid number.', 'autonewshost' ) ) );
		}
		$all = Pictures::sync( $id );
		if ( ! array_diff_key( array_flip( $numbers ), $all['spent'] ) ) {
			return true; // The same click once more.
		}
		$requests = self::requests( $show, array_map( 'strval', array_keys( $numbers ) ), $input );
		if ( is_wp_error( $requests ) ) {
			return $requests;
		}
		$total = self::total( $id, $requests );
		if ( '' !== $total['refusal'] ) {
			return NewsroomGuard::invalid( array( $total['refusal'] ) );
		}
		if ( $total['usd'] > (float) NewsroomGuard::text( $input['usd'] ?? 0 ) + 1e-9 ) {
			return NewsroomGuard::invalid( array( __( 'The price has changed. Look at it again before you order.', 'autonewshost' ) ) );
		}
		$limit = Settings::get( $id )['limit'];
		// The own pictures of the episodes share this limit; read before the change, which keeps the
		// fixed pictures atomic.
		$episodes = Batch::spent_own( $id );
		$noted    = Pictures::change(
			$id,
			static function ( array $all ) use ( $numbers, $requests, $total, $limit, $episodes ): ?array {
				if ( $episodes + Pictures::spent( $all ) + $total['usd'] > $limit + 1e-9 ) {
					return null;
				}
				foreach ( $numbers as $key => $number ) {
					if ( isset( $all['spent'][ $number ] ) || Pictures::open( $all['cells'][ $key ] ?? array() ) ) {
						return null;
					}
					$all['spent'][ $number ]       = array(
						'at'  => time(),
						'usd' => $total['each'][ $key ],
					);
					$all['cells'][ $key ]['order'] = array(
						'id'    => $number,
						'usd'   => $total['each'][ $key ],
						'state' => $requests[ $key ]['state'],
						'at'    => time(),
					);
				}
				return $all;
			}
		);
		if ( ! $noted ) {
			return NewsroomGuard::invalid( array( __( 'One of these pictures is being made already. Wait until it is ready.', 'autonewshost' ) ) );
		}
		$left = $numbers;
		foreach ( $numbers as $key => $number ) {
			$parts = Needs::parts( $key );
			$job   = ImageMaker::submit(
				$number,
				$requests[ $key ]['request'],
				$total['each'][ $key ],
				$actor->user_id,
				array(
					'startbild' => $id,
					'cell'      => $key,
					'title'     => trim( Repository::member( $parts['person'] )?->name . ' ' . $parts['scene'] ),
				),
				$requests[ $key ]['style']
			);
			if ( is_wp_error( $job ) ) {
				// Nothing was sent for this one and those after it.
				Pictures::change( $id, static fn( array $all ): array => Pictures::without( $all, $left ) );
				$done = count( $numbers ) - count( $left );
				/* translators: 1: number of ordered pictures, 2: number of pictures wanted, 3: reason. */
				return $done ? NewsroomGuard::invalid( array( sprintf( __( 'Only %1$d of %2$d pictures were ordered. %3$s', 'autonewshost' ), $done, count( $numbers ), $job->get_error_message() ) ) ) : $job;
			}
			unset( $left[ $key ] );
		}
		NewsroomGuard::log(
			$actor,
			'show',
			$id,
			'start_pictures_ordered',
			array(
				'pictures' => array_keys( $numbers ),
				'usd'      => $total['usd'],
			)
		);
		return true;
	}

	/**
	 * Takes the new picture, or throws it away. It stays in the media library.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $show  Show.
	 * @param string              $key   Name of the picture.
	 * @param int                 $image Attachment the person has seen.
	 * @param bool                $take  Whether it is taken.
	 * @return true|\WP_Error
	 */
	public static function decide( Actor $actor, array $show, string $key, int $image, bool $take ) {
		$id      = (int) $show['id'];
		$changed = Pictures::change(
			$id,
			static function ( array $all ) use ( $key, $image, $take ): ?array {
				$next = $all['cells'][ $key ]['next'] ?? null;
				if ( ! $next || $next['image'] !== $image ) {
					return null;
				}
				unset( $all['cells'][ $key ]['next'] );
				if ( $take ) {
					$all['cells'][ $key ] = array(
						'image' => $image,
						'state' => $next['state'],
						'at'    => time(),
					) + $all['cells'][ $key ];
				}
				return $all;
			}
		);
		if ( ! $changed ) {
			return NewsroomGuard::invalid( array( __( 'This picture was changed at the same time. Look at it again.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'show', $id, $take ? 'start_picture_taken' : 'start_picture_dropped', array( 'picture' => $key ) );
		if ( $take ) {
			Production::wake( $id );
		}
		return true;
	}

	/**
	 * Fetches the picture of a failed order again, free of charge.
	 *
	 * @param int    $show Show.
	 * @param string $key  Name of the picture.
	 * @return true|\WP_Error
	 */
	public static function again( int $show, string $key ) {
		$order = Pictures::all( $show )['cells'][ $key ]['order']['id'] ?? '';
		$job   = '' === $order ? null : ImageMaker::store( $order );
		if ( ! $job ) {
			return NewsroomGuard::invalid( array( __( 'There is no picture to fetch for this order.', 'autonewshost' ) ) );
		}
		return is_wp_error( $job ) ? $job : true;
	}

	/**
	 * Stores the person's own text for a picture, and its own pose and room. An unknown building
	 * block may be saved, but nothing is ordered with it.
	 *
	 * @param Actor               $actor Who writes.
	 * @param array<string,mixed> $show  Show.
	 * @param string              $key   Name of the picture.
	 * @param array<string,mixed> $input `text` (empty for the usual one), `pose`, `own`, `nodesk`, `room`,
	 *                                   `place`, `pose_image` with `pose_source`. A choice that is left out stays;
	 *                                   without any choice the text is set.
	 * @return true|\WP_Error
	 */
	public static function write( Actor $actor, array $show, string $key, array $input ) {
		$stored = Pictures::all( (int) $show['id'] )['cells'][ $key ] ?? array();
		$parts  = Needs::parts( $key );
		if ( isset( $input['pose_image'] ) ) {
			$picture = absint( $input['pose_image'] );
			if ( $picture > 0 ) {
				$checked = Shelf::attachment(
					$actor,
					(int) $show['studio_id'],
					$parts['person'],
					sanitize_key( is_string( $input['pose_source'] ?? '' ) ? $input['pose_source'] : '' ),
					$picture,
					$parts['format'],
					$parts['partner']
				);
				if ( is_wp_error( $checked ) ) {
					return $checked;
				}
				$state = self::state_of( $show, $parts, $stored );
				if ( in_array( $checked, self::templates( $show, $parts, $state ), true ) ) {
					return NewsroomGuard::invalid(
						array(
							$parts['partner'] > 0
								? __( 'Choose another picture for the posture: both presenters and the studio are images 1 to 3 already.', 'autonewshost' )
								: ( count( $parts['people'] ) > 2
									/* translators: 1: number of people in the picture, 2: number of the last image. */
									? sprintf( __( 'Choose another picture for the posture: the %1$d presenters and the studio are images 1 to %2$d already.', 'autonewshost' ), count( $parts['people'] ), count( $parts['people'] ) + 1 )
									: __( 'Choose another picture for the posture: the person and the studio are images 1 and 2 already.', 'autonewshost' ) ),
						)
					);
				}
				$input['pose_image'] = $checked;
			}
		}
		$values = Poses::check( $input, (int) $show['studio_id'], false, $stored );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		$place = Places::check( $input, false );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		$values += $place;
		if ( isset( $input['text'] ) || ! $values ) {
			$text = self::text( NewsroomGuard::text( $input['text'] ?? '' ) );
			if ( mb_strlen( $text ) > Prompts::MAX_TEXT ) {
				/* translators: %d: number of characters. */
				return NewsroomGuard::invalid( array( sprintf( __( 'The description must not be longer than %d characters.', 'autonewshost' ), Prompts::MAX_TEXT ) ) );
			}
			$values['text'] = in_array( $text, array( Prompts::TEXT, Prompts::TEXT_PAIR ), true ) ? '' : $text;
		}
		$saved = Pictures::change(
			(int) $show['id'],
			static function ( array $all ) use ( $key, $values ): array {
				$all['cells'][ $key ] = $values + ( $all['cells'][ $key ] ?? array() );
				return $all;
			}
		);
		return $saved ? true : NewsroomGuard::invalid( array( __( 'This picture was changed at the same time. Look at it again.', 'autonewshost' ) ) );
	}

	/**
	 * What becomes of a text and a choice: readable, and as fal gets it.
	 *
	 * @param array<string,mixed> $show  Show.
	 * @param string              $key   Name of the picture.
	 * @param array<string,mixed> $input As for write(); a choice that is left out is the stored one.
	 * @return array{pieces:array<int,array{text:string,block:string}>,unknown:string[],prompt:string,length:int,max:int}
	 */
	public static function preview( array $show, string $key, array $input ): array {
		$parts  = Needs::parts( $key );
		$people = $parts['people'];
		$pair   = 2 === count( $people );
		$group  = count( $people ) > 2;
		$text   = self::text( NewsroomGuard::text( $input['text'] ?? '' ) );
		$text   = '' === $text ? ( $group ? Prompts::TEXT_GROUP : ( $pair ? Prompts::TEXT_PAIR : Prompts::TEXT ) ) : $text;
		$cell   = Pictures::all( (int) $show['id'] )['cells'][ $key ] ?? array();
		foreach ( array( 'pose', 'own', 'nodesk', 'room', 'place', 'pose_image' ) as $field ) {
			if ( ! isset( $input[ $field ] ) ) {
				continue;
			}
			$cell[ $field ] = match ( $field ) {
				'nodesk'     => filter_var( $input[ $field ], FILTER_VALIDATE_BOOLEAN ),
				'pose_image' => absint( $input[ $field ] ),
				default      => self::text( NewsroomGuard::text( $input[ $field ] ) ),
			};
		}
		$state  = self::state_of( $show, $parts, $cell );
		$choice = Poses::of( Settings::get( (int) $show['id'] ), $parts['scene'], $cell );
		$pose   = Poses::words( $choice, $parts['scene'], count( $people ) > 1 );
		if ( $pose ) {
			$pose['picture'] = Poses::picture_for( $pose, ...self::templates( $show, $parts, $state ) );
		}
		$place  = Places::of( Settings::get( (int) $show['id'] ), $parts['scene'], $cell );
		$prompt = match ( true ) {
			$group  => Prompts::group_snapshot( Material::group_layers( $show, $people ), $text, $parts['scene'], $parts['format'], Material::group_word( $show, $people ), $pose, count( $people ), self::seat_words( $show, $parts ) )['text'],
			$pair   => Prompts::pair_snapshot( Material::group_layers( $show, $people ), $text, $parts['scene'], $parts['format'], Material::group_word( $show, $people ), $pose, Kind::of( (int) $show['studio_id'] ) )['text'],
			default => Prompts::snapshot( Material::layers( $show, $parts['person'] ), $text, $parts['scene'], $parts['format'], Material::word( $show, $parts['person'] ), $pose, $place, Kind::of( (int) $show['studio_id'] ), null, self::seat_words( $show, $parts ) )['text'],
		};
		$blocks = count( $people ) > 1 ? Prompts::BLOCKS_PAIR : Prompts::BLOCKS;
		return array(
			'pieces'  => Prompts::pieces( $text, $blocks ),
			'unknown' => Prompts::unknown( $text, $blocks ),
			'prompt'  => $prompt,
			'length'  => mb_strlen( $prompt ),
			'max'     => ImageMaker::MAX_PROMPT,
		);
	}

	/**
	 * Where the person of a single picture sits, for its prompt: in a discussion the close-ups follow
	 * the seats of the room plan, so that everybody is shown in her or his place.
	 *
	 * @param array<string,mixed> $show  Show.
	 * @param array<string,mixed> $parts Result of Needs::parts().
	 */
	private static function seat_words( array $show, array $parts ): string {
		$places = self::places( $show );
		if ( count( $parts['people'] ) > 1 ) {
			return implode( ' ', Seating::group_words( $parts['people'], $places ) );
		}
		$format = Formats::load()[ (string) ( $show['format'] ?? '' ) ] ?? array();
		if ( (int) ( $format['presenters']['min'] ?? 1 ) < 3 ) {
			return '';
		}
		$index = Needs::place_in_cast( $show, (int) $parts['person'] );
		return $index ? Seating::words( $index, $places ) : '';
	}

	/**
	 * The room plan of the studio of a show, if it has one.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array<string,mixed> As from Studio\Repository::get().
	 */
	private static function plan( array $show ): ?array {
		$studio = (int) ( $show['studio_id'] ?? 0 );
		return $studio > 0 ? Studios::get( $studio ) : null;
	}

	/**
	 * The places of the room plan of the studio of a show.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array<string,array<string,mixed>>
	 */
	private static function places( array $show ): array {
		$plan = self::plan( $show );
		return $plan ? Room::saved( $plan )['places'] : array();
	}

	/**
	 * Takes a picture that is there already as the new one. Nothing is ordered and nothing is
	 * deleted; the picture in use stays until the person takes the new one.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $show  Show.
	 * @param string              $key   Name of the picture.
	 * @param array<string,mixed> $input `source` (Shelf::SOURCES) with `id` (attachment), or for fal
	 *                                   `picture` (id at fal) and `cursor` (the page it was on), and `confirmed`.
	 * @return true|\WP_Error
	 */
	public static function choose( Actor $actor, array $show, string $key, array $input ) {
		$parts  = Needs::parts( $key );
		$source = sanitize_key( is_string( $input['source'] ?? '' ) ? $input['source'] : '' );
		if ( ! filter_var( $input['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
			return NewsroomGuard::invalid( array( count( $parts['people'] ) > 2 ? __( 'Confirm that you may use this picture, and that all people shown agree.', 'autonewshost' ) : ( $parts['partner'] > 0 ? __( 'Confirm that you may use this picture, and that both people shown agree.', 'autonewshost' ) : __( 'Confirm that you may use this picture, and that the person shown agrees.', 'autonewshost' ) ) ) );
		}
		$image = Shelf::FAL === $source
			? Shelf::fal( $actor, (int) $show['newsroom_id'], NewsroomGuard::text( $input['picture'] ?? '' ), NewsroomGuard::text( $input['cursor'] ?? '' ), $parts['format'] )
			: Shelf::attachment( $actor, (int) $show['studio_id'], $parts['person'], $source, absint( $input['id'] ?? 0 ), $parts['format'], $parts['partner'] );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		$state = self::state_of( $show, $parts, Pictures::all( (int) $show['id'] )['cells'][ $key ] ?? array() );
		$saved = Pictures::change(
			(int) $show['id'],
			static function ( array $all ) use ( $key, $image, $state ): ?array {
				if ( Pictures::open( $all['cells'][ $key ] ?? array() ) ) {
					return null;
				}
				unset( $all['cells'][ $key ]['order'] );
				$all['cells'][ $key ]['next'] = array(
					'image' => $image,
					'state' => $state,
					'at'    => time(),
				);
				return $all;
			}
		);
		if ( ! $saved ) {
			return NewsroomGuard::invalid( array( __( 'One of these pictures is being made already. Wait until it is ready.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log(
			$actor,
			'show',
			(int) $show['id'],
			'start_picture_chosen',
			array(
				'picture' => $key,
				'source'  => $source,
			)
		);
		return true;
	}

	/**
	 * Takes an uploaded picture as the new one. The picture in use stays until the person takes
	 * the new one.
	 *
	 * @param Actor                             $actor Who uploads.
	 * @param array<string,mixed>               $show  Show.
	 * @param string                            $key   Name of the picture.
	 * @param array{name:string,tmp_name:string} $file  Checked picture.
	 * @return true|\WP_Error
	 */
	public static function upload( Actor $actor, array $show, string $key, array $file ) {
		$parts = Needs::parts( $key );
		$size  = wp_getimagesize( $file['tmp_name'] );
		if ( ! $size || ( Settings::PORTRAIT === $parts['format'] ) !== ( $size[1] > $size[0] ) ) {
			return NewsroomGuard::invalid( array( Settings::PORTRAIT === $parts['format'] ? __( 'This picture must be upright, best in 9:16.', 'autonewshost' ) : __( 'This picture must be landscape, best in 16:9.', 'autonewshost' ) ) );
		}
		if ( filesize( $file['tmp_name'] ) > Studios::max_bytes( 'background' ) ) {
			/* translators: %d: size in megabytes. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The file must not be larger than %d MB.', 'autonewshost' ), Studios::max_bytes( 'background' ) >> 20 ) ) );
		}
		Media::load_admin();
		$image = media_handle_sideload(
			array(
				'name'     => $file['name'],
				'tmp_name' => $file['tmp_name'],
				'size'     => (int) filesize( $file['tmp_name'] ),
				'error'    => UPLOAD_ERR_OK,
			),
			0,
			null,
			array(
				'post_title'  => sanitize_text_field( implode( ' ', array_filter( array( ...array_map( static fn( int $one ): string => (string) Repository::member( $one )?->name, $parts['people'] ), $parts['scene'] ) ) ) ),
				'post_author' => $actor->user_id,
			)
		);
		if ( is_wp_error( $image ) ) {
			return NewsroomGuard::invalid( array( $image->get_error_message() ) );
		}
		$state = self::state_of( $show, $parts, Pictures::all( (int) $show['id'] )['cells'][ $key ] ?? array() );
		$saved = Pictures::change(
			(int) $show['id'],
			static function ( array $all ) use ( $key, $image, $state ): ?array {
				if ( Pictures::open( $all['cells'][ $key ] ?? array() ) ) {
					return null;
				}
				unset( $all['cells'][ $key ]['order'] );
				$all['cells'][ $key ]['next'] = array(
					'image' => $image,
					'state' => $state,
					'at'    => time(),
				);
				return $all;
			}
		);
		if ( ! $saved ) {
			// Stored a moment ago in this request, nothing uses it yet.
			wp_delete_attachment( $image, true );
			return NewsroomGuard::invalid( array( __( 'One of these pictures is being made already. Wait until it is ready.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'show', (int) $show['id'], 'start_picture_uploaded', array( 'picture' => $key ) );
		return true;
	}

	/**
	 * A text of a person as plain text.
	 *
	 * @param string $text Input.
	 */
	private static function text( string $text ): string {
		return trim( sanitize_textarea_field( $text ) );
	}

	/**
	 * Checks an order and builds its requests.
	 *
	 * @param array<string,mixed> $show  Show.
	 * @param string[]            $keys  Names of the pictures.
	 * @param array<string,mixed> $input `fix`: sentence that corrects one picture.
	 * @param int                 $outfit Picture of the person in this outfit, for one episode; 0 for the outfit of the show.
	 * @return array<string,array{request:array<string,mixed>,style:array<string,mixed>,state:array<string,mixed>}>|\WP_Error By name.
	 */
	private static function requests( array $show, array $keys, array $input, int $outfit = 0 ) {
		$id = (int) $show['id'];
		if ( ! $keys || array_diff( $keys, Needs::of( $show ) ) ) {
			return NewsroomGuard::invalid( array( __( 'The list of pictures has changed. Load the page again.', 'autonewshost' ) ) );
		}
		if ( ! Anchor::connected() ) {
			return NewsroomGuard::invalid( array( __( 'There is no fal connection with a key that is switched on.', 'autonewshost' ) ) );
		}
		$picture = Pictures::service( $show );
		if ( is_wp_error( $picture ) ) {
			return $picture;
		}
		$fix = isset( $input['fix'] ) ? self::text( NewsroomGuard::text( $input['fix'] ) ) : null;
		if ( null !== $fix && ( '' === $fix || mb_strlen( $fix ) > Prompts::MAX_FIX || 1 !== count( $keys ) ) ) {
			/* translators: %d: number of characters. */
			return NewsroomGuard::invalid( array( sprintf( __( 'Say in one sentence of at most %d characters what should change.', 'autonewshost' ), Prompts::MAX_FIX ) ) );
		}
		$cells    = Pictures::all( $id )['cells'];
		$requests = array();
		foreach ( array_unique( $keys ) as $key ) {
			$parts  = Needs::parts( $key );
			$people = $parts['people'];
			$pair   = 2 === count( $people );
			$group  = count( $people ) > 2;
			$name   = (string) Repository::member( $parts['person'] )?->name;
			$cell   = $cells[ $key ] ?? array();
			$state  = self::state_of( $show, $parts, $cell, $outfit );
			$look   = count( $people ) > 1 ? Material::group( $people, $id ) : array();
			$layers = $group ? Material::group_layers( $show, $people ) : ( $pair ? Material::pair_layers( $show, $parts['person'], $parts['partner'] ) : Material::layers( $show, $parts['person'] ) );
			$text   = (string) ( $cell['text'] ?? '' );
			if ( count( $people ) > 1 ) {
				$names = array_values( array_filter( array_map( static fn( int $one ): string => (string) Repository::member( $one )?->name, $people ) ) );
				$name  = implode( ' + ', $names );
				foreach ( $look as $side ) {
					if ( ! $side['image'] ) {
						/* translators: %s: names of two presenters or of a group of three or four. */
						return NewsroomGuard::invalid( array( sprintf( $group ? __( '%s: one of them has no picture yet. Add one in the team, or upload start pictures of your own.', 'autonewshost' ) : __( '%s: one of the two has no picture yet. Add one in the team, or upload start pictures of your own.', 'autonewshost' ), $name ) ) );
					}
				}
			} elseif ( ! $state['picture'] ) {
				/* translators: %s: name of a presenter. */
				return NewsroomGuard::invalid( array( sprintf( __( '%s has no picture yet. Add one in the team, or upload start pictures of your own.', 'autonewshost' ), $name ) ) );
			}
			if ( null !== $fix ) {
				$source = $cell['next'] ?? $cell;
				$image  = (int) ( $source['image'] ?? 0 );
				if ( ! $image || ! wp_attachment_is_image( $image ) ) {
					return NewsroomGuard::invalid( array( __( 'There is no picture yet that could be corrected.', 'autonewshost' ) ) );
				}
				// The room and the outfit are still those the first picture was made of.
				$state     = $source['state'];
				$style     = Prompts::fix( $layers, $fix, count( $people ) );
				$templates = count( $people ) > 1
					? array( $image, ...array_map( static fn( array $one ): int => (int) $one['image'], $look ) )
					: array( $image, Material::person( $parts['person'], $id )['image'] );
			} else {
				if ( ! $state['scene'] ) {
					return NewsroomGuard::invalid( array( __( 'The studio of this show has no picture yet. Add one to its scenes, or upload start pictures of your own.', 'autonewshost' ) ) );
				}
				$blocks  = count( $people ) > 1 ? Prompts::BLOCKS_PAIR : Prompts::BLOCKS;
				$unknown = Prompts::unknown( $text, $blocks );
				if ( $unknown ) {
					/* translators: 1: name of a presenter, 2: unknown building blocks, 3: known ones. */
					return NewsroomGuard::invalid( array( sprintf( __( 'The description for %1$s contains %2$s, which does not exist. Possible are %3$s.', 'autonewshost' ), $name, implode( ', ', $unknown ), '@' . implode( ', @', $blocks ) ) ) );
				}
				$pose = Poses::words( Poses::of( Settings::get( $id ), $parts['scene'], $cell ), $parts['scene'], count( $people ) > 1 );
				$used = self::templates( $show, $parts, $state );
				if ( $pose ) {
					$pose['picture'] = Poses::picture_for( $pose, ...$used );
				}
				$place = Places::of( Settings::get( $id ), $parts['scene'], $cell );
				$style = match ( true ) {
					$group  => Prompts::group_snapshot( $layers, $text, $parts['scene'], $parts['format'], Material::group_word( $show, $people ), $pose, count( $people ), self::seat_words( $show, $parts ) ),
					$pair   => Prompts::pair_snapshot( $layers, $text, $parts['scene'], $parts['format'], Material::group_word( $show, $people ), $pose, Kind::of( (int) $show['studio_id'] ) ),
					default => Prompts::snapshot( $layers, $text, $parts['scene'], $parts['format'], Material::word( $show, $parts['person'] ), $pose, $place, Kind::of( (int) $show['studio_id'] ), null, self::seat_words( $show, $parts ) ),
				};
				$templates = $used;
				if ( ! empty( $pose['picture'] ) ) {
					$templates[] = (int) $pose['picture'];
				}
			}
			if ( mb_strlen( $style['text'] ) > ImageMaker::MAX_PROMPT ) {
				/* translators: 1: number of characters, 2: highest number of characters. */
				return NewsroomGuard::invalid( array( sprintf( __( 'Station style and description are too long together: %1$d of at most %2$d characters. Shorten one of them.', 'autonewshost' ), mb_strlen( $style['text'] ), ImageMaker::MAX_PROMPT ) ) );
			}
			$requests[ $key ] = array(
				'request' => array(
					'prompt'    => $style['text'],
					'model'     => Anchor::MODEL,
					'format'    => $parts['format'],
					'templates' => $templates,
				),
				'style'   => $style,
				'state'   => $state,
			);
		}
		return $requests;
	}

	/**
	 * The requests of pictures of one episode, made of the outfit picture of that episode (issue #561).
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param string[]            $keys   Names of the pictures.
	 * @param int                 $outfit Picture of the person in the outfit of the episode; 0 for the outfit of the show.
	 * @return array<string,array{request:array<string,mixed>,style:array<string,mixed>,state:array<string,mixed>}>|\WP_Error By name.
	 */
	public static function requests_for( array $show, array $keys, int $outfit = 0 ) {
		return self::requests( $show, $keys, array(), $outfit );
	}

	/**
	 * Price of all requests together and what fal says about them, without the limits of a show. fal
	 * is asked once for each format, because the price does not depend on the text.
	 *
	 * @param array<string,array<string,mixed>> $requests Result of requests().
	 * @return array{usd:float|null,each:array<string,float>,refusal:string}
	 */
	public static function fal_price( array $requests ): array {
		$prices = array();
		$each   = array();
		foreach ( $requests as $key => $entry ) {
			$prices[ $entry['request']['format'] ] ??= ImageMaker::estimate( $entry['request'] );

			$price = $prices[ $entry['request']['format'] ];
			if ( is_wp_error( $price ) || null === $price['usd'] || '' !== $price['refusal'] ) {
				return array(
					'usd'     => is_wp_error( $price ) ? null : $price['usd'],
					'each'    => array(),
					'refusal' => is_wp_error( $price ) ? $price->get_error_message() : $price['refusal'],
				);
			}
			$each[ $key ] = $price['usd'];
		}
		return array(
			'usd'     => array_sum( $each ),
			'each'    => $each,
			'refusal' => '',
		);
	}

	/**
	 * Price of all requests together, and why they cannot be made.
	 *
	 * @param int                               $show     Show.
	 * @param array<string,array<string,mixed>> $requests Result of requests().
	 * @return array{usd:float|null,each:array<string,float>,refusal:string}
	 */
	private static function total( int $show, array $requests ): array {
		$total = self::fal_price( $requests );
		if ( '' !== $total['refusal'] || null === $total['usd'] ) {
			return $total;
		}
		return array( 'refusal' => self::refusal( $show, $total['usd'] ) ) + $total;
	}

	/**
	 * Why an amount does not fit into the limits: that of the show, those for pictures and
	 * that of the connection.
	 *
	 * @param int   $show Show.
	 * @param float $usd  Amount in US dollars.
	 */
	private static function refusal( int $show, float $usd ): string {
		if ( Batch::spent( $show ) + $usd > Settings::get( $show )['limit'] + 1e-9 ) {
			return __( 'The monthly limit for start pictures of this show would be exceeded.', 'autonewshost' );
		}
		$limits = ImageMaker::limits();
		$spent  = ImageMaker::spent();
		if ( $spent['day'] + $usd > (float) $limits['day'] + 1e-9 ) {
			return __( 'The daily limit for pictures would be exceeded.', 'autonewshost' );
		}
		if ( $spent['month'] + $usd > (float) $limits['month'] + 1e-9 ) {
			return __( 'The monthly limit for pictures would be exceeded.', 'autonewshost' );
		}
		$connection = Library::connection();
		$code       = $connection ? Gate::check( $connection, $usd ) : null;
		return null === $code ? '' : Gate::reason_text( $code, $connection );
	}
}
