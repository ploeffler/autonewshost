<?php
/**
 * The featured image of the post of a story: why there is none yet, and a new try. The posts
 * list and the workspace share it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Lang\Target;
use Autonewshost\Newsdesk\Publish\Image\Badge;
use Autonewshost\Newsdesk\Publish\Image\ElevenLabs;

defined( 'ABSPATH' ) || exit;

/**
 * The caller has checked the right to do so.
 */
final class StoryImage {

	private const LOCK_FOR = 10 * MINUTE_IN_SECONDS;

	/**
	 * Whether a post has an image of its own, one that no run replaces.
	 *
	 * @param int $post_id Post.
	 */
	public static function has_own( int $post_id ): bool {
		$image = (int) get_post_thumbnail_id( $post_id );
		return $image > 0 && ! Images::is_default( $image );
	}

	/**
	 * What a person needs to know before a new try. Connections and limits are not named.
	 *
	 * @param int $post_id  Post.
	 * @param int $event_id Event.
	 * @return array{next:string,reasons:array<int,array{text:string,overridable:bool}>,create:bool,overrule:bool}
	 *         `next`: name of the image a run would take, empty if it would find none; `create` and
	 *         `overrule`: whether a try makes sense without and with overruling the softer reasons.
	 */
	public static function state( int $post_id, int $event_id ): array {
		return Images::with_newsrooms( $event_id, static fn(): array => self::state_of( $post_id, $event_id ) );
	}

	/**
	 * The work of state(), with the picture choice of the newsrooms in place.
	 *
	 * @param int $post_id  Post.
	 * @param int $event_id Event.
	 * @return array{next:string,reasons:array<int,array{text:string,overridable:bool}>,create:bool,overrule:bool}
	 */
	private static function state_of( int $post_id, int $event_id ): array {
		$state = array(
			'next'     => '',
			'reasons'  => array(),
			'create'   => false,
			'overrule' => false,
		);
		if ( self::has_own( $post_id ) ) {
			return $state;
		}
		if ( 'list' !== Images::mode() ) {
			$state['reasons'][] = array(
				'text'        => 'none' === Images::mode() ? __( 'Featured images are switched off on this website.', 'autonewshost' ) : __( 'This website uses the default image for every post.', 'autonewshost' ),
				'overridable' => false,
			);
			return $state;
		}
		$reasons = self::reasons( $post_id, $event_id );
		$soft    = array_filter( array_column( $reasons, 'overridable' ) );
		$plan    = Images::route( $post_id, $event_id )['plan'] ?? '';
		if ( in_array( $plan, Images::stage_keys(), true ) ) {
			$state['next'] = Images::stage_names()[ $plan ];
		}
		if ( 'ai' === $plan ) {
			$c      = ImageService::ready();
			$points = $c && ElevenLabs::id() === $c->driver ? ElevenLabs::known_price( $c ) : null;
			if ( null !== $points ) {
				/* translators: 1: name of the image, 2: credits. */
				$state['next'] = sprintf( __( '%1$s (%2$s credits, included in your ElevenLabs plan if enough are left)', 'autonewshost' ), $state['next'], number_format_i18n( $points ) );
			}
		}
		$state['create']   = '' !== $state['next'] && ! in_array( 'retry', array_column( $reasons, 'code' ), true );
		$state['overrule'] = $soft && ( '' !== $state['next'] || count( $soft ) === count( $reasons ) );
		foreach ( $reasons as $reason ) {
			$state['reasons'][] = array(
				'text'        => 'limit' === $reason['code'] ? __( 'AI images are not possible at the moment.', 'autonewshost' ) : $reason['text'],
				'overridable' => $reason['overridable'],
			);
		}
		return $state;
	}

	/**
	 * Tries to find or make an image now.
	 *
	 * @param int  $post_id  Post.
	 * @param int  $event_id Event.
	 * @param bool $overrule Overrule the softer reasons.
	 * @return string Empty after a try, else why there was none.
	 */
	public static function create( int $post_id, int $event_id, bool $overrule ): string {
		if ( self::has_own( $post_id ) ) {
			return __( 'This post has an image already.', 'autonewshost' );
		}
		if ( 'list' !== Images::mode() ) {
			return __( 'The settings of this website allow no other image.', 'autonewshost' );
		}
		if ( ! $overrule && in_array( 'retry', array_column( self::reasons( $post_id, $event_id ), 'code' ), true ) ) {
			return __( 'Tried less than 12 hours ago.', 'autonewshost' );
		}
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		$lock    = 'anh_nd_image_' . $post_id;
		$started = (int) get_post_meta( $post_id, '_anh_nd_image_started', true );
		$working = $started > (int) get_post_meta( $post_id, '_anh_nd_image_tried', true ) && time() - $started < self::LOCK_FOR;
		if ( $working || ! \WP_Upgrader::create_lock( $lock, self::LOCK_FOR ) ) {
			return __( 'An image for this post is being made right now.', 'autonewshost' );
		}
		try {
			// The pause between tries was looked at above. Caption and alt text are in the language of the site.
			Target::run( static fn() => Images::ensure( $post_id, $event_id, true, true, $overrule ) );
		} finally {
			\WP_Upgrader::release_lock( $lock );
		}
		return '';
	}

	/**
	 * Reasons why a post has no AI image now. Each reason says whether it may be overruled.
	 *
	 * @param int $post_id  Post.
	 * @param int $event_id Event.
	 * @return array<int,array{code:string,text:string,overridable:bool}>
	 */
	public static function reasons( int $post_id, int $event_id ): array {
		return Images::with_newsrooms( $event_id, static fn(): array => self::reasons_of( $post_id, $event_id ) );
	}

	/**
	 * The work of reasons(), with the picture choice of the newsrooms in place.
	 *
	 * @param int $post_id  Post.
	 * @param int $event_id Event.
	 * @return array<int,array{code:string,text:string,overridable:bool}>
	 */
	private static function reasons_of( int $post_id, int $event_id ): array {
		$event   = Store::event( $event_id );
		$details = $event ? ( Store::check_details( array( (int) $event->check_id ) )[ (int) $event->check_id ] ?? array() ) : array();
		$title   = (string) get_the_title( $post_id );
		$neutral = Images::neutral_scene( $details, $title );
		$scene   = $neutral['scene'];
		$sens    = (string) ( $details['image_sensitivity'] ?? 'none' );
		$out     = array();
		if ( preg_match( Images::TOPIC_BLOCK, $title ) ) {
			$out[] = array(
				'code'        => 'sensitive',
				'text'        => __( 'Violence, victims or the dead: no AI image.', 'autonewshost' ),
				'overridable' => false,
			);
		}
		if ( '' === $scene && Images::person_topic( $title ) ) {
			// Minors and missing persons get a neutral place picture only; without a known place there is nothing to show.
			$out[] = array(
				'code'        => 'person',
				'text'        => __( 'Minors or missing persons without a known place: only a place picture is allowed, and there is no place.', 'autonewshost' ),
				'overridable' => false,
			);
		} elseif ( '' === $scene ) {
			$out[] = array(
				'code'        => 'no_scene',
				'text'        => __( 'No picture type and no known place: no scene possible.', 'autonewshost' ),
				'overridable' => false,
			);
		} elseif ( ! Images::topic_suitable( $title, $scene, ! empty( $details['image_ok'] ), $sens, (string) ( $details['image_kind'] ?? '' ), $neutral['place'] ) ) {
			$out[] = array(
				'code'        => 'topic',
				'text'        => __( 'Topic filter: the model said no, or the scene names people.', 'autonewshost' ),
				'overridable' => Images::overridable( $title, $scene, $sens ),
			);
		}
		$tried = (int) get_post_meta( $post_id, '_anh_nd_image_tried', true );
		if ( $tried && time() - $tried < 12 * HOUR_IN_SECONDS ) {
			$out[] = array(
				'code'        => 'retry',
				'text'        => __( 'Tried less than 12 hours ago.', 'autonewshost' ),
				'overridable' => true,
			);
		}
		if ( 'unclear' === ( ImageOrders::get( $post_id )['state'] ?? '' ) || 'pending' === ( ImageOrders::get( $post_id )['state'] ?? '' ) ) {
			$out[] = array(
				'code'        => 'order',
				'text'        => __( 'An image was ordered for this post already; it is not ordered again.', 'autonewshost' ),
				'overridable' => false,
			);
		}
		$blocker = ImageService::blocker();
		if ( null !== $blocker ) {
			$out[] = array(
				'code'        => 'limit',
				'text'        => $blocker,
				'overridable' => false,
			);
		}
		if ( ! Badge::available() ) {
			$out[] = array(
				'code'        => 'badge',
				'text'        => __( 'The server cannot draw the AI mark (GD functions missing).', 'autonewshost' ),
				'overridable' => false,
			);
		}
		return $out;
	}
}
