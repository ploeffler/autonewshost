<?php
/**
 * HTML of episodes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Episode;

use Autonewshost\I18n\Language;
use Autonewshost\Staff\Speaker;

defined( 'ABSPATH' ) || exit;

/**
 * Player, chapters, disclosure, transcript and sources. Works without JavaScript; nothing is
 * loaded from other servers.
 */
final class View {

	/**
	 * The player of a record. An episode that is only a text (Record::is_text()) shows its words
	 * in the place of the media.
	 *
	 * @param array<string,mixed> $record  Result of Record::get().
	 * @param int                 $post_id Episode post, for the poster.
	 * @param array<string,mixed> $options Keys id (of the element) and contents (the stories with
	 *                                     links to their posts instead of the chapters).
	 */
	public static function player( array $record, int $post_id = 0, array $options = array() ): string {
		$text = Record::is_text( $record );
		$url  = $text ? '' : (string) wp_get_attachment_url( (int) $record['media']['attachment_id'] );
		if ( '' === $url && ! $text ) {
			return '';
		}
		$label = Record::disclosure( $record );
		$id    = (string) ( $options['id'] ?? 'anh-episode-' . (int) $record['episode_id'] );
		wp_enqueue_style( Blocks::STYLE );
		wp_enqueue_script( Blocks::SCRIPT );

		$html  = '<div class="anh-episode" id="' . esc_attr( $id ) . '">';
		$html .= '<p class="anh-disclosure"><strong>' . esc_html( $label['overlay'] ) . '</strong> ' . esc_html( $label['description'] ) . '</p>';
		$turns = self::turns( $record );
		$html .= $text ? '<div class="anh-text">' . self::transcript( $record, $turns ) . '</div>' : self::media( $record, $post_id, $url, $turns );

		$chapters = '';
		$sources  = '';
		$contents = ! empty( $options['contents'] );
		$videos   = (array) ( $record['videos'] ?? array() );
		foreach ( (array) $record['stories'] as $story ) {
			while ( $videos && null !== $story['start'] && $videos[0]['start'] < $story['start'] ) {
				$chapters .= self::video_chapter( array_shift( $videos ), $id, $url );
			}
			$linked   = $contents ? self::public_post( (int) $story['post_id'] ) : 0;
			$post_url = $linked ? (string) get_permalink( $linked ) : '';
			if ( null !== $story['start'] || $contents ) {
				$chapters .= '<li>' . self::chapter( $story, $id, $url );
				if ( '' !== $post_url ) {
					$chapters .= ' <a class="anh-story-link" href="' . esc_url( $post_url ) . '">' . esc_html__( 'Read the post', 'autonewshost' )
						. '<span class="screen-reader-text">: ' . esc_html( $story['title'] ) . '</span></a>';
				}
				$chapters .= '</li>';
			}
			$sources .= self::story( $story );
		}
		foreach ( (array) ( $record['partners'] ?? array() ) as $partner ) {
			$sources .= self::partner( $partner );
		}
		foreach ( $videos as $video ) {
			$chapters .= self::video_chapter( $video, $id, $url );
		}
		if ( '' !== $chapters ) {
			$heading = $contents ? __( 'In this show', 'autonewshost' ) : __( 'Chapters', 'autonewshost' );
			$html   .= '<nav class="anh-chapters" aria-label="' . esc_attr( $heading ) . '"><h2>' . esc_html( $heading ) . '</h2><ol>' . $chapters . '</ol></nav>';
		}
		$transcript = $text ? '' : self::transcript( $record, $turns );
		if ( '' !== $transcript ) {
			$html .= '<details class="anh-transcript"><summary>' . esc_html__( 'Transcript', 'autonewshost' ) . '</summary>' . $transcript . '</details>';
		}
		if ( '' !== $sources ) {
			// On the page "Shows" the playlist follows, so the long list is folded up.
			$html .= $contents
				? '<details class="anh-sources"><summary>' . esc_html__( 'Sources', 'autonewshost' ) . '</summary><ol>' . $sources . '</ol></details>'
				: '<section class="anh-sources"><h2>' . esc_html__( 'Sources', 'autonewshost' ) . '</h2><ol>' . $sources . '</ol></section>';
		}
		/**
		 * Filters the HTML of the player.
		 *
		 * @param string              $html    Escaped HTML.
		 * @param array<string,mixed> $record  Result of Record::get().
		 * @param int                 $post_id Episode post, 0 if unknown.
		 */
		return (string) apply_filters( 'anh_episode_player', $html . '</div>', $record, $post_id );
	}

	/**
	 * The media element with its subtitles and a link to the file.
	 *
	 * @param array<string,mixed>                             $record  Record.
	 * @param int                                             $post_id Episode post, for the poster.
	 * @param string                                          $url     Media file.
	 * @param array<int,array{name:string,start:float|null}> $turns   Result of turns().
	 */
	private static function media( array $record, int $post_id, string $url, array $turns ): string {
		$video = str_starts_with( (string) $record['media']['mime'], 'video/' );
		$tag   = $video ? 'video' : 'audio';
		$html  = '<' . $tag . ' class="anh-media" controls preload="metadata"' . ( $video ? ' playsinline poster="' . esc_url( PreviewImage::url( $post_id ) ) . '"' : '' )
			. ' aria-label="' . esc_attr__( 'Episode player', 'autonewshost' ) . '">';
		$html .= '<source src="' . esc_url( $url ) . '" type="' . esc_attr( (string) $record['media']['mime'] ) . '">';
		// The words of a reel are part of its picture.
		$reel  = 'reel' === ( $record['kind'] ?? '' );
		$track = self::track_url( (int) ( $record['media']['subtitles_id'] ?? 0 ), $turns );
		if ( '' !== $track ) {
			$html .= '<track kind="captions"' . ( $reel ? '' : ' default' ) . ' srclang="' . esc_attr( Language::of( (string) ( $record['language'] ?? '' ) ) ) . '" label="' . esc_attr__( 'Subtitles', 'autonewshost' ) . '" src="' . $track . '">';
		}
		$html .= '</' . $tag . '>';
		return $html . '<p class="anh-media-link"><a href="' . esc_url( $url ) . '">'
			. esc_html( $video ? __( 'Open the video file', 'autonewshost' ) : __( 'Open the audio file', 'autonewshost' ) ) . '</a></p>';
	}

	/**
	 * What is said, in paragraphs.
	 *
	 * @param array<string,mixed>                             $record Record.
	 * @param array<int,array{name:string,start:float|null}> $turns  Result of turns().
	 */
	private static function transcript( array $record, array $turns ): string {
		$transcript = trim( (string) ( $record['transcript'] ?? '' ) );
		$html       = '';
		$videos     = (array) ( $record['videos'] ?? array() );
		foreach ( '' === $transcript ? array() : preg_split( '/\n{2,}/', $transcript ) as $i => $paragraph ) {
			while ( $videos && $videos[0]['after'] <= $i ) {
				$html .= self::video_text( array_shift( $videos ) );
			}
			$name  = isset( $turns[ $i ] ) ? '<strong>' . esc_html( $turns[ $i ]['name'] ) . ':</strong> ' : '';
			$html .= '<p>' . $name . esc_html( $paragraph ) . '</p>';
		}
		return $html . implode( '', array_map( array( self::class, 'video_text' ), $videos ) );
	}

	/**
	 * An own video in the transcript: title, source and what is said in it.
	 *
	 * @param array<string,mixed> $video Video of a record.
	 */
	private static function video_text( array $video ): string {
		return '<p class="anh-own-video"><strong>' . esc_html( $video['title'] ) . '</strong> (' . esc_html( $video['label'] ) . ')' . ( '' === $video['text'] ? '' : '<br>' . esc_html( $video['text'] ) ) . '</p>';
	}

	/**
	 * An own video among the chapters.
	 *
	 * @param array<string,mixed> $video Video of a record.
	 * @param string              $id    Id of the player.
	 * @param string              $url   Media file.
	 */
	private static function video_chapter( array $video, string $id, string $url ): string {
		return '<li class="anh-own-video">' . self::chapter( $video, $id, $url ) . ' <span class="anh-own-video-source">' . esc_html( $video['label'] ) . '</span></li>';
	}

	/**
	 * The title of a story, as a link to its place if that is known.
	 *
	 * @param array<string,mixed> $story Story of a record.
	 * @param string              $id    Id of the player.
	 * @param string              $url   Media file.
	 */
	private static function chapter( array $story, string $id, string $url ): string {
		if ( null === $story['start'] ) {
			return '<span class="anh-story-title">' . esc_html( $story['title'] ) . '</span>';
		}
		return '<a class="anh-chapter" data-anh-player="' . esc_attr( $id ) . '" data-anh-start="' . esc_attr( (string) $story['start'] ) . '" href="'
			. esc_url( $url . '#t=' . (int) $story['start'] ) . '"><span class="anh-time">' . esc_html( self::time( (float) $story['start'] ) ) . '</span> '
			. esc_html( $story['title'] ) . '</a>';
	}

	/**
	 * A post, if everybody may read it.
	 *
	 * @param int $post_id Post.
	 * @return int The post, or 0.
	 */
	public static function public_post( int $post_id ): int {
		$post = $post_id ? get_post( $post_id ) : null;
		return $post && 'publish' === $post->post_status && '' === $post->post_password ? $post->ID : 0;
	}

	/**
	 * What visitors see of an episode post: the player, or a note if the approval is gone.
	 *
	 * @param int $post_id Post.
	 */
	public static function episode( int $post_id ): string {
		$record = Record::get( $post_id );
		if ( ! $record ) {
			return '';
		}
		if ( ! Record::is_current( $record ) ) {
			return '<p class="anh-unavailable">' . esc_html__( 'This episode is currently not available.', 'autonewshost' ) . '</p>';
		}
		return self::player( $record, $post_id );
	}

	/**
	 * Filter `the_content`: the text of an episode post always starts with its player.
	 *
	 * @param string $content Content.
	 */
	public static function filter_content( $content ): string {
		$post = get_post();
		if ( ! $post || PostType::NAME !== $post->post_type || post_password_required( $post ) ) {
			return (string) $content;
		}
		return self::episode( $post->ID ) . $content;
	}

	/**
	 * Filter `get_the_excerpt`: teasers of episodes keep the disclosure.
	 *
	 * @param string        $excerpt Excerpt.
	 * @param \WP_Post|null $post    Post.
	 */
	public static function filter_excerpt( $excerpt, $post = null ): string {
		$post = get_post( $post );
		if ( ! $post || PostType::NAME !== $post->post_type ) {
			return (string) $excerpt;
		}
		$record = Record::get( $post->ID );
		if ( ! $record ) {
			return (string) $excerpt;
		}
		$short = Record::disclosure( $record )['short'];
		return str_contains( (string) $excerpt, $short ) ? (string) $excerpt : trim( $excerpt . ' ' . $short );
	}

	/**
	 * List of published episodes, newest first.
	 *
	 * @param int $limit Most episodes.
	 * @param int $show  Show, 0 for all.
	 */
	public static function archive( int $limit = 10, int $show = 0 ): string {
		$query = array(
			'post_type'        => PostType::NAME,
			'post_status'      => 'publish',
			'numberposts'      => max( 1, min( 100, $limit ) ),
			// So that Polylang and WPML show the episodes of the current language.
			'suppress_filters' => false,
		);
		if ( $show ) {
			$query['meta_key']   = '_anh_show_id'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$query['meta_value'] = $show; // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$items = '';
		foreach ( get_posts( $query ) as $post ) {
			$record = Record::get( $post->ID );
			if ( ! Record::is_current( $record ) ) {
				continue;
			}
			$items .= '<li><a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a> '
				. '<time datetime="' . esc_attr( (string) get_the_date( 'c', $post ) ) . '">' . esc_html( (string) get_the_date( '', $post ) ) . '</time>'
				. '<span class="anh-disclosure">' . esc_html( Record::disclosure( $record )['short'] ) . '</span></li>';
		}
		wp_enqueue_style( Blocks::STYLE );
		if ( '' === $items ) {
			return '<p class="anh-episodes-empty">' . esc_html__( 'No episodes found.', 'autonewshost' ) . '</p>';
		}
		return '<ul class="anh-episodes">' . $items . '</ul>';
	}

	/**
	 * Content of a subtitle attachment, empty if there is none.
	 *
	 * @param int $attachment_id Attachment.
	 */
	public static function subtitles( int $attachment_id ): string {
		$path = $attachment_id ? (string) get_attached_file( $attachment_id ) : '';
		return '' !== $path && is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
	}

	/**
	 * The blocks where another speaker begins.
	 *
	 * @param array<string,mixed> $record Result of Record::get().
	 * @return array<int,array{name:string,start:float|null}> By position of the block; empty with one speaker.
	 */
	private static function turns( array $record ): array {
		$turns = array();
		$last  = '';
		foreach ( (array) ( $record['speakers'] ?? array() ) as $i => $speaker ) {
			if ( '' !== $speaker['name'] && $speaker['name'] !== $last ) {
				$last        = $speaker['name'];
				$turns[ $i ] = array(
					'name'  => Speaker::label( $last ),
					'start' => $speaker['start'],
				);
			}
		}
		return $turns;
	}

	/**
	 * Escaped address of the captions. Browsers read VTT only; SRT is converted on the way,
	 * and speakers are named where they change.
	 *
	 * @param int                                             $attachment_id Subtitle attachment.
	 * @param array<int,array{name:string,start:float|null}> $turns         Result of turns().
	 */
	private static function track_url( int $attachment_id, array $turns ): string {
		$content = self::subtitles( $attachment_id );
		if ( '' === $content ) {
			return '';
		}
		if ( str_ends_with( strtolower( (string) get_attached_file( $attachment_id ) ), '.vtt' ) ) {
			return $turns ? self::data_url( Chapters::name( $content, $turns ) ) : esc_url( (string) wp_get_attachment_url( $attachment_id ) );
		}
		$content = str_replace( array( "\xEF\xBB\xBF", "\r" ), '', $content );
		$content = str_replace( array( '&', '<' ), array( '&amp;', '&lt;' ), $content );
		$content = (string) preg_replace( '/^(\d\d:\d\d:\d\d),(\d{3}) --> (\d\d:\d\d:\d\d),(\d{3})/m', '$1.$2 --> $3.$4', $content );
		return self::data_url( "WEBVTT\n\n" . Chapters::name( $content, $turns ) );
	}

	/**
	 * A VTT file as an escaped data address of our own making; esc_url() would drop it.
	 *
	 * @param string $vtt Content.
	 */
	private static function data_url( string $vtt ): string {
		return esc_attr( 'data:text/vtt;charset=utf-8;base64,' . base64_encode( $vtt ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * One story in the list of sources.
	 *
	 * @param array<string,mixed> $story Story of a record.
	 */
	private static function story( array $story ): string {
		$post_id = (int) $story['post_id'];
		$url     = $post_id && 'publish' === get_post_status( $post_id ) ? (string) get_permalink( $post_id ) : (string) $story['url'];
		$title   = esc_html( $story['title'] );
		$html    = '<li><h3>' . ( '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $title . '</a>' : $title ) . '</h3>';
		$rating  = self::rating( (string) $story['rating'] );
		if ( '' !== $rating ) {
			/* translators: %s: rating of the fact check. */
			$html .= '<p class="anh-rating">' . esc_html( sprintf( __( 'Fact check rating: %s', 'autonewshost' ), $rating ) ) . '</p>';
		}
		$html .= '<ul>';
		foreach ( (array) $story['sources'] as $source ) {
			$name  = '' !== $source['publisher'] ? $source['publisher'] : (string) wp_parse_url( $source['url'], PHP_URL_HOST );
			$text  = '' !== $source['title'] ? $name . ': ' . $source['title'] : $name;
			$html .= '<li>' . ( '' !== $source['url'] ? '<a href="' . esc_url( $source['url'] ) . '" rel="nofollow noopener">' . esc_html( $text ) . '</a>' : esc_html( $text ) ) . '</li>';
		}
		return $html . '</ul></li>';
	}

	/**
	 * One text of a partner newsroom in the list of sources.
	 *
	 * @param array<string,mixed> $partner Entry of a record, see Publisher::partners().
	 */
	private static function partner( array $partner ): string {
		$name = (string) ( $partner['name'] ?? '' );
		$url  = '' !== (string) ( $partner['url'] ?? '' ) ? (string) $partner['url'] : (string) ( $partner['site'] ?? '' );
		$html = '<li><h3>' . ( '' !== $url ? '<a href="' . esc_url( $url ) . '" rel="nofollow noopener">' . esc_html( $name ) . '</a>' : esc_html( $name ) ) . '</h3>';
		if ( '' !== (string) ( $partner['title'] ?? '' ) ) {
			$html .= '<p>' . esc_html( (string) $partner['title'] ) . '</p>';
		}
		return $html . '</li>';
	}

	/**
	 * Readable name of a rating, empty for an unknown one.
	 *
	 * @param string $rating Rating key of Cross-Source Fact Check.
	 */
	private static function rating( string $rating ): string {
		$names = array(
			'multiple'      => __( 'Confirmed by several sources', 'autonewshost' ),
			'official'      => __( 'Officially confirmed', 'autonewshost' ),
			'single'        => __( 'Single source', 'autonewshost' ),
			'contradictory' => __( 'Contradictory', 'autonewshost' ),
			'unverifiable'  => __( 'Not verifiable', 'autonewshost' ),
		);
		return $names[ $rating ] ?? '';
	}

	/**
	 * Seconds as m:ss or h:mm:ss.
	 *
	 * @param float $seconds Seconds.
	 */
	public static function time( float $seconds ): string {
		$s = (int) $seconds;
		return $s >= 3600 ? sprintf( '%d:%02d:%02d', intdiv( $s, 3600 ), intdiv( $s, 60 ) % 60, $s % 60 ) : sprintf( '%d:%02d', intdiv( $s, 60 ), $s % 60 );
	}
}
