<?php
/**
 * Feeds with whitespace or a byte order mark in front of the XML declaration (issue #619).
 *
 * A small server on this machine serves the feed, so WordPress's own feed reading runs as on a
 * real site; only the address is local.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- The test serves its feed itself.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_fsockopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- The test serves its feed itself.

use Autonewshost\Newsdesk\Data\Schema;
use Autonewshost\Newsdesk\Fetch\Fetcher;
use Autonewshost\Newsdesk\Sources\Importer;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Seeder;

/**
 * The fetch stage reads such a feed and reports broken XML as before.
 */
class FetcherFeedTest extends WP_UnitTestCase {

	private int $newsroom;

	/**
	 * Handle of the local server, null while none runs.
	 *
	 * @var resource|null
	 */
	private $server = null;

	private string $folder = '';

	private int $port = 0;

	private static int $count = 0;

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		Autonewshost\Data\Installer::maybe_upgrade();
		$this->newsroom = Repository::save_newsroom(
			array(
				'key'  => Seeder::DEFAULT_KEY,
				'name' => 'General',
			)
		);
		// The feed comes from this machine, which WordPress otherwise refuses to request.
		add_filter( 'http_request_host_is_external', '__return_true' );
	}

	public function tear_down(): void {
		$this->stop_server();
		remove_all_filters( 'http_request_host_is_external' );
		remove_all_filters( 'http_allowed_safe_ports' );
		parent::tear_down();
	}

	/**
	 * A feed as some sites send it.
	 */
	private static function feed(): string {
		$date = gmdate( 'D, d M Y H:i:s', time() - 3600 ) . ' +0000';
		return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<rss version=\"2.0\"><channel><title>Beispiel</title><language>de</language>"
			. '<item><title>Brand in Graz</title><link>https://example.org/brand</link>'
			. "<description>Die Feuerwehr war im Einsatz.</description><pubDate>{$date}</pubDate></item>"
			. '</channel></rss>';
	}

	/**
	 * Bodies that are a feed in effect.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function readable(): array {
		$feed = self::feed();
		return array(
			'Leerzeilen'          => array( "\n\n" . $feed ),
			'Leerzeichen'         => array( '  ' . $feed ),
			'BOM'                 => array( "\xEF\xBB\xBF" . $feed ),
			'BOM und Leerzeichen' => array( "\xEF\xBB\xBF \n\n" . $feed ),
		);
	}

	/**
	 * @dataProvider readable
	 *
	 * @param string $body What the site sends.
	 */
	public function test_a_feed_is_read_despite_whitespace_or_bom_before_the_declaration( string $body ): void {
		$source = $this->source( $body );
		$result = Fetcher::fetch_source( get_post( $source ), time() );

		$this->assertSame( 1, $result['new'], (string) get_post_meta( $source, 'anh_nd_last_error', true ) );
		$this->assertSame( '', (string) get_post_meta( $source, 'anh_nd_last_error', true ) );
		$this->assertSame( 1, (int) get_post_meta( $source, 'anh_nd_last_count', true ) );
	}

	/**
	 * A valid feed arrives unchanged.
	 */
	public function test_a_readable_feed_gives_the_same_result(): void {
		$source = $this->source( self::feed() );
		$result = Fetcher::fetch_source( get_post( $source ), time() );

		$this->assertSame( 1, $result['new'], (string) get_post_meta( $source, 'anh_nd_last_error', true ) );
		$this->assertSame( '', (string) get_post_meta( $source, 'anh_nd_last_error', true ) );
	}

	/**
	 * Really broken XML keeps failing, with a message beside it.
	 */
	public function test_broken_xml_is_reported_as_before(): void {
		$source = $this->source( "\n" . '<?xml version="1.0"?><rss version="2.0"><channel><title>Beispiel</channel>' );
		$result = Fetcher::fetch_source( get_post( $source ), time() );

		$this->assertSame( 0, $result['new'] );
		$this->assertNotSame( '', (string) get_post_meta( $source, 'anh_nd_last_error', true ) );
	}

	/**
	 * A source whose address serves the given body.
	 *
	 * @param string $body Body of the answer.
	 */
	private function source( string $body ): int {
		$url = $this->serve( $body );
		$id  = Importer::create(
			array(
				'feed_url' => $url,
				'title'    => 'Beispiel',
				'site_url' => '',
			),
			false,
			$this->newsroom
		);
		$this->assertIsInt( $id );
		return (int) $id;
	}

	/**
	 * Starts the local server once and writes the body as a file.
	 *
	 * @param string $body Body of the answer.
	 */
	private function serve( string $body ): string {
		if ( null === $this->server ) {
			$this->start_server();
		}
		++self::$count;
		$name = 'feed-' . self::$count . '.xml';
		file_put_contents( $this->folder . '/' . $name, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A file the test serves.
		return 'http://127.0.0.1:' . $this->port . '/' . $name;
	}

	private function start_server(): void {
		$this->folder = (string) sys_get_temp_dir() . '/anh-feed-' . wp_generate_password( 8, false );
		mkdir( $this->folder );
		$this->port  = (int) ( 20000 + wp_rand( 0, 20000 ) );
		$descriptors = array(
			1 => array( 'file', '/dev/null', 'w' ),
			2 => array( 'file', '/dev/null', 'w' ),
		);
		add_filter( 'http_allowed_safe_ports', fn(): array => array( $this->port, 80, 443 ) );
		$this->server = proc_open(
			array( PHP_BINARY, '-S', '127.0.0.1:' . $this->port, '-t', $this->folder ),
			$descriptors,
			$pipes
		);
		for ( $try = 0; $try < 100; $try++ ) {
			$socket = @fsockopen( '127.0.0.1', $this->port, $errno, $error, 0.1 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Until the server listens.
			if ( is_resource( $socket ) ) {
				fclose( $socket );
				return;
			}
			usleep( 50000 );
		}
		$this->fail( 'Der lokale Server für den Feed startet nicht.' );
	}

	private function stop_server(): void {
		if ( is_resource( $this->server ) ) {
			proc_terminate( $this->server );
			proc_close( $this->server );
		}
		$this->server = null;
		if ( '' === $this->folder || ! is_dir( $this->folder ) ) {
			return;
		}
		foreach ( (array) glob( $this->folder . '/*' ) as $file ) {
			unlink( (string) $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Files of the test.
		}
		rmdir( $this->folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Folder of the test.
	}
}
