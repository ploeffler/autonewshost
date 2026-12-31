<?php
/**
 * Release of a finished clip by a person, and what visitors may see of it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * A release is for one version of the video in one post. It holds only while the story is what
 * it was when the video was ordered. Nothing is copied: the file stays in the closed folder and
 * is handed out after asking again every time, so a correction takes it off the website at once.
 * The rights are checked by the caller.
 */
final class Release {

	/**
	 * Post meta: newsrooms that have released a clip into this post, one entry each.
	 */
	public const META = '_anh_clip';

	/**
	 * Name of one version of the video, as shown to the person who releases it.
	 *
	 * @param string $folder Folder of the files.
	 */
	public static function version( string $folder ): string {
		return '' === $folder ? '' : md5( $folder );
	}

	/**
	 * The post of a story: the newest one that no follow-up has replaced, 0 without one.
	 *
	 * @param int $event Story.
	 */
	public static function post_of( int $event ): int {
		$posts = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'numberposts' => 5,
				'orderby'     => 'ID',
				'order'       => 'DESC',
				'fields'      => 'ids',
				'meta_key'    => '_anh_nd_event_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $event, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $posts as $post ) {
			if ( ! get_post_meta( $post, '_anh_nd_next_post', true ) ) {
				return (int) $post;
			}
		}
		return 0;
	}

	/**
	 * Releases the video the person has seen into the post of the story, and queues it for the
	 * ticked channels.
	 *
	 * @param Actor    $actor    A person.
	 * @param int      $newsroom Newsroom.
	 * @param int      $event    Story.
	 * @param string   $version  version() of the video that was shown.
	 * @param string[] $channels Ids of Outlets::available().
	 * @return true|\WP_Error
	 */
	public static function release( Actor $actor, int $newsroom, int $event, string $version, array $channels ) {
		if ( $actor->is_virtual() ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'Only a person can release a clip.', 'autonewshost' ) );
		}
		$source = Provider::get();
		$story  = Gate::story( $source, $newsroom, $event );
		$record = Record::get( $newsroom, $event );
		$media  = $record['media'] ?? array();
		if ( ! $story || ! $media || Record::busy( $record ) || '' === Files::file( (string) $media['folder'], Files::VIDEO ) ) {
			return self::conflict( __( 'There is no finished clip to release.', 'autonewshost' ) );
		}
		if ( self::version( $media['folder'] ) !== $version ) {
			return self::conflict( __( 'There is a new version of the clip. Look at it before you release it.', 'autonewshost' ) );
		}
		if ( 'held' === $story->status || 'held' === $story->rating || ( new Text( $source ) )->basis( $story ) !== $media['basis'] ) {
			return self::conflict( __( 'The story has changed since the clip was made. Make a new clip.', 'autonewshost' ) );
		}
		$post = self::post_of( $event );
		if ( ! $post ) {
			return self::conflict( __( 'This story has no post yet. The clip goes into the post.', 'autonewshost' ) );
		}
		$channels  = array_values( array_unique( array_map( 'sanitize_key', array_filter( $channels, 'is_string' ) ) ) );
		$available = Outlets::available( $newsroom );
		foreach ( $channels as $channel ) {
			if ( ! isset( $available[ $channel ] ) ) {
				return NewsroomGuard::invalid( array( __( 'This channel is not set up for the newsroom.', 'autonewshost' ) ) );
			}
			$refused = Outlets::refusal( $newsroom, $event, $channel, $media['folder'] );
			if ( '' !== $refused ) {
				return self::conflict( $refused );
			}
		}
		self::unlink( $newsroom, $event, $record );
		Record::update(
			$newsroom,
			$event,
			array(
				'release' => array(
					'folder' => $media['folder'],
					'post'   => $post,
					'at'     => time(),
					'user'   => $actor->user_id,
				),
			)
		);
		add_post_meta( $post, self::META, $newsroom . ':' . $event );
		foreach ( $channels as $channel ) {
			Outlets::queue( $newsroom, $event, $channel, $post );
		}
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'clip_released', array( 'event_id' => $event, 'post_id' => $post, 'channels' => $channels ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		if ( $channels ) {
			Module::send_soon();
		}
		return true;
	}

	/**
	 * Takes a clip out of the post and off the channels.
	 *
	 * @param Actor $actor    A person.
	 * @param int   $newsroom Newsroom.
	 * @param int   $event    Story.
	 * @return true|\WP_Error
	 */
	public static function withdraw( Actor $actor, int $newsroom, int $event ) {
		$record = Record::get( $newsroom, $event );
		if ( empty( $record['release'] ) && ! Outlets::online( $newsroom, $event ) ) {
			return self::conflict( __( 'This clip is not published.', 'autonewshost' ) );
		}
		self::unlink( $newsroom, $event, $record );
		Record::update( $newsroom, $event, array( 'release' => array() ) );
		Outlets::recall( $newsroom, $event );
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'clip_withdrawn', array( 'event_id' => $event ) );
		Module::send_soon();
		return true;
	}

	/**
	 * Whether the release of a clip still holds: the same video, and the story unchanged.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 */
	public static function stands( int $newsroom, int $event ): bool {
		$record  = Record::get( $newsroom, $event );
		$release = $record['release'] ?? array();
		$actions = Actions::create();
		return $release && $actions && Repository::find( $newsroom )
			&& ( $record['media']['folder'] ?? '' ) === $release['folder']
			&& ! $actions->outdated( $newsroom, $event );
	}

	/**
	 * A file visitors may get: released, current, and in a public post. Empty otherwise.
	 *
	 * @param int    $newsroom Newsroom.
	 * @param int    $event    Story.
	 * @param string $file     Files::VIDEO or SUBTITLES.
	 */
	public static function public_file( int $newsroom, int $event, string $file ): string {
		if ( ! self::stands( $newsroom, $event ) ) {
			return '';
		}
		$post = get_post( (int) Record::get( $newsroom, $event )['release']['post'] );
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return '';
		}
		return Actions::file( $newsroom, $event, $file );
	}

	/**
	 * Address for visitors.
	 *
	 * @param int    $newsroom Newsroom.
	 * @param int    $event    Story.
	 * @param string $end      video or untertitel.
	 */
	public static function url( int $newsroom, int $event, string $end = 'video' ): string {
		return rest_url( "autonewshost/v1/meldungsclip/$newsroom/$event/$end" );
	}

	/**
	 * Filter `the_content`: the released clips of a post, below its text. The AI disclosure is
	 * part of the output and cannot be switched off.
	 *
	 * @param mixed $content Content.
	 * @return mixed
	 */
	public static function on_content( $content ) {
		if ( ! is_string( $content ) || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() || post_password_required() ) {
			return $content;
		}
		$post = (int) get_the_ID();
		foreach ( array_unique( get_post_meta( $post, self::META, false ) ) as $entry ) {
			list( $newsroom, $event ) = array_map( 'intval', explode( ':', $entry . ':0' ) );
			$record                   = Record::get( $newsroom, $event );
			if ( (int) ( $record['release']['post'] ?? 0 ) === $post && '' !== self::public_file( $newsroom, $event, Files::VIDEO ) ) {
				$content .= self::figure( $newsroom, $event, $record );
			}
		}
		return $content;
	}

	/**
	 * The player with disclosure and sources.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $record   Record.
	 */
	private static function figure( int $newsroom, int $event, array $record ): string {
		$portrait = Settings::PORTRAIT === $record['format'];
		$label    = Label::for( $portrait ? Label::KIND_REEL : Label::KIND_EPISODE, array( 'language' => $record['language'] ) );
		$sources  = array();
		foreach ( (array) $record['sources'] as $source ) {
			$name      = '' !== (string) $source['publisher'] ? $source['publisher'] : (string) wp_parse_url( $source['url'], PHP_URL_HOST );
			$sources[] = '<a href="' . esc_url( $source['url'] ) . '" rel="noopener">' . esc_html( $name ) . '</a>';
		}
		return '<figure class="anh-meldungsclip">'
			. '<video controls playsinline preload="metadata" style="width:100%;height:auto;max-width:' . ( $portrait ? '360px' : '100%' ) . ';aspect-ratio:' . ( $portrait ? '9/16' : '16/9' ) . ';background:#000" aria-label="' . esc_attr( $record['title'] ) . '" src="' . esc_url( self::url( $newsroom, $event ) ) . '"></video>'
			. '<figcaption>' . esc_html( $label['description'] )
			. ( $sources ? ' ' . esc_html__( 'Sources:', 'autonewshost' ) . ' ' . implode( ', ', array_unique( $sources ) ) : '' )
			. '</figcaption></figure>';
	}

	/**
	 * Removes the mark at the post of an earlier release.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $record   Record.
	 */
	private static function unlink( int $newsroom, int $event, array $record ): void {
		$post = (int) ( $record['release']['post'] ?? 0 );
		if ( $post ) {
			delete_post_meta( $post, self::META, $newsroom . ':' . $event );
		}
	}

	/**
	 * Error answered with 409.
	 *
	 * @param string $message Message.
	 */
	private static function conflict( string $message ): \WP_Error {
		return new \WP_Error( Desk::CONFLICT, $message );
	}
}
