<?php
/**
 * What has been sent, or tried to be sent, per episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Newsdesk\Connections\Services;

defined( 'ABSPATH' ) || exit;

// The options table is used directly: its unique key makes claiming atomic across processes.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

/**
 * One record per episode in the option `anh_ep_tg_<id>` (removed on uninstall with the other
 * episode options). The attempt is stored before anything is sent.
 *
 * Fields: state, key (approval), chat, connection (id), message_id, sent_at, attempts, next_try,
 * error, at.
 */
final class Ledger {

	public const QUEUED    = 'queued';    // A person has ordered to send again.
	public const SENDING   = 'sending';
	public const SENT      = 'sent';
	public const FAILED    = 'failed';    // Telegram refused: nothing was sent.
	public const UNKNOWN   = 'unknown';   // It may have arrived: never sent again by itself.
	public const WITHDRAWN = 'withdrawn'; // Deleted because the episode was taken back.
	public const EXPIRED   = 'expired';   // Deleted after the retention time.
	public const KEPT      = 'kept';      // Too old to be deleted by a bot.

	private const PREFIX = 'anh_ep_tg_';

	/**
	 * Until version 1.1 there was only one connection and its id was not stored. It applies to all
	 * newsrooms until somebody changes that; its messages still belong to it then.
	 */
	private const FIRST = Services::TELEGRAM . '-1';

	/**
	 * The record of an episode, empty if nothing was ever tried.
	 *
	 * @param int $episode_id Episode.
	 * @return array<string,mixed>
	 */
	public static function get( int $episode_id ): array {
		$data = json_decode( (string) self::raw( $episode_id ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Id of the connection a record was sent with.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	public static function connection( array $record ): string {
		return (string) ( $record['connection'] ?? self::FIRST );
	}

	/**
	 * Number of messages of a connection a bot can still delete.
	 *
	 * @param string $connection Connection id.
	 */
	public static function deletable( string $connection ): int {
		return count(
			array_filter(
				self::recent( 1000 ),
				static fn( array $record ): bool => self::SENT === $record['state'] && self::connection( $record ) === $connection
					&& time() - (int) ( $record['sent_at'] ?? 0 ) < Sender::DELETABLE
			)
		);
	}

	/**
	 * Takes the episode for one sending attempt. Of parallel callers only one succeeds.
	 *
	 * @param int    $episode_id Episode.
	 * @param string $key        Approval.
	 * @param string $chat       Target.
	 * @param string $connection Connection id.
	 * @return array<string,mixed>|null The stored record, null if it must not be sent.
	 */
	public static function claim( int $episode_id, string $key, string $chat, string $connection ): ?array {
		global $wpdb;
		$raw = self::raw( $episode_id );
		$old = json_decode( (string) $raw, true );
		$old = is_array( $old ) ? $old : array();
		if ( null !== $raw && ! self::may_send( $old, $key ) ) {
			return null;
		}
		$record = array(
			'state'      => self::SENDING,
			'key'        => $key,
			'chat'       => $chat,
			'connection' => $connection,
			'attempts'   => ( $old['key'] ?? '' ) === $key ? (int) ( $old['attempts'] ?? 0 ) + 1 : 1,
			'at'         => time(),
		);
		$name   = self::PREFIX . $episode_id;
		$value  = (string) wp_json_encode( $record );
		if ( null === $raw ) {
			$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)", $name, $value, 'off' ) );
		} else {
			// Only if nobody has changed it since it was read.
			$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $name, $raw ) );
		}
		self::forget( $name );
		return 1 === $done ? $record : null;
	}

	/**
	 * Whether a record allows another attempt.
	 *
	 * @param array<string,mixed> $record Record.
	 * @param string              $key    Current approval.
	 */
	public static function may_send( array $record, string $key ): bool {
		$state = $record['state'] ?? '';
		$other = ( $record['key'] ?? '' ) !== $key;
		if ( self::QUEUED === $state ) {
			return true;
		}
		if ( self::WITHDRAWN === $state ) {
			return $other;
		}
		if ( self::FAILED === $state ) {
			return $other || ( (int) $record['attempts'] < Sender::MAX_ATTEMPTS && (int) ( $record['next_try'] ?? 0 ) <= time() );
		}
		return false;
	}

	/**
	 * Whether the next attempt repeats the one of a record. A new approval is a new message.
	 *
	 * @param array<string,mixed> $record Record.
	 * @param string              $key    Current approval.
	 */
	public static function repeats( array $record, string $key ): bool {
		return in_array( $record['state'] ?? '', array( self::QUEUED, self::FAILED, self::UNKNOWN ), true ) && ( $record['key'] ?? '' ) === $key;
	}

	/**
	 * Stores the result of an attempt or a later change.
	 *
	 * @param int                 $episode_id Episode.
	 * @param array<string,mixed> $record     Record.
	 */
	public static function save( int $episode_id, array $record ): void {
		update_option( self::PREFIX . $episode_id, (string) wp_json_encode( $record ), false );
	}

	/**
	 * Lets the next run send again. Only on the order of a person. Of parallel orders only one
	 * succeeds, and none once a new attempt has begun.
	 *
	 * @param int      $episode_id Episode.
	 * @param string[] $states     States the record may have now.
	 */
	public static function release( int $episode_id, array $states ): bool {
		global $wpdb;
		$raw    = self::raw( $episode_id );
		$record = json_decode( (string) $raw, true );
		if ( ! is_array( $record ) || ! in_array( $record['state'] ?? '', $states, true ) ) {
			return false;
		}
		$name   = self::PREFIX . $episode_id;
		$queued = (string) wp_json_encode(
			array(
				'state'      => self::QUEUED,
				'key'        => (string) ( $record['key'] ?? '' ),
				'connection' => self::connection( $record ),
				'attempts'   => 0,
			)
		);
		$done   = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $queued, $name, $raw ) );
		self::forget( $name );
		return 1 === $done;
	}

	/**
	 * Translated names of the states.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			self::QUEUED    => __( 'Not sent yet', 'autonewshost' ),
			self::SENDING   => __( 'Being sent', 'autonewshost' ),
			self::SENT      => __( 'Sent', 'autonewshost' ),
			self::FAILED    => __( 'Refused by Telegram', 'autonewshost' ),
			self::UNKNOWN   => __( 'Unclear: check the chat before sending again', 'autonewshost' ),
			self::WITHDRAWN => __( 'Deleted: episode taken back', 'autonewshost' ),
			self::EXPIRED   => __( 'Deleted after the retention time', 'autonewshost' ),
			self::KEPT      => __( 'Stays in the chat', 'autonewshost' ),
		);
	}

	/**
	 * The newest records, newest episode first.
	 *
	 * @param int $limit Most records.
	 * @return array<int,array<string,mixed>> Episode id => record.
	 */
	public static function recent( int $limit = 200 ): array {
		global $wpdb;
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT %d", $wpdb->esc_like( self::PREFIX ) . '%', $limit ) );
		$records = array();
		foreach ( $rows as $row ) {
			$data = json_decode( (string) $row->option_value, true );
			if ( is_array( $data ) ) {
				$records[ (int) substr( $row->option_name, strlen( self::PREFIX ) ) ] = $data;
			}
		}
		return $records;
	}

	/**
	 * The stored text, read past the cache.
	 *
	 * @param int $episode_id Episode.
	 */
	private static function raw( int $episode_id ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::PREFIX . $episode_id ) );
	}

	/**
	 * Removes a name from the option caches after a direct query.
	 *
	 * @param string $name Option.
	 */
	private static function forget( string $name ): void {
		wp_cache_delete( $name, 'options' );
		$missing = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $missing ) && isset( $missing[ $name ] ) ) {
			unset( $missing[ $name ] );
			wp_cache_set( 'notoptions', $missing, 'options' );
		}
	}
}
