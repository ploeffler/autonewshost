<?php
/**
 * The only way a post reaches a channel.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\Provider as Ai;
use Autonewshost\Approval\Engine;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Log;
use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\Label;
use Autonewshost\Disclosure\MissingDisclosure;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Render\Core\State;
use Autonewshost\Show\Template;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * A post is published only with a decision: the approval of its episode, which still holds
 * when it is sent, and, depending on the channel's level, the release by a person. It is
 * sent once; an attempt whose outcome is unknown is never repeated by itself.
 *
 * Switch, level and connection are those of the newsroom of the show. A connection that cannot
 * be used is an error to show, never a reason to publish through another account. A post is
 * deleted with the connection it was sent with.
 *
 * Rights are not checked here; Actions does that for people.
 */
final class Publisher {

	public const MAX_ATTEMPTS = 3;

	/**
	 * A post that could not go out this long after it was due is dropped.
	 */
	public const CATCH_UP_WINDOW = DAY_IN_SECONDS;

	/**
	 * After this time an open attempt belongs to a process that has died.
	 */
	private const STALE = HOUR_IN_SECONDS;

	/**
	 * Most posts published in one run.
	 */
	private const PER_RUN = 5;

	/**
	 * Published posts checked for withdrawal in one run.
	 */
	private const CHECKS = 50;

	private const CURSOR = 'anh_social_cursor';

	/**
	 * Constructor.
	 *
	 * @param EventSource $source  Events.
	 * @param Gateway     $gateway AI access of the approval engine.
	 */
	public function __construct( private readonly EventSource $source, private readonly Gateway $gateway ) {}

	/**
	 * For this site; null without a usable event source.
	 */
	public static function create(): ?self {
		$source  = Provider::get();
		$gateway = Ai::get();
		return $source && $gateway ? new self( $source, $gateway ) : null;
	}

	/**
	 * Takes a post. It replaces an earlier one for the same episode, channel and part that
	 * has not gone out; a rejected or withdrawn one only after a new approval of the episode.
	 * A release given for another content does not carry over.
	 *
	 * @param Post $post Post.
	 * @return string|\WP_Error Name of the record.
	 */
	public function submit( Post $post ) {
		if ( ! Channels::get( $post->channel ) ) {
			return self::error( 'anh_social_channel', __( 'Unknown channel.', 'autonewshost' ) );
		}
		if ( ! preg_match( '/^[a-z0-9]{0,16}$/', $post->part ) ) {
			return self::error( 'anh_social_part', __( 'Invalid part of a post.', 'autonewshost' ) );
		}
		$row     = Episodes::get( $post->episode_id );
		$episode = Episode::load( $post->episode_id );
		if ( ! $row || ! $episode || ! $episode->script || Status::APPROVED !== $row['status'] ) {
			return self::error( 'anh_social_not_approved', __( 'The episode is not approved.', 'autonewshost' ) );
		}
		if ( ! Config::of( $post->channel, self::newsroom( $post->episode_id ) )['enabled'] ) {
			return self::error( 'anh_social_off', __( 'This channel is switched off for the newsroom.', 'autonewshost' ) );
		}
		$record = array(
			'episode_id'    => $post->episode_id,
			'channel'       => $post->channel,
			'part'          => $post->part,
			'kind'          => $post->kind,
			// Not sanitize_textarea_field(): it would cut percent encoded parts out of addresses.
			'text'          => trim( wp_check_invalid_utf8( wp_strip_all_tags( $post->text ) ) ),
			'title'         => sanitize_text_field( $post->title ),
			'link'          => esc_url_raw( $post->link, array( 'http', 'https' ) ),
			'attachment_id' => max( 0, $post->attachment_id ),
			'language'      => $episode->script->language,
			'auto_approved' => $row['auto_approved'] || $episode->script->auto_approved,
			'key'           => State::key( $row['script_hash'], $row['approved_at'] ),
			'not_before'    => max( 0, $post->not_before ),
		);
		if ( ! self::disclosed( $record ) ) {
			return self::error( 'anh_social_disclosure', __( 'The text does not carry the AI disclosure.', 'autonewshost' ) );
		}
		if ( $record['attachment_id'] && ! self::belongs( $record['attachment_id'], $post->episode_id ) ) {
			return self::error( 'anh_social_media', __( 'The media file does not belong to this episode.', 'autonewshost' ) );
		}

		$name   = Ledger::name( $post->episode_id, $post->channel, $post->part );
		$record = $record + $this->start( $record );
		$old    = Ledger::get( $name );
		if ( ! $old ) {
			if ( ! Ledger::create( $name, $record ) ) {
				return self::error( 'anh_social_busy', __( 'This post has just been changed. Try again.', 'autonewshost' ) );
			}
		} else {
			$same = self::digest( $old ) === self::digest( $record );
			if ( $same && in_array( $old['state'], array( Ledger::WAITING, Ledger::QUEUED, Ledger::FAILED ), true ) ) {
				return $name;
			}
			$from = array( Ledger::WAITING, Ledger::QUEUED, Ledger::FAILED, Ledger::CANCELLED );
			if ( $old['key'] !== $record['key'] ) {
				$from[] = Ledger::REJECTED;
				$from[] = Ledger::WITHDRAWN;
			}
			if ( ! Ledger::change( $name, $from, $record ) ) {
				return self::error( 'anh_social_taken', __( 'This post has already been published or decided.', 'autonewshost' ) );
			}
		}
		self::log( $record, 'social_submitted' );
		return $name;
	}

	/**
	 * A person releases the content they have seen.
	 *
	 * @param string $name       Record.
	 * @param string $digest     digest() of what was shown.
	 * @param string $actor_type Data\Log::REAL.
	 * @param int    $actor_id   User.
	 */
	public function release( string $name, string $digest, string $actor_type, int $actor_id ): bool {
		$old = Ledger::get( $name );
		if ( ! $old || self::digest( $old ) !== $digest || ! $this->stands( $old ) ) {
			return false;
		}
		$record = Ledger::change(
			$name,
			array( Ledger::WAITING ),
			array(
				'state'       => Ledger::QUEUED,
				'released_by' => $actor_id,
				'due'         => max( time(), (int) $old['not_before'] ),
			)
		);
		// Another content may have been submitted in between.
		if ( $record && self::digest( $record ) !== $digest ) {
			Ledger::change( $name, array( Ledger::QUEUED ), array( 'state' => Ledger::WAITING ) );
			return false;
		}
		if ( $record ) {
			self::log( $record, 'social_released', array(), $actor_type, $actor_id );
		}
		return (bool) $record;
	}

	/**
	 * A person says no to a post that has not gone out.
	 *
	 * @param string $name       Record.
	 * @param string $actor_type Who.
	 * @param int    $actor_id   Who.
	 */
	public function reject( string $name, string $actor_type, int $actor_id ): bool {
		$record = Ledger::change( $name, array( Ledger::WAITING, Ledger::QUEUED, Ledger::FAILED ), array( 'state' => Ledger::REJECTED ) );
		if ( $record ) {
			self::log( $record, 'social_rejected', array(), $actor_type, $actor_id );
		}
		return (bool) $record;
	}

	/**
	 * Sends a failed or unclear post again, on the order of a person.
	 *
	 * @param string $name       Record.
	 * @param string $actor_type Who.
	 * @param int    $actor_id   Who.
	 * @param bool   $unclear    Whether an unclear post may be sent again too.
	 */
	public function retry( string $name, string $actor_type, int $actor_id, bool $unclear = true ): bool {
		$old = Ledger::get( $name );
		if ( ! $old || ! $this->stands( $old ) ) {
			return false;
		}
		$from   = $unclear ? array( Ledger::FAILED, Ledger::UNKNOWN ) : array( Ledger::FAILED );
		$record = Ledger::change(
			$name,
			array_intersect( $from, array( $old['state'] ) ),
			array(
				// What may be online is repeated on the same account, where a double can be seen.
				'repeat'      => Ledger::UNKNOWN === $old['state'] ? Ledger::connection( $old ) : ( $old['repeat'] ?? '' ),
				'state'       => Ledger::QUEUED,
				'attempts'    => 0,
				'next_try'    => 0,
				'error'       => '',
				'due'         => time(),
				// The order to send again is a release of this content.
				'released_by' => $actor_id,
			)
		);
		if ( $record ) {
			self::log( $record, 'social_retry', array(), $actor_type, $actor_id );
		}
		return (bool) $record;
	}

	/**
	 * Deletes a published post at its channel.
	 *
	 * @param string $name       Record.
	 * @param string $actor_type Who.
	 * @param int    $actor_id   Who, 0 for the system.
	 * @return bool Whether it is gone.
	 */
	public function withdraw( string $name, string $actor_type = Log::VIRTUAL, int $actor_id = 0 ): bool {
		$record  = Ledger::get( $name );
		$states  = array( Ledger::PUBLISHED, Ledger::KEPT );
		$channel = $record ? Channels::get( (string) $record['channel'] ) : null;
		if ( ! $record || ! $channel || ! in_array( $record['state'], $states, true ) ) {
			return false;
		}
		$connection  = Repository::get( Ledger::connection( $record ) );
		$problem     = $connection ? Config::problem( $channel, $connection ) : __( 'The connection it was sent with has been removed.', 'autonewshost' );
		$credentials = Config::open( $channel, $connection ? $connection->settings : array(), $connection ? $connection->id : '' );
		try {
			$result = null === $problem ? $channel->delete( (string) $record['remote_id'], $credentials ) : Result::failed( $problem );
		} catch ( \Throwable $error ) {
			$result = Result::unknown( $error->getMessage() );
		}
		if ( $result->is_ok() ) {
			$new = Ledger::change(
				$name,
				$states,
				array(
					'state' => Ledger::WITHDRAWN,
					'error' => '',
				)
			);
			if ( $new ) {
				self::log( $new, 'social_withdrawn', array(), $actor_type, $actor_id );
			}
			return true;
		}
		$error = Result::UNSUPPORTED === $result->status
			? __( 'This channel cannot delete posts. Delete it by hand.', 'autonewshost' )
			: $credentials->scrub( $result->error );
		$fails = (int) ( $record['delete_attempts'] ?? 0 ) + 1;
		$keep  = Result::UNSUPPORTED === $result->status || ! $connection || $fails >= self::MAX_ATTEMPTS;
		$new   = Ledger::change(
			$name,
			$states,
			array(
				'state'           => $keep ? Ledger::KEPT : $record['state'],
				'error'           => $error,
				'delete_attempts' => $fails,
			)
		);
		if ( $new ) {
			self::log( $new, $keep ? 'social_kept' : 'social_delete_failed', array( 'error' => $error ), $actor_type, $actor_id );
		}
		return false;
	}

	/**
	 * Withdraws what must not stay online, drops what must not go out, then publishes what
	 * is due.
	 */
	public function run(): void {
		$due = array();
		foreach ( Ledger::in( array( Ledger::SENDING, Ledger::WAITING, Ledger::QUEUED, Ledger::FAILED, Ledger::UNKNOWN ), 0, 500 ) as $name => $record ) {
			if ( Ledger::SENDING === $record['state'] ) {
				if ( time() - (int) $record['at'] > self::STALE ) {
					$this->close( $name, Ledger::SENDING, Ledger::UNKNOWN, 'social_unknown' );
				}
			} elseif ( Ledger::UNKNOWN !== $record['state'] ) {
				if ( ! $this->stands( $record ) ) {
					$this->close( $name, (string) $record['state'], Ledger::CANCELLED, 'social_cancelled' );
				} elseif ( $this->is_due( $record ) ) {
					if ( time() - (int) $record['due'] > self::CATCH_UP_WINDOW ) {
						$this->close( $name, (string) $record['state'], Ledger::CANCELLED, 'social_cancelled' );
					} else {
						$due[ $name ] = (int) $record['due'];
					}
				}
			}
		}

		$cursor    = (int) get_option( self::CURSOR, 0 );
		$published = Ledger::in( array( Ledger::PUBLISHED ), $cursor, self::CHECKS );
		foreach ( $published as $name => $record ) {
			$cursor = $record['row'];
			if ( ! $this->stands( $record ) ) {
				$this->withdraw( $name );
			}
		}
		update_option( self::CURSOR, count( $published ) < self::CHECKS ? 0 : $cursor, false );

		asort( $due );
		$left = self::PER_RUN;
		foreach ( array_keys( $due ) as $name ) {
			if ( $left > 0 && $this->publish( (string) $name ) ) {
				--$left;
			}
		}
	}

	/**
	 * Publishes one released post if everything still allows it.
	 *
	 * @param string $name Record.
	 * @return bool Whether an attempt was made.
	 */
	public function publish( string $name ): bool {
		$record   = Ledger::get( $name );
		$channel  = $record ? Channels::get( (string) $record['channel'] ) : null;
		$newsroom = $record ? self::newsroom( (int) $record['episode_id'] ) : 0;
		if ( ! $record || ! $channel || ! $this->is_due( $record ) || ! Config::of( $channel->id(), $newsroom )['enabled']
			|| ! $this->stands( $record ) || ! self::page_ready( $record ) || ! self::disclosed( $record ) ) {
			return false;
		}
		// The level may have been made stricter since the post was queued.
		if ( empty( $record['released_by'] ) && ! self::goes_by_itself( $record ) ) {
			Ledger::change( $name, array( Ledger::QUEUED, Ledger::FAILED ), array( 'state' => Ledger::WAITING ) );
			return false;
		}
		$connection = self::connection( $record, $newsroom );
		$problem    = Config::problem( $channel, $connection );
		if ( null !== $problem ) {
			if ( ( $record['error'] ?? '' ) !== $problem ) {
				Ledger::change( $name, array( Ledger::QUEUED, Ledger::FAILED ), array( 'error' => $problem ) );
			}
			return false;
		}
		$file = '';
		$mime = '';
		if ( $record['attachment_id'] ) {
			$file = (string) get_attached_file( $record['attachment_id'] );
			$mime = (string) get_post_mime_type( $record['attachment_id'] );
			if ( ! self::belongs( (int) $record['attachment_id'], (int) $record['episode_id'] ) || ! is_file( $file ) ) {
				return false;
			}
		}
		// Takes the post: of parallel runs only one gets it.
		$record = Ledger::change(
			$name,
			array( Ledger::QUEUED, Ledger::FAILED ),
			array(
				'state'      => Ledger::SENDING,
				'attempts'   => (int) ( $record['attempts'] ?? 0 ) + 1,
				'connection' => $connection->id,
			)
		);
		if ( ! $record || ! self::disclosed( $record ) ) {
			return false;
		}

		$credentials = Config::open( $channel, $connection->settings, $connection->id );
		try {
			$result = $channel->publish(
				new Message(
					(string) $record['text'],
					(string) $record['title'],
					(string) $record['link'],
					$file,
					$mime,
					self::label( $record ),
					(int) $record['episode_id']
				),
				$credentials
			);
		} catch ( \Throwable $error ) {
			$result = Result::unknown( $error->getMessage() );
		}

		if ( $result->is_ok() && '' !== $result->remote_id ) {
			$change = array(
				'state'     => Ledger::PUBLISHED,
				'remote_id' => $credentials->scrub( $result->remote_id ),
				'url'       => esc_url_raw( $credentials->scrub( $result->url ), array( 'http', 'https' ) ),
				'error'     => '',
				'sent_at'   => time(),
			);
			$action = 'social_published';
		} else {
			$failed = Result::FAILED === $result->status || Result::UNSUPPORTED === $result->status;
			$change = array(
				'state'    => $failed ? Ledger::FAILED : Ledger::UNKNOWN,
				'error'    => $credentials->scrub( $result->error ),
				'next_try' => time() + max( $result->retry_after, 5 * MINUTE_IN_SECONDS * $record['attempts'] ),
			);
			$action = $failed ? 'social_failed' : 'social_unknown';
		}
		$done = Ledger::change( $name, array( Ledger::SENDING ), $change );
		self::log( $done ? $done : array_merge( $record, $change ), $action );
		return true;
	}

	/**
	 * Fingerprint of everything a release is about.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	public static function digest( array $record ): string {
		$fields = array( 'key', 'kind', 'text', 'title', 'link', 'attachment_id', 'not_before' );
		return hash( 'sha256', (string) wp_json_encode( array_map( static fn( string $f ) => $record[ $f ] ?? null, $fields ) ) );
	}

	/**
	 * First state of a new content.
	 *
	 * @param array<string,mixed> $record Content.
	 * @return array<string,mixed>
	 */
	private function start( array $record ): array {
		$auto = self::goes_by_itself( $record );
		return array(
			'state'           => $auto ? Ledger::QUEUED : Ledger::WAITING,
			'due'             => $auto ? max( time(), $record['not_before'] ) : 0,
			'released_by'     => 0,
			'attempts'        => 0,
			'next_try'        => 0,
			'delete_attempts' => 0,
			'connection'      => '',
			'repeat'          => '',
			'remote_id'       => '',
			'url'             => '',
			'error'           => '',
			'sent_at'         => 0,
			'at'              => time(),
		);
	}

	/**
	 * Newsroom of the show of an episode, 0 without a show.
	 *
	 * @param int $episode_id Episode.
	 */
	private static function newsroom( int $episode_id ): int {
		$row  = Episodes::get( $episode_id );
		$show = $row ? Template::get( $row['show_id'] ) : array();
		return (int) ( $show['newsroom_id'] ?? 0 );
	}

	/**
	 * The connection for the next attempt: the one that applies to the newsroom. A repeated post
	 * that may be online already goes through the one of the first attempt, as long as that still
	 * exists and may be used for the newsroom.
	 *
	 * @param array<string,mixed> $record   Record.
	 * @param int                 $newsroom Newsroom.
	 */
	private static function connection( array $record, int $newsroom ): ?Connection {
		$first = empty( $record['repeat'] ) ? null : Repository::get( (string) $record['repeat'] );
		return $first && Services::allows( $first, $newsroom ) ? $first : Config::connection( (string) $record['channel'], $newsroom );
	}

	/**
	 * Whether the level of the channel needs no release for this content.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	private static function goes_by_itself( array $record ): bool {
		$level = Config::of( (string) $record['channel'], self::newsroom( (int) $record['episode_id'] ) )['level'];
		return Config::AUTO === $level || ( Config::PERSON_APPROVED === $level && empty( $record['auto_approved'] ) );
	}

	/**
	 * Whether a released post may be tried now.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	private function is_due( array $record ): bool {
		if ( Ledger::FAILED === $record['state'] ) {
			return (int) $record['attempts'] < self::MAX_ATTEMPTS && (int) $record['next_try'] <= time() && (int) $record['due'] > 0;
		}
		return Ledger::QUEUED === $record['state'] && (int) $record['due'] <= time();
	}

	/**
	 * Whether the decision behind a post still holds: same approval, releasable, the show
	 * distributes to social media, its page (if it has one) is not taken back, and no story
	 * has been judged false.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	private function stands( array $record ): bool {
		$id  = (int) $record['episode_id'];
		$row = Episodes::get( $id );
		if ( ! $row || Status::APPROVED !== $row['status'] || State::key( $row['script_hash'], $row['approved_at'] ) !== $record['key'] ) {
			return false;
		}
		$episode = Episode::load( $id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		if ( ! $show || ! $episode->script || ! in_array( 'social', (array) $show['channels'], true ) ) {
			return false;
		}
		if ( $row['post_id'] && in_array( 'website', (array) $show['channels'], true ) ) {
			// A page that is not public yet is waited for; one taken back ends the post.
			$status = (string) get_post_status( $row['post_id'] );
			if ( 'publish' !== $status && ( Ledger::PUBLISHED === ( $record['state'] ?? '' ) || '' === $status || 'trash' === $status ) ) {
				return false;
			}
		}
		foreach ( $episode->script->segments as $segment ) {
			if ( 'story' !== $segment->type ) {
				continue;
			}
			foreach ( $this->source->claims( $segment->event_id ) as $claim ) {
				if ( 'falsch' === $claim->editorial_verdict ) {
					return false;
				}
			}
		}
		return ( new Engine( $this->source, $this->gateway ) )->is_releasable( $id );
	}

	/**
	 * A show with a page on the website waits until that page is public.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	private static function page_ready( array $record ): bool {
		$row  = Episodes::get( (int) $record['episode_id'] );
		$show = $row ? Template::get( $row['show_id'] ) : array();
		if ( ! $show ) {
			return false;
		}
		return ! in_array( 'website', (array) $show['channels'], true ) || ( $row['post_id'] && 'publish' === get_post_status( $row['post_id'] ) );
	}

	/**
	 * Ends a post without sending.
	 *
	 * @param string $name   Record.
	 * @param string $from   State it has.
	 * @param string $to     New state.
	 * @param string $action Log action.
	 */
	private function close( string $name, string $from, string $to, string $action ): void {
		$record = Ledger::change( $name, array( $from ), array( 'state' => $to ) );
		if ( $record ) {
			self::log( $record, $action );
		}
	}

	/**
	 * The disclosure of a record.
	 *
	 * @param array<string,mixed> $record Record.
	 * @return array<string,mixed>
	 */
	private static function label( array $record ): array {
		return Label::for(
			(string) $record['kind'],
			array(
				'language'      => (string) $record['language'],
				'auto_approved' => ! empty( $record['auto_approved'] ),
			)
		);
	}

	/**
	 * Whether the text carries the disclosure.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	private static function disclosed( array $record ): bool {
		try {
			Gate::assert(
				array(
					'disclosure'    => self::label( $record ),
					'auto_approved' => ! empty( $record['auto_approved'] ),
					'text'          => (string) $record['text'],
				)
			);
		} catch ( MissingDisclosure | \InvalidArgumentException $error ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether a file was stored for this episode, so no other file of the site can be sent.
	 *
	 * @param int $attachment Attachment.
	 * @param int $episode_id Episode.
	 */
	private static function belongs( int $attachment, int $episode_id ): bool {
		return 'attachment' === get_post_type( $attachment ) && (int) get_post_meta( $attachment, '_anh_episode_id', true ) === $episode_id;
	}

	/**
	 * Writes a step of a publication to the log.
	 *
	 * @param array<string,mixed> $record     Record.
	 * @param string              $action     Action.
	 * @param array<string,mixed> $details    Further data; never secrets.
	 * @param string              $actor_type Who.
	 * @param int                 $actor_id   Who.
	 */
	private static function log( array $record, string $action, array $details = array(), string $actor_type = Log::VIRTUAL, int $actor_id = 0 ): void {
		Log::add(
			'episode',
			(int) $record['episode_id'],
			$action,
			$actor_type,
			$actor_id,
			$details + array(
				'channel'    => $record['channel'],
				'part'       => $record['part'],
				'connection' => $record['connection'] ?? '',
				'remote_id'  => $record['remote_id'] ?? '',
				'url'        => $record['url'] ?? '',
				'error'      => $record['error'] ?? '',
			)
		);
	}

	/**
	 * An error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 */
	private static function error( string $code, string $message ): \WP_Error {
		return new \WP_Error( $code, $message );
	}
}
