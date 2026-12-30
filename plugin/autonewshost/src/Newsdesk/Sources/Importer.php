<?php
/**
 * Creates sources: one by one, from addresses with feed discovery, from OPML and JSON files,
 * from the ready-made lists, and for sites without a feed.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Sources;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Fetch\Robots;
use Autonewshost\Newsdesk\Fetch\Url;
use Autonewshost\Newsdesk\Fetch\WebSource;
use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * The import page and the REST routes of the workspace share it. The newsroom comes from
 * newsroom() or Assignment::for_new(), which check the rights.
 */
final class Importer {

	/**
	 * Largest file an import reads, in bytes.
	 */
	public const MAX_BYTES = 5000000;

	/**
	 * Newsroom for new sources of a person who manages it. Unlike Assignment::for_new() this
	 * asks for the right even if there is only one newsroom.
	 *
	 * @param Actor $actor  Who acts.
	 * @param int   $chosen Newsroom id, 0 for no choice.
	 * @return int|\WP_Error
	 */
	public static function newsroom( Actor $actor, int $chosen ) {
		$newsroom = Assignment::for_new( $actor, $chosen );
		if ( ! is_wp_error( $newsroom ) && ! Assignment::may( $actor, $newsroom ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'You do not manage this newsroom.', 'autonewshost' ) );
		}
		return $newsroom;
	}

	/**
	 * Creates one source with all its fields.
	 *
	 * @param Actor               $actor Who acts.
	 * @param array<string,mixed> $input `newsroom_id`, `feed_url` and the fields of Editor::apply(). Sources
	 *                                   without a feed also have `source_type`, `page_rules`, `search_query`.
	 * @return int|\WP_Error Source id.
	 */
	public static function add( Actor $actor, array $input ) {
		$newsroom = self::newsroom( $actor, absint( NewsroomGuard::text( $input['newsroom_id'] ?? 0 ) ) );
		if ( is_wp_error( $newsroom ) ) {
			return $newsroom;
		}
		$config = self::web_config(
			array(
				'type'    => $input['source_type'] ?? 'rss',
				'address' => $input['feed_url'] ?? '',
				'query'   => $input['search_query'] ?? '',
			)
		);
		if ( ! Url::allowed( $config['address'] ) || ( 'search' === $config['type'] && '' === $config['query'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Enter a valid address or search terms.', 'autonewshost' ) ) );
		}
		$id = self::create(
			array(
				'feed_url' => $config['address'],
				'title'    => sanitize_text_field( NewsroomGuard::text( $input['title'] ?? $config['query'] ) ),
				'site_url' => '',
				'type'     => $config['type'],
			),
			false,
			$newsroom
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$input += WebSource::is_web( $config['type'] ) ? array( 'fetch_interval' => WebSource::MIN_INTERVAL ) : array();
		$saved  = Editor::apply( $actor, $id, array_diff_key( $input, array_flip( array( 'newsroom_id', 'feed_url', 'source_type' ) ) ) );
		if ( is_wp_error( $saved ) ) {
			// Created a moment ago in this request, nobody has used it yet.
			wp_delete_post( $id, true );
			return $saved;
		}
		NewsroomGuard::log( $actor, 'source', $id, 'created' );
		return $id;
	}

	/**
	 * Imports the sources of a file and of a list of addresses.
	 *
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $input    `file` (content, OPML or JSON), `urls` (text), `folder` (name),
	 *                                      `fulltext`, `overwrite`; unslashed. `fulltext` counts for new
	 *                                      sources whose entry in the file does not say it.
	 * @return array{created:int,updated:int,taken:string[],failed:string[],sections:string[]} taken: addresses
	 *         another source has; failed: addresses without a feed; sections: main sections of the new
	 *         and updated sources that the website does not have.
	 */
	public static function import( int $newsroom, array $input ): array {
		$folder   = sanitize_text_field( NewsroomGuard::text( $input['folder'] ?? '' ) );
		$fulltext = ! empty( $input['fulltext'] );
		$result   = array(
			'created'  => 0,
			'updated'  => 0,
			'taken'    => array(),
			'failed'   => array(),
			'sections' => array(),
		);
		$file     = substr( NewsroomGuard::text( $input['file'] ?? '' ), 0, self::MAX_BYTES );
		foreach ( '' === $file ? array() : Exporter::parse( $file ) as $entry ) {
			if ( '' !== $folder && ! $entry['folders'] ) {
				$entry['folders'] = array( $folder );
			}
			if ( $fulltext && ! isset( $entry['settings']['fulltext'] ) && ! Feeds::owner( $entry['feed_url'] ) ) {
				$entry['settings']['fulltext'] = true;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				// Only administrators classify sources, a file must not be a way around that.
				unset( $entry['settings']['reliability'], $entry['settings']['reliability_note'] );
			}
			$done = Exporter::apply( $entry, $newsroom, ! empty( $input['overwrite'] ) );
			if ( 'skipped' === $done ) {
				$result['taken'][] = $entry['feed_url'];
			} else {
				++$result[ $done ];
				$result['sections'][] = SourceSections::foreign( (string) ( $entry['settings']['section'] ?? '' ) );
			}
		}
		$result['sections'] = array_values( array_unique( array_filter( $result['sections'], 'strlen' ) ) );
		foreach ( Discovery::urls( sanitize_textarea_field( NewsroomGuard::text( $input['urls'] ?? '' ) ) ) as $url ) {
			$feeds = self::discover( $url );
			if ( ! $feeds ) {
				$result['failed'][] = $url;
			}
			foreach ( $feeds as $feed ) {
				if ( is_wp_error( self::create( $feed, $fulltext, $newsroom, $folder ) ) ) {
					$result['taken'][] = $feed['feed_url'];
				} else {
					++$result['created'];
				}
			}
		}
		return $result;
	}

	/**
	 * Imports ready-made lists.
	 *
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $input    `lists` (ids), `regions`, empty for all regions, and
	 *                                      `fulltext` (bool), left out to keep what the lists say; unslashed.
	 * @return array{created:int,skipped:int,inactive:int,alerts:int,taken:string[]}|\WP_Error
	 */
	public static function catalog( int $newsroom, array $input ) {
		$lists = array_filter( (array) ( $input['lists'] ?? array() ), 'is_scalar' );
		$ids   = array_values( array_intersect( array_map( 'sanitize_key', $lists ), array_keys( Catalog::files() ) ) );
		if ( ! $ids ) {
			return NewsroomGuard::invalid( array( __( 'Select at least one list.', 'autonewshost' ) ) );
		}
		$regions = array_map( 'sanitize_text_field', array_filter( (array) ( $input['regions'] ?? array() ), 'is_scalar' ) );
		return Catalog::import( $ids, $regions, $newsroom, isset( $input['fulltext'] ) ? (bool) $input['fulltext'] : null );
	}

	/**
	 * Cleans the description of a source without a feed.
	 *
	 * @param array<string,mixed> $input `type`, `address`, `rules`, `query`; unslashed.
	 * @return array{type:string,address:string,rules:string,query:string,language:string,country:string}
	 */
	public static function web_config( array $input ): array {
		$type  = WebSource::type( sanitize_key( NewsroomGuard::text( $input['type'] ?? '' ) ) );
		$query = sanitize_text_field( NewsroomGuard::text( $input['query'] ?? '' ) );
		return array(
			'type'     => $type,
			'address'  => 'search' === $type ? Editor::search_address( $query ) : esc_url_raw( trim( NewsroomGuard::text( $input['address'] ?? '' ) ) ),
			'rules'    => sanitize_textarea_field( NewsroomGuard::text( $input['rules'] ?? '' ) ),
			'query'    => $query,
			'language' => '',
			'country'  => '',
		);
	}

	/**
	 * Creates a source without a feed.
	 *
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $config   Result of web_config().
	 * @return int|\WP_Error Source id.
	 */
	public static function create_web( int $newsroom, array $config ) {
		$search = 'search' === $config['type'];
		if ( ! WebSource::is_web( $config['type'] ) || '' === $config['address'] || ( $search && '' === $config['query'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a source type and enter an address or search terms.', 'autonewshost' ) ) );
		}
		$id = self::create(
			array(
				'feed_url' => $config['address'],
				'title'    => $search ? $config['query'] : '',
				'site_url' => $search ? '' : $config['address'],
				'type'     => $config['type'],
			),
			false,
			$newsroom
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		Editor::store(
			$id,
			array(
				'page_rules'     => $config['rules'],
				'search_query'   => $config['query'],
				'fetch_interval' => WebSource::MIN_INTERVAL,
			)
		);
		return $id;
	}

	/**
	 * The URL itself if it is a feed, else the feeds the page announces.
	 *
	 * @param string $url URL.
	 * @return array<int,array{feed_url:string,title:string,site_url:string}>
	 */
	private static function discover( string $url ): array {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'limit_response_size' => 1000000,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( Discovery::is_feed( $body ) ) {
			$title = preg_match( '/<title[^>]*>(?:<!\[CDATA\[)?(.*?)(?:\]\]>)?<\/title>/is', $body, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[1] ) ) ) : '';
			return array(
				array(
					'feed_url' => $url,
					'title'    => $title,
					'site_url' => '',
				),
			);
		}
		$page_title = preg_match( '/<title[^>]*>(.*?)<\/title>/is', $body, $m ) ? trim( html_entity_decode( wp_strip_all_tags( $m[1] ) ) ) : '';
		if ( ! Discovery::feed_links( $body, $url ) ) {
			$probed = self::probe( $url );
			if ( $probed ) {
				$probed[0]['title'] = '' !== $page_title ? $page_title : $probed[0]['title'];
				return $probed;
			}
		}
		return array_map(
			static fn( array $feed ): array => array(
				'feed_url' => $feed['feed_url'],
				'title'    => trim( $page_title . ( '' !== $feed['title'] && $feed['title'] !== $page_title ? ' – ' . $feed['title'] : '' ) ),
				'site_url' => $url,
			),
			Discovery::feed_links( $body, $url )
		);
	}

	/**
	 * Feeds or sitemaps of a site that announces no feed: well-known feed
	 * paths first, then sitemaps (robots.txt entry, well-known names).
	 *
	 * @param string $url Address of the site.
	 * @return array<int,array{feed_url:string,title:string,site_url:string,type:string}>
	 */
	private static function probe( string $url ): array {
		foreach ( Discovery::feed_paths( $url ) as $path ) {
			$page = WebSource::get( $path, 'application/rss+xml,application/atom+xml,application/xml,text/xml', 1000000 );
			if ( 'ok' === $page['status'] && Discovery::is_feed( $page['body'] ) ) {
				return array(
					array(
						'feed_url' => $path,
						'title'    => Url::host( $url ),
						'site_url' => $url,
						'type'     => 'rss',
					),
				);
			}
		}
		$candidates = array();
		$robots     = Robots::for_host( $url );
		foreach ( $robots ? Sitemap::from_robots( $robots ) : array() as $found ) {
			$candidates[] = $found;
		}
		$candidates = array_merge( $candidates, Sitemap::known_paths( $url ) );
		foreach ( array_slice( array_unique( $candidates ), 0, 6 ) as $map ) {
			$page = WebSource::get( $map, 'application/xml,text/xml', 2000000 );
			if ( 'ok' === $page['status'] && Sitemap::is_sitemap( $page['body'] ) ) {
				return array(
					array(
						'feed_url' => $map,
						'title'    => Url::host( $url ),
						'site_url' => $url,
						'type'     => 'sitemap',
					),
				);
			}
		}
		return array();
	}

	/**
	 * Creates one source, or nothing when another source has the address.
	 *
	 * @param array{feed_url:string,title:string,site_url:string,type?:string} $feed     Feed.
	 * @param bool                                                            $fulltext Load article texts.
	 * @param int                                                             $newsroom Newsroom id.
	 * @param string                                                          $folder   Folder name, empty for none.
	 * @return int|\WP_Error Source id.
	 */
	public static function create( array $feed, bool $fulltext, int $newsroom, string $folder = '' ) {
		$id = wp_insert_post(
			array(
				'post_type'   => SourcePostType::NAME,
				'post_status' => 'publish',
				'post_title'  => '' !== $feed['title'] ? wp_slash( mb_substr( $feed['title'], 0, 190 ) ) : Url::host( $feed['feed_url'] ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$saved = Feeds::save( $id, $newsroom, $feed['feed_url'] );
		if ( is_wp_error( $saved ) ) {
			wp_delete_post( $id, true );
			return $saved;
		}
		update_post_meta( $id, 'anh_nd_source_type', WebSource::type( $feed['type'] ?? 'rss' ) );
		update_post_meta( $id, 'anh_nd_site_url', esc_url_raw( $feed['site_url'] ) );
		update_post_meta( $id, 'anh_nd_active', true );
		update_post_meta( $id, 'anh_nd_fulltext', $fulltext );
		update_post_meta( $id, 'anh_nd_fetch_interval', 15 );
		$term = Folders::ensure( $folder );
		if ( $term ) {
			wp_set_object_terms( $id, array( $term ), Folders::TAXONOMY );
		}
		return (int) $id;
	}
}
