<?php
/**
 * REST routes for invitations to a newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Einladung\Acceptance;
use Autonewshost\Einladung\Invitation;
use Autonewshost\Einladung\Invitations;
use Autonewshost\Einladung\Mail;
use Autonewshost\Einladung\Store;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Two groups: routes() for those who invite, with a right as everywhere, and OPEN for the invited
 * person, who has no account yet. There the secret of the link is the proof. It is sent in the
 * body, so that it is not in the log of the server once more.
 */
final class Einladungen extends Controller {

	/**
	 * Routes without a login: path => method of this class. All are POST.
	 */
	public const OPEN = array(
		'/einladung/ansehen'  => 'look',
		'/einladung/code'     => 'send_code',
		'/einladung/annehmen' => 'accept',
	);

	/**
	 * HTTP status by error code of Acceptance; everything else is a mistake in the input (400).
	 */
	private const STATUS = array(
		Acceptance::UNKNOWN => 404,
		Acceptance::OVER    => 410,
		Acceptance::CODE    => 403,
		Acceptance::LOGIN   => 401,
		Acceptance::ACCOUNT => 403,
		Acceptance::MAIL    => 503,
		Acceptance::LIMITED => 429,
	);

	/**
	 * Routes that need a right.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$all = '/redaktion/(?P<id>\d+)/einladungen';
		$one = $all . '/(?P<invitation>\d+)';
		return array(
			array( 'GET', $all, Capabilities::MANAGE_NEWSROOMS, 'index' ),
			array( 'POST', $all, Capabilities::MANAGE_NEWSROOMS, 'invite' ),
			array( 'POST', $one . '/senden', Capabilities::MANAGE_NEWSROOMS, 'resend' ),
			array( 'DELETE', $one, Capabilities::MANAGE_NEWSROOMS, 'withdraw' ),
		);
	}

	/**
	 * Registers both groups.
	 */
	public static function register_routes(): void {
		parent::register_routes();
		foreach ( self::OPEN as $path => $callback ) {
			register_rest_route(
				self::BASE,
				$path,
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true', // The secret of the link is checked in Acceptance.
					'callback'            => static fn( \WP_REST_Request $request ) => self::speak( self::input( $request ), static fn( array $input ) => self::open_answer( self::$callback( $input ) ) ),
				)
			);
		}
	}

	/**
	 * Invitations that wait or have expired, and what the person may choose for a new one.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = self::id( $request );
		if ( ! isset( NewsroomGuard::newsrooms()[ $newsroom ] ) ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$refusal = Invitations::refusal( $actor, $newsroom, array() );
		if ( '' !== $refusal ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, $refusal );
		}
		return array(
			'invitations'    => array_map( static fn( Invitation $one ): array => self::row( $actor, $one ), Store::pending( $newsroom ) ),
			'roles'          => Invitations::roles( $actor, $newsroom ),
			'languages'      => Mail::languages(),
			'message_length' => Invitations::MESSAGE_LENGTH,
			'days'           => Store::DAYS,
		);
	}

	/**
	 * Invites somebody: `email`, `role`, optional `message` and `language`.
	 *
	 * @param Actor            $actor   Who invites.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_REST_Response|\WP_Error
	 */
	public static function invite( Actor $actor, \WP_REST_Request $request ) {
		return self::sent( $actor, Invitations::invite( $actor, self::id( $request ), self::input( $request ) ) );
	}

	/**
	 * Sends an invitation again with new links.
	 *
	 * @param Actor            $actor   Who sends.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_REST_Response|\WP_Error As from invite().
	 */
	public static function resend( Actor $actor, \WP_REST_Request $request ) {
		return self::sent( $actor, Invitations::resend( $actor, self::id( $request ), self::id( $request, 'invitation' ) ) );
	}

	/**
	 * Withdraws an invitation.
	 *
	 * @param Actor            $actor   Who withdraws.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from index().
	 */
	public static function withdraw( Actor $actor, \WP_REST_Request $request ) {
		$done = Invitations::withdraw( $actor, self::id( $request ), self::id( $request, 'invitation' ) );
		return is_wp_error( $done ) ? $done : self::index( $actor, $request );
	}

	/**
	 * What the invitation says: `secret`, for the copied link also `code`.
	 *
	 * @param array<string,mixed> $input Body.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function look( array $input ) {
		return Acceptance::look( NewsroomGuard::text( $input['secret'] ?? '' ), NewsroomGuard::text( $input['code'] ?? '' ) );
	}

	/**
	 * Sends a code to the invited address: `secret` of the copied link.
	 *
	 * @param array<string,mixed> $input Body.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function send_code( array $input ) {
		return Acceptance::send_code( NewsroomGuard::text( $input['secret'] ?? '' ) );
	}

	/**
	 * Accepts: `secret`, for the copied link `code`, for a new account `login` and `password`.
	 *
	 * @param array<string,mixed> $input Body.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function accept( array $input ) {
		return Acceptance::accept( NewsroomGuard::text( $input['secret'] ?? '' ), $input );
	}

	/**
	 * Answers in the language of the page that asks: `language`, else in that of the website.
	 *
	 * @param array<string,mixed> $input  Body.
	 * @param callable            $answer Takes the body.
	 */
	private static function speak( array $input, callable $answer ): \WP_REST_Response {
		$language = NewsroomGuard::text( $input['language'] ?? '' );
		return in_array( $language, Mail::languages(), true )
			? Mail::in( $language, static fn(): \WP_REST_Response => $answer( $input ) )
			: $answer( $input );
	}

	/**
	 * Answer to somebody without a login, never kept in a cache.
	 *
	 * @param array<string,mixed>|\WP_Error $result Result of Acceptance.
	 */
	private static function open_answer( $result ): \WP_REST_Response {
		$response = is_wp_error( $result ) ? self::refused( $result ) : new \WP_REST_Response( $result );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Error as WordPress sends it. `data` has `errors`, all mistakes in the input, `params`, those
	 * that belong to a field, and `state` for an invitation that has ended.
	 *
	 * @param \WP_Error $error Error.
	 */
	private static function refused( \WP_Error $error ): \WP_REST_Response {
		$status = self::STATUS[ $error->get_error_code() ] ?? 400;
		$more   = $error->get_error_data();
		$data   = array( 'status' => $status );
		if ( is_array( $more ) ) {
			$data['errors'] = array_values( $more );
			$data['params'] = (object) array_filter( $more, 'is_string', ARRAY_FILTER_USE_KEY );
		} elseif ( is_string( $more ) ) {
			$data['state'] = $more;
		}
		return new \WP_REST_Response(
			array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
				'data'    => $data,
			),
			$status
		);
	}

	/**
	 * Answer after a mail. `link` is the link to copy; nobody can read it again.
	 *
	 * @param Actor                         $actor  Who sent it.
	 * @param array<string,mixed>|\WP_Error $result Result of Invitations.
	 * @return array<string,mixed>|\WP_REST_Response|\WP_Error
	 */
	private static function sent( Actor $actor, $result ) {
		if ( is_wp_error( $result ) && NewsroomGuard::INVALID === $result->get_error_code() ) {
			return self::refused( $result );
		}
		return is_wp_error( $result ) ? $result : array(
			'invitation' => self::row( $actor, $result['invitation'] ),
			'link'       => $result['link'],
			'mailed'     => $result['mailed'],
			'message'    => $result['mailed']
				? __( 'The invitation is on its way.', 'autonewshost' )
				: __( 'The mail could not be sent. The invitation is stored: send it again later.', 'autonewshost' ),
		);
	}

	/**
	 * One invitation for the list.
	 *
	 * @param Actor      $actor      Who asks.
	 * @param Invitation $invitation Invitation.
	 * @return array<string,mixed>
	 */
	private static function row( Actor $actor, Invitation $invitation ): array {
		$inviter = get_userdata( $invitation->inviter );
		return array(
			'id'         => $invitation->id,
			'email'      => $invitation->email,
			'role'       => $invitation->role,
			'role_name'  => Mail::role( $invitation->role ),
			'message'    => $invitation->message,
			'language'   => $invitation->language,
			'inviter'    => $inviter ? (string) $inviter->display_name : '',
			'sent'       => $invitation->sent,
			'expires'    => $invitation->end,
			'expired'    => Invitation::EXPIRED === $invitation->state,
			'mailed'     => $invitation->mailed,
			'can_change' => '' === Invitations::refusal( $actor, $invitation->newsroom, array( $invitation->role ) ),
		);
	}
}
