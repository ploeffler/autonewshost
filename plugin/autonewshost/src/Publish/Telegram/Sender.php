<?php
/**
 * Sends episodes to Telegram and deletes messages again.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish\Telegram;

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Log;
use Autonewshost\Data\Schema;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\Label;
use Autonewshost\Disclosure\MissingDisclosure;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Render\Core\Fallback;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\State;
use Autonewshost\Selection\Blocklist;
use Autonewshost\Script\Commentary;
use Autonewshost\Show\Template;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * An episode goes out once per approval. An attempt whose outcome is unknown is never
 * repeated by itself: a missing message is better than a doubled one.
 */
final class Sender {

	public const MAX_ATTEMPTS = 3;

	/**
	 * Older approvals are not caught up, e.g. when the channel is switched on later.
	 */
	public const CATCH_UP_WINDOW = DAY_IN_SECONDS;

	/**
	 * After this time an open attempt belongs to a process that has died.
	 */
	private const STALE = 15 * MINUTE_IN_SECONDS;

	/**
	 * Telegram's limit for deleting.
	 */
	public const DELETABLE = 48 * HOUR_IN_SECONDS;

	/**
	 * Most messages in one run.
	 */
	private const PER_RUN = 5;

	/**
	 * Constructor.
	 *
	 * @param EventSource $source  Events.
	 * @param Gateway     $gateway AI access of the approval engine.
	 */
	public function __construct(
		private readonly EventSource $source,
		private readonly Gateway $gateway
	) {}

	/**
	 * For this site; null without a bot token or a usable event source.
	 */
	public static function create(): ?self {
		$source  = Provider::get();
		$gateway = Ai::get();
		return Config::usable() && $source && $gateway ? new self( $source, $gateway ) : null;
	}

	/**
	 * Looks after the messages already sent, then sends what is due.
	 */
	public function run(): void {
		foreach ( Ledger::recent() as $episode_id => $record ) {
			if ( Ledger::SENDING === $record['state'] && time() - (int) $record['at'] > self::STALE ) {
				$this->finish( $episode_id, array( 'state' => Ledger::UNKNOWN ) + $record, 'telegram_unknown' );
			} elseif ( Ledger::SENT === $record['state'] ) {
				$this->look_after( $episode_id, $record );
			}
		}

		global $wpdb;
		$table = Schema::table( 'episodes' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE status = %s AND approved_at >= %d ORDER BY approved_at, id LIMIT 100", Status::APPROVED, time() - self::CATCH_UP_WINDOW )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$left = self::PER_RUN;
		foreach ( $ids as $id ) {
			if ( $left > 0 && $this->send( (int) $id ) ) {
				--$left;
			}
		}
	}

	/**
	 * Sends one episode if everything allows it.
	 *
	 * @param int $episode_id Episode.
	 * @return bool Whether an attempt was made.
	 */
	public function send( int $episode_id ): bool {
		$row     = Episodes::get( $episode_id );
		$media   = Queue::media( $episode_id );
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $row || ! $show || ! $episode->script || ( ! $media && ! Fallback::due( $episode_id ) ) || ! in_array( 'telegram', (array) $show['channels'], true ) ) {
			return false;
		}
		$key   = State::key( $row['script_hash'], $row['approved_at'] );
		$old   = Ledger::get( $episode_id );
		$route = Actions::route( $row, $show, $old );
		if ( null !== $route->problem() || ( $old && ! Ledger::may_send( $old, $key ) ) ) {
			return false;
		}
		$chat = $route->chat;
		$api  = new BotApi( $route->connection->get( 'token' ) );
		// A show with a page waits for it, so that the message can link to it.
		$post   = $row['post_id'] ? (string) get_post_status( $row['post_id'] ) : '';
		$public = 'publish' === $post;
		if ( 'trash' === $post || ( $row['post_id'] && '' === $post ) || ( in_array( 'website', (array) $show['channels'], true ) && ! $public ) ) {
			return false;
		}
		if ( $this->judged_false( $episode ) || ! ( new Engine( $this->source, $this->gateway ) )->is_releasable( $episode_id ) ) {
			return false;
		}
		$stories = $this->stories( $episode, $show );
		$path    = $media ? (string) get_attached_file( $media['attachment_id'] ) : '';
		if ( null === $stories || ( $media && ! is_file( $path ) ) ) {
			return false;
		}

		$auto  = $row['auto_approved'] || $episode->script->auto_approved;
		$label = Label::for(
			$media ? Label::KIND_EPISODE : Label::KIND_POST,
			array(
				'language'      => $episode->script->language,
				'auto_approved' => $auto,
			)
		);
		// The file itself if a bot can upload it, else a link to it. Breaking news without media is a text.
		$upload = $media && filesize( $path ) <= BotApi::MAX_UPLOAD;
		$link   = $public ? (string) get_permalink( $row['post_id'] ) : ( $upload || ! $media ? '' : (string) wp_get_attachment_url( $media['attachment_id'] ) );
		$time   = $row['planned_at'] ?? $row['approved_at'];
		$title  = Commentary::title( $show['title'], $episode->script ) . ', ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
		$text   = Message::build( $label['description'], $title, $stories, $link );
		$field  = $upload ? 'caption' : 'text';
		try {
			Gate::assert(
				array(
					'disclosure'    => $label,
					'auto_approved' => $auto,
					$field          => $text,
				)
			);
		} catch ( MissingDisclosure $error ) {
			return false;
		}

		$record = Ledger::claim( $episode_id, $key, $chat, $route->connection->id );
		if ( ! $record ) {
			return false;
		}
		$fields = array(
			'chat_id' => $chat,
			$field    => $text,
		);
		if ( $upload ) {
			list( $method, $name ) = match ( $media['mime'] ) {
				'video/mp4' => array( 'sendVideo', 'video' ),
				'audio/mpeg', 'audio/mp4' => array( 'sendAudio', 'audio' ),
				default => array( 'sendDocument', 'document' ),
			};
			$answer = $api->call(
				$method,
				$fields,
				array(
					'field' => $name,
					'path'  => $path,
					'name'  => basename( $path ),
					'mime'  => $media['mime'],
				)
			);
		} else {
			$answer = $api->call( 'sendMessage', $fields );
		}

		$message_id = $answer['ok'] ? (int) ( $answer['result']['message_id'] ?? 0 ) : 0;
		if ( $message_id ) {
			$record['state']      = Ledger::SENT;
			$record['message_id'] = $message_id;
			$record['sent_at']    = time();
			$this->finish( $episode_id, $record, 'telegram_sent' );
		} else {
			$unknown            = $answer['ok'] || $answer['unknown'];
			$record['state']    = $unknown ? Ledger::UNKNOWN : Ledger::FAILED;
			$record['error']    = $answer['error'];
			$record['next_try'] = time() + max( $answer['retry_after'], 5 * MINUTE_IN_SECONDS * $record['attempts'] );
			$this->finish( $episode_id, $record, $unknown ? 'telegram_unknown' : 'telegram_failed' );
		}
		return true;
	}

	/**
	 * Deletes a sent message when the episode was taken back or the retention time is over. Only
	 * the bot that has sent it can do that.
	 *
	 * @param int                 $episode_id Episode.
	 * @param array<string,mixed> $record     Record of the ledger.
	 */
	private function look_after( int $episode_id, array $record ): void {
		$age       = time() - (int) $record['sent_at'];
		$withdrawn = $this->taken_back( $episode_id, (string) $record['key'] );
		$hours     = Config::hours();
		if ( ! $withdrawn && ( ! $hours || $age < $hours * HOUR_IN_SECONDS ) ) {
			if ( $age >= self::DELETABLE ) {
				// Nothing can be done any more: stop looking.
				Ledger::save( $episode_id, array( 'state' => Ledger::KEPT ) + $record );
			}
			return;
		}
		unset( $record['error'] );
		$connection = Repository::get( Ledger::connection( $record ) );
		$problem    = $connection ? Route::connection_problem( $connection ) : __( 'The connection it was sent with has been removed.', 'autonewshost' );
		if ( null !== $problem ) {
			$record['error'] = $problem;
			if ( ! $connection || $age >= self::DELETABLE ) {
				$record['state'] = Ledger::KEPT;
				$this->finish( $episode_id, $record, 'telegram_kept' );
			} else {
				Ledger::save( $episode_id, $record ); // The next run tries again.
			}
			return;
		}
		$answer = ( new BotApi( $connection->get( 'token' ) ) )->call(
			'deleteMessage',
			array(
				'chat_id'    => (string) $record['chat'],
				'message_id' => (int) $record['message_id'],
			)
		);
		if ( $answer['ok'] || str_contains( $answer['error'], 'message to delete not found' ) ) {
			$record['state'] = $withdrawn ? Ledger::WITHDRAWN : Ledger::EXPIRED;
			$this->finish( $episode_id, $record, 'telegram_deleted' );
		} elseif ( $age >= self::DELETABLE ) {
			$record['state'] = Ledger::KEPT;
			$record['error'] = $answer['error'];
			$this->finish( $episode_id, $record, 'telegram_kept' );
		}
		// Otherwise the next run tries again.
	}

	/**
	 * Whether the episode that was sent is no longer what may be shown.
	 *
	 * @param int    $episode_id Episode.
	 * @param string $key        Approval that was sent.
	 */
	private function taken_back( int $episode_id, string $key ): bool {
		$row = Episodes::get( $episode_id );
		if ( ! $row || Status::APPROVED !== $row['status'] || State::key( $row['script_hash'], $row['approved_at'] ) !== $key ) {
			return true;
		}
		$episode = Episode::load( $episode_id );
		if ( $row['post_id'] ) {
			$status = (string) get_post_status( $row['post_id'] );
			$show   = $episode ? Template::get( $episode->show_id ) : array();
			if ( '' === $status || 'trash' === $status || ( 'publish' !== $status && in_array( 'website', (array) ( $show['channels'] ?? array() ), true ) ) ) {
				return true;
			}
		}
		return $episode && $this->judged_false( $episode );
	}

	/**
	 * Whether the editors have judged a claim of a story false.
	 *
	 * @param Episode $episode Episode.
	 */
	private function judged_false( Episode $episode ): bool {
		foreach ( $episode->script->segments ?? array() as $segment ) {
			if ( 'story' !== $segment->type ) {
				continue;
			}
			foreach ( $this->source->claims( $segment->event_id ) as $claim ) {
				if ( 'falsch' === $claim->editorial_verdict ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * One line per story with the names of its sources, without blocked ones.
	 *
	 * @param Episode             $episode Episode with script.
	 * @param array<string,mixed> $show    Show.
	 * @return string[]|null Null if an event cannot be read.
	 */
	private function stories( Episode $episode, array $show ): ?array {
		$lines = array();
		foreach ( $episode->script->segments as $segment ) {
			if ( 'story' !== $segment->type ) {
				continue;
			}
			$event = $this->source->event( $segment->event_id );
			if ( ! $event ) {
				return null;
			}
			$reports = $this->source->sources( $event->id );
			$blocked = array_map( static fn( $s ): int => $s->id, Blocklist::blocked( (array) ( $show['blocked_sources'] ?? array() ), $reports ) );
			$names   = array();
			foreach ( $reports as $report ) {
				if ( ! in_array( $report->id, $blocked, true ) ) {
					$names[] = '' !== $report->publisher ? $report->publisher : (string) wp_parse_url( $report->url, PHP_URL_HOST );
				}
			}
			$names = array_slice( array_unique( array_filter( $names ) ), 0, 3 );
			// A story may have several blocks.
			$lines[ $event->id ] = $event->heading() . ( $names ? ' (' . implode( ', ', $names ) . ')' : '' );
		}
		return array_values( $lines );
	}

	/**
	 * Stores a record and writes it to the log.
	 *
	 * @param int                 $episode_id Episode.
	 * @param array<string,mixed> $record     Record.
	 * @param string              $action     Log action.
	 */
	private function finish( int $episode_id, array $record, string $action ): void {
		Ledger::save( $episode_id, $record );
		Log::add(
			'episode',
			$episode_id,
			$action,
			Log::VIRTUAL,
			0,
			array(
				'chat'       => $record['chat'] ?? '',
				'message_id' => $record['message_id'] ?? 0,
				'error'      => $record['error'] ?? '',
			)
		);
	}
}
