<?php
/**
 * A released clip on the channels of its newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\Data\Log;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Publish\Telegram\BotApi;
use Autonewshost\Publish\Telegram\Message as TelegramMessage;
use Autonewshost\Publish\Telegram\Route;
use Autonewshost\Social\Core\Channels;
use Autonewshost\Social\Core\Config;
use Autonewshost\Social\Core\Message;
use Autonewshost\Social\Core\Result;
use Autonewshost\Social\Text\Composer;
use Autonewshost\Social\Text\Networks;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- names of own options.

/**
 * The queues of episodes belong to episodes, so a clip has its own records and only calls the
 * drivers of the social channels and the Telegram bot. A person ticks each channel. A post is
 * sent once; a failed one only again when a person ticks it again, an unclear one never. A post
 * of a story that was corrected or taken back is deleted where the channel can do that.
 *
 * Option `anh_clip_post_{newsroom}_{event}_{channel}`; it stays when the record of the clip goes,
 * so that what is online can still be deleted.
 */
final class Outlets {

	public const TELEGRAM = 'telegram';

	public const QUEUED    = 'queued';
	public const SENDING   = 'sending';
	public const PUBLISHED = 'published';
	public const FAILED    = 'failed';
	public const UNKNOWN   = 'unknown';
	public const RECALL    = 'recall';
	public const WITHDRAWN = 'withdrawn';
	public const KEPT      = 'kept';
	public const CANCELLED = 'cancelled';

	private const PREFIX = 'anh_clip_post_';
	private const LOCK   = 'anh_clip_send';

	/**
	 * After this time an open attempt belongs to a process that has died.
	 */
	private const STALE = 15 * MINUTE_IN_SECONDS;

	private const DELETE_ATTEMPTS = 3;

	/**
	 * Channels a clip of this newsroom can be sent to now.
	 *
	 * @param int $newsroom Newsroom.
	 * @return array<string,string> Name by id.
	 */
	public static function available( int $newsroom ): array {
		$found = array();
		foreach ( Channels::all() as $id => $channel ) {
			if ( Networks::get( $id ) && Config::of( $id, $newsroom )['enabled'] && null === Config::problem( $channel, Config::connection( $id, $newsroom ) ) ) {
				$found[ $id ] = $channel->label();
			}
		}
		if ( null === self::route( $newsroom )->problem() ) {
			$found[ self::TELEGRAM ] = 'Telegram';
		}
		return $found;
	}

	/**
	 * The posts of a clip.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 * @return array<string,array<string,mixed>> Record by channel.
	 */
	public static function of( int $newsroom, int $event ): array {
		$prefix = self::PREFIX . $newsroom . '_' . $event . '_';
		$found  = array();
		foreach ( self::names( $prefix ) as $name ) {
			$found[ substr( $name, strlen( $prefix ) ) ] = self::read( $name );
		}
		return $found;
	}

	/**
	 * Whether a post of a clip is or may be online, or about to be.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 */
	public static function online( int $newsroom, int $event ): bool {
		return (bool) array_intersect( array_column( self::of( $newsroom, $event ), 'state' ), array( self::QUEUED, self::SENDING, self::PUBLISHED, self::UNKNOWN ) );
	}

	/**
	 * Why this video cannot be queued for a channel, empty if it can or is there already.
	 *
	 * @param int    $newsroom Newsroom.
	 * @param int    $event    Story.
	 * @param string $channel  Channel.
	 * @param string $folder   Folder of the video.
	 */
	public static function refusal( int $newsroom, int $event, string $channel, string $folder ): string {
		$old = self::of( $newsroom, $event )[ $channel ] ?? array();
		if ( ! $old ) {
			return '';
		}
		$same = $old['folder'] === $folder;
		if ( self::UNKNOWN === $old['state'] && $same ) {
			return __( 'This clip may already have arrived there. It is not sent a second time.', 'autonewshost' );
		}
		if ( in_array( $old['state'], array( self::SENDING, self::RECALL ), true ) || ( self::PUBLISHED === $old['state'] && ! $same ) ) {
			return __( 'A post of an earlier version is still there. Take it back first.', 'autonewshost' );
		}
		return '';
	}

	/**
	 * Queues the released video for a channel; one that is there already stays.
	 *
	 * @param int    $newsroom Newsroom.
	 * @param int    $event    Story.
	 * @param string $channel  Channel, checked with refusal().
	 * @param int    $post     Post of the story.
	 */
	public static function queue( int $newsroom, int $event, string $channel, int $post ): void {
		$record = Record::get( $newsroom, $event );
		$name   = self::PREFIX . $newsroom . '_' . $event . '_' . $channel;
		$old    = self::read( $name );
		if ( $old && self::PUBLISHED === $old['state'] ) {
			return;
		}
		update_option(
			$name,
			array(
				'state'     => self::QUEUED,
				'folder'    => $record['media']['folder'],
				'basis'     => $record['media']['basis'],
				'post'      => $post,
				'at'        => time(),
				'remote_id' => '',
				'url'       => '',
				'error'     => '',
			),
			false
		);
	}

	/**
	 * Cancels what has not gone out and marks what has for deletion.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 */
	public static function recall( int $newsroom, int $event ): void {
		foreach ( self::of( $newsroom, $event ) as $channel => $post ) {
			$name = self::PREFIX . $newsroom . '_' . $event . '_' . $channel;
			if ( self::QUEUED === $post['state'] ) {
				self::change( $name, array( 'state' => self::CANCELLED ) );
			} elseif ( self::PUBLISHED === $post['state'] ) {
				self::change( $name, array( 'state' => self::RECALL ) );
			}
		}
	}

	/**
	 * Sends what is queued and deletes what must not stay.
	 */
	public static function run(): void {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::LOCK, self::STALE ) ) {
			return;
		}
		try {
			foreach ( self::names( self::PREFIX ) as $name ) {
				if ( preg_match( '/^' . self::PREFIX . '(\d+)_(\d+)_([a-z0-9]+)$/', $name, $m ) ) {
					self::handle( $name, (int) $m[1], (int) $m[2], $m[3] );
				}
			}
		} finally {
			\WP_Upgrader::release_lock( self::LOCK );
		}
	}

	/**
	 * One post.
	 *
	 * @param string $name     Option.
	 * @param int    $newsroom Newsroom.
	 * @param int    $event    Story.
	 * @param string $channel  Channel.
	 */
	private static function handle( string $name, int $newsroom, int $event, string $channel ): void {
		$post = self::read( $name );
		switch ( $post['state'] ?? '' ) {
			case self::SENDING:
				if ( time() - (int) $post['at'] > self::STALE ) {
					self::change( $name, array( 'state' => self::UNKNOWN ) );
				}
				break;
			case self::QUEUED:
				$record = Record::get( $newsroom, $event );
				if ( ! Release::stands( $newsroom, $event ) || ( $record['media']['folder'] ?? '' ) !== $post['folder'] ) {
					self::change( $name, array( 'state' => self::CANCELLED ) );
				} elseif ( 'publish' === get_post_status( (int) $post['post'] ) ) {
					// A post that is not public yet is waited for.
					self::send( $name, $newsroom, $event, $channel, $post, $record );
				}
				break;
			case self::PUBLISHED:
				if ( self::taken_back( $newsroom, $event, $post ) ) {
					self::delete( $name, $newsroom, $channel, self::change( $name, array( 'state' => self::RECALL ) ) );
				}
				break;
			case self::RECALL:
				self::delete( $name, $newsroom, $channel, $post );
				break;
		}
	}

	/**
	 * Whether the story of a published post was corrected or taken back. A newer clip of an
	 * unchanged story does not take back the older post.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $post     Post.
	 */
	private static function taken_back( int $newsroom, int $event, array $post ): bool {
		if ( 'publish' !== get_post_status( (int) $post['post'] ) ) {
			return true;
		}
		$source = Provider::get();
		if ( ! $source ) {
			return false;
		}
		$story = Gate::story( $source, $newsroom, $event );
		return ! $story || ( new Text( $source ) )->basis( $story ) !== $post['basis'];
	}

	/**
	 * Sends one post.
	 *
	 * @param string              $name     Option.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param string              $channel  Channel.
	 * @param array<string,mixed> $post     Post.
	 * @param array<string,mixed> $record   Record of the clip.
	 */
	private static function send( string $name, int $newsroom, int $event, string $channel, array $post, array $record ): void {
		$file = Files::file( $post['folder'], Files::VIDEO );
		if ( '' === $file ) {
			self::change( $name, array( 'state' => self::CANCELLED ) );
			return;
		}
		$link  = (string) get_permalink( (int) $post['post'] );
		$label = Label::for( Settings::PORTRAIT === $record['format'] ? Label::KIND_REEL : Label::KIND_EPISODE, array( 'language' => $record['language'] ) );
		$lines = array_values( array_filter( array( (string) ( $record['attribution'] ?? '' ), (string) ( $record['rating'] ?? '' ) ) ) );
		self::change( $name, array( 'state' => self::SENDING, 'at' => time() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		try {
			$change = self::TELEGRAM === $channel
				? self::telegram( $newsroom, $file, $label, $record['title'], $lines, $link )
				: self::social( $newsroom, $channel, $file, $record, $lines, $link );
		} catch ( \Throwable $error ) {
			$change = array(
				'state' => self::UNKNOWN,
				'error' => mb_substr( sanitize_text_field( $error->getMessage() ), 0, 300 ),
			);
		}
		$done = self::change( $name, $change + array( 'at' => time() ) );
		Log::add( 'newsroom', $newsroom, self::PUBLISHED === $done['state'] ? 'clip_published' : 'clip_publish_failed', Log::VIRTUAL, 0, array( 'event_id' => $event, 'channel' => $channel, 'error' => $done['error'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	/**
	 * Sends through a driver of the social channels.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param string              $channel  Channel.
	 * @param string              $file     Video.
	 * @param array<string,mixed> $record   Record of the clip.
	 * @param string[]            $lines    Source and rating.
	 * @param string              $link     Post.
	 * @return array<string,mixed> Change of the post record.
	 */
	private static function social( int $newsroom, string $channel, string $file, array $record, array $lines, string $link ): array {
		$driver     = Channels::get( $channel );
		$network    = Networks::get( $channel );
		$connection = Config::connection( $channel, $newsroom );
		$problem    = $driver && $network ? Config::problem( $driver, $connection ) : __( 'Unknown channel.', 'autonewshost' );
		if ( null === $problem && ! Config::of( $channel, $newsroom )['enabled'] ) {
			$problem = __( 'This channel is switched off for the newsroom.', 'autonewshost' );
		}
		$draft = null === $problem ? Composer::compose(
			$network,
			array(
				'title'    => $record['title'],
				'stories'  => $lines,
				'link'     => $link,
				'language' => $record['language'],
				'kind'     => Settings::PORTRAIT === $record['format'] ? Label::KIND_REEL : Label::KIND_EPISODE,
			)
		) : null;
		if ( ! $draft ) {
			return array(
				'state' => self::FAILED,
				'error' => $problem ?? __( 'The text does not fit into a post of this channel.', 'autonewshost' ),
			);
		}
		$credentials = Config::open( $driver, $connection->settings, $connection->id );
		$result      = $driver->publish( new Message( $draft->text, $draft->title, $draft->link, $file, 'video/mp4', $draft->disclosure, 0 ), $credentials );
		if ( $result->is_ok() && '' !== $result->remote_id ) {
			return array(
				'state'      => self::PUBLISHED,
				'remote_id'  => $credentials->scrub( $result->remote_id ),
				'url'        => esc_url_raw( $credentials->scrub( $result->url ), array( 'http', 'https' ) ),
				'connection' => $connection->id,
				'error'      => '',
			);
		}
		return array(
			'state'      => Result::FAILED === $result->status || Result::UNSUPPORTED === $result->status ? self::FAILED : self::UNKNOWN,
			'connection' => $connection->id,
			'error'      => $credentials->scrub( $result->error ),
		);
	}

	/**
	 * Sends with the bot of the newsroom into its chat.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param string              $file     Video.
	 * @param array<string,mixed> $label    Disclosure.
	 * @param string              $title    Headline.
	 * @param string[]            $lines    Source and rating.
	 * @param string              $link     Post.
	 * @return array<string,mixed>
	 */
	private static function telegram( int $newsroom, string $file, array $label, string $title, array $lines, string $link ): array {
		$route   = self::route( $newsroom );
		$problem = $route->problem();
		if ( null === $problem && filesize( $file ) > BotApi::MAX_UPLOAD ) {
			$problem = __( 'The video is too large for Telegram.', 'autonewshost' );
		}
		if ( null !== $problem ) {
			return array(
				'state' => self::FAILED,
				'error' => $problem,
			);
		}
		$answer  = ( new BotApi( $route->connection->get( 'token' ) ) )->call(
			'sendVideo',
			array(
				'chat_id' => $route->chat,
				'caption' => TelegramMessage::build( $label['description'], $title, $lines, $link ),
			),
			array(
				'field' => 'video',
				'path'  => $file,
				'name'  => basename( $file ),
				'mime'  => 'video/mp4',
			)
		);
		$message = $answer['ok'] ? (int) ( $answer['result']['message_id'] ?? 0 ) : 0;
		if ( $message ) {
			return array(
				'state'      => self::PUBLISHED,
				'remote_id'  => (string) $message,
				'chat'       => $route->chat,
				'connection' => $route->connection->id,
				'error'      => '',
			);
		}
		return array(
			'state' => $answer['ok'] || $answer['unknown'] ? self::UNKNOWN : self::FAILED,
			'error' => $answer['error'],
		);
	}

	/**
	 * Deletes a post where it was sent. One that cannot be deleted is kept and shown.
	 *
	 * @param string              $name     Option.
	 * @param int                 $newsroom Newsroom.
	 * @param string              $channel  Channel.
	 * @param array<string,mixed> $post     Post.
	 */
	private static function delete( string $name, int $newsroom, string $channel, array $post ): void {
		$connection = Connections::get( (string) ( $post['connection'] ?? '' ) );
		$gone       = false;
		$never      = ! $connection;
		$error      = __( 'The connection it was sent with has been removed.', 'autonewshost' );
		if ( $connection && self::TELEGRAM === $channel ) {
			$answer = ( new BotApi( $connection->get( 'token' ) ) )->call(
				'deleteMessage',
				array(
					'chat_id'    => (string) $post['chat'],
					'message_id' => (int) $post['remote_id'],
				)
			);
			$gone   = $answer['ok'] || str_contains( $answer['error'], 'message to delete not found' );
			$error  = $answer['error'];
		} elseif ( $connection ) {
			$driver  = Channels::get( $channel );
			$problem = $driver ? Config::problem( $driver, $connection ) : __( 'Unknown channel.', 'autonewshost' );
			$error   = (string) $problem;
			if ( null === $problem ) {
				$credentials = Config::open( $driver, $connection->settings, $connection->id );
				try {
					$result = $driver->delete( (string) $post['remote_id'], $credentials );
				} catch ( \Throwable $thrown ) {
					$result = Result::unknown( $thrown->getMessage() );
				}
				$gone  = $result->is_ok();
				$never = Result::UNSUPPORTED === $result->status;
				$error = $never ? __( 'This channel cannot delete posts. Delete it by hand.', 'autonewshost' ) : $credentials->scrub( $result->error );
			}
		}
		$fails = (int) ( $post['delete_attempts'] ?? 0 ) + 1;
		if ( $gone ) {
			self::change( $name, array( 'state' => self::WITHDRAWN, 'error' => '' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		} else {
			self::change(
				$name,
				array(
					'state'           => $never || $fails >= self::DELETE_ATTEMPTS ? self::KEPT : self::RECALL,
					'error'           => $error,
					'delete_attempts' => $fails,
				)
			);
		}
		Log::add( 'newsroom', $newsroom, $gone ? 'clip_post_deleted' : 'clip_post_delete_failed', Log::VIRTUAL, 0, array( 'channel' => $channel, 'error' => $gone ? '' : $error ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	}

	/**
	 * Bot and chat of a newsroom, without a show.
	 *
	 * @param int $newsroom Newsroom.
	 */
	private static function route( int $newsroom ): Route {
		return Route::of(
			array(
				'id'          => 0,
				'newsroom_id' => $newsroom,
			)
		);
	}

	/**
	 * A record, fresh from the database.
	 *
	 * @param string $name Option.
	 * @return array<string,mixed>
	 */
	private static function read( string $name ): array {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$post = get_option( $name, array() );
		return is_array( $post ) ? $post : array();
	}

	/**
	 * Changes some keys.
	 *
	 * @param string              $name   Option.
	 * @param array<string,mixed> $change New values.
	 * @return array<string,mixed> The record.
	 */
	private static function change( string $name, array $change ): array {
		$post = $change + self::read( $name );
		update_option( $name, $post, false );
		return $post;
	}

	/**
	 * Options that begin with a prefix.
	 *
	 * @param string $prefix Prefix.
	 * @return string[]
	 */
	private static function names( string $prefix ): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like( $prefix ) . '%' ) );
	}
}
