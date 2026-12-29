<?php
/**
 * Actions of the episode preview.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Policy;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\Template;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Every action checks the actor's rights. The nonce is checked by the caller that
 * takes the HTTP request.
 */
final class PreviewActions {

	/**
	 * Calls the action that belongs to a form.
	 *
	 * @param Actor               $actor  Who acts.
	 * @param string              $action Name of the action, as in the cases below.
	 * @param int                 $id     Episode, show or newsroom id.
	 * @param array<string,mixed> $input  Unslashed form fields.
	 * @return mixed A WP_Error if it was refused.
	 */
	public static function run( Actor $actor, string $action, int $id, array $input ) {
		if ( 'anh_show_release' === $action ) {
			return self::save_show( $actor, $id, $input );
		}
		if ( 'anh_newsroom_release' === $action ) {
			return self::save_newsroom( $actor, $id, $input );
		}
		$methods = array(
			'anh_episode_approve'  => 'approve',
			'anh_episode_reject'   => 'reject',
			'anh_episode_withdraw' => 'withdraw',
			'anh_episode_delete'   => 'delete',
		);
		$source  = Provider::get();
		$gateway = Ai::get();
		if ( ! isset( $methods[ $action ] ) || ! $source || ! $gateway ) {
			return NewsroomGuard::invalid( array( __( 'Unknown action.', 'autonewshost' ) ) );
		}
		$engine = new Engine( $source, $gateway );
		return $engine->{$methods[ $action ]}( $actor, $id, sanitize_text_field( NewsroomGuard::text( $input['hash'] ?? '' ) ) );
	}

	/**
	 * Whether the actor may change how episodes of a newsroom are released.
	 *
	 * @param Actor  $actor    Who acts.
	 * @param string $cap      Right to manage the object.
	 * @param int    $newsroom Newsroom.
	 */
	public static function may_release( Actor $actor, string $cap, int $newsroom ): bool {
		return $newsroom > 0
			&& Matrix::allowed( $actor, $cap, $newsroom )
			&& Matrix::allowed( $actor, Capabilities::APPROVE_EPISODES, $newsroom );
	}

	/**
	 * Release settings of a show.
	 *
	 * @param Actor               $actor Who acts.
	 * @param int                 $id    Show.
	 * @param array<string,mixed> $input Fields.
	 * @return int|\WP_Error
	 */
	private static function save_show( Actor $actor, int $id, array $input ) {
		$show = Template::get( $id );
		if ( ! $show || ! self::may_release( $actor, Capabilities::MANAGE_SHOWS, (int) $show['newsroom_id'] ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		Policy::save_show( $id, $input );
		NewsroomGuard::log( $actor, 'show', $id, 'release_rules', Policy::show( $id ) );
		return $id;
	}

	/**
	 * Release settings of a newsroom.
	 *
	 * @param Actor               $actor Who acts.
	 * @param int                 $id    Newsroom.
	 * @param array<string,mixed> $input Fields.
	 * @return int|\WP_Error
	 */
	private static function save_newsroom( Actor $actor, int $id, array $input ) {
		if ( ! isset( NewsroomGuard::newsrooms()[ $id ] ) || ! self::may_release( $actor, Capabilities::MANAGE_NEWSROOMS, $id ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		Policy::save_newsroom( $id, $input );
		NewsroomGuard::log( $actor, 'newsroom', $id, 'release_rules', Policy::newsroom( $id ) );
		return $id;
	}
}
