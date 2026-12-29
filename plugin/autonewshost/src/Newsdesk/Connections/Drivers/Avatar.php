<?php
/**
 * Connection "Avatar service".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connections\Drivers;

use Autonewshost\Fal\Library;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;

defined( 'ABSPATH' ) || exit;

/**
 * Holds provider and key. Switch, data protection note, daily limit and price are settings of
 * the avatars (Render\Avatar\Config), which order nothing without them.
 */
final class Avatar implements Driver {

	/** {@inheritDoc} */
	public static function id(): string {
		return Services::AVATAR;
	}

	/** {@inheritDoc} */
	public static function type(): string {
		return 'avatar';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return __( 'Avatar service', 'autonewshost' );
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		$providers = array( '' => __( 'None', 'autonewshost' ) );
		foreach ( Config::drivers() as $id => $driver ) {
			$providers[ $id ] = $driver->label();
		}
		return array(
			'provider' => array( __( 'Provider', 'autonewshost' ), 'select', '', $providers ),
			'key'      => array( __( 'Key', 'autonewshost' ), 'password', '' ),
		);
	}

	/**
	 * Fields that say where secrets are sent: when one changes, stored secrets are dropped.
	 *
	 * @return string[]
	 */
	public static function targets(): array {
		return array( 'provider' );
	}

	/** {@inheritDoc} */
	public static function paid(): bool {
		return false; // The limit of the avatars applies, see Config::missing().
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => self::label(),
			'purpose'     => __( 'Turns the script of an episode into a video of a speaking presenter (off by default). fal.ai is built in; extensions can add providers.', 'autonewshost' ),
			'data'        => __( 'Spoken text, title of the show, name, voice and picture of the virtual presenter. With fal.ai: spoken text or the sound file made from it, picture of the presenter and a description of the movements.', 'autonewshost' ),
			'terms_url'   => 'https://fal.ai/legal/terms-of-service',
			'privacy_url' => 'https://fal.ai/privacy',
		);
	}

	/** {@inheritDoc} */
	public static function legacy(): ?Connection {
		return null;
	}

	/**
	 * No free check exists: the state only says whether provider and key are there. For fal.ai
	 * the key of the fal connection is enough.
	 *
	 * @param Connection $c Connection.
	 */
	public function status( Connection $c ): Status {
		$key   = '' !== $c->get( 'key' ) || ( FalDriver::ID === $c->get( 'provider' ) && Library::connection() );
		$ready = $key && isset( Config::drivers()[ $c->get( 'provider' ) ] );
		return new Status( $ready ? Status::UNCHECKED : Status::NOT_CONFIGURED, checked_at: time() );
	}
}
