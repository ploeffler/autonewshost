<?php
/**
 * REST routes for the area "Social channels": switch and approval level of a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Social\Core\Actions;
use Autonewshost\Social\Core\Channel;
use Autonewshost\Social\Core\Channels;
use Autonewshost\Social\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * Only name and state of a connection are shown. Credentials and which newsroom a connection
 * applies to are the administrators' business, in the tab "Connections".
 */
final class Kanaele extends Controller {

	/**
	 * Routes. The id is that of a newsroom.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$cap  = Capabilities::MANAGE_DISTRIBUTION;
		$room = '/kanaele/(?P<id>\d+)';
		return array(
			array( 'GET', $room, $cap, 'index' ),
			array( 'POST', $room . '/(?P<channel>[a-z0-9]{1,20})', $cap, 'update' ),
		);
	}

	/**
	 * All channels as they are for a newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$id     = self::id( $request );
		$denied = self::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		return array(
			'channels' => array_values( array_map( static fn( Channel $channel ): array => self::item( $channel, $id ), Channels::all() ) ),
			'levels'   => Config::level_labels(),
			'setup'    => user_can( $actor->user_id, 'manage_options' ) ? Backend::url( Backend::CONNECTIONS, 'channel' ) : '',
		);
	}

	/**
	 * Changes one channel for a newsroom: `enabled` and `level`, null for the value for all newsrooms.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error The channel.
	 */
	public static function update( Actor $actor, \WP_REST_Request $request ) {
		$id      = self::id( $request );
		$channel = Channels::get( (string) ( $request->get_url_params()['channel'] ?? '' ) );
		$denied  = self::deny( $actor, $id );
		if ( $denied || ! $channel ) {
			return $denied ?? self::missing();
		}
		$saved = Actions::save_newsroom( $actor, $id, $channel->id(), self::input( $request ) );
		return is_wp_error( $saved ) ? $saved : self::item( $channel, $id );
	}

	/**
	 * Error for a newsroom that does not exist or whose distribution the actor does not manage.
	 *
	 * @param Actor $actor Who asks.
	 * @param int   $id    Newsroom.
	 */
	private static function deny( Actor $actor, int $id ): ?\WP_Error {
		return isset( NewsroomGuard::newsrooms()[ $id ] ) ? NewsroomGuard::deny( $actor, Capabilities::MANAGE_DISTRIBUTION, $id ) : self::missing();
	}

	/**
	 * One channel for a newsroom.
	 *
	 * @param Channel $channel Driver.
	 * @param int     $id      Newsroom.
	 * @return array<string,mixed> id, label, connection, problem, own and shared values.
	 */
	private static function item( Channel $channel, int $id ): array {
		$c      = Config::connection( $channel->id(), $id );
		$status = $c ? StatusStore::get( $c->id ) : null;
		$state  = $status ? $status->state : Status::UNCHECKED;
		$state  = $c && ! $c->enabled ? 'off' : $state;
		return array(
			'id'         => $channel->id(),
			'label'      => $channel->label(),
			'connection' => $c ? array(
				'name'        => $c->label,
				'own'         => null !== $c->newsrooms,
				'state'       => $state,
				'state_label' => ConnectionsPage::state_text( $state ),
			) : null,
			'problem'    => (string) ( Config::problem( $channel, $c ) ?? ( Status::ERROR === $state ? Secrets::mask( (string) $status->error, $c ) : '' ) ),
			'own'        => Config::own( $channel->id(), $id ),
			'shared'     => Config::of( $channel->id() ),
		);
	}
}
