<?php
/**
 * Admin page of the reels.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\NewsroomNotice;
use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Status;
use Autonewshost\Approval\Store;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * The stories of the approved episodes, each with its short video or a button to make it.
 */
final class Page {

	public const SLUG = 'anh-reels';

	private const EPISODES = 20;

	/**
	 * Address of the page.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Asks for a reel; needs the right to manage media in the newsroom of the show.
	 *
	 * @param Actor  $actor      Who acts.
	 * @param Runner $runner     Runner.
	 * @param int    $episode_id Episode.
	 * @param int    $event_id   Story.
	 * @return int|\WP_Error Job id.
	 */
	public static function request( Actor $actor, Runner $runner, int $episode_id, int $event_id ): int|\WP_Error {
		$episode = Episode::load( $episode_id );
		$show    = $episode ? Template::get( $episode->show_id ) : array();
		$denied  = $show ? NewsroomGuard::deny( $actor, Capabilities::MANAGE_MEDIA, (int) $show['newsroom_id'] ) : null;
		if ( ! $show || $denied ) {
			return $denied ? $denied : new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You are not allowed to do this.', 'autonewshost' ) );
		}
		$result = $runner->request( $episode_id, $event_id );
		if ( ! is_wp_error( $result ) ) {
			NewsroomGuard::log( $actor, 'episode', $episode_id, 'reel_requested', array( 'event_id' => $event_id ) );
			Module::schedule();
		}
		return $result;
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor ) {
			return;
		}
		$notice = NewsroomNotice::take();
		echo '<div class="wrap"><h1>' . esc_html__( 'Reels', 'autonewshost' ) . '</h1>';
		foreach ( (array) ( $notice['errors'] ?? array() ) as $error ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $error ) );
		}
		echo '<p>' . esc_html__( 'A reel is an upright video of 15 to 60 seconds about one story of an approved episode, with subtitles and the AI disclosure in the picture.', 'autonewshost' ) . '</p>';

		$shows  = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		$source = Provider::get();
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Story', 'autonewshost' ), __( 'Show', 'autonewshost' ), __( 'Reel', 'autonewshost' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $source ? Store::recent( $shows, self::EPISODES ) : array() as $id ) {
			$episode = Episode::load( $id );
			$show    = $episode ? Template::get( $episode->show_id ) : array();
			if ( ! $show || ! $episode->script || Status::APPROVED !== $episode->status || ! NewsroomGuard::sees( $actor, (int) $show['newsroom_id'] ) ) {
				continue;
			}
			$may = Matrix::allowed( $actor, Capabilities::MANAGE_MEDIA, (int) $show['newsroom_id'] );
			foreach ( $episode->script->segments as $segment ) {
				if ( 'story' !== $segment->type ) {
					continue;
				}
				$title = $source->event( $segment->event_id )?->heading() ?? '#' . $segment->event_id;
				echo '<tr><td>' . esc_html( $title ) . '</td><td>' . esc_html( $show['title'] ) . '</td><td>';
				self::cell( $id, $segment->event_id, $may );
				echo '</td></tr>';
			}
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Video, state or button of one reel.
	 *
	 * @param int  $episode_id Episode.
	 * @param int  $event_id   Story.
	 * @param bool $may        Whether the actor may ask for it.
	 */
	private static function cell( int $episode_id, int $event_id, bool $may ): void {
		$media = Reels::media( $episode_id, $event_id );
		if ( $media ) {
			printf( '<a href="%s">%s</a>', esc_url( (string) wp_get_attachment_url( $media['attachment_id'] ) ), esc_html__( 'Video', 'autonewshost' ) );
			return;
		}
		$state  = Reels::state( $episode_id, $event_id );
		$status = (string) ( $state['status'] ?? '' );
		if ( in_array( $status, array( 'queued', 'running' ), true ) ) {
			echo esc_html__( 'Being made', 'autonewshost' );
			if ( '' !== (string) ( $state['error'] ?? '' ) ) {
				echo '<p class="description">' . esc_html( (string) $state['error'] ) . '</p>';
			}
			return;
		}
		if ( 'failed' === $status ) {
			echo '<p>' . esc_html__( 'Failed:', 'autonewshost' ) . ' ' . esc_html( (string) $state['error'] ) . '</p>';
		}
		if ( ! $may ) {
			return;
		}
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( Module::ACTION ) );
		printf( '<input type="hidden" name="episode" value="%d"><input type="hidden" name="event" value="%d">', (int) $episode_id, (int) $event_id );
		wp_nonce_field( Module::ACTION . '_' . $episode_id . '_' . $event_id );
		printf( '<button type="submit" class="button">%s</button></form>', esc_html__( 'Make reel', 'autonewshost' ) );
	}
}
