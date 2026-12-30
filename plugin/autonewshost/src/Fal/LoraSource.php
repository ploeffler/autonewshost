<?php
/**
 * Where a LoRA comes from: Hugging Face, an address or an uploaded file.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Newsdesk\Fetch\Url;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- local files that can be too large for the memory.

/**
 * Only the head of a file elsewhere is read; fal loads the rest itself. Uploaded files lie in a
 * folder that is closed to visitors, under a name nobody can guess.
 */
final class LoraSource {

	/**
	 * Folder of the uploaded files below the uploads.
	 */
	public const FOLDER = 'anh-lora';

	private const HUB           = 'https://huggingface.co/';
	private const MAX_REDIRECTS = 5;
	private const TIMEOUT       = 20;

	// Files elsewhere.

	/**
	 * Finds the one LoRA of a repository at Hugging Face. The address names its present version,
	 * so fal later loads the file that was checked here.
	 *
	 * @param string $name Owner/name.
	 * @return array{url:string,licence:string,base:string}|\WP_Error `licence` and `base` as the repository names them.
	 */
	public static function hub( string $name ) {
		if ( ! preg_match( '#^[A-Za-z0-9][\w.-]{0,95}/[A-Za-z0-9][\w.-]{0,95}$#D', $name ) ) {
			return self::error( __( 'Enter the name at Hugging Face as owner/name.', 'autonewshost' ) );
		}
		$response = self::get( self::HUB . 'api/models/' . $name, array(), 2097152 );
		if ( is_wp_error( $response ) && ! preg_match( '/HTTP 40[134]/', $response->get_error_message() ) ) {
			return $response; // Too many requests, for example, say nothing about the repository.
		}
		$data    = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		$version = is_array( $data ) ? (string) ( $data['sha'] ?? '' ) : '';
		if ( ! preg_match( '/^[0-9a-f]{40}$/D', $version ) || ! empty( $data['private'] ) || ! empty( $data['gated'] ) ) {
			return self::error( __( 'Hugging Face shows no public repository of this name. Private and gated ones do not work; upload the file instead.', 'autonewshost' ) );
		}
		$files = array_filter( array_column( is_array( $data['siblings'] ?? null ) ? $data['siblings'] : array(), 'rfilename' ), array( self::class, 'named' ) );
		if ( 1 !== count( $files ) ) {
			return self::error(
				$files
					? __( 'This repository has several .safetensors files. Choose one there and enter its address.', 'autonewshost' )
					: __( 'This repository has no .safetensors file.', 'autonewshost' )
			);
		}
		$card = is_array( $data['cardData'] ?? null ) ? $data['cardData'] : array();
		$text = static function ( string ...$keys ) use ( $card ): string {
			foreach ( $keys as $key ) {
				$value = is_array( $card[ $key ] ?? null ) ? reset( $card[ $key ] ) : ( $card[ $key ] ?? '' );
				if ( is_string( $value ) && '' !== trim( $value ) && 'other' !== $value ) {
					return mb_substr( sanitize_text_field( $value ), 0, 100 );
				}
			}
			return '';
		};
		return array(
			'url'     => self::HUB . $name . '/resolve/' . $version . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', (string) reset( $files ) ) ) ),
			'licence' => $text( 'license_name', 'license' ),
			'base'    => $text( 'base_model' ),
		);
	}

	/**
	 * Address as a person enters it, ready to be loaded from.
	 *
	 * @param string $url Address.
	 * @return string|\WP_Error
	 */
	public static function address( string $url ) {
		$url = trim( $url );
		if ( strlen( $url ) > 2000 || preg_match( '/[\s\x00-\x1f"\'<>\\\\]/', $url ) || ! self::is_public( $url ) ) {
			return self::error( __( 'Enter a public address that starts with https.', 'autonewshost' ) );
		}
		// The page of a file at Hugging Face is not the file.
		return (string) preg_replace( '#^(https://huggingface\.co/[^/]+/[^/]+)/blob/#i', '$1/resolve/', $url );
	}

	/**
	 * Checks a file elsewhere without loading it.
	 *
	 * @param string $url Address.
	 * @return array{print:string,hint:string,size:int}|\WP_Error
	 */
	public static function look( string $url ) {
		$first = self::start( $url, Safetensors::FIRST );
		$size  = is_wp_error( $first ) ? $first : self::size( $first );
		if ( is_wp_error( $size ) ) {
			return $size;
		}
		$found = Safetensors::inspect(
			static function ( int $bytes ) use ( $url, $first ) {
				$response = $bytes > Safetensors::FIRST ? self::start( $url, $bytes ) : $first;
				return is_wp_error( $response ) ? $response : substr( wp_remote_retrieve_body( $response ), 0, $bytes );
			},
			$size
		);
		return is_wp_error( $found ) ? $found : $found + array( 'size' => $size );
	}

	/**
	 * Loads the first bytes of a file.
	 *
	 * @param string $url   Address.
	 * @param int    $bytes Number of bytes.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function start( string $url, int $bytes ) {
		return self::get( $url, array( 'Range' => 'bytes=0-' . ( $bytes - 1 ) ), $bytes );
	}

	/**
	 * Size of the whole file.
	 *
	 * @param array<string,mixed> $response Answer from start().
	 * @return int|\WP_Error
	 */
	private static function size( array $response ) {
		$range = (string) wp_remote_retrieve_header( $response, 'content-range' );
		$whole = 206 === (int) wp_remote_retrieve_response_code( $response ) ? ( preg_match( '#/(\d+)$#D', $range, $m ) ? $m[1] : '' ) : (string) wp_remote_retrieve_header( $response, 'content-length' );
		return ctype_digit( $whole ) ? (int) $whole : self::error( __( 'The server does not tell how large the file is, so it cannot be checked. Upload the file instead.', 'autonewshost' ) );
	}

	/**
	 * Loads the start of something. Redirects are followed by hand, so that each address is checked.
	 * Errors never repeat the address, because it can hold a token.
	 *
	 * @param string               $url     Address.
	 * @param array<string,string> $headers Headers.
	 * @param int                  $bytes   Most bytes to load.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function get( string $url, array $headers, int $bytes ) {
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			if ( ! self::is_public( $url ) ) {
				return self::error( __( 'The address leads to a place that is not public.', 'autonewshost' ) );
			}
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 0,
					'limit_response_size' => $bytes,
					'headers'             => $headers + array( 'Accept-Encoding' => 'identity' ),
				)
			);
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$location = $code >= 300 && $code < 400 ? wp_remote_retrieve_header( $response, 'location' ) : '';
			if ( is_string( $location ) && '' !== $location ) {
				$url = \WP_Http::make_absolute_url( $location, $url );
				continue;
			}
			if ( 200 === $code || 206 === $code ) {
				return $response;
			}
			/* translators: %s: error message. */
			return self::error( sprintf( __( 'The file could not be read at this address (%s).', 'autonewshost' ), $code ? 'HTTP ' . $code : __( 'no connection', 'autonewshost' ) ) );
		}
		return self::error( __( 'The file could not be read: too many redirects.', 'autonewshost' ) );
	}

	/**
	 * Whether an address starts with https and leads to a public place. The address of Hugging
	 * Face is fixed and needs no lookup.
	 *
	 * @param string $url Address.
	 */
	private static function is_public( string $url ): bool {
		return str_starts_with( $url, 'https://' ) && Url::allowed( $url, ! str_starts_with( $url, self::HUB ) );
	}

	/**
	 * Name of the file in an address, without the query, which can hold a token.
	 *
	 * @param string $url Address.
	 */
	public static function label( string $url ): string {
		$name = sanitize_text_field( rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
		return mb_substr( $name . ' (' . (string) wp_parse_url( $url, PHP_URL_HOST ) . ')', 0, 200 );
	}

	// Uploaded files.

	/**
	 * Largest file that can be uploaded here.
	 */
	public static function upload_limit(): int {
		return min( (int) wp_max_upload_size(), Safetensors::MAX_BYTES );
	}

	/**
	 * What to say when a file did not get through.
	 */
	public static function too_large(): string {
		/* translators: %s: size, for example "64 MB". */
		return sprintf( __( 'The file did not arrive. This server takes uploads of up to %s. Use a name at Hugging Face or an address instead, or have the limit raised.', 'autonewshost' ), size_format( self::upload_limit() ) );
	}

	/**
	 * Checks an uploaded file.
	 *
	 * @param mixed $file Entry of $_FILES.
	 * @return array{print:string,hint:string,size:int,path:string,name:string}|\WP_Error
	 */
	public static function uploaded( $file ) {
		$path = is_array( $file ) && is_string( $file['tmp_name'] ?? null ) && UPLOAD_ERR_OK === (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ? $file['tmp_name'] : '';
		if ( '' === $path || ! is_file( $path ) ) {
			return self::error( self::too_large() );
		}
		$name = sanitize_file_name( is_string( $file['name'] ?? null ) ? $file['name'] : '' );
		if ( ! self::named( $name ) ) {
			return self::error( __( 'Only files that end in .safetensors are accepted. Files of the kinds .ckpt, .pt and .bin can hold program code.', 'autonewshost' ) );
		}
		$size  = (int) filesize( $path );
		$found = Safetensors::inspect( static fn( int $bytes ): string => (string) file_get_contents( $path, false, null, 0, $bytes ), $size );
		return is_wp_error( $found ) ? $found : $found + compact( 'size', 'path', 'name' );
	}

	/**
	 * Moves an uploaded file into the closed folder.
	 *
	 * @param string $path Temporary file.
	 * @return string Its new name, empty if that fails.
	 */
	public static function keep( string $path ): string {
		$dir = self::folder();
		wp_mkdir_p( $dir );
		foreach ( array(
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
		) as $name => $content ) {
			if ( ! is_file( $dir . $name ) ) {
				file_put_contents( $dir . $name, $content );
			}
		}
		$name = wp_generate_password( 40, false ) . '.bin';
		// A rename moves it within one disk; between disks PHP copies in small pieces.
		if ( ! is_file( $dir . '.htaccess' ) || ! rename( $path, $dir . $name ) ) {
			return '';
		}
		chmod( $dir . $name, 0600 );
		return $name;
	}

	/**
	 * Path of a kept file, empty if it is gone.
	 *
	 * @param string $name Name from keep().
	 */
	public static function path( string $name ): string {
		$path = self::folder() . basename( $name );
		return '' !== $name && is_file( $path ) ? $path : '';
	}

	/**
	 * The folder, with a slash at the end.
	 */
	private static function folder(): string {
		return wp_upload_dir( null, false )['basedir'] . '/' . self::FOLDER . '/';
	}

	/**
	 * Whether a name ends as it should.
	 *
	 * @param mixed $name File name.
	 */
	private static function named( $name ): bool {
		return is_string( $name ) && str_ends_with( strtolower( $name ), '.safetensors' );
	}

	/**
	 * Error for people.
	 *
	 * @param string $text Message.
	 */
	private static function error( string $text ): \WP_Error {
		return new \WP_Error( 'anh_lora', $text );
	}
}
