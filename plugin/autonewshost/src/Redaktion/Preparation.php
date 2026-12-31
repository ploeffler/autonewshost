<?php
/**
 * The preparation list: what has to be at hand before the setup, and what is there already.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsroom\Newsroom;
use Autonewshost\Render\Avatar\Config as Avatar;
use Autonewshost\Schedule\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Built from the connection drivers, so a service added by an extension is in the list as well.
 * Of a connection only its existence leaves this class: no setting, not even a shortened one.
 * Nothing here calls a provider.
 */
final class Preparation {

	/**
	 * What somebody may plan besides texts.
	 */
	public const VIDEO    = 'video';
	public const TELEGRAM = 'telegram';
	public const CHANNELS = 'channels';

	/**
	 * State of an entry. OPTIONAL: not there, and not necessary (any more).
	 */
	public const DONE     = 'done';
	public const OPEN     = 'open';
	public const OPTIONAL = 'optional';

	/**
	 * How necessary an entry is. ONE_OF: one entry of the group is enough; PAID: with paid services.
	 */
	public const REQUIRED    = 'required';
	public const ONE_OF      = 'one_of';
	public const PAID        = 'paid';
	public const RECOMMENDED = 'recommended';
	public const VOLUNTARY   = 'voluntary';

	/**
	 * Texts around the entries.
	 *
	 * @return array<string,string|array<string,string>>
	 */
	public static function texts(): array {
		return array(
			'title'    => __( 'Preparation', 'autonewshost' ),
			'text'     => __( 'Have these things ready, then the setup goes quickly. The list shows what is there already. It never shows keys, and you do not enter any here.', 'autonewshost' ),
			'question' => __( 'What are you planning?', 'autonewshost' ),
			'only'     => __( 'Text only', 'autonewshost' ),
			'plans'    => array(
				self::VIDEO    => __( 'With video', 'autonewshost' ),
				self::TELEGRAM => __( 'With Telegram', 'autonewshost' ),
				self::CHANNELS => __( 'With other channels', 'autonewshost' ),
			),
			'needs'    => __( 'Have ready:', 'autonewshost' ),
			'provider' => __( 'To the provider (new tab)', 'autonewshost' ),
			'managed'  => __( 'The administration sets this up.', 'autonewshost' ),
			'print'    => __( 'Print the list', 'autonewshost' ),
		);
	}

	/**
	 * Names of the states.
	 *
	 * @return array<string,string>
	 */
	private static function states(): array {
		return array(
			self::DONE     => __( 'Done', 'autonewshost' ),
			self::OPEN     => __( 'Still open', 'autonewshost' ),
			self::OPTIONAL => __( 'Not necessary', 'autonewshost' ),
		);
	}

	/**
	 * Names of the levels.
	 *
	 * @return array<string,string>
	 */
	private static function levels(): array {
		return array(
			self::REQUIRED    => __( 'Necessary', 'autonewshost' ),
			self::ONE_OF      => __( 'One of several ways', 'autonewshost' ),
			self::PAID        => __( 'Necessary for paid services', 'autonewshost' ),
			self::RECOMMENDED => __( 'Recommended', 'autonewshost' ),
			self::VOLUNTARY   => __( 'Voluntary', 'autonewshost' ),
		);
	}

	/**
	 * Groups in the order of the list. `plan` names the plan a group belongs to, empty for
	 * every plan; `extra` marks what nobody needs for a start.
	 *
	 * @param Newsroom $newsroom Newsroom.
	 * @param bool     $manage   Whether the user may manage connections.
	 * @return array<int,array{id:string,title:string,text:string,plan:string,extra:bool,entries:array<int,array<string,mixed>>}>
	 */
	public static function groups( Newsroom $newsroom, bool $manage ): array {
		$all     = array_filter( Connections::all(), static fn( Connection $c ): bool => ! Services::only_writes( $c ) ); // Checking needs a shared AI.
		$drivers = Connections::drivers();
		if ( ! Avatar::drivers() ) {
			unset( $drivers[ Services::AVATAR ] ); // Without a provider there is nothing to prepare.
		}
		$of     = static fn( string $group ): array => array_filter( $drivers, static fn( string $driver ): bool => self::group_of( $driver, $drivers[ $driver ] ) === $group, ARRAY_FILTER_USE_KEY );
		$list   = static fn( string $group, string $need ): array => self::services( $of( $group ), $all, $need, $manage );
		$groups = array(
			self::group( 'ai', __( 'Checking and writing', 'autonewshost' ), __( 'One of these ways is enough.', 'autonewshost' ), array( ...$list( 'ai', self::ONE_OF ), self::limit( $all, $drivers, $manage ) ) ),
			self::group( 'content', __( 'Content', 'autonewshost' ), '', array( self::content( $newsroom ) ) ),
			self::group( 'website', __( 'Website', 'autonewshost' ), '', array( self::cron(), self::legal() ) ),
		);
		if ( isset( $drivers[ OpenHands::id() ] ) ) {
			$video    = array(
				'id'      => 'video',
				'purpose' => __( 'Renders the videos of the shows.', 'autonewshost' ),
			) + self::service( OpenHands::id(), $drivers[ OpenHands::id() ], $all, self::REQUIRED, $manage );
			$groups[] = self::group( 'video', __( 'Videos', 'autonewshost' ), __( 'The connection for checking and writing with OpenHands is enough for videos too.', 'autonewshost' ), array( $video ), self::VIDEO );
		}
		$groups[] = self::group( 'telegram', __( 'Telegram', 'autonewshost' ), '', $list( 'telegram', self::REQUIRED ), self::TELEGRAM );
		$groups[] = self::group( 'channels', __( 'Other channels', 'autonewshost' ), __( 'Only the channels you want to use. One is enough.', 'autonewshost' ), $list( 'channels', self::ONE_OF ), self::CHANNELS );
		$groups[] = self::group( 'extras', __( 'Voluntary extras', 'autonewshost' ), __( 'Not necessary for a start. You can add them at any time.', 'autonewshost' ), $list( 'extras', self::VOLUNTARY ), '', true );
		return array_values( array_filter( $groups, static fn( array $group ): bool => array() !== $group['entries'] ) );
	}

	/**
	 * One group.
	 *
	 * @param string                         $id      Id.
	 * @param string                         $title   Title.
	 * @param string                         $text    Explanation, may be empty.
	 * @param array<int,array<string,mixed>> $entries Entries.
	 * @param string                         $plan    Plan it belongs to, empty for every plan.
	 * @param bool                           $extra   Whether nobody needs it for a start.
	 * @return array{id:string,title:string,text:string,plan:string,extra:bool,entries:array<int,array<string,mixed>>}
	 */
	private static function group( string $id, string $title, string $text, array $entries, string $plan = '', bool $extra = false ): array {
		foreach ( $entries as &$entry ) {
			$entry['state_label'] = self::states()[ $entry['state'] ];
			$entry['need_label']  = self::levels()[ $entry['need'] ];
			$entry['action']      = self::DONE === $entry['state'] ? __( 'Change', 'autonewshost' ) : __( 'Set up', 'autonewshost' );
		}
		unset( $entry );
		return array(
			'id'      => $id,
			'title'   => $title,
			'text'    => $text,
			'plan'    => $plan,
			'extra'   => $extra,
			'entries' => $entries,
		);
	}

	/**
	 * Group of a driver.
	 *
	 * @param string $driver       Driver id.
	 * @param string $driver_class Driver class.
	 */
	private static function group_of( string $driver, string $driver_class ): string {
		if ( Services::TELEGRAM === $driver ) {
			return 'telegram';
		}
		return match ( $driver_class::type() ) {
			'ai'      => 'ai',
			'channel' => 'channels',
			default   => 'extras',
		};
	}

	/**
	 * Entries of several drivers. Where one is enough, the others are optional as soon as one is there.
	 *
	 * @param array<string,string> $drivers Driver id => class.
	 * @param Connection[]         $all     All connections.
	 * @param string               $need    How necessary they are.
	 * @param bool                 $manage  Whether the user may manage connections.
	 * @return array<int,array<string,mixed>>
	 */
	private static function services( array $drivers, array $all, string $need, bool $manage ): array {
		$entries = array();
		foreach ( $drivers as $driver => $driver_class ) {
			$entries[] = self::service( (string) $driver, $driver_class, $all, $need, $manage );
		}
		if ( self::ONE_OF === $need && in_array( self::DONE, array_column( $entries, 'state' ), true ) ) {
			foreach ( $entries as &$entry ) {
				$entry['state'] = self::DONE === $entry['state'] ? self::DONE : self::OPTIONAL;
			}
		}
		return $entries;
	}

	/**
	 * Entry of a driver.
	 *
	 * @param string       $driver       Driver id.
	 * @param string       $driver_class Driver class.
	 * @param Connection[] $all          All connections.
	 * @param string       $need         How necessary it is.
	 * @param bool         $manage       Whether the user may manage connections.
	 * @return array<string,mixed>
	 */
	private static function service( string $driver, string $driver_class, array $all, string $need, bool $manage ): array {
		$known = self::known()[ $driver ] ?? array();
		$there = array_filter( $all, static fn( Connection $c ): bool => $c->driver === $driver && $c->enabled && ( ! empty( $known['keyless'] ) || self::has_key( $c, $driver_class ) || ( Services::AVATAR === $driver && Avatar::borrowed() ) ) );
		$types = ConnectionsPage::type_labels();
		$type  = $driver_class::type();
		return self::entry(
			array(
				'id'      => $driver,
				'title'   => $driver_class::label(),
				'type'    => $types[ $type ] ?? $type,
				'purpose' => (string) ( $driver_class::external_service()['purpose'] ?? '' ),
				'needs'   => $known['needs'] ?? '',
				'link'    => $known['link'] ?? '',
				'cost'    => $known['cost'] ?? ( $driver_class::paid() ? self::costs() : '' ),
				'need'    => $need,
				'state'   => $there ? self::DONE : ( self::VOLUNTARY === $need ? self::OPTIONAL : self::OPEN ),
			),
			Setup::connections_url( isset( $types[ $type ] ) ? $type : 'overview' ),
			$manage
		);
	}

	/**
	 * Whether a connection holds at least one of the secrets its driver asks for.
	 *
	 * @param Connection $c            Connection.
	 * @param string     $driver_class Driver class.
	 */
	private static function has_key( Connection $c, string $driver_class ): bool {
		$secrets = array_filter( $driver_class::fields(), static fn( array $field ): bool => 'password' === ( $field[1] ?? '' ) );
		return ! $secrets || array() !== array_filter( array_keys( $secrets ), static fn( $field ): bool => '' !== $c->get( (string) $field ) );
	}

	/**
	 * An entry with the place where it is done.
	 *
	 * @param array<string,mixed> $entry  Entry; missing texts stay empty.
	 * @param string              $url    Address in wp-admin or in the workspace.
	 * @param bool                $manage Whether the user may open it; else the administration does it.
	 * @return array<string,mixed>
	 */
	private static function entry( array $entry, string $url, bool $manage = true ): array {
		return array_merge(
			array(
				'type'    => '',
				'purpose' => '',
				'needs'   => '',
				'link'    => '',
				'cost'    => '',
			),
			$entry,
			array(
				'url'     => $manage ? $url : '',
				'managed' => ! $manage,
			)
		);
	}

	/**
	 * Text for services that charge for their use.
	 */
	private static function costs(): string {
		return __( 'Costs money: the provider charges by use.', 'autonewshost' );
	}

	/**
	 * What this plugin knows about its own drivers. `keyless`: works without a key.
	 *
	 * @return array<string,array{needs?:string,link?:string,cost?:string,keyless?:bool}>
	 */
	private static function known(): array {
		$key    = __( 'An API key.', 'autonewshost' );
		$free   = __( 'Free of charge.', 'autonewshost' );
		$social = __( 'The account is free of charge.', 'autonewshost' );
		return array(
			'anthropic'                     => array(
				'needs' => $key,
				'link'  => 'https://platform.claude.com/settings/keys',
			),
			'openai'                        => array(
				'needs' => $key,
				'link'  => 'https://platform.openai.com/api-keys',
			),
			'ollama'                        => array(
				'needs'   => __( 'The address of your own Ollama server.', 'autonewshost' ),
				'link'    => 'https://ollama.com/download',
				'cost'    => __( 'Free of charge on your own server; only the server itself costs money.', 'autonewshost' ),
				'keyless' => true,
			),
			'openai_compatible'             => array(
				'needs'   => __( 'The address of the service and, if it asks for one, a key.', 'autonewshost' ),
				'cost'    => __( 'Can cost money, depending on the service.', 'autonewshost' ),
				'keyless' => true,
			),
			'openhands'                     => array(
				'needs' => __( 'The address of the server and an API key.', 'autonewshost' ),
				'link'  => 'https://app.all-hands.dev/settings/api-keys',
				'cost'  => __( 'Can cost money, depending on your account and the AI model.', 'autonewshost' ),
			),
			'openai-image'                  => array(
				'needs' => $key,
				'link'  => 'https://platform.openai.com/api-keys',
			),
			'fal'                           => array(
				'needs' => $key,
				'link'  => 'https://fal.ai/dashboard/keys',
			),
			'elevenlabs-image'              => array(
				'needs'   => __( 'An ElevenLabs account; you sign in under Connectors.', 'autonewshost' ),
				'link'    => 'https://elevenlabs.io/app',
				'cost'    => __( 'Costs credits of your ElevenLabs plan.', 'autonewshost' ),
				'keyless' => true,
			),
			Services::AVATAR                => array(
				'needs' => __( 'An API key of fal.ai; a fal connection that is there already is enough. Also a picture of the presenter, and FFmpeg on this server.', 'autonewshost' ),
				'link'  => 'https://fal.ai/dashboard/keys',
				'cost'  => __( 'Costs money for every minute of video. Nothing is ordered without a daily limit and a price.', 'autonewshost' ),
			),
			'commons'                       => array(
				'needs' => __( 'Nothing: no account and no key.', 'autonewshost' ),
				'cost'  => $free,
			),
			'yep'                           => array(
				'needs' => $key,
				'link'  => 'https://platform.yep.com',
			),
			'tavily'                        => array(
				'needs' => $key,
				'link'  => 'https://app.tavily.com',
			),
			'apify'                         => array(
				'needs' => __( 'An API token.', 'autonewshost' ),
				'link'  => 'https://console.apify.com',
			),
			Services::TELEGRAM              => array(
				'needs' => __( 'A bot with its token, and the chat it sends to. The bot must be allowed to write there.', 'autonewshost' ),
				'link'  => 'https://t.me/BotFather',
				'cost'  => $free,
			),
			Services::channel( 'bluesky' )  => array(
				'needs' => __( 'The server, the name of the account and an app password. Never use the password of the account.', 'autonewshost' ),
				'link'  => 'https://bsky.app/settings/app-passwords',
				'cost'  => $social,
			),
			Services::channel( 'mastodon' ) => array(
				'needs' => __( 'The server and an access token with the scopes read:accounts, write:statuses and write:media. You create it in your account under “Development”.', 'autonewshost' ),
				'link'  => 'https://joinmastodon.org/servers',
				'cost'  => $social,
			),
			Services::channel( 'youtube' )  => array(
				'needs' => __( 'A Google Cloud project with the YouTube Data API v3: OAuth client ID, client secret and refresh token.', 'autonewshost' ),
				'link'  => 'https://console.cloud.google.com/apis/credentials',
				'cost'  => __( 'Free of charge within the daily quota of Google.', 'autonewshost' ),
			),
		);
	}

	/**
	 * The daily limit: necessary as soon as a paid connection is switched on.
	 *
	 * @param Connection[]         $all     All connections.
	 * @param array<string,string> $drivers Driver id => class.
	 * @param bool                 $manage  Whether the user may manage connections.
	 * @return array<string,mixed>
	 */
	private static function limit( array $all, array $drivers, bool $manage ): array {
		$paid    = array_filter( $all, static fn( Connection $c ): bool => $c->enabled && isset( $drivers[ $c->driver ] ) && $drivers[ $c->driver ]::paid() && '1' !== $c->get( 'free' ) );
		$without = array_filter( $paid, static fn( Connection $c ): bool => ! $c->has_limit() );
		return self::entry(
			array(
				'id'      => 'limit',
				'title'   => __( 'Daily limit', 'autonewshost' ),
				'purpose' => __( 'Keeps the costs in check. A paid service never runs without a limit.', 'autonewshost' ),
				'needs'   => __( 'A number of calls or an amount per day, for every paid service.', 'autonewshost' ),
				'need'    => self::PAID,
				'state'   => $without ? self::OPEN : ( $paid ? self::DONE : self::OPTIONAL ),
			),
			Setup::connections_url( 'overview' ),
			$manage
		);
	}

	/**
	 * Name and language of the newsroom. A new site comes with both.
	 *
	 * @param Newsroom $newsroom Newsroom.
	 * @return array<string,mixed>
	 */
	private static function content( Newsroom $newsroom ): array {
		return self::entry(
			array(
				'id'      => 'content',
				'title'   => __( 'Name and language of the newsroom', 'autonewshost' ),
				/* translators: 1: name of the newsroom, 2: language code. */
				'purpose' => sprintf( __( 'At the moment: “%1$s”, language “%2$s”.', 'autonewshost' ), $newsroom->name, $newsroom->language ),
				'needs'   => __( 'The name, the language, countries and topics. If you like: logo, colours and a picture of the presenter.', 'autonewshost' ),
				'need'    => self::REQUIRED,
				'state'   => '' !== $newsroom->name && '' !== $newsroom->language ? self::DONE : self::OPEN,
			),
			Address::url( Setup::AREA . '/redaktion' )
		);
	}

	/**
	 * The regular call by the server. Only a call from outside the visits of the site counts.
	 *
	 * @return array<string,mixed>
	 */
	private static function cron(): array {
		$tick   = Health::status();
		$server = ! $tick['stale'] && ( in_array( $tick['via'], array( 'cli', 'rest' ), true ) || ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) );
		return self::entry(
			array(
				'id'      => 'cron',
				'title'   => __( 'Regular call by the server (cron)', 'autonewshost' ),
				'purpose' => __( 'Shows are made on time, even when nobody visits the website.', 'autonewshost' ),
				'needs'   => __( 'A cron job at your web host or an external cron service.', 'autonewshost' ),
				'cost'    => __( 'Usually included in web hosting.', 'autonewshost' ),
				'need'    => self::RECOMMENDED,
				'state'   => $server ? self::DONE : self::OPEN,
			),
			Setup::trigger_url()
		);
	}

	/**
	 * Legal pages. Only the privacy policy is known to WordPress.
	 *
	 * @return array<string,mixed>
	 */
	private static function legal(): array {
		return self::entry(
			array(
				'id'      => 'legal',
				'title'   => __( 'Privacy policy and legal notice', 'autonewshost' ),
				'purpose' => __( 'Visitors learn who is responsible and which services are used.', 'autonewshost' ),
				'needs'   => __( 'Both pages, published. This list can only check the privacy policy chosen in WordPress.', 'autonewshost' ),
				'need'    => self::RECOMMENDED,
				'state'   => '' !== get_privacy_policy_url() ? self::DONE : self::OPEN,
			),
			admin_url( 'options-privacy.php' )
		);
	}
}
