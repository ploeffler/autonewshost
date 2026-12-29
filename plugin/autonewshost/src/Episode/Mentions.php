<?php
/**
 * Which episodes a news post was in.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

use Autonewshost\Newsdesk\Frontend\BlocksyPanel;

defined( 'ABSPATH' ) || exit;

/**
 * Every news post gets one meta entry for each public episode with its story, for as long as
 * that episode is public. The note at the post is off until somebody switches it on.
 */
final class Mentions {

	/**
	 * Meta of a news post: an episode post. uninstall.php removes it.
	 */
	public const META = '_anh_episode_post';

	/**
	 * Option: whether single posts show the note.
	 */
	public const SHOW = 'anh_episode_note';

	/**
	 * Option: the last older episode that has been linked, or "done".
	 */
	private const CURSOR = 'anh_mentions_cursor';

	private const DONE  = 'done';
	private const BATCH = 20;

	/**
	 * Most episodes named at one post.
	 */
	private const SHOWN = 3;

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		// After PublishGuard, which may take the publication back.
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 105, 3 );
		add_action( 'before_delete_post', array( self::class, 'on_delete' ) );
		add_filter( 'the_content', array( self::class, 'filter_content' ), 21 );
		add_action( 'customize_register', array( self::class, 'customize' ) );
	}

	/**
	 * Action `transition_post_status`.
	 *
	 * @param string   $status New status.
	 * @param string   $old    Old status.
	 * @param \WP_Post $post   Post.
	 */
	public static function on_transition( $status, $old, $post ): void {
		if ( PostType::NAME !== $post->post_type ) {
			return;
		}
		if ( 'publish' === $status && 'publish' === get_post_status( $post->ID ) ) {
			self::add( $post->ID );
		} elseif ( 'publish' === $old || 'publish' === $status ) {
			self::remove( $post->ID );
		}
	}

	/**
	 * Action `before_delete_post`.
	 *
	 * @param int $post_id Post.
	 */
	public static function on_delete( $post_id ): void {
		if ( PostType::NAME === get_post_type( $post_id ) ) {
			self::remove( (int) $post_id );
		}
	}

	/**
	 * Links the episodes from before this feature, a few at a time.
	 */
	public static function backfill(): void {
		$cursor = get_option( self::CURSOR, '0' );
		if ( self::DONE === $cursor ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- continues after an id, which WP_Query cannot.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND ID > %d ORDER BY ID LIMIT %d",
				PostType::NAME,
				(int) $cursor,
				self::BATCH
			)
		);
		foreach ( $ids as $id ) {
			self::add( (int) $id );
		}
		update_option( self::CURSOR, count( $ids ) < self::BATCH ? self::DONE : (string) end( $ids ), false );
	}

	/**
	 * Where a news post can be seen in an episode.
	 *
	 * @param int $post_id News post.
	 * @return array<int,array{post_id:int,time:int,start:float|null}> Newest first.
	 */
	public static function of( int $post_id ): array {
		$found = array();
		foreach ( array_unique( array_map( 'intval', get_post_meta( $post_id, self::META, false ) ) ) as $episode_post ) {
			$record = Playlist::record( $episode_post );
			foreach ( $record['stories'] ?? array() as $story ) {
				if ( (int) $story['post_id'] === $post_id ) {
					$found[] = array(
						'post_id' => $episode_post,
						'time'    => Playlist::time( $episode_post, (int) $record['episode_id'] ),
						'start'   => $story['start'],
					);
					break;
				}
			}
		}
		usort( $found, static fn( array $a, array $b ): int => $b['time'] <=> $a['time'] );
		return $found;
	}

	/**
	 * A link to the place of a story in an episode.
	 *
	 * @param int        $episode_post Episode post.
	 * @param int        $time         When the episode was on.
	 * @param float|null $start        Second in which the story begins, null if not known.
	 */
	public static function link( int $episode_post, int $time, ?float $start ): string {
		$today = wp_date( 'Ymd', $time ) === wp_date( 'Ymd' );
		$text  = $today
			/* translators: %s: time of day. */
			? sprintf( __( 'In the show at %s', 'autonewshost' ), wp_date( get_option( 'time_format' ), $time ) )
			/* translators: 1: date, 2: time of day. */
			: sprintf( __( 'In the show of %1$s at %2$s', 'autonewshost' ), wp_date( get_option( 'date_format' ), $time ), wp_date( get_option( 'time_format' ), $time ) );
		$url = (string) get_permalink( $episode_post ) . ( null === $start ? '' : '#anh-t=' . (int) $start );
		return '<a class="anh-jump" data-anh-key="e' . $episode_post . '" data-anh-start="' . esc_attr( (string) $start ) . '" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}

	/**
	 * Filter `the_content`: the note at a single post, if it is switched on.
	 *
	 * @param string $content Content.
	 */
	public static function filter_content( $content ): string {
		$id = (int) get_the_ID();
		if ( ! get_option( self::SHOW ) || ! $id || ! is_singular() || get_queried_object_id() !== $id
			|| PostType::NAME === get_post_type( $id ) || doing_filter( 'get_the_excerpt' ) || post_password_required( $id ) ) {
			return (string) $content;
		}
		$links = array_map( static fn( array $m ): string => self::link( $m['post_id'], $m['time'], $m['start'] ), array_slice( self::of( $id ), 0, self::SHOWN ) );
		if ( ! $links ) {
			return (string) $content;
		}
		wp_enqueue_style( Blocks::STYLE );
		return '<p class="anh-in-show">' . implode( ' ', $links ) . '</p>' . $content;
	}

	/**
	 * Customizer: the switch, next to the other choices of Autonewshost.
	 *
	 * @param \WP_Customize_Manager $customizer Customizer.
	 */
	public static function customize( $customizer ): void {
		BlocksyPanel::register( $customizer );
		$customizer->add_section(
			'anh_shows',
			array(
				'title'    => __( 'Shows', 'autonewshost' ),
				'panel'    => BlocksyPanel::PANEL,
				'priority' => 30,
			)
		);
		$customizer->add_setting(
			self::SHOW,
			array(
				'type'              => 'option',
				'default'           => '',
				'sanitize_callback' => static fn( $value ): string => $value ? '1' : '',
			)
		);
		$customizer->add_control(
			self::SHOW,
			array(
				'type'        => 'checkbox',
				'section'     => 'anh_shows',
				'label'       => __( 'Show at posts in which show they were', 'autonewshost' ),
				'description' => __( 'The note links to the place in the episode.', 'autonewshost' ),
			)
		);
	}

	/**
	 * Links the news posts of an episode to it.
	 *
	 * @param int $episode_post Episode post.
	 */
	private static function add( int $episode_post ): void {
		foreach ( Record::get( $episode_post )['stories'] ?? array() as $story ) {
			$id = (int) $story['post_id'];
			if ( $id && get_post( $id ) && ! in_array( (string) $episode_post, get_post_meta( $id, self::META, false ), true ) ) {
				add_post_meta( $id, self::META, (string) $episode_post );
			}
		}
	}

	/**
	 * Removes every link to an episode.
	 *
	 * @param int $episode_post Episode post.
	 */
	private static function remove( int $episode_post ): void {
		delete_metadata( 'post', 0, self::META, (string) $episode_post, true );
	}
}
