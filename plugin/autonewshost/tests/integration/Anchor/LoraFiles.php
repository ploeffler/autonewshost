<?php
/**
 * Invented LoRA files and a stand-in for the places they come from.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\LoraSource;

/**
 * Hosts are IP addresses, because the checks look names up. No request leaves the test.
 */
trait LoraFiles {

	/** Address of a file that can be read. */
	protected static string $good = 'https://93.184.216.34/files/anna.safetensors';

	/**
	 * Files by address; a string that starts with https is a redirect.
	 *
	 * @var array<string,string>
	 */
	protected array $files = array();

	/**
	 * Requests to these places as "address range".
	 *
	 * @var string[]
	 */
	protected array $looked_at = array();

	/** Requests of the upload to fal as "METHOD address" => body. */
	protected array $sent = array();

	/**
	 * A valid file.
	 *
	 * @param array<string,string> $about Free entries of the head.
	 * @param int                  $bytes Bytes of numbers.
	 */
	protected static function lora( array $about = array( 'ss_base_model_version' => 'flux1' ), int $bytes = 64 ): string {
		$head = array(
			'__metadata__' => $about,
			'lora.down'    => array(
				'dtype'        => 'F16',
				'shape'        => array( 4, 4 ),
				'data_offsets' => array( 0, 32 ),
			),
			'lora.up'      => array(
				'dtype'        => 'F16',
				'shape'        => array( 4, 4 ),
				'data_offsets' => array( 32, $bytes ),
			),
		);
		return self::with_head( (string) wp_json_encode( $about ? $head : array_diff_key( $head, array( '__metadata__' => 1 ) ) ), $bytes );
	}

	protected static function with_head( string $head, int $bytes = 64 ): string {
		return pack( 'P', strlen( $head ) ) . $head . str_repeat( 'x', $bytes );
	}

	protected function connect_sources(): void {
		$this->files[ self::$good ] = self::lora();
		add_filter( 'pre_http_request', array( $this, 'answer_source' ), 25, 3 );
	}

	/**
	 * Filter `pre_http_request`.
	 *
	 * @param mixed               $response Answer so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function answer_source( $response, $args, $url ) {
		if ( str_contains( $url, 'files/part' ) ) {
			$this->sent[ $args['method'] . ' ' . $url ] = $args['body'];
			return self::http( $this->answers['part'] ?? array( 200, array( 'etag' => 'e' . strlen( $args['body'] ) ) ) );
		}
		if ( ! str_contains( $url, '93.184.216.34' ) && ! str_contains( $url, 'huggingface.co' ) ) {
			return $response;
		}
		$range             = $args['headers']['Range'] ?? '';
		$this->looked_at[] = trim( "$url $range" );
		$file              = $this->files[ $url ] ?? null;
		if ( null === $file ) {
			return self::http( array( 404, 'Not found' ) );
		}
		if ( '429' === $file ) {
			return self::http( array( 429, '' ) );
		}
		if ( str_starts_with( $file, 'http' ) || str_starts_with( $file, '/' ) ) {
			return self::http( array( 302, '', array( 'location' => $file ) ) );
		}
		if ( ! preg_match( '/^bytes=0-(\d+)$/', $range, $m ) ) {
			return self::http( array( 200, $file ) );
		}
		return self::http( array( 206, substr( $file, 0, $m[1] + 1 ), array( 'content-range' => "bytes 0-{$m[1]}/" . strlen( $file ) ) ) );
	}

	/** Fields of an import. */
	protected static function fields( array $change = array() ): array {
		return $change + array(
			'source'    => 'url',
			'address'   => self::$good,
			'base'      => 'flux-1',
			'trigger'   => 'ANHTOK',
			'scale'     => '0,8',
			'licence'   => 'CC BY 4.0',
			'confirmed' => true,
		);
	}

	/** Uploaded files that are kept, without the two that close the folder. */
	protected static function kept(): array {
		return array_values( array_diff( (array) glob( wp_upload_dir()['basedir'] . '/' . LoraSource::FOLDER . '/*' ), array( wp_upload_dir()['basedir'] . '/' . LoraSource::FOLDER . '/index.php' ) ) );
	}

	/** Records in the database. */
	protected static function records(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'anh\\_lora\\_%' AND option_name NOT LIKE '%.lock'" );
	}
}
