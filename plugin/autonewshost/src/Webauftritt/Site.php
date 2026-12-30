<?php
/**
 * Loads a few public files of a website and collects what they say.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Webauftritt;

use Autonewshost\Newsdesk\Fetch\FullText;
use Autonewshost\Newsdesk\Fetch\Url;
use Autonewshost\Newsdesk\Fetch\WebSource;

defined( 'ABSPATH' ) || exit;

/**
 * Every address is checked before it is asked, also after a redirect: public targets only, and
 * robots.txt counts. No cookies, no sign-in, no scripts. Number, size and time are limited.
 */
final class Site {

	private const MAX_PAGES  = 3;
	private const MAX_SHEETS = 3;
	private const MAX_IMAGES = 2;

	/**
	 * Tries for a logo: the first address may be a file that cannot be used.
	 */
	private const MAX_LOGOS = 2;

	private const PAGE_BYTES    = FullText::MAX_BYTES;
	private const SHEET_BYTES   = 1500000;
	private const PICTURE_BYTES = 8000000;

	/**
	 * Seconds after which no further file is asked for.
	 */
	private const SECONDS = 60;

	/**
	 * Fewer characters of text than this on the start page are worth a note.
	 */
	private const LITTLE_TEXT = 200;

	/**
	 * Time after which nothing more is loaded.
	 *
	 * @var float
	 */
	private float $end;

	/**
	 * What could not be read, for the person.
	 *
	 * @var string[]
	 */
	private array $notes = array();

	/**
	 * Starts the clock.
	 */
	public function __construct() {
		$this->end = microtime( true ) + self::SECONDS;
	}

	/**
	 * Address as it was meant, with https if the scheme is missing.
	 *
	 * @param string $url Input.
	 */
	public static function address( string $url ): string {
		$url = trim( $url );
		return '' === $url || preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ? $url : 'https://' . $url;
	}

	/**
	 * Reads a website. Nothing is stored.
	 *
	 * @param string $url      Address of the start page.
	 * @param int    $newsroom Newsroom the proposals are for, 0 for none.
	 * @return array<string,mixed>|\WP_Error See Proposal.
	 */
	public function read( string $url, int $newsroom ) {
		$start = $this->get( $url, 'page' );
		if ( is_wp_error( $start ) ) {
			return $start;
		}
		$front = new Html( $start['body'], $start['url'] );
		$pages = array( $front );
		foreach ( array_slice( $front->about(), 0, self::MAX_PAGES ) as $address ) {
			$page = $this->get( $address, 'page' );
			if ( is_wp_error( $page ) ) {
				$this->note( $address, $page );
			} else {
				$pages[] = new Html( $page['body'], $page['url'] );
			}
		}
		$sheets = array( $front->url => $front->styles() );
		foreach ( array_slice( $front->stylesheets(), 0, self::MAX_SHEETS ) as $address ) {
			$sheet = $this->get( $address, 'sheet' );
			if ( is_wp_error( $sheet ) ) {
				$this->note( $address, $sheet );
			} else {
				$sheets[ $sheet['url'] ] = $sheet['body'];
			}
		}

		$items   = array(
			'name'        => $front->name(),
			'description' => $front->description(),
			'language'    => $front->language(),
			'colors'      => Css::colors( $sheets, $front->theme_color(), $front->url ),
			'fonts'       => Css::fonts( $sheets, $front->linked_fonts(), $front->url ),
		);
		$thumbs  = array();
		$preview = $front->preview();
		foreach ( array(
			'logo'    => array( array_slice( $front->logos(), 0, self::MAX_LOGOS ), '<img>' ),
			'preview' => array( array_filter( array( $preview ) ), 'og:image' ),
		) as $field => list( $addresses, $place ) ) {
			foreach ( $addresses as $address ) {
				$bytes = $this->picture( $address );
				if ( is_wp_error( $bytes ) ) {
					$this->note( $address, $bytes );
					continue;
				}
				$items[ $field ] = Proposal::item( $address, $place, $front->url );
				$small           = Picture::scaled( $bytes, Picture::THUMB );
				if ( $small ) {
					$thumbs[ $field ] = 'data:' . $small['type'] . ';base64,' . $small['data'];
				}
				break;
			}
		}
		if ( ! isset( $items['logo'] ) && $front->vector_logo() ) {
			$this->notes[] = __( 'The logo is a vector file (SVG). Such files are not taken over; upload it as PNG if you want to use it.', 'autonewshost' );
		}

		$texts = array();
		foreach ( $pages as $page ) {
			if ( $page->reserved() ) {
				/* translators: %s: address. */
				$this->notes[] = sprintf( __( '%s reserves text and data mining, so its text is not sent to an AI.', 'autonewshost' ), $page->url );
				continue;
			}
			$text = $page->text();
			if ( '' !== $text ) {
				$texts[] = array(
					'url'   => $page->url,
					'title' => mb_substr( $page->title(), 0, 200 ),
					'text'  => $text,
				);
			}
		}
		if ( mb_strlen( $front->text() ) < self::LITTLE_TEXT ) {
			$this->notes[] = __( 'The start page contains hardly any text. Pages that are built by JavaScript can only be read in part.', 'autonewshost' );
		}
		return array(
			'id'       => wp_generate_password( 12, false ),
			'url'      => $front->url,
			'newsroom' => $newsroom,
			'time'     => time(),
			'items'    => array_filter( $items ),
			'texts'    => $texts,
			'pictures' => $front->reserved() ? array() : array_values( array_unique( array_filter( array( isset( $items['preview'] ) ? $preview : '', ...array_slice( array_diff( $front->images(), array( $preview ) ), 0, self::MAX_IMAGES ) ) ) ) ),
			'thumbs'   => $thumbs,
			'notes'    => $this->notes,
			'asked'    => 0,
			'taken'    => array(),
		);
	}

	/**
	 * Content of a picture that can be used.
	 *
	 * @param string $url Address.
	 * @return string|\WP_Error
	 */
	public function picture( string $url ) {
		$file = $this->get( $url, 'picture' );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		return null === Picture::type( $file['body'] ) ? self::error( 'wrong_type' ) : $file['body'];
	}

	/**
	 * Loads one file.
	 *
	 * @param string $url  Address.
	 * @param string $kind page, sheet or picture.
	 * @return array{url:string,body:string}|\WP_Error
	 */
	private function get( string $url, string $kind ) {
		if ( microtime( true ) > $this->end ) {
			return self::error( 'time' );
		}
		// Before robots.txt is asked for, which WebSource::get() does first.
		if ( ! Url::allowed( $url, true ) ) {
			return self::error( 'not_public' );
		}
		list( $accept, $limit, $types ) = array(
			'page'    => array( 'text/html,application/xhtml+xml', self::PAGE_BYTES, array( 'text/html', 'application/xhtml+xml' ) ),
			'sheet'   => array( 'text/css', self::SHEET_BYTES, array( 'text/css' ) ),
			'picture' => array( implode( ',', array_keys( Picture::TYPES ) ), self::PICTURE_BYTES, array() ),
		)[ $kind ];
		$file                           = WebSource::get( $url, $accept, $limit + 1 );
		if ( 'ok' !== $file['status'] ) {
			return self::error( $file['status'] );
		}
		if ( strlen( $file['body'] ) > $limit ) {
			return self::error( 'too_large' );
		}
		// Of a picture the content counts, see picture().
		if ( $types && ! in_array( $file['type'] ?? '', $types, true ) ) {
			return self::error( 'wrong_type' );
		}
		return array(
			'url'  => $file['final'],
			'body' => $file['body'],
		);
	}

	/**
	 * Remembers a file that could not be read.
	 *
	 * @param string    $url   Address.
	 * @param \WP_Error $error Reason.
	 */
	private function note( string $url, \WP_Error $error ): void {
		$this->notes[] = $url . ': ' . $error->get_error_message();
	}

	/**
	 * Error with a reason a person can act on.
	 *
	 * @param string $code Status of WebSource::get(), or one of this class.
	 */
	private static function error( string $code ): \WP_Error {
		$texts = array(
			'not_public'        => __( 'This address cannot be fetched (not public).', 'autonewshost' ),
			'redirect_rejected' => __( 'The address leads to another website or to one that is not public. Enter the final address.', 'autonewshost' ),
			'robots_blocked'    => __( 'The website does not allow this in its robots.txt.', 'autonewshost' ),
			'crawl_delay'       => __( 'The site asks for a crawl delay that is too long.', 'autonewshost' ),
			'network_error'     => __( 'The website did not answer in time.', 'autonewshost' ),
			'http_error'        => __( 'The website refused the request or reported an error.', 'autonewshost' ),
			'too_large'         => __( 'The file is too large.', 'autonewshost' ),
			'wrong_type'        => __( 'The file has a type that cannot be read here.', 'autonewshost' ),
			'time'              => __( 'Not loaded, because reading took too long.', 'autonewshost' ),
		);
		return new \WP_Error( 'anh_website_' . $code, $texts[ $code ] ?? $texts['http_error'] );
	}
}
