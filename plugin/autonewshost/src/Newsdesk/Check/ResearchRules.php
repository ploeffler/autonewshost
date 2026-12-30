<?php
/**
 * Rules of the counter research without any state: which pages may count, what a search asks
 * for, and which body a report names as its first source.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Check;

use Autonewshost\Newsdesk\Fetch\Url;
use Autonewshost\Newsdesk\Grouping\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Which finds may count and what is searched.
 */
final class ResearchRules {

	/**
	 * Social networks and video platforms: their pages never count.
	 */
	private const SOCIAL = array( 'facebook.com', 'fb.com', 'instagram.com', 'threads.net', 'twitter.com', 'x.com', 'bsky.app', 'mastodon.social', 'mastodon.online', 'tiktok.com', 'youtube.com', 'youtu.be', 'linkedin.com', 'pinterest.com', 'snapchat.com', 'vk.com', 't.me', 'telegram.org', 'whatsapp.com', 'truthsocial.com', 'tumblr.com', 'twitch.tv', 'vimeo.com', 'dailymotion.com' );

	/**
	 * Forums and question sites.
	 */
	private const FORUMS = array( 'reddit.com', 'quora.com', 'gutefrage.net', 'stackexchange.com', 'stackoverflow.com', 'disqus.com', 'ycombinator.com', 'discord.com' );

	/**
	 * Portals that spread press releases for whoever pays or files them.
	 */
	private const PRESS_PORTALS = array( 'ots.at', 'presseportal.de', 'presseportal.ch', 'presseportal.com', 'pressetext.com', 'pressetext.at', 'openpr.de', 'openpr.com', 'prnewswire.com', 'prnewswire.co.uk', 'businesswire.com', 'globenewswire.com', 'einpresswire.com', 'accesswire.com', 'prweb.com', 'pr.com', 'firmenpresse.de', 'news-aktuell.de', 'newswire.com' );

	/**
	 * Path parts of commentary.
	 */
	private const OPINION_PATHS = '#/(meinung|meinungen|kommentar|kommentare|leitartikel|glosse|glossen|kolumne|kolumnen|gastbeitrag|gastbeitraege|gastkommentar|debatte|standpunkt|opinion|opinions|commentisfree|comment|column|columns|editorial|editorials|op-ed|oped|blog|blogs|analysis-and-opinion|tribune|opinione|opinions-debats)(/|$|-)#i';

	/**
	 * Headline markers of commentary.
	 */
	private const OPINION_TITLES = '/^\s*(kommentar|leitartikel|gastbeitrag|gastkommentar|meinung|glosse|kolumne|opinion|editorial|column|comment|op-ed)\b[^:|–-]{0,30}[:|–-]|[|–-]\s*(kommentar|leitartikel|meinung|glosse|kolumne|opinion|editorial)\s*$/iu';

	/**
	 * Suffixes under which the name of a site is the third label.
	 */
	private const SECOND_LEVEL = array( 'co.at', 'or.at', 'ac.at', 'gv.at', 'co.uk', 'org.uk', 'ac.uk', 'gov.uk', 'com.au', 'co.nz', 'co.jp', 'com.br', 'co.za', 'com.tr', 'co.il', 'com.cn', 'co.in' );

	/**
	 * Name of the site a host belongs to: "science.orf.at" and "orf.at" are one medium.
	 *
	 * @param string $host Host.
	 */
	public static function site( string $host ): string {
		$host   = trim( strtolower( $host ), '.' );
		$labels = explode( '.', str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host );
		$n      = count( $labels );
		if ( $n <= 2 ) {
			return implode( '.', $labels );
		}
		$keep = in_array( $labels[ $n - 2 ] . '.' . $labels[ $n - 1 ], self::SECOND_LEVEL, true ) ? 3 : 2;
		return implode( '.', array_slice( $labels, -$keep ) );
	}

	/**
	 * Why a page never counts: "social", "forum", "press_portal" or "".
	 *
	 * @param string $url Address.
	 */
	public static function excluded( string $url ): string {
		$host = Url::host( $url );
		foreach ( array(
			'social'       => self::SOCIAL,
			'forum'        => self::FORUMS,
			'press_portal' => self::PRESS_PORTALS,
		) as $kind => $list ) {
			if ( ExternalSearch::host_allowed( $url, $list ) ) {
				return $kind;
			}
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return preg_match( '/^(forum|forums|community)\./i', $host ) || preg_match( '#/(forum|forums|thread|threads)/#i', $path ) ? 'forum' : '';
	}

	/**
	 * Whether a page is recognisably a comment, an editorial or a guest article.
	 *
	 * @param string $url   Address.
	 * @param string $title Headline.
	 */
	public static function opinion( string $url, string $title ): bool {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return 1 === preg_match( self::OPINION_PATHS, $path ) || 1 === preg_match( self::OPINION_TITLES, $title ) || str_starts_with( Url::host( $url ), 'blog.' );
	}

	/**
	 * Search terms of a report: the headline, then numbers and names of its first sentences.
	 *
	 * @param string $title Headline.
	 * @param string $text  Text.
	 * @param string $lang  Language code.
	 */
	public static function query( string $title, string $text, string $lang ): string {
		$title = trim( (string) preg_replace( '/\s+/u', ' ', Text::prose( $title ) ) );
		$title = trim( (string) preg_replace( '/^\s*(\+{3}\s*)?(eilmeldung|breaking( news)?)\s*[:+\-–—|]+\s*|\s*\+{3}\s*$/iu', '', $title ) );
		$lead  = implode( ' ', array_slice( Text::sentence_units( $text, $lang ), 0, 2 ) );
		$known = Text::anchors( $title, $lang );
		$extra = array();
		preg_match_all( '/(?<![\d.,])\d[\d.,]*\d(?![\d])|\p{Lu}[\p{L}\p{M}\-]{3,}/u', $lead, $m );
		foreach ( $m[0] as $word ) {
			$anchors = Text::anchors( $word, $lang );
			if ( ( ! $anchors['names'] && ! $anchors['numbers'] ) || array_diff_key( $anchors['names'], $known['names'] ) !== $anchors['names'] || array_intersect_key( $anchors['numbers'], $known['numbers'] ) ) {
				continue;
			}
			$extra[ Text::fold( $word ) ] = $word;
			if ( count( $extra ) >= 4 ) {
				break;
			}
		}
		return mb_substr( trim( $title . ' ' . implode( ' ', $extra ) ), 0, 250 );
	}

	/**
	 * Authority, court, university or similar body a report names as its source, "" if none.
	 *
	 * @param string $text Headline and text.
	 */
	public static function primary_source( string $text ): string {
		$text = Text::prose( $text );
		$de   = 'Landespolizeidirektion|Polizeidirektion|Polizeipräsidium|Polizeiinspektion|Staatsanwaltschaft|Landesgericht|Oberlandesgericht|Bezirksgericht|Amtsgericht|Landgericht|Verwaltungsgerichtshof|Verwaltungsgericht|Verfassungsgerichtshof|Bundesgerichtshof|Bundesministerium|Ministerium|Bundesamt|Landesamt|Universität|Fachhochschule|Berufsfeuerwehr|Feuerwehr|Rotes Kreuz|Statistik Austria|Arbeiterkammer|Wirtschaftskammer|Polizei';
		$link = '(?:\s+(?:für|der|des|am|in))?';
		if ( preg_match( '/\b(?:' . $de . ')\b(?:' . $link . '\s+\p{Lu}[\p{L}\p{M}\-]+){0,2}/u', $text, $m ) ) {
			return trim( $m[0] );
		}
		if ( preg_match( '/\b(?:\p{Lu}[\p{L}\-]+\s+){0,2}(?:Police Department|Police|Supreme Court|High Court|District Court|Ministry|University)\b(?:\s+of\s+\p{Lu}[\p{L}\-]+){0,2}/u', $text, $m ) ) {
			return trim( $m[0] );
		}
		return '';
	}
}
