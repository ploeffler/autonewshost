<?php
/**
 * What a web page says about its look and its owner.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Webauftritt;

use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- names of the DOM.

/**
 * Reads one page. Nothing is loaded and no script runs.
 */
final class Html {

	private const MAX_TEXT = 4000;

	/**
	 * Pages about the owner by path or text of the link, in some languages. Pages about the team
	 * are left out: nobody is taken over.
	 */
	private const ABOUT = '/(?<!\p{L})(?:(?:ü|ue|u)ber[ _-]?(?:uns|mich)|wer[ _-]wir[ _-]sind|about(?:[ _-]?us)?|leitbild|mission|blattlinie|selbstverst(?:ä|ae)ndnis|qui[ _-]sommes[ _-]nous|(?:à|a)[ _-]propos|chi[ _-]siamo|sobre[ _-]nosotros|quienes[ _-]somos|over[ _-]ons|o[ _-]nas)(?!\p{L})/iu';

	/**
	 * Queries on the page.
	 *
	 * @var \DOMXPath
	 */
	private \DOMXPath $xpath;

	/**
	 * Address relative references start from.
	 *
	 * @var string
	 */
	private string $base;

	/**
	 * Content of the meta elements by name or property, in lower case; the first one counts.
	 *
	 * @var array<string,string>
	 */
	private array $meta = array();

	/**
	 * Reads a page.
	 *
	 * @param string $html Content.
	 * @param string $url  Its address.
	 */
	public function __construct( string $html, public readonly string $url ) {
		$dom      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . ( '' === trim( $html ) ? '<html></html>' : $html ), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$this->xpath = new \DOMXPath( $dom );
		$base        = $this->first( '//base/@href' );
		$this->base  = '' === $base ? $url : Url::absolute( $url, $base );
		foreach ( $this->xpath->query( '//meta[@content]' ) as $meta ) {
			$name = strtolower( trim( $meta->getAttribute( 'name' ) . $meta->getAttribute( 'property' ) . $meta->getAttribute( 'http-equiv' ) ) );
			$text = self::line( $meta->getAttribute( 'content' ) );
			if ( '' !== $name && '' !== $text ) {
				$this->meta[ $name ] ??= $text;
			}
		}
	}

	/**
	 * Name of the website.
	 *
	 * @return array{value:string,place:string,url:string}|null
	 */
	public function name(): ?array {
		return $this->from_meta( array( 'og:site_name', 'application-name' ) )
			?? $this->found( (string) ( $this->organization()['name'] ?? '' ), 'JSON-LD' )
			?? $this->found( $this->title(), '<title>' );
	}

	/**
	 * Description of the website.
	 *
	 * @return array{value:string,place:string,url:string}|null
	 */
	public function description(): ?array {
		return $this->from_meta( array( 'description', 'og:description' ) );
	}

	/**
	 * Language as a code such as "de".
	 *
	 * @return array{value:string,place:string,url:string}|null
	 */
	public function language(): ?array {
		foreach ( array(
			'<html lang>'      => $this->first( '/html/@lang' ),
			'content-language' => $this->meta['content-language'] ?? '',
			'og:locale'        => $this->meta['og:locale'] ?? '',
		) as $place => $tag ) {
			if ( preg_match( '/^([a-z]{2,3})(?:[_-]|$)/', strtolower( $tag ), $match ) ) {
				return $this->found( $match[1], $place );
			}
		}
		return null;
	}

	/**
	 * Content of the element theme-color.
	 */
	public function theme_color(): string {
		return $this->meta['theme-color'] ?? '';
	}

	/**
	 * Title of the page.
	 */
	public function title(): string {
		return self::line( $this->first( '//head/title' ) );
	}

	/**
	 * Styles written into the page.
	 */
	public function styles(): string {
		$css = '';
		foreach ( $this->xpath->query( '//style' ) as $style ) {
			$css .= $style->textContent . "\n";
		}
		foreach ( $this->xpath->query( '//@style' ) as $style ) {
			$css .= 'x{' . $style->nodeValue . "}\n";
		}
		return $css;
	}

	/**
	 * Addresses of the own stylesheets, the most telling ones first: those of the website before
	 * those of other domains, where many themes lie too, and both before those of plugins.
	 *
	 * @return string[]
	 */
	public function stylesheets(): array {
		$sheets = array();
		foreach ( $this->xpath->query( '//link[@href]' ) as $link ) {
			$url = $this->absolute( $link->getAttribute( 'href' ) );
			if ( ! preg_match( '/(?:^|\s)stylesheet(?:\s|$)/i', $link->getAttribute( 'rel' ) ) || preg_match( '/print/i', $link->getAttribute( 'media' ) ) || '' === $url || self::fonts_in( $url ) || preg_match( '/font-?awesome|dashicons|\bicons?\b/i', $url ) ) {
				continue;
			}
			$sheets[ $url ] ??= ( Url::same_site( $this->url, $url ) ? 0 : 2 )
				+ ( preg_match( '#/wp-includes/|/plugins/|/vendor/|bootstrap|jquery#i', $url ) ? 4 : 0 )
				+ ( preg_match( '#/themes?/|style|main|theme|app#i', $url ) ? 0 : 1 );
		}
		asort( $sheets );
		return array_map( 'strval', array_keys( $sheets ) );
	}

	/**
	 * Names of the typefaces in links to a font service.
	 *
	 * @return string[]
	 */
	public function linked_fonts(): array {
		$names = array();
		foreach ( $this->xpath->query( '//link/@href' ) as $href ) {
			array_push( $names, ...self::fonts_in( $this->absolute( $href->nodeValue ) ) );
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Addresses that may be the logo, the best first. Vector files are left out.
	 *
	 * @return string[]
	 */
	public function logos(): array {
		$logo  = $this->organization()['logo'] ?? '';
		$logo  = is_array( $logo ) ? ( $logo['url'] ?? $logo['contentUrl'] ?? '' ) : $logo;
		$found = array();
		$lower = 'translate(concat(@class," ",@id," ",@alt," ",@src," ",../@class," ",../../@class),"LOGO","logo")';
		foreach ( $this->xpath->query( "//header//img[contains($lower,'logo')] | //img[contains(translate(concat(@class,' ',@id,' ',../@class),'LOGO','logo'),'logo')]" ) as $img ) {
			$found[] = $this->source( $img );
		}
		$found[] = is_string( $logo ) ? $this->absolute( $logo ) : '';
		foreach ( $this->xpath->query( '//link[contains(@rel,"apple-touch-icon")]/@href' ) as $icon ) {
			$found[] = $this->absolute( $icon->nodeValue );
		}
		return self::pictures( $found );
	}

	/**
	 * Whether the only logo is a vector file.
	 */
	public function vector_logo(): bool {
		return ! $this->logos() && $this->xpath->query( '//header//*[local-name()="svg"] | //header//img[contains(@src,".svg")]' )->length > 0;
	}

	/**
	 * Address of the picture for previews, empty without one.
	 */
	public function preview(): string {
		return self::pictures( array( $this->absolute( $this->meta['og:image'] ?? $this->meta['og:image:url'] ?? $this->meta['twitter:image'] ?? '' ) ) )[0] ?? '';
	}

	/**
	 * Addresses of pictures in the content.
	 *
	 * @return string[]
	 */
	public function images(): array {
		$found = array();
		foreach ( $this->xpath->query( '//img[not(ancestor::header) and not(ancestor::footer) and not(ancestor::nav)]' ) as $img ) {
			$width = $img->getAttribute( 'width' );
			if ( ! preg_match( '/logo|icon|avatar|portrait|gravatar|pixel/i', $img->getAttribute( 'class' ) . $img->getAttribute( 'src' ) ) && ( '' === $width || (int) $width >= 300 ) ) {
				$found[] = $this->source( $img );
			}
		}
		return self::pictures( $found );
	}

	/**
	 * Addresses of pages of the same website about its owner.
	 *
	 * @return string[]
	 */
	public function about(): array {
		$found = array();
		foreach ( $this->xpath->query( '//a[@href]' ) as $link ) {
			$url = (string) strtok( $this->absolute( $link->getAttribute( 'href' ) ), '#' );
			if ( '' !== $url && rtrim( $url, '/' ) !== rtrim( $this->url, '/' ) && Url::same_site( $this->url, $url )
				&& preg_match( self::ABOUT, rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) . ' ' . self::line( $link->textContent ) ) ) {
				$found[] = $url;
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Whether the owner reserves text and data mining.
	 */
	public function reserved(): bool {
		return '1' === ( $this->meta['tdm-reservation'] ?? '' );
	}

	/**
	 * Readable text without navigation, forms and scripts.
	 */
	public function text(): string {
		$text = '';
		foreach ( $this->xpath->query( '//body//text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::template or ancestor::nav or ancestor::footer or ancestor::form or ancestor::*[local-name()="svg"])]' ) as $node ) {
			$text .= $node->nodeValue . ' ';
			if ( strlen( $text ) > 10 * self::MAX_TEXT ) {
				break;
			}
		}
		return mb_substr( self::line( $text ), 0, self::MAX_TEXT );
	}

	/**
	 * First named organisation or website in the structured data. People are not read.
	 *
	 * @return array<string,mixed>
	 */
	private function organization(): array {
		foreach ( $this->xpath->query( '//script[@type="application/ld+json"]' ) as $script ) {
			$data = json_decode( $script->textContent, true );
			$data = is_array( $data ) ? $data : array();
			foreach ( array( $data, ...array_values( is_array( $data['@graph'] ?? null ) ? $data['@graph'] : $data ) ) as $entry ) {
				if ( is_array( $entry ) && is_string( $entry['name'] ?? null ) && array_intersect( array( 'Organization', 'NewsMediaOrganization', 'LocalBusiness', 'Corporation', 'WebSite' ), array_filter( (array) ( $entry['@type'] ?? '' ), 'is_string' ) ) ) {
					return $entry;
				}
			}
		}
		return array();
	}

	/**
	 * The first meta element that has a text.
	 *
	 * @param string[] $names Names.
	 * @return array{value:string,place:string,url:string}|null
	 */
	private function from_meta( array $names ): ?array {
		foreach ( $names as $name ) {
			if ( isset( $this->meta[ $name ] ) ) {
				return $this->found( $this->meta[ $name ], $name );
			}
		}
		return null;
	}

	/**
	 * A found text with its place, null for an empty one.
	 *
	 * @param string $value Text.
	 * @param string $place Where on the page.
	 * @return array{value:string,place:string,url:string}|null
	 */
	private function found( string $value, string $place ): ?array {
		$value = self::line( $value );
		return '' === $value ? null : Proposal::item( $value, $place, $this->url );
	}

	/**
	 * Address of a picture element, also of one that a script would load later.
	 *
	 * @param \DOMElement $img Element.
	 */
	private function source( \DOMElement $img ): string {
		foreach ( array( 'data-src', 'data-lazy-src', 'src' ) as $name ) {
			$src = $img->getAttribute( $name );
			if ( '' !== $src && ! str_starts_with( $src, 'data:' ) ) {
				return $this->absolute( $src );
			}
		}
		return '';
	}

	/**
	 * Unique addresses without those of vector files and animations.
	 *
	 * @param string[] $urls Addresses.
	 * @return string[]
	 */
	private static function pictures( array $urls ): array {
		return array_values( array_unique( array_filter( $urls, static fn( string $url ): bool => '' !== $url && ! preg_match( '/\.(?:svgz?|gif|ico)$/i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) ) );
	}

	/**
	 * Names of typefaces in the address of a font service, empty for any other address.
	 *
	 * @param string $url Address.
	 * @return string[]
	 */
	private static function fonts_in( string $url ): array {
		if ( ! in_array( Url::host( $url ), array( 'fonts.googleapis.com', 'fonts.bunny.net' ), true ) ) {
			return array();
		}
		preg_match_all( '/[?&]family=([^&]+)/', $url, $found );
		$names = array();
		foreach ( $found[1] as $list ) {
			foreach ( explode( '|', urldecode( $list ) ) as $name ) {
				$names[] = ucwords( str_replace( '-', ' ', trim( explode( ':', $name )[0] ) ) );
			}
		}
		return $names ? $names : array( '' );
	}

	/**
	 * A web address from a reference, empty for anything else.
	 *
	 * @param string $reference Reference.
	 */
	private function absolute( string $reference ): string {
		$reference = trim( $reference );
		$url       = '' === $reference || str_starts_with( $reference, '#' ) ? '' : Url::absolute( $this->base, $reference );
		return preg_match( '#^https?://#i', $url ) && strlen( $url ) <= 2000 ? $url : '';
	}

	/**
	 * Text of the first node of a query.
	 *
	 * @param string $query Query.
	 */
	private function first( string $query ): string {
		$node = $this->xpath->query( $query )->item( 0 );
		return $node ? trim( (string) $node->nodeValue ) : '';
	}

	/**
	 * Text on one line.
	 *
	 * @param string $text Text.
	 */
	private static function line( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', mb_scrub( $text, 'UTF-8' ) ) );
	}
}
