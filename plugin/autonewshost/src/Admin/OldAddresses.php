<?php
/**
 * Bookmarks and links in old mails keep working.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Connectors\Admin as Connectors;
use Autonewshost\Newsdesk\Focus\Focus;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsdesk\Sources\SourcePostType;
use Autonewshost\Redaktion\Address;

defined( 'ABSPATH' ) || exit;

/**
 * Until version 1.0 the plugin had a page for every topic. Their addresses lead to the page
 * Backend or to the workspace now. The target checks the rights.
 */
final class OldAddresses {

	/**
	 * Pages that became one section: old slug => tab and section.
	 */
	private const BACKEND = array(
		'anh-nd-costs'             => array( Backend::CONNECTIONS, 'costs' ),
		'anh-nd-how'               => array( Backend::WEBSITE, 'how' ),
		'anh-nd-reset'             => array( Backend::MAINTENANCE, 'reset' ),
		'autonewshost-avatars'     => array( Backend::CONNECTIONS, 'avatar-service' ),
		'autonewshost-feeds'       => array( Backend::WEBSITE, 'feeds' ),
		'autonewshost-maintenance' => array( Backend::MAINTENANCE, 'data' ),
		'autonewshost-migration'   => array( Backend::MAINTENANCE, 'migration' ),
		'autonewshost-schedule'    => array( Backend::RUN, 'trigger' ),
		'autonewshost-social'      => array( Backend::WEBSITE, 'social' ),
		'autonewshost-telegram'    => array( Backend::WEBSITE, 'telegram' ),
	);

	/**
	 * Pages that are in the workspace: old slug => path, and the argument with an id.
	 */
	private const WORKSPACE = array(
		'anh-costs'      => array( 'auswertung', '' ),
		'anh-episodes'   => array( 'sendungen', 'episode' ),
		'anh-newsrooms'  => array( 'redaktion/profil', '' ),
		'anh-nd-events'  => array( 'meldungen', '' ),
		'anh-nd-import'  => array( 'redaktion/quellen', '' ),
		'anh-nd-preview' => array( 'redaktion/quellen', '' ),
		'anh-reels'      => array( 'sendungen', '' ),
		'anh-shows'      => array( 'sendungen', 'show' ),
		'anh-staff'      => array( 'redaktion/team', '' ),
		'anh-stats'      => array( 'auswertung', '' ),
		'anh-studios'    => array( 'sendungen', '' ),
	);

	/**
	 * Tabs of the old source evaluation in the workspace.
	 */
	private const FIGURES = array(
		'sources'        => 'quellen',
		'source_quality' => 'zuverlaessigkeit',
		'breaking'       => 'eilmeldungen',
		'weak'           => 'bestaetigung',
		'coverage'       => 'abdeckung',
		'distribution'   => 'verteilung',
		'ratings'        => 'bewertungen',
		'pictures'       => 'bilder',
	);

	/**
	 * Hooks everything. WordPress refuses an unknown page right after `admin_menu`.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'redirect' ), 1 );
	}

	/**
	 * Leads an old address to its new place.
	 */
	public static function redirect(): void {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the page that is shown.
		$target = self::target( (string) $pagenow, wp_unslash( $_GET ) );
		if ( '' !== $target ) {
			wp_safe_redirect( $target );
			exit;
		}
	}

	/**
	 * New address of an old one, empty when it is not old.
	 *
	 * @param string              $file  File in wp-admin.
	 * @param array<string,mixed> $query Unslashed query arguments.
	 */
	public static function target( string $file, array $query ): string {
		$get = static fn( string $key ): string => is_scalar( $query[ $key ] ?? null ) ? sanitize_key( (string) $query[ $key ] ) : '';
		if ( 'admin.php' !== $file ) {
			return Newsdesk::running() ? self::screen( $file, $get ) : '';
		}
		$page = $get( 'page' );
		$tab  = $get( 'tab' );
		if ( isset( self::BACKEND[ $page ] ) ) {
			return Backend::url( ...self::BACKEND[ $page ] );
		}
		if ( isset( self::WORKSPACE[ $page ] ) ) {
			list( $path, $argument ) = self::WORKSPACE[ $page ];
			$id                      = '' === $argument ? 0 : absint( $get( $argument ) );
			$path                   .= $id && 'episode' === $argument ? '/folgen' : '';
			return Address::url( $path . ( $id ? '/' . $id : '' ) );
		}
		switch ( $page ) {
			case 'anh-nd-stats':
				if ( isset( Backend::sections()[ Backend::CONNECTIONS ][ 'cost' === $tab ? 'models' : $tab ] ) ) {
					return Backend::url( Backend::CONNECTIONS, 'cost' === $tab ? 'models' : $tab );
				}
				$source = absint( $get( 'source' ) );
				return Address::url( 'auswertung/' . ( self::FIGURES[ $tab ] ?? 'quellen' ) . ( $source ? '/' . $source : '' ) );
			case 'anh-nd-settings':
				foreach ( Backend::sections() as $key => $sections ) {
					if ( Backend::CONNECTIONS !== $key && isset( $sections[ $tab ] ) ) {
						return Backend::url( $key, $tab );
					}
				}
				return Backend::url( Backend::RUN );
			case 'anh-nd-ai':
			case 'anh-nd-connections':
				if ( 'connectors' === $get( 'section' ) ) {
					return Connectors::url( $tab );
				}
				return '' !== $tab ? ConnectionsPage::url( $tab ) : Backend::url( Backend::CONNECTIONS, $get( 'section' ) );
		}
		return '';
	}

	/**
	 * The screens of WordPress for sources and focus topics: both are edited in the workspace.
	 *
	 * @param string   $file File in wp-admin.
	 * @param callable $get  Reads a query argument.
	 */
	private static function screen( string $file, callable $get ): string {
		if ( in_array( $file, array( 'edit-tags.php', 'term.php' ), true ) && Focus::TAXONOMY === $get( 'taxonomy' ) ) {
			$id = absint( $get( 'tag_ID' ) );
			return Address::url( 'meldungen/schwerpunkte' . ( $id ? '/' . $id : '' ) );
		}
		if ( 'edit.php' === $file && SourcePostType::NAME === $get( 'post_type' ) ) {
			return Address::url( 'redaktion/quellen' );
		}
		if ( 'post-new.php' === $file && SourcePostType::NAME === $get( 'post_type' ) ) {
			return Address::url( 'redaktion/quellen/neu' );
		}
		$id = absint( $get( 'post' ) );
		if ( 'post.php' === $file && $id && 'edit' === $get( 'action' ) && SourcePostType::NAME === get_post_type( $id ) ) {
			return Address::url( 'redaktion/quellen/' . $id );
		}
		return '';
	}
}
