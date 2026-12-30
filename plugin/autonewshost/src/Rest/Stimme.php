<?php
/**
 * REST routes for the voice of a presenter at the avatar service.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\Library;
use Autonewshost\Fal\Module as Area;
use Autonewshost\Fal\Shelf\People;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Fal\Shelf\Statement;
use Autonewshost\Fal\Shelf\Voice;
use Autonewshost\Fal\SoundOrders;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Expressive;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\PersonVoice;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Everybody in the newsroom sees who speaks. The voice causes costs, so changing it needs the
 * right to manage settings, and what comes from the fal account is for administrators only.
 */
final class Stimme extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$voice = '/redaktion/mitarbeiter/(?P<id>\d+)/stimme';
		return array(
			array( 'GET', $voice, Capabilities::VIEW, 'show' ),
			array( 'POST', $voice, Capabilities::MANAGE_SETTINGS, 'save' ),
			array( 'POST', $voice . '/ablage', Capabilities::MANAGE_SETTINGS, 'decide' ),
			array( 'POST', $voice . '/einwilligung', Capabilities::MANAGE_STAFF, 'consent' ),
			array( 'GET', $voice . '/auftraege', Capabilities::MANAGE_SETTINGS, 'orders' ),
		);
	}

	/**
	 * Voice, who speaks, choices, and the state at fal. Without an avatar service that speaks, and
	 * for people who are no presenters, only `available`, which is false then.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::VIEW );
		return is_wp_error( $member ) ? $member : self::data( $actor, $member );
	}

	/**
	 * Stores voice, speed, pitch, emotion and prefer; what is left out stays.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from show().
	 */
	public static function save( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::MANAGE_SETTINGS );
		$saved  = is_wp_error( $member ) ? $member : PersonVoice::save( $actor, $member->id, self::switches( self::input( $request ), array( 'prefer' ) ) );
		return is_wp_error( $saved ) ? $saved : self::data( $actor, $member );
	}

	/**
	 * Compares the voice with fal soon, takes it over from there or settles a difference; fields as
	 * in Voice::decide().
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from show().
	 */
	public static function decide( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::MANAGE_SETTINGS );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		// The avatar service belongs to all newsrooms, so the right is needed for all of them too.
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null );
		$input  = self::input( $request );
		if ( ! $denied && in_array( $input['action'] ?? '', array( Voice::TAKE, People::THEIRS ), true ) && ! current_user_can( Area::CAPABILITY ) ) {
			$denied = self::forbidden();
		}
		return $denied ?? Voice::decide( $actor, $member, $input ) ?? self::data( $actor, $member );
	}

	/**
	 * Whether a real person agrees to the use of their voice and its transfer to fal: `consent`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from show().
	 */
	public static function consent( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::MANAGE_STAFF );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		if ( Statement::REAL !== Statement::of( $member->id )['kind'] ) {
			return NewsroomGuard::invalid( array( __( 'Only a real person can agree. Say first that this person is real.', 'autonewshost' ) ) );
		}
		$consent = self::switches( self::input( $request ) + array( 'consent' => false ), array( 'consent' ) )['consent'];
		Statement::save_voice( $actor, $member->id, $consent );
		NewsroomGuard::log( $actor, 'staff', $member->id, 'person_voice_statement', array( 'consent' => $consent ) );
		return self::data( $actor, $member );
	}

	/**
	 * One page of the sounds ordered with the fal account. Query: cursor. Nothing of it is stored.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function orders( Actor $actor, \WP_REST_Request $request ) {
		$member = self::member( $actor, $request, Capabilities::MANAGE_SETTINGS );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		if ( ! current_user_can( Area::CAPABILITY ) ) {
			return self::forbidden();
		}
		$c = self::account();
		if ( ! $c ) {
			return new \WP_Error( self::UNAVAILABLE, __( 'There is no fal connection with a key that is switched on.', 'autonewshost' ) );
		}
		try {
			return SoundOrders::page( $c, $member->id, self::filter( $request, 'cursor' ) );
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( self::UNAVAILABLE, $e->getMessage() );
		}
	}

	/**
	 * The person named in the path, if the actor holds a right in their newsroom.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @param string           $cap     Capability.
	 * @return StaffMember|\WP_Error
	 */
	private static function member( Actor $actor, \WP_REST_Request $request, string $cap ) {
		$member = Repository::member( self::id( $request ) );
		return $member ? NewsroomGuard::deny( $actor, $cap, $member->newsroom_id ) ?? $member : self::missing();
	}

	/**
	 * The fal account whose orders are shown: the one people are kept in, else the first one.
	 */
	private static function account(): ?Connection {
		return Shelf::connection() ?? Library::connection();
	}

	/**
	 * What the page of a person shows.
	 *
	 * @param Actor       $actor  Who asks.
	 * @param StaffMember $member Member.
	 * @return array<string,mixed>
	 */
	private static function data( Actor $actor, StaffMember $member ): array {
		$driver = Config::driver();
		if ( Roles::PRESENTER !== $member->role || ! $driver instanceof SoundDriver ) {
			return array( 'available' => false );
		}
		$process = new Process();
		$server  = PersonVoice::server_speaks( new Host( $process ), $process );
		$edit    = null === ( NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, null ) ?? NewsroomGuard::deny( $actor, Capabilities::MANAGE_SETTINGS, $member->newsroom_id ) );
		$admin   = $edit && current_user_can( Area::CAPABILITY );
		return PersonVoice::of( $member->id ) + array(
			'available' => true,
			// Whether videos of the service are made at all at the moment.
			'active'    => '' === Config::missing(),
			'server'    => $server,
			'service'   => $driver->label(),
			'speaker'   => PersonVoice::speaker( $member->id, $driver, $server ),
			'voices'    => $driver->speech()['voices'],
			'limits'    => $driver instanceof Expressive ? $driver->voice_limits() : null,
			'usd'       => (float) Config::all()['usd_per_1000'],
			'shelf'     => Voice::data( $member ),
			'can'       => array(
				'edit'    => $edit,
				'take'    => $admin,
				'choose'  => $admin && $driver instanceof FalDriver && null !== self::account(),
				'consent' => null === NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $member->newsroom_id ),
			),
		);
	}
}
