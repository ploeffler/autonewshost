<?php
/**
 * The inbox of a newsroom: what the partners delivered, and what the newsroom decided about it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Data\Store;
use Autonewshost\Newsdesk\Sources\Feeds;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table, no object cache layer.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders -- table names are fixed, every value goes through prepare().

/**
 * Nothing of a partner reaches a text of the newsroom without a person deciding about it: take it
 * over, work it in, only link to it, or leave it. The decision is kept per newsroom and article, so
 * that two newsrooms may decide differently about the same text (issue #635).
 *
 * Data access. Callers check capability and nonce before writing.
 */
final class Inbox {

	/**
	 * Version of the table of decisions.
	 */
	public const VERSION = '2';

	/**
	 * Option that keeps the installed version.
	 */
	public const OPTION = 'anh_partner_db_version';

	/**
	 * The text is taken over as a post of the newsroom, named after the partner.
	 */
	public const ACCEPTED = 'accepted';

	/**
	 * The text was worked into a text of the newsroom's own structure.
	 */
	public const WORKED_IN = 'worked_in';

	/**
	 * The newsroom only links to the text.
	 */
	public const LINKED = 'linked';

	/**
	 * The newsroom leaves the text.
	 */
	public const REJECTED = 'rejected';

	/**
	 * State of a text nobody decided about yet.
	 */
	public const NEW = 'new';

	/**
	 * A person decided about this text already; a second decision would leave a second draft and,
	 * for a text worked in, a second call to the AI (issue #657).
	 */
	public const DECIDED = 'anh_partner_decided';

	/**
	 * What a person may do with a text of a partner: action => state it leaves behind.
	 */
	public const ACTIONS = array(
		'accept'  => self::ACCEPTED,
		'work_in' => self::WORKED_IN,
		'link'    => self::LINKED,
		'reject'  => self::REJECTED,
	);

	/**
	 * How many days back the inbox looks.
	 */
	public const DAYS = 30;

	/**
	 * Table of the decisions.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'anh_partner_items';
	}

	/**
	 * Installs or upgrades the table when the stored version differs.
	 */
	public static function install(): void {
		if ( self::VERSION === (string) get_option( self::OPTION, '' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  newsroom_id bigint(20) unsigned NOT NULL DEFAULT 0,
  partner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  article_id bigint(20) unsigned NOT NULL DEFAULT 0,
  state varchar(20) NOT NULL DEFAULT '',
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  rewrite varchar(20) NOT NULL DEFAULT '',
  rewrite_reason varchar(40) NOT NULL DEFAULT '',
  note text NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  decided_at int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY article_room (article_id,newsroom_id),
  KEY newsroom_state (newsroom_id,state)
) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( self::OPTION, self::VERSION, false );
	}

	/**
	 * Names of the states for people.
	 *
	 * @return array<string,string>
	 */
	public static function states(): array {
		return array(
			self::ACCEPTED  => __( 'Taken over', 'autonewshost' ),
			self::WORKED_IN => __( 'Worked in', 'autonewshost' ),
			self::LINKED    => __( 'Linked', 'autonewshost' ),
			self::REJECTED  => __( 'Left', 'autonewshost' ),
		);
	}

	/**
	 * What the partners of a newsroom delivered, with the state the newsroom gave it.
	 *
	 * @param int    $newsroom_id Newsroom post id.
	 * @param string $state       Only texts in this state; empty for all.
	 * @param int    $days        Days back, 0 for the default.
	 * @return array<int,array<string,mixed>> Article id => row.
	 */
	public static function items( int $newsroom_id, string $state = '', int $days = 0 ): array {
		global $wpdb;
		$sources = self::partner_sources( $newsroom_id );
		if ( ! $sources ) {
			return array();
		}
		$since    = time() - ( ( $days > 0 ? $days : self::DAYS ) * DAY_IN_SECONDS );
		$articles = Schema::table( 'articles' );
		$table    = self::table();
		$holes    = implode( ', ', array_fill( 0, count( $sources ), '%d' ) );
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.id, a.source_id, a.publisher, a.url, a.title, a.text, a.rss_text, a.published_at, a.first_seen_at, a.event_id, i.state, i.post_id, i.rewrite, i.rewrite_reason, i.note, i.decided_at, i.user_id FROM {$articles} a LEFT JOIN {$table} i ON i.article_id = a.id AND i.newsroom_id = %d WHERE a.source_id IN ( {$holes} ) AND GREATEST( a.first_seen_at, a.published_at ) > %d ORDER BY a.published_at DESC, a.id DESC LIMIT 200",
				array_merge( array( $newsroom_id ), $sources, array( $since ) )
			),
			ARRAY_A
		);
		$items    = array();
		foreach ( (array) $rows as $row ) {
			$item = self::row( $row, $newsroom_id );
			if ( '' === $state || $item['state'] === $state ) {
				$items[ $item['id'] ] = $item;
			}
		}
		return $items;
	}

	/**
	 * One text of a partner in this newsroom, null when the partner did not deliver it.
	 *
	 * @param int $newsroom_id Newsroom post id.
	 * @param int $article_id  Article id.
	 * @return array<string,mixed>|null
	 */
	public static function item( int $newsroom_id, int $article_id ): ?array {
		return self::items( $newsroom_id, '', self::DAYS )[ $article_id ] ?? null;
	}

	/**
	 * Decides about a text of a partner. Every action that brings the text into the newsroom leaves
	 * a draft behind and never a published post: a person approves it like any other draft.
	 *
	 * @param int                 $newsroom_id Newsroom post id.
	 * @param int                 $article_id  Article id.
	 * @param string              $action      One of ACTIONS.
	 * @param array<string,mixed> $data        Further fields: note, author, license, image_url.
	 * @param int                 $user_id     Who decides.
	 * @return array<string,mixed>|\WP_Error The row as it now stands.
	 */
	public static function decide( int $newsroom_id, int $article_id, string $action, array $data, int $user_id ) {
		$action = sanitize_key( $action );
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			return new \WP_Error( 'anh_partner_action', __( 'This action is not known.', 'autonewshost' ) );
		}
		$item = self::item( $newsroom_id, $article_id );
		if ( ! $item ) {
			return new \WP_Error( 'anh_partner_item', __( 'This text did not come from a partner of this newsroom.', 'autonewshost' ) );
		}
		if ( self::NEW !== $item['state'] ) {
			return new \WP_Error( self::DECIDED, __( 'This text is already decided.', 'autonewshost' ) );
		}
		$partner = Repository::get( (int) $item['partner_id'] );
		if ( ! $partner ) {
			return new \WP_Error( 'anh_partner_missing', __( 'This partner does not exist.', 'autonewshost' ) );
		}

		$state   = self::ACTIONS[ $action ];
		$post    = 0;
		$rewrite = '';
		$reason  = '';
		if ( self::REJECTED !== $state ) {
			$use = self::ACCEPTED === $state ? Partner::USE_ACCEPT : ( self::WORKED_IN === $state ? Partner::USE_MATERIAL : Partner::USE_LINK );
			if ( ! Partner::allows( $partner, $use ) ) {
				return new \WP_Error( 'anh_partner_use', __( 'The newsroom agreed only another use with this partner.', 'autonewshost' ) );
			}
			// A text that is worked in is written anew by the writing AI of the newsroom; without
			// one, or above a limit, the material itself becomes the draft.
			$draft = self::WORKED_IN === $state
				? Rewrite::draft( $partner, $item, $newsroom_id, $data, $user_id )
				: Posts::draft( $partner, $item, $action, $data, $user_id );
			if ( is_wp_error( $draft ) ) {
				return $draft;
			}
			$post    = is_array( $draft ) ? (int) $draft['post'] : (int) $draft;
			$rewrite = is_array( $draft ) ? (string) $draft['rewrite'] : '';
			$reason  = is_array( $draft ) ? (string) $draft['reason'] : '';
		}

		global $wpdb;
		$table = self::table();
		$wpdb->replace(
			$table,
			array(
				'newsroom_id'    => $newsroom_id,
				'partner_id'     => (int) $partner['id'],
				'article_id'     => $article_id,
				'state'          => $state,
				'post_id'        => $post,
				'rewrite'        => $rewrite,
				'rewrite_reason' => $reason,
				'note'           => sanitize_textarea_field( (string) ( $data['note'] ?? '' ) ),
				'user_id'        => $user_id,
				'decided_at'     => time(),
			),
			array( '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%d' )
		);

		$item['state']          = $state;
		$item['post_id']        = $post;
		$item['rewrite']        = $rewrite;
		$item['rewrite_reason'] = $reason;
		$item['note']           = sanitize_textarea_field( (string) ( $data['note'] ?? '' ) );
		return $item;
	}

	/**
	 * The sources of a newsroom that come from a partner.
	 *
	 * @param int $newsroom_id Newsroom post id.
	 * @return int[] Source post ids.
	 */
	private static function partner_sources( int $newsroom_id ): array {
		$sources = array();
		foreach ( Repository::all( $newsroom_id ) as $partner ) {
			foreach ( Repository::sources_of( (int) $partner['id'] ) as $source_id ) {
				$sources[] = $source_id;
			}
		}
		return array_values( array_unique( $sources ) );
	}

	/**
	 * One row of the inbox.
	 *
	 * @param array<string,mixed> $row         Row of the query.
	 * @param int                 $newsroom_id Newsroom post id.
	 * @return array<string,mixed>
	 */
	private static function row( array $row, int $newsroom_id ): array {
		$source  = (int) $row['source_id'];
		$partner = Repository::of_source( $source );
		$state   = (string) ( $row['state'] ?? '' );
		$text    = '' !== trim( (string) $row['text'] ) ? (string) $row['text'] : (string) $row['rss_text'];
		return array(
			'id'             => (int) $row['id'],
			'newsroom_id'    => $newsroom_id,
			'partner_id'     => (int) ( $partner['id'] ?? 0 ),
			'partner'        => (string) ( $partner['name'] ?? '' ),
			'use'            => (string) ( $partner['use'] ?? Partner::DEFAULT_USE ),
			'use_label'      => Partner::use_label( (string) ( $partner['use'] ?? Partner::DEFAULT_USE ) ),
			'confirms'       => (bool) ( $partner['confirms'] ?? false ),
			'source_id'      => $source,
			'publisher'      => (string) $row['publisher'],
			'url'            => (string) $row['url'],
			'title'          => wp_strip_all_tags( (string) $row['title'] ),
			'text'           => wp_kses_post( $text ),
			'published_at'   => (int) $row['published_at'],
			'first_seen_at'  => (int) $row['first_seen_at'],
			'event_id'       => (int) $row['event_id'],
			'state'          => '' === $state ? self::NEW : $state,
			'state_label'    => self::states()[ $state ] ?? __( 'New', 'autonewshost' ),
			'post_id'        => (int) ( $row['post_id'] ?? 0 ),
			'rewrite'        => (string) ( $row['rewrite'] ?? '' ),
			'rewrite_reason' => (string) ( $row['rewrite_reason'] ?? '' ),
			'note'           => (string) ( $row['note'] ?? '' ),
			'decided_at'     => (int) ( $row['decided_at'] ?? 0 ),
		);
	}
}
