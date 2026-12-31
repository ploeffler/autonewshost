<?php
/**
 * REST routes for the area "Sendungen": schedules and studios.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\ScheduleActions;
use Autonewshost\Admin\StudioActions;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Schedule\Plan;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Studio\Files;
use Autonewshost\Studio\Repository;
use Autonewshost\Startbild\Shelf;
use Autonewshost\Studio\Scenes;

defined( 'ABSPATH' ) || exit;

/**
 * Schedules and studios belong to no newsroom. Everybody sees them, but not the names of shows
 * of other newsrooms; whoever changes one needs the right in every newsroom that uses it.
 */
final class SendungenPlanung extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$plan   = '/sendungen/zeitplaene';
		$studio = '/sendungen/studios';
		$id     = '/(?P<id>\d+)';
		$job    = '/(?P<job>[0-9a-f-]{36})';
		return array(
			array( 'GET', $plan, Capabilities::VIEW, 'schedules' ),
			array( 'GET', $plan . $id, Capabilities::VIEW, 'schedule' ),
			array( 'POST', $plan, Capabilities::MANAGE_SCHEDULE, 'save_schedule' ),
			array( 'POST', $plan . $id, Capabilities::MANAGE_SCHEDULE, 'save_schedule' ),
			array( 'GET', $studio, Capabilities::VIEW, 'studios' ),
			array( 'GET', $studio . $id, Capabilities::VIEW, 'studio' ),
			array( 'POST', $studio, Capabilities::MANAGE_STUDIO, 'save_studio' ),
			array( 'POST', $studio . '/dateien', Capabilities::MANAGE_STUDIO, 'add_file' ),
			array( 'POST', $studio . $id, Capabilities::MANAGE_STUDIO, 'save_studio' ),
			array( 'DELETE', $studio . $id, Capabilities::MANAGE_STUDIO, 'trash_studio' ),
			array( 'GET', $studio . $id . '/szenen', Capabilities::MANAGE_STUDIO, 'scenes' ),
			array( 'POST', $studio . $id . '/szenen/preis', Capabilities::MANAGE_STUDIO, 'scene_price' ),
			array( 'POST', $studio . $id . '/szenen/bilder', Capabilities::MANAGE_STUDIO, 'order_scene' ),
			array( 'GET', $studio . $id . '/szenen/bilder' . $job, Capabilities::MANAGE_STUDIO, 'scene_job' ),
			array( 'POST', $studio . $id . '/szenen/bilder' . $job, Capabilities::MANAGE_STUDIO, 'fetch_scene' ),
			array( 'GET', $studio . $id . '/szenen/vorhanden', Capabilities::MANAGE_STUDIO, 'scene_available' ),
			array( 'POST', $studio . $id . '/szenen/wahl', Capabilities::MANAGE_STUDIO, 'scene_choose' ),
		);
	}

	/**
	 * List of schedules.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 */
	public static function schedules( Actor $actor, \WP_REST_Request $request ): \WP_REST_Response {
		$ids = get_posts(
			array(
				'post_type'   => Schedules::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
				'fields'      => 'ids',
			)
		);
		return self::slice( $request, $ids, static fn( int $id ): array => self::schedule_data( $actor, $id ) );
	}

	/**
	 * One schedule.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function schedule( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request );
		return Schedules::get( $id ) ? self::schedule_data( $actor, $id ) : self::missing();
	}

	/**
	 * Creates or changes a schedule: fields of Plan::defaults() and `shows` (ids).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save_schedule( Actor $actor, \WP_REST_Request $request ) {
		$id    = self::id( $request );
		$input = self::switches( self::input( $request ), array( 'enabled' ) );
		if ( isset( $request->get_url_params()['id'] ) ) {
			$stored = Schedules::get( $id );
			if ( ! $stored ) {
				return self::missing();
			}
			$input += $stored + array( 'shows' => array_filter( array_keys( ScheduleActions::assigned( $id ) ), static fn( int $show ): bool => 'publish' === get_post_status( $show ) ) );
		} else {
			$input += Plan::defaults();
		}
		foreach ( array( 'times', 'exceptions' ) as $name ) {
			// The form has one text with all values.
			$input[ $name ] = implode( ' ', NewsroomGuard::lines( $input[ $name ] ) );
		}
		$saved = ScheduleActions::save( $actor, $input, $id );
		return is_wp_error( $saved ) ? $saved : self::schedule_data( $actor, $saved );
	}

	/**
	 * Data of one schedule.
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Schedule id.
	 * @return array<string,mixed>
	 */
	private static function schedule_data( Actor $actor, int $id ): array {
		$shows = ScheduleActions::assigned( $id );
		return Schedules::get( $id ) + self::used_by( $actor, $shows, Capabilities::MANAGE_SCHEDULE ) + array( 'next' => Sendungen::next( $id ) );
	}

	/**
	 * Shows that use a schedule or studio.
	 *
	 * @param Actor                          $actor Who asks.
	 * @param array<int,array<string,mixed>> $shows Templates by id.
	 * @param string                         $cap   Right to change it.
	 * @return array{shows:array<int,array{id:int,title:string}>,other_shows:int,can:array{edit:bool}}
	 */
	private static function used_by( Actor $actor, array $shows, string $cap ): array {
		$seen = array_filter( $shows, static fn( array $show ): bool => NewsroomGuard::sees( $actor, (int) $show['newsroom_id'] ) );
		$bare = static fn( array $show ): array => array(
			'id'    => (int) $show['id'],
			'title' => (string) $show['title'],
		);
		$edit = Matrix::allowed( $actor, $cap, null )
			&& ! array_filter( $shows, static fn( array $show ): bool => ! Matrix::allowed( $actor, $cap, (int) $show['newsroom_id'] ) );
		return array(
			'shows'       => array_values( array_map( $bare, $seen ) ),
			'other_shows' => count( $shows ) - count( $seen ),
			'can'         => array( 'edit' => $edit ),
		);
	}

	/**
	 * List of studios.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 */
	public static function studios( Actor $actor, \WP_REST_Request $request ): \WP_REST_Response {
		return self::slice( $request, Repository::all(), static fn( array $studio ): array => self::studio_data( $actor, $studio ) );
	}

	/**
	 * One studio.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function studio( Actor $actor, \WP_REST_Request $request ) {
		$studio = Repository::get( self::id( $request ) );
		return $studio ? self::studio_data( $actor, $studio ) : self::missing();
	}

	/**
	 * Creates or changes a studio: fields of Studio\Repository::defaults() and `shows` (ids).
	 * In `media` a slot that is left out stays, in `scenes` also a field of a scene.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save_studio( Actor $actor, \WP_REST_Request $request ) {
		$id     = self::id( $request );
		$input  = self::input( $request );
		$stored = Repository::defaults();
		if ( isset( $request->get_url_params()['id'] ) ) {
			$stored = Repository::get( $id );
			if ( ! $stored ) {
				return self::missing();
			}
			$input += array( 'shows' => array_keys( Repository::shows_of( $id ) ) );
		}
		$input         += $stored;
		$input['media'] = ( is_array( $input['media'] ) ? $input['media'] : array() ) + $stored['media'];

		$scenes          = is_array( $input['scenes'] ) ? $input['scenes'] : array();
		$input['scenes'] = array();
		foreach ( $stored['scenes'] as $scene => $entry ) {
			$sent = is_array( $scenes[ $scene ] ?? null ) ? $scenes[ $scene ] : array();
			if ( isset( $sent['id'] ) && absint( NewsroomGuard::text( $sent['id'] ) ) !== $entry['id'] ) {
				// Source and rights belong to the picture that is replaced.
				unset( $entry['source'], $entry['rights'] );
			}
			$input['scenes'][ $scene ] = $sent + $entry;
		}
		$saved = StudioActions::save( $actor, $input, $id );
		return is_wp_error( $saved ) ? $saved : self::studio_data( $actor, Repository::get( $saved ) );
	}

	/**
	 * Scenes of a studio, as from Studio\Scenes::data(). `show`: the show it is opened from, whose
	 * visual style then applies.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function scenes( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request );
		return Repository::get( $id ) ? Scenes::data( $actor, $id, absint( self::filter( $request, 'show' ) ) ) : self::missing();
	}

	/**
	 * Price of a picture for a scene: scene, prompt, model, template, show.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{usd:float|null,refusal:string}|\WP_Error
	 */
	public static function scene_price( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request );
		return Repository::get( $id ) ? Scenes::price( $actor, $id, self::input( $request ) ) : self::missing();
	}

	/**
	 * Orders a picture for a scene: id (UUID), scene, prompt, model, template, show, usd (the
	 * price that was shown).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function order_scene( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request );
		return Repository::get( $id ) ? Scenes::order( $actor, $id, self::input( $request ) ) : self::missing();
	}

	/**
	 * State of an order for a scene.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function scene_job( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request );
		return Repository::get( $id ) ? Scenes::job( $actor, $id, $request->get_url_params()['job'] ) ?? self::missing() : self::missing();
	}

	/**
	 * Fetches the picture of a failed order again, without paying again.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function fetch_scene( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request );
		return Repository::get( $id ) ? Scenes::job( $actor, $id, $request->get_url_params()['job'], true ) ?? self::missing() : self::missing();
	}

	/**
	 * Pictures that can be chosen for a scene. Query: `picker` (studio or mediathek), `search`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function scene_available( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request );
		if ( ! Repository::get( $id ) ) {
			return self::missing();
		}
		$denied = StudioActions::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		return Shelf::data(
			$actor,
			$id,
			0,
			0,
			self::filter( $request, 'picker' ),
			self::filter( $request, 'search' ),
			'landscape'
		);
	}

	/**
	 * Uses a picture that is there already for a scene: `scene`, `picker`, `id`, `source` and `rights`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function scene_choose( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request );
		return Repository::get( $id ) ? Scenes::choose( $actor, $id, self::input( $request ) ) : self::missing();
	}

	/**
	 * Stores a file for a studio: `slot` (key of Studio\Repository::SLOTS or "scene") and `file` as a form with
	 * a file. The studio uses it once its id is saved there.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{id:int,name:string,url:string}|\WP_Error
	 */
	public static function add_file( Actor $actor, \WP_REST_Request $request ) {
		$file = $request->get_file_params()['file'] ?? array();
		return Files::add( $actor, sanitize_key( NewsroomGuard::text( self::input( $request )['slot'] ?? '' ) ), is_array( $file ) ? $file : array() );
	}

	/**
	 * Moves a studio to the trash; its shows get the standard studio.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{deleted:int}|\WP_Error
	 */
	public static function trash_studio( Actor $actor, \WP_REST_Request $request ) {
		$id      = self::id( $request );
		$trashed = Repository::get( $id ) ? StudioActions::trash( $actor, $id ) : self::missing();
		return is_wp_error( $trashed ) ? $trashed : array( 'deleted' => $id );
	}

	/**
	 * Data of one studio.
	 *
	 * @param Actor               $actor  Who asks.
	 * @param array<string,mixed> $studio Studio.
	 * @return array<string,mixed>
	 */
	private static function studio_data( Actor $actor, array $studio ): array {
		return $studio
			+ array( 'files' => array_map( static fn( array $entry ): array => Files::describe( (int) $entry['id'] ), $studio['media'] ) )
			+ self::used_by( $actor, Repository::shows_of( (int) $studio['id'] ), Capabilities::MANAGE_STUDIO );
	}
}
