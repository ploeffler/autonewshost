<?php
/**
 * Wires the avatars into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Approval\Status;
use Autonewshost\Data\Episodes;
use Autonewshost\Data\Jobs;
use Autonewshost\Data\Schema;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Queue;
use Autonewshost\Render\Core\Ways;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Sandbox\Editor;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar fields of render jobs, the renderer for external services and its admin page.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		// After Staff\Module has chosen the speaker.
		add_filter( 'anh_render_presenter', array( Looks::class, 'presenter' ), 20, 3 );
		add_filter( 'anh_render_co_presenters', array( Looks::class, 'co_presenters' ) );
		add_filter( 'anh_openhands_request', array( Looks::class, 'openhands' ) );
		add_action( 'update_post_meta', array( Looks::class, 'pin' ), 10, 3 );
		add_filter( 'anh_renderers', array( self::class, 'renderers' ) );
		add_filter( 'anh_renderer_order', array( self::class, 'order' ), 10, 2 );
		add_action( 'anh_episode_rendered', array( self::class, 'finish' ) );
		add_action( 'anh_episode_render_failed', array( self::class, 'failed' ) );
		add_action( 'anh_episode_unapproved', array( self::class, 'discarded' ) );
		add_action( 'anh_render_run', array( Remake::class, 'run' ) );
		add_filter( 'anh_redaktion_areas', array( Clips::class, 'add_area' ) );
		add_action( 'add_option_' . Config::OPTION, array( self::class, 'wake' ), 10, 0 );
		add_action( 'update_option_' . Config::OPTION, array( self::class, 'wake' ), 10, 0 );
		add_action( 'admin_post_' . Page::SERVICE, array( Page::class, 'handle' ) );
	}

	/**
	 * Whether the avatar service can be used: it is set up, and its videos can be put together
	 * here or, without FFmpeg on this server, in a sandbox. A used up limit or an outage does not count. While it is so, nobody has to mark
	 * the mouth of a person.
	 */
	public static function ready(): bool {
		if ( '' !== Config::missing() ) {
			return false;
		}
		$host = new Host();
		return Config::driver() instanceof SoundDriver ? Editor::usable( $host ) : $host->features()['video'];
	}

	/**
	 * Filter `anh_renderers`. A renderer that is not set up is not added at all, so that it
	 * never keeps a job waiting after all others have failed.
	 *
	 * @param mixed $renderers Renderers so far.
	 * @return array<int,mixed>
	 */
	public static function renderers( $renderers ): array {
		$renderers = is_array( $renderers ) ? $renderers : array();
		if ( self::ready() ) {
			$renderers[] = Config::driver() instanceof SoundDriver ? new TalkRenderer() : new AvatarRenderer();
		}
		return $renderers;
	}

	/**
	 * Filter `anh_renderer_order`: a set up avatar service comes first for videos, unless the
	 * newsroom or show put it somewhere itself.
	 *
	 * @param mixed $order Ids.
	 * @param mixed $show  Show.
	 * @return mixed
	 */
	public static function order( $order, $show = array() ) {
		if ( '' !== Config::missing() || Ways::chosen( (array) $show ) || Availability::AUDIO === apply_filters( 'anh_render_format', Availability::VIDEO, $show ) ) {
			return $order;
		}
		return array_merge( array( AvatarRenderer::ID ), (array) $order );
	}

	/**
	 * The clips of a finished episode are not needed any more, unless one has a substitute.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function finish( $episode_id ): void {
		Production::finish( (int) $episode_id );
	}

	/**
	 * Nobody could make the episode.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function failed( $episode_id ): void {
		Production::failed( (int) $episode_id );
	}

	/**
	 * The settings have changed: episodes that wait for something in them try again in the next run.
	 */
	public static function wake(): void {
		global $wpdb;
		$jobs = Schema::table( 'jobs' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$jobs} SET available_at = %d WHERE type = %s AND status = %s AND available_at > %d AND error LIKE %s",
				time(),
				Queue::JOB,
				Jobs::QUEUED,
				time(),
				$wpdb->esc_like( Missing::WAITS ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * A deleted episode takes its clips with it. One that was only withdrawn may be approved
	 * again and then uses them.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function discarded( $episode_id ): void {
		if ( Status::DISCARDED === ( Episodes::get( (int) $episode_id )['status'] ?? '' ) ) {
			try {
				( new AvatarRenderer() )->cancel( (string) ( Production::read( (int) $episode_id )['remote'] ?? '' ) );
			} catch ( \Throwable $error ) {
				unset( $error ); // The service may be gone; the files go all the same.
			}
			Production::forget( (int) $episode_id );
		}
	}
}
