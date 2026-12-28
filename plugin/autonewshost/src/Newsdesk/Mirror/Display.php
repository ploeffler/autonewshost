<?php
/**
 * Connection type "display instance": a second WordPress that shows the posts of this one.
 *
 * Push only (1.8): this site, the executor, writes through the REST API with an application
 * password and always keeps its own posts. The display instance is a normal WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Mirror;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Driver;
use Autonewshost\Newsdesk\Connections\Quota;
use Autonewshost\Newsdesk\Connections\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Driver "mirror".
 */
final class Display implements Driver {

	/**
	 * Adds the driver to the connection registry.
	 */
	public static function register(): void {
		add_filter(
			'anh_nd_connection_drivers',
			static function ( $drivers ) {
				$drivers[ self::id() ] = self::class;
				return $drivers;
			}
		);
	}

	/** {@inheritDoc} */
	public static function id(): string {
		return 'mirror';
	}

	/** {@inheritDoc} */
	public static function type(): string {
		return 'mirror';
	}

	/** {@inheritDoc} */
	public static function label(): string {
		return __( 'Display instance (executor side)', 'autonewshost' );
	}

	/** {@inheritDoc} */
	public static function fields(): array {
		return array(
			'base_url'     => array( __( 'Address of the display instance (https)', 'autonewshost' ), 'url', '' ),
			'user'         => array( __( 'User on the display instance (an own user with the least rights that can publish posts)', 'autonewshost' ), 'text', '' ),
			'app_password' => array( __( 'Application password of that user', 'autonewshost' ), 'password', '' ),
			'author_mode'  => array(
				__( 'Author on the display instance', 'autonewshost' ),
				'select',
				'fixed',
				array(
					'fixed' => __( 'One fixed author (default)', 'autonewshost' ),
					'take'  => __( 'Take over the name of the author from here (if that user exists there)', 'autonewshost' ),
				),
			),
			'author_id'    => array( __( 'Fixed author: user ID on the display instance (empty = the user above, e.g. "Redaktion")', 'autonewshost' ), 'text', '' ),
			'section_map'  => array( __( 'Assignment of sections, e.g. Politics > Germany = News > Germany; Sport = (empty after = not sent)', 'autonewshost' ), 'text', '' ),
			'keep_days'    => array( __( 'Clean-up: move posts older than this many days to the trash there (empty = keep)', 'autonewshost' ), 'text', '' ),
			'trash_days'   => array( __( 'Clean-up: delete posts for good that have been in the trash there for this many days (empty = never)', 'autonewshost' ), 'text', '' ),
			'transfer'     => array(
				__( 'Transfer', 'autonewshost' ),
				'select',
				'push',
				array(
					'push' => __( 'Push: this site writes to the display instance', 'autonewshost' ),
					'pull' => __( 'Pull: the display instance fetches (needs a pickup key below)', 'autonewshost' ),
				),
			),
			'embed_style'  => array(
				__( 'Without the plugin on the display instance', 'autonewshost' ),
				'select',
				'1',
				array(
					'1' => __( 'Send the style of the report blocks with each post', 'autonewshost' ),
					'0' => __( 'Send the posts without style', 'autonewshost' ),
				),
			),
		);
	}

	/**
	 * Encrypts the application password when the form is saved.
	 *
	 * @param string $field Field key.
	 * @param string $value Value from the form.
	 */
	public static function protect_secret( string $field, string $value ): string {
		return 'app_password' === $field ? Vault::protect( $value ) : $value;
	}

	/** {@inheritDoc} */
	public static function paid(): bool {
		return false;
	}

	/** {@inheritDoc} */
	public static function external_service(): array {
		return array(
			'name'        => __( 'Display instance (a WordPress site you run)', 'autonewshost' ),
			'purpose'     => __( 'Shows the posts of this site on a second WordPress site.', 'autonewshost' ),
			'data'        => __( 'The posts (title, text, excerpt, categories, tags, status), their featured images and, if the plugin runs there too, the check data, sent to the address you enter with the application password you enter. Nothing is sent without a connection.', 'autonewshost' ),
			'terms_url'   => '',
			'privacy_url' => '',
		);
	}

	/** {@inheritDoc} */
	public static function legacy(): ?Connection {
		return null;
	}

	/** {@inheritDoc} */
	public function status( Connection $c ): Status {
		$now = time();
		if ( 'pull' !== $c->get( 'transfer', 'push' ) && '' === $c->get( 'base_url' ) && '' === $c->get( 'app_password' ) ) {
			return new Status( Status::NOT_CONFIGURED, null, false, null, null, null, __( 'Address and application password are missing.', 'autonewshost' ), $now, null, $now );
		}
		if ( 'pull' === $c->get( 'transfer', 'push' ) ) {
			$has = '' !== $c->get( 'pickup_hash' );
			return new Status( $has ? Status::OK : Status::NOT_CONFIGURED, true, $has, null, __( 'Pull: the display instance fetches', 'autonewshost' ), new Quota( Quota::UNLIMITED, null, null, 'calls', 'provider' ), $has ? null : __( 'No pickup key created yet.', 'autonewshost' ), null, null, $now );
		}
		$client = new Client( $c );
		$start  = microtime( true );
		try {
			list( $code, $me ) = $client->request( 'GET', '/wp/v2/users/me', null, array( 'context' => 'edit' ) );
			if ( 404 === $code ) {
				throw new MirrorException( esc_html__( 'The REST API was not found at this address.', 'autonewshost' ) );
			}
			$caps    = is_array( $me ) ? (array) ( $me['capabilities'] ?? array() ) : array();
			$version = $client->plugin_version();
			if ( $caps && empty( $caps['publish_posts'] ) ) {
				throw new MirrorException( esc_html__( 'This user cannot publish posts on the display instance.', 'autonewshost' ) );
			}
		} catch ( \Throwable $e ) {
			$http = $e instanceof MirrorException ? $e->http : 0;
			return new Status(
				Status::ERROR,
				0 === $http ? false : true,
				in_array( $http, array( 401, 403 ), true ) ? false : null,
				null,
				null,
				null,
				$client->mask( $http > 0 && 401 === $http ? __( 'Application password rejected (401).', 'autonewshost' ) : $e->getMessage() ),
				$now,
				(int) round( ( microtime( true ) - $start ) * 1000 ),
				$now
			);
		}
		if ( null === $version ) {
			$plugin = __( 'plugin not installed there (optional)', 'autonewshost' );
		} elseif ( defined( 'ANH_ND_VERSION' ) && ANH_ND_VERSION !== $version ) {
			/* translators: 1: version on the display instance, 2: version here */
			$plugin = sprintf( __( 'plugin there %1$s differs from %2$s here: please update', 'autonewshost' ), $version, ANH_ND_VERSION );
		} else {
			/* translators: %s: version */
			$plugin = sprintf( __( 'plugin there %s', 'autonewshost' ), $version );
		}
		return new Status(
			Status::OK,
			true,
			true,
			is_array( $me ) ? (string) ( $me['name'] ?? $me['slug'] ?? '' ) : null,
			$plugin,
			new Quota( Quota::UNLIMITED, null, null, 'calls', 'provider' ),
			null,
			null,
			(int) round( ( microtime( true ) - $start ) * 1000 ),
			$now
		);
	}
}
