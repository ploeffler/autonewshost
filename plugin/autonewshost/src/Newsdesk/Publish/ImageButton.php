<?php
/**
 * Button per post: makes the featured image now and shows why it was not made before.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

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
		$reasons  = StoryImage::reasons( $id, $event );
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
