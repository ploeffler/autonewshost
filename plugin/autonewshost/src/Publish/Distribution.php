<?php
/**
 * Where an episode has been sent, on all channels.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Publish;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Publish\Telegram\Actions as TelegramActions;
use Autonewshost\Publish\Telegram\Ledger as TelegramLedger;
use Autonewshost\Show\Template;
use Autonewshost\Social\Core\Actions as SocialActions;
use Autonewshost\Social\Core\Channels;
use Autonewshost\Social\Core\Ledger as SocialLedger;
use Autonewshost\Social\Core\Publisher;

defined( 'ABSPATH' ) || exit;

/**
 * The Telegram message and the social posts of one episode as one list. Rights are checked by
 * the actions of the channels; whoever calls of() checks them before.
 */
final class Distribution {

	public const TELEGRAM = 'telegram';

	/**
	 * Messages and posts of an episode.
	 *
	 * @param int $episode_id Episode.
	 * @return array<int,array<string,mixed>> id, channel, state, state_label, error, url, at, text, digest,
	 *                                        unclear (it may have arrived) and actions.
	 */
	public static function of( int $episode_id ): array {
		$telegram = self::telegram( $episode_id );
		$list     = $telegram ? array( $telegram ) : array();
		$labels   = SocialLedger::labels();
		foreach ( SocialLedger::of_episode( $episode_id ) as $name => $record ) {
			$channel = Channels::get( (string) $record['channel'] );
			$list[]  = array(
				'id'          => $name,
				'channel'     => ( $channel ? $channel->label() : (string) $record['channel'] ) . ( empty( $record['part'] ) ? '' : ' · ' . $record['part'] ),
				'state'       => (string) $record['state'],
				'state_label' => $labels[ $record['state'] ] ?? (string) $record['state'],
				'error'       => (string) ( $record['error'] ?? '' ),
				'url'         => (string) ( $record['url'] ?? '' ),
				'at'          => (int) ( $record['at'] ?? 0 ),
				'text'        => trim( $record['text'] . "\n" . $record['link'] ),
				'digest'      => Publisher::digest( $record ),
				'unclear'     => SocialLedger::UNKNOWN === $record['state'],
				'actions'     => SocialLedger::actions( (string) $record['state'] ),
			);
		}
		return $list;
	}

	/**
	 * Does something with one entry of the list.
	 *
	 * @param Actor               $actor      Who acts.
	 * @param int                 $episode_id Episode.
	 * @param array<string,mixed> $input      id, action (retry, release, reject, withdraw), digest for a
	 *                                        release, confirmed (true) to repeat what may have arrived.
	 * @return true|\WP_Error
	 */
	public static function act( Actor $actor, int $episode_id, array $input ) {
		$id        = sanitize_text_field( NewsroomGuard::text( $input['id'] ?? '' ) );
		$action    = sanitize_key( NewsroomGuard::text( $input['action'] ?? '' ) );
		$confirmed = filter_var( $input['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN );
		if ( self::TELEGRAM === $id && 'retry' === $action ) {
			return TelegramActions::retry( $actor, $episode_id, $confirmed );
		}
		if ( ! isset( SocialLedger::of_episode( $episode_id )[ $id ] ) || ! in_array( $action, array( 'retry', 'release', 'reject', 'withdraw' ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Unknown action.', 'autonewshost' ) ) );
		}
		return SocialActions::decide( $actor, $action, $id, sanitize_text_field( NewsroomGuard::text( $input['digest'] ?? '' ) ), null, $confirmed );
	}

	/**
	 * The Telegram message of an episode; null if there is none and none is to come.
	 *
	 * @param int $episode_id Episode.
	 * @return array<string,mixed>|null
	 */
	private static function telegram( int $episode_id ): ?array {
		$row    = Episodes::get( $episode_id );
		$show   = $row ? Template::get( $row['show_id'] ) : array();
		$record = TelegramLedger::get( $episode_id );
		if ( ! $record && ( ! $show || Status::APPROVED !== $row['status'] || ! in_array( 'telegram', (array) $show['channels'], true ) ) ) {
			return null;
		}
		$state   = (string) ( $record['state'] ?? '' );
		$error   = (string) ( $record['error'] ?? '' );
		$label   = TelegramLedger::labels()[ $state ] ?? $state;
		$problem = null;
		if ( $show && in_array( $state, array( '', TelegramLedger::QUEUED, TelegramLedger::FAILED, TelegramLedger::UNKNOWN ), true ) ) {
			$problem = TelegramActions::route( $row, $show, $record )->problem();
		}
		if ( in_array( $state, array( '', TelegramLedger::QUEUED ), true ) ) {
			$label = $problem ?? TelegramLedger::labels()[ TelegramLedger::QUEUED ];
		} elseif ( null !== $problem ) {
			$error = trim( $error . ' ' . $problem ); // Why it cannot be sent again.
		}
		return array(
			'id'          => self::TELEGRAM,
			'channel'     => __( 'Telegram', 'autonewshost' ),
			'state'       => TelegramLedger::QUEUED === $state ? '' : $state,
			'state_label' => $label,
			'error'       => $error,
			'url'         => in_array( $state, array( TelegramLedger::SENT, TelegramLedger::KEPT ), true )
				? self::message_url( (string) $record['chat'], (int) ( $record['message_id'] ?? 0 ) ) : '',
			'at'          => (int) ( $record['at'] ?? 0 ),
			'text'        => '',
			'digest'      => '',
			'unclear'     => TelegramLedger::UNKNOWN === $state,
			'actions'     => null === TelegramActions::refusal( $episode_id ) ? array( 'retry' ) : array(),
		);
	}

	/**
	 * Address of a message; empty for private chats, which have none.
	 *
	 * @param string $chat    Channel name with @ or numeric id.
	 * @param int    $message Message id.
	 */
	private static function message_url( string $chat, int $message ): string {
		if ( ! $message ) {
			return '';
		}
		if ( preg_match( '/^@(\w+)$/', $chat, $m ) ) {
			return "https://t.me/{$m[1]}/$message";
		}
		// Supergroups and channels; the link opens for their members.
		return preg_match( '/^-100(\d+)$/', $chat, $m ) ? "https://t.me/c/{$m[1]}/$message" : '';
	}
}
