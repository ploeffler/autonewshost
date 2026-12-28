<?php
/**
 * Button per post: makes the featured image now and shows why it was not made before.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

use Autonewshost\Newsdesk\Publish\Image\Badge;
use Autonewshost\Newsdesk\Data\Store;

/**
 * Row action "Create image" on the posts list, with the reasons and an override for soft blocks.
 */
final class ImageButton {

	public const ACTION = 'anh_nd_image_one';

	/**
	 * Adds the row action and the handler.
	 */
	public static function register(): void {
		add_filter( 'post_row_actions', array( self::class, 'row_action' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Row action on the posts list.
	 *
	 * @param array<string,string> $actions Actions.
	 * @param \WP_Post             $post    Post.
	 * @return array<string,string>
	 */
	public static function row_action( array $actions, $post ): array {
		if ( 'post' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) || ! (int) get_post_meta( $post->ID, '_anh_nd_event_id', true ) ) {
			return $actions;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&post=' . (int) $post->ID ), self::ACTION . '_' . (int) $post->ID );

		$actions['anh_nd_image'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Create image', 'autonewshost' ) . '</a>';
		return $actions;
	}

	/**
	 * Reasons why a post has no AI image now. Each reason says whether it may be overruled.
	 *
	 * @param int $post_id  Post.
	 * @param int $event_id Event.
	 * @return array<int,array{code:string,text:string,overridable:bool}>
	 */
	public static function blockers( int $post_id, int $event_id ): array {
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
		if ( ! Images::ai_ready() ) {
			$out[] = array(
				'code'        => 'limit',
				'text'        => __( 'The image connection has no key, is switched off or has reached its daily limit.', 'autonewshost' ),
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

	/**
	 * Runs the button, or shows the reasons first.
	 */
	public static function handle(): void {
		$id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
		check_admin_referer( self::ACTION . '_' . $id );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'autonewshost' ) );
		}
		$event    = (int) get_post_meta( $id, '_anh_nd_event_id', true );
		$override = isset( $_GET['override'] ) && '1' === $_GET['override']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$confirm  = isset( $_GET['confirm'] ) && '1' === $_GET['confirm']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$reasons  = self::blockers( $id, $event );
		if ( ! $confirm && $reasons ) {
			self::explain( $id, $event, $reasons );
			return;
		}
		Images::ensure( $id, $event, $override, true, $override );
		wp_safe_redirect( add_query_arg( 'anh_nd_image', (int) (bool) get_post_thumbnail_id( $id ), get_edit_post_link( $id, 'raw' ) ?: admin_url( 'edit.php' ) ) );
		exit;
	}

	/**
	 * Shows the reasons as a list, with an override for the soft ones.
	 *
	 * @param int                                                   $id      Post.
	 * @param array<int,array{code:string,text:string,overridable:bool}> $reasons Reasons.
	 */
	private static function explain( int $id, int $event_id, array $reasons ): void {
		$base = array(
			'action'   => self::ACTION,
			'post'     => $id,
			'_wpnonce' => wp_create_nonce( self::ACTION . '_' . $id ),
			'confirm'  => 1,
		);
		$can  = array_filter( $reasons, static fn( array $r ): bool => $r['overridable'] );
		echo '<div class="wrap"><h1>' . esc_html__( 'Create image', 'autonewshost' ) . '</h1>';
		echo '<details open><summary>' . esc_html__( 'Why there is no AI image yet', 'autonewshost' ) . '</summary><ul>';
		foreach ( $reasons as $r ) {
			echo '<li>' . esc_html( $r['text'] ) . ( $r['overridable'] ? ' <em>(' . esc_html__( 'can be overruled', 'autonewshost' ) . ')</em>' : '' ) . '</li>';
		}
		echo '</ul></details>';
		$route = $event_id ? Images::route( $id, $event_id ) : null;
		if ( $route ) {
			echo '<p>' . esc_html( sprintf( /* translators: %s: stage name or default image */ __( 'Next run would take: %s', 'autonewshost' ), $route['plan'] ) ) . '</p>';
		}
		$decision = Images::decision( $id );
		if ( $decision ) {
			$names = Images::stage_names();
			echo '<h2>' . esc_html__( 'Last run', 'autonewshost' ) . '</h2><table class="widefat striped"><tbody>';
			foreach ( Images::decision_table( $decision ) as $stage => $status ) {
				echo '<tr><td>' . esc_html( (string) ( $names[ $stage ] ?? $stage ) ) . '</td><td>' . esc_html( $status ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( ! empty( $decision['prompt'] ) ) {
				echo '<details><summary>' . esc_html__( 'AI prompt', 'autonewshost' ) . '</summary><pre style="white-space:pre-wrap">' . esc_html( (string) $decision['prompt'] ) . '</pre></details>';
			}
		}
		echo '<p>';
		echo '<a class="button button-primary" href="' . esc_url( admin_url( 'admin-post.php?' . http_build_query( $base ) ) ) . '">' . esc_html__( 'Try without overruling', 'autonewshost' ) . '</a> ';
		if ( $can ) {
			echo '<a class="button" href="' . esc_url( admin_url( 'admin-post.php?' . http_build_query( $base + array( 'override' => 1 ) ) ) ) . '">' . esc_html__( 'Overrule the soft reasons and try', 'autonewshost' ) . '</a>';
		}
		echo '</p></div>';
		exit;
	}
}
