<?php
/**
 * One record per post: what is wanted, its state and what the channel answered.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

use Autonewshost\Newsdesk\Connections\Services;

defined( 'ABSPATH' ) || exit;

// The options table is used directly: its unique key and compare-and-swap make every
// change of a state atomic across processes.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

/**
 * Options `anh_ep_so_<episode>_<channel>[_<part>]`, removed on uninstall with the other
 * episode options.
 *
 * Fields: episode_id, channel, part, kind, text, title, link, attachment_id, language,
 * auto_approved, key (approval), not_before, state, due, released_by, attempts, next_try,
 * connection (id it was last sent with), repeat (id a repeated post has to use), remote_id, url,
 * error, sent_at, at.
 */
final class Ledger {

	public const WAITING   = 'waiting';   // For a release by a person.
	public const QUEUED    = 'queued';
	public const SENDING   = 'sending';
	public const PUBLISHED = 'published';
	public const FAILED    = 'failed';    // Refused: nothing was published.
	public const UNKNOWN   = 'unknown';   // It may be online: never sent again by itself.
	public const REJECTED  = 'rejected';  // A person said no.
	public const CANCELLED = 'cancelled'; // Not sent: approval gone or too old.
	public const WITHDRAWN = 'withdrawn'; // Deleted at the channel.
	public const KEPT      = 'kept';      // Should be gone but could not be deleted.

	private const PREFIX = 'anh_ep_so_';

	/**
	 * Name of the record of a post.
	 *
	 * @param int    $episode_id Episode.
	 * @param string $channel    Channel id.
	 * @param string $part       Part.
	 */
	public static function name( int $episode_id, string $channel, string $part = '' ): string {
		return self::PREFIX . $episode_id . '_' . $channel . ( '' === $part ? '' : '_' . $part );
	}

	/**
	 * Id of the connection a record was sent with. Until version 1.1 there was only one per
	 * channel and its id was not stored; its posts still belong to it, whatever it is for now.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	public static function connection( array $record ): string {
		return empty( $record['connection'] ) ? self::first( (string) $record['channel'] ) : (string) $record['connection'];
	}

	/**
	 * Id of the first connection of a channel.
	 *
	 * @param string $channel Channel id.
	 */
	public static function first( string $channel ): string {
		return Services::channel( $channel ) . '-1';
	}

	/**
	 * Number of posts that are online and can only be deleted with one connection.
	 *
	 * @param string $channel    Channel id.
	 * @param string $connection Connection id.
	 */
	public static function deletable( string $channel, string $connection ): int {
		global $wpdb;
		// Quotes inside a text are escaped in JSON, so these patterns only match fields.
		$like = static fn( string $field, string $value ): string => '%' . $wpdb->esc_like( '"' . $field . '":"' . $value ) . '%';
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s
				AND ( option_value LIKE %s OR option_value LIKE %s )
				AND ( option_value LIKE %s OR ( %d = 1 AND option_value NOT LIKE %s ) )",
				$wpdb->esc_like( self::PREFIX ) . '%',
				$like( 'channel', $channel . '"' ),
				$like( 'state', self::PUBLISHED . '"' ),
				$like( 'state', self::KEPT . '"' ),
				$like( 'connection', $connection . '"' ),
				self::first( $channel ) === $connection ? 1 : 0,
				$like( 'connection', Services::channel( '' ) )
			)
		);
	}

	/**
	 * A record, empty if there is none.
	 *
	 * @param string $name Result of name().
	 * @return array<string,mixed>
	 */
	public static function get( string $name ): array {
		return self::decode( self::raw( $name ) );
	}

	/**
	 * Stores a record that must not exist yet.
	 *
	 * @param string              $name   Name.
	 * @param array<string,mixed> $record Record.
	 */
	public static function create( string $name, array $record ): bool {
		global $wpdb;
		if ( ! str_starts_with( $name, self::PREFIX ) ) {
			return false;
		}
		$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)", $name, (string) wp_json_encode( $record ), 'off' ) );
		self::forget( $name );
		return 1 === $done;
	}

	/**
	 * Changes a record if its state is one of the expected ones and nobody else has changed
	 * it in between.
	 *
	 * @param string              $name   Name.
	 * @param string[]            $from   States the record may have now.
	 * @param array<string,mixed> $change New values.
	 * @return array<string,mixed>|null The new record, null if nothing was changed.
	 */
	public static function change( string $name, array $from, array $change ): ?array {
		global $wpdb;
		$raw = self::raw( $name );
		$old = self::decode( $raw );
		if ( ! $old || ! in_array( $old['state'], $from, true ) ) {
			return null;
		}
		$record = array_merge( $old, array( 'at' => time() ), $change );
		$value  = (string) wp_json_encode( $record );
		if ( $value === $raw ) {
			return $record;
		}
		$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $name, $raw ) );
		self::forget( $name );
		return 1 === $done ? $record : null;
	}

	/**
	 * Records in some states, oldest first.
	 *
	 * @param string[] $states States.
	 * @param int      $after  Only rows after this option id, to work through many in batches.
	 * @param int      $limit  Most records.
	 * @return array<string,array<string,mixed>> Name => record, with "row" (option id).
	 */
	public static function in( array $states, int $after = 0, int $limit = 200 ): array {
		global $wpdb;
		if ( ! $states ) {
			return array();
		}
		$likes = implode( ' OR ', array_fill( 0, count( $states ), 'option_value LIKE %s' ) );
		$args  = array( $wpdb->esc_like( self::PREFIX ) . '%', $after );
		foreach ( $states as $state ) {
			$args[] = '%' . $wpdb->esc_like( '"state":"' . $state . '"' ) . '%';
		}
		$args[] = $limit;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- generated placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id > %d AND ({$likes}) ORDER BY option_id LIMIT %d", $args ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		return self::records( $rows );
	}

	/**
	 * Records of one episode, oldest first.
	 *
	 * @param int $episode_id Episode.
	 * @return array<string,array<string,mixed>> Name => record.
	 */
	public static function of_episode( int $episode_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id LIMIT 100", $wpdb->esc_like( self::PREFIX . $episode_id . '_' ) . '%' ) );
		return self::records( $rows );
	}

	/**
	 * Translated names of the states.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			self::WAITING   => __( 'Waiting for release', 'autonewshost' ),
			self::QUEUED    => __( 'Released', 'autonewshost' ),
			self::SENDING   => __( 'Being sent', 'autonewshost' ),
			self::PUBLISHED => __( 'Published', 'autonewshost' ),
			self::FAILED    => __( 'Refused by the channel', 'autonewshost' ),
			self::UNKNOWN   => __( 'Unclear: check the channel before sending again', 'autonewshost' ),
			self::REJECTED  => __( 'Rejected', 'autonewshost' ),
			self::CANCELLED => __( 'Not sent: approval gone or too late', 'autonewshost' ),
			self::WITHDRAWN => __( 'Deleted', 'autonewshost' ),
			self::KEPT      => __( 'Still online: delete it by hand', 'autonewshost' ),
		);
	}

	/**
	 * What a person can do with a post in a state, see Actions::decide().
	 *
	 * @param string $state State.
	 * @return string[]
	 */
	public static function actions( string $state ): array {
		return match ( $state ) {
			self::WAITING                => array( 'release', 'reject' ),
			self::QUEUED                 => array( 'reject' ),
			self::FAILED, self::UNKNOWN  => array( 'retry' ),
			self::PUBLISHED, self::KEPT  => array( 'withdraw' ),
			default                      => array(),
		};
	}

	/**
	 * The newest records, newest first.
	 *
	 * @param int $limit Most records.
	 * @return array<string,array<string,mixed>>
	 */
	public static function recent( int $limit = 200 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT %d", $wpdb->esc_like( self::PREFIX ) . '%', $limit ) );
		return self::records( $rows );
	}

	/**
	 * Turns rows into records.
	 *
	 * @param array<int,object> $rows Rows.
	 * @return array<string,array<string,mixed>>
	 */
	private static function records( array $rows ): array {
		$records = array();
		foreach ( $rows as $row ) {
			$record = self::decode( (string) $row->option_value );
			if ( $record ) {
				$records[ (string) $row->option_name ] = $record + array( 'row' => (int) $row->option_id );
			}
		}
		return $records;
	}

	/**
	 * A stored text as record.
	 *
	 * @param string|null $raw Text.
	 * @return array<string,mixed>
	 */
	private static function decode( ?string $raw ): array {
		$data = json_decode( (string) $raw, true );
		return is_array( $data ) && isset( $data['state'] ) ? $data : array();
	}

	/**
	 * The stored text, read past the cache.
	 *
	 * @param string $name Name.
	 */
	private static function raw( string $name ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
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
