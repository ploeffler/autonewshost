<?php
/**
 * What people may do on the social channels page.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Every method checks `anh_manage_distribution` and the input; the nonce is checked by the
 * caller that takes the HTTP request. Input is unslashed. Credentials and the settings for all
 * belong to no newsroom, a post to the newsroom of its show.
 */
final class Actions {

	/**
	 * Error code: it may be online, so sending again needs a confirmation.
	 */
	public const UNCLEAR = 'anh_send_unclear';

	/**
	 * Saves the settings of one channel.
	 *
	 * @param Actor               $actor   Who acts.
	 * @param string              $channel Channel id.
	 * @param array<string,mixed> $input   enabled, level, fields[key], remove[key]. An empty
	 *                                     secret field keeps the stored value.
	 * @return true|\WP_Error
	 */
	public static function save( Actor $actor, string $channel, array $input ) {
		$driver = self::driver( $actor, $channel );
		if ( is_wp_error( $driver ) ) {
			return $driver;
		}
		$errors = array();
		$fields = is_array( $input['fields'] ?? null ) ? $input['fields'] : array();
		$remove = is_array( $input['remove'] ?? null ) ? $input['remove'] : array();
		$moved  = self::target_changes( $driver, $fields, $remove );
		foreach ( $driver->fields() as $key => $field ) {
			$value = NewsroomGuard::text( $fields[ $key ] ?? '' );
			if ( ! empty( $remove[ $key ] ) ) {
				$value = '';
			} elseif ( $moved && ! empty( $field['secret'] ) && '' === trim( $value ) ) {
				// A stored secret never goes to another server than the one it was entered for.
				if ( '' === Config::credentials( $driver )->get( $key ) ) {
					continue;
				}
				$value = '';
				/* translators: %s: name of a setting. */
				$errors[] = sprintf( __( 'The server has changed, so the stored value of "%s" was removed. Enter it again.', 'autonewshost' ), $field['label'] );
			} elseif ( ! isset( $fields[ $key ] ) || ( ! empty( $field['secret'] ) && '' === trim( $value ) ) ) {
				continue;
			}
			if ( ! Config::set_field( $driver, $key, $value ) ) {
				/* translators: %s: name of a setting. */
				$errors[] = sprintf( __( '"%s" is too long, or this server cannot encrypt it.', 'autonewshost' ), $field['label'] );
			}
		}
		$level = sanitize_key( NewsroomGuard::text( $input['level'] ?? Config::of( $channel )['level'] ) );
		if ( ! Config::set( $channel, ! empty( $input['enabled'] ), $level ) ) {
			$errors[] = __( 'Unknown approval level.', 'autonewshost' );
		}
		NewsroomGuard::log( $actor, 'social_channel', 0, 'updated', array( 'channel' => $channel ) );
		Module::schedule();
		return $errors ? NewsroomGuard::invalid( $errors ) : true;
	}

	/**
	 * Saves switch and level of one channel for one newsroom.
	 *
	 * @param Actor               $actor       Who acts.
	 * @param int                 $newsroom_id Newsroom.
	 * @param string              $channel     Channel id.
	 * @param array<string,mixed> $input       enabled (true, false) and level, each null for the value for
	 *                                         all newsrooms. What is missing stays as it is.
	 * @return true|\WP_Error
	 */
	public static function save_newsroom( Actor $actor, int $newsroom_id, string $channel, array $input ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_DISTRIBUTION, $newsroom_id );
		if ( $denied ) {
			return $denied;
		}
		if ( ! isset( NewsroomGuard::newsrooms()[ $newsroom_id ] ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		if ( ! Channels::get( $channel ) ) {
			return NewsroomGuard::invalid( array( __( 'Unknown channel.', 'autonewshost' ) ) );
		}
		$new = array_intersect_key( $input, Config::own( $channel, $newsroom_id ) ) + Config::own( $channel, $newsroom_id );
		if ( null !== $new['enabled'] && ! is_bool( $new['enabled'] ) ) {
			/* translators: %s: name of a field. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The field "%s" must be true, false or null.', 'autonewshost' ), 'enabled' ) ) );
		}
		if ( ( null !== $new['level'] && ! is_string( $new['level'] ) ) || ! Config::set_own( $channel, $newsroom_id, $new['enabled'], $new['level'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Unknown approval level.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'newsroom', $newsroom_id, 'social_channel', array( 'channel' => $channel ) + $new );
		Module::schedule();
		return true;
	}

	/**
	 * Whether the form replaces or removes a stored "target", the setting that says where
	 * secrets are sent.
	 *
	 * @param Channel             $driver Driver.
	 * @param array<string,mixed> $fields Entered values.
	 * @param array<string,mixed> $remove Ticked removals.
	 */
	private static function target_changes( Channel $driver, array $fields, array $remove ): bool {
		$stored = Config::credentials( $driver );
		foreach ( $driver->fields() as $key => $field ) {
			$old = $stored->get( $key );
			if ( empty( $field['target'] ) || ( ! isset( $fields[ $key ] ) && empty( $remove[ $key ] ) ) ) {
				continue;
			}
			$new = empty( $remove[ $key ] ) ? sanitize_text_field( NewsroomGuard::text( $fields[ $key ] ) ) : '';
			if ( $new !== $old ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Tests the connection with the stored settings.
	 *
	 * @param Actor  $actor   Who acts.
	 * @param string $channel Channel id.
	 * @return true|\WP_Error
	 */
	public static function test( Actor $actor, string $channel ) {
		$driver = self::driver( $actor, $channel );
		if ( is_wp_error( $driver ) ) {
			return $driver;
		}
		if ( ! Config::complete( $driver ) ) {
			return NewsroomGuard::invalid( array( __( 'Fill in and save the required settings first.', 'autonewshost' ) ) );
		}
		$credentials = Config::credentials( $driver );
		try {
			$result = $driver->test( $credentials );
		} catch ( \Throwable $error ) {
			$result = Result::unknown( $error->getMessage() );
		}
		$error = $credentials->scrub( $result->error );
		NewsroomGuard::log(
			$actor,
			'social_channel',
			0,
			'tested',
			array(
				'channel' => $channel,
				'result'  => $result->status,
				'error'   => $error,
			)
		);
		/* translators: %s: answer of the service. */
		return $result->is_ok() ? true : NewsroomGuard::invalid( array( sprintf( __( 'The connection does not work: %s', 'autonewshost' ), $error ) ) );
	}

	/**
	 * Decides about one post.
	 *
	 * @param Actor  $actor  Who acts.
	 * @param string $what   "release", "reject", "retry" or "withdraw".
	 * @param string $name   Record.
	 * @param string         $digest    For "release": Publisher::digest() of what was shown.
	 * @param Publisher|null $publisher Null for the one of this site.
	 * @param bool           $confirmed For "retry": whether the person knows that an unclear post may be online.
	 * @return true|\WP_Error
	 */
	public static function decide( Actor $actor, string $what, string $name, string $digest = '', ?Publisher $publisher = null, bool $confirmed = true ) {
		$record = Ledger::get( $name );
		$row    = $record ? Episodes::get( (int) $record['episode_id'] ) : null;
		$show   = $row ? Template::get( $row['show_id'] ) : array();
		// Without its show nobody but the holder of the global right may clean up.
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_DISTRIBUTION, $show ? (int) $show['newsroom_id'] : null );
		if ( $denied ) {
			return $denied;
		}
		$publisher = $publisher ?? Publisher::create();
		if ( ! $record || ! $publisher ) {
			return NewsroomGuard::invalid( array( __( 'This post cannot be changed now.', 'autonewshost' ) ) );
		}
		if ( 'release' === $what && $actor->is_virtual() ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'Only a person can release a post.', 'autonewshost' ) );
		}
		if ( 'retry' === $what && ! $confirmed && Ledger::UNKNOWN === $record['state'] ) {
			return new \WP_Error( self::UNCLEAR, __( 'The post may be online. Check the channel and confirm before it is sent again.', 'autonewshost' ) );
		}
		$done = match ( $what ) {
			'release'  => $publisher->release( $name, $digest, $actor->type, $actor->id ),
			'reject'   => $publisher->reject( $name, $actor->type, $actor->id ),
			'retry'    => $publisher->retry( $name, $actor->type, $actor->id, $confirmed ),
			'withdraw' => $publisher->withdraw( $name, $actor->type, $actor->id ),
			default    => false,
		};
		if ( ! $done ) {
			return NewsroomGuard::invalid( array( __( 'Not possible: the post or its episode has changed, or the channel refused.', 'autonewshost' ) ) );
		}
		if ( 'release' === $what || 'retry' === $what ) {
			Module::schedule();
		}
		return true;
	}

	/**
	 * The driver, if the actor may change channel settings.
	 *
	 * @param Actor  $actor   Who acts.
	 * @param string $channel Channel id.
	 * @return Channel|\WP_Error
	 */
	private static function driver( Actor $actor, string $channel ) {
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_DISTRIBUTION, null );
		if ( $denied ) {
			return $denied;
		}
		return Channels::get( $channel ) ?? NewsroomGuard::invalid( array( __( 'Unknown channel.', 'autonewshost' ) ) );
	}
}
