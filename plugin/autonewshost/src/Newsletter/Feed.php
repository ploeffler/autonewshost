<?php
/**
 * The released editions of a newsroom as RSS.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter;

use Autonewshost\Newsroom\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Address `?feed=anh-newsletter&anh_newsroom=<id>`, which needs no rewrite rules.
 */
final class Feed {

	public const NAME  = 'anh-newsletter';
	public const QUERY = 'anh_newsroom';
	private const MOST = 20;

	/**
	 * Registers the feed.
	 */
	public static function register(): void {
		add_feed( self::NAME, array( self::class, 'output' ) );
	}

	/**
	 * Address of the feed of a newsroom.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function url( int $newsroom ): string {
		return add_query_arg(
			array(
				'feed'      => self::NAME,
				self::QUERY => $newsroom,
			),
			home_url( '/' )
		);
	}

	/**
	 * Prints the feed.
	 */
	public static function output(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public feed.
		$newsroom = isset( $_GET[ self::QUERY ] ) && is_scalar( $_GET[ self::QUERY ] ) ? absint( wp_unslash( $_GET[ self::QUERY ] ) ) : 0;
		$xml      = self::render( $newsroom );
		if ( '' === $xml ) {
			wp_die( esc_html__( 'There is no such feed.', 'autonewshost' ), '', array( 'response' => 404 ) );
		}
		header( 'Content-Type: application/rss+xml; charset=UTF-8' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped XML.
	}

	/**
	 * The feed; empty for an unknown newsroom and for one that has never had a released edition.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function render( int $newsroom ): string {
		$room = Repository::find( $newsroom );
		if ( ! $room ) {
			return '';
		}
		$editions = Editions::recent( $newsroom, self::MOST, 'publish' );
		if ( ! $editions && ! Settings::get( $newsroom )['enabled'] ) {
			return '';
		}
		$text  = static fn( string $value ): string => htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		$items = '';
		foreach ( $editions as $post ) {
			$output = Editions::output( $post->ID );
			$items .= '<item><title>' . $text( $output['subject'] ) . '</title>'
				. '<link>' . $text( $output['url'] ) . '</link>'
				. '<guid isPermaLink="false">' . $text( 'anh-newsletter-' . $post->ID ) . '</guid>'
				. '<pubDate>' . gmdate( DATE_RSS, (int) get_post_time( 'U', true, $post ) ) . '</pubDate>'
				. '<description>' . $text( $output['html'] ) . '</description></item>';
		}
		/* translators: %s: name of the newsroom. */
		$title = sprintf( __( '%s: weekly review', 'autonewshost' ), $room->name );
		return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>' . $text( $title ) . '</title>'
			. '<link>' . $text( home_url( '/' ) ) . '</link><description>' . $text( $title ) . '</description>' . $items . '</channel></rss>';
	}
}
