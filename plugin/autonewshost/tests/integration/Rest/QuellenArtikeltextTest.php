<?php
/**
 * Integration test: whoever adds sources chooses whether the article text is loaded (F-B).
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Sources\Catalog;
use Autonewshost\Newsdesk\Sources\Feeds;

require_once __DIR__ . '/RestCase.php';

/**
 * Ready-made lists, addresses, files and sites without a feed.
 */
final class QuellenArtikeltextTest extends RestCase {

	private const BASE = '/redaktion/quellen';

	public function set_up(): void {
		parent::set_up();
		self::login( 'administrator' );
	}

	/**
	 * Stored value of the source with an address: '1' or '' as WordPress keeps bool, null without one.
	 *
	 * @param string $url Address.
	 */
	private static function stored( string $url ): ?string {
		$id = (int) Feeds::owner( $url )['source_id'];
		return metadata_exists( 'post', $id, 'anh_nd_fulltext' ) ? (string) get_post_meta( $id, 'anh_nd_fulltext', true ) : null;
	}

	/**
	 * Sends a form and returns the answer.
	 *
	 * @param string              $path Path below the sources.
	 * @param array<string,mixed> $body Fields.
	 * @return array<string,mixed>
	 */
	private function send( string $path, array $body ): array {
		$response = $this->call( 'POST', self::BASE . $path, array( 'newsroom_id' => $this->ids['home'] ) + $body );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return $response->get_data();
	}

	/**
	 * Choices for the ready-made lists.
	 *
	 * @return array<string,array{0:array<string,mixed>,1:string}>
	 */
	public static function choices(): array {
		return array(
			'on'            => array( array( 'fulltext' => true ), '1' ),
			'off'           => array( array( 'fulltext' => false ), '' ),
			'off as text'   => array( array( 'fulltext' => 'false' ), '' ),
			'without field' => array( array(), '' ),
		);
	}

	/**
	 * @dataProvider choices
	 *
	 * @param array<string,mixed> $choice   Field.
	 * @param string              $expected Stored value of the new sources.
	 */
	public function test_ready_made_lists_follow_the_choice( array $choice, string $expected ): void {
		$region  = (string) array_key_first( Catalog::regions( array( 'agencies' ) ) );
		$entries = Catalog::select( array( 'agencies' ), array( $region ) );
		$body    = array(
			'lists'   => array( 'agencies' ),
			'regions' => array( $region ),
		);
		$this->assertSame( count( $entries ), $this->send( '/pakete', $body + $choice )['created'] );
		foreach ( $entries as $entry ) {
			$this->assertSame( $expected, self::stored( $entry['feed_url'] ) );
		}

		// A second time with the opposite choice: what is there stays as it is.
		$again = $this->send( '/pakete', $body + array( 'fulltext' => '1' !== $expected ) );
		$this->assertSame( array( 0, count( $entries ) ), array( $again['created'], $again['skipped'] ) );
		foreach ( $entries as $entry ) {
			$this->assertSame( $expected, self::stored( $entry['feed_url'] ) );
		}
	}

	public function test_addresses_follow_the_choice(): void {
		$this->send(
			'/import',
			array(
				'urls'     => 'https://on.paper.example/feed',
				'fulltext' => true,
			)
		);
		$this->send(
			'/import',
			array(
				'urls'     => "https://off.paper.example/feed\nhttps://on.paper.example/feed",
				'fulltext' => false,
			)
		);
		$this->send( '/import', array( 'urls' => 'https://none.paper.example/feed' ) );
		$this->assertSame( '1', self::stored( 'https://on.paper.example/feed' ), 'The second import leaves it alone.' );
		$this->assertSame( '', self::stored( 'https://off.paper.example/feed' ) );
		$this->assertSame( '', self::stored( 'https://none.paper.example/feed' ) );
	}

	/**
	 * A file with one source that says yes, one that says no and one that says nothing.
	 *
	 * @param string $name Part of the addresses.
	 */
	private static function file( string $name ): string {
		$source = static fn( string $kind, array $settings ): array => array(
			'feed_url' => "https://$kind.$name.example/feed",
			'title'    => $kind,
		) + $settings;
		return (string) wp_json_encode(
			array(
				'format'  => Autonewshost\Newsdesk\Sources\Exporter::FORMAT,
				'sources' => array(
					$source( 'yes', array( 'settings' => array( 'fulltext' => true ) ) ),
					$source( 'no', array( 'settings' => array( 'fulltext' => false ) ) ),
					$source( 'open', array( 'settings' => array( 'country' => 'AT' ) ) ),
				),
			)
		);
	}

	public function test_a_value_in_a_file_wins_over_the_choice(): void {
		$values = static fn( string $name ): array => array_map( static fn( string $kind ) => self::stored( "https://$kind.$name.example/feed" ), array( 'yes', 'no', 'open' ) );

		$this->send(
			'/import',
			array(
				'file'     => self::file( 'on' ),
				'fulltext' => true,
			)
		);
		$this->assertSame( array( '1', '', '1' ), $values( 'on' ) );

		$this->send(
			'/import',
			array(
				'file'     => self::file( 'off' ),
				'fulltext' => false,
			)
		);
		$this->assertSame( array( '1', '', null ), $values( 'off' ), 'Without a value the default counts, which is off.' );

		// Overwriting takes the settings of the file, the choice is for new sources only.
		$result = $this->send(
			'/import',
			array(
				'file'      => self::file( 'off' ),
				'fulltext'  => true,
				'overwrite' => true,
			)
		);
		$this->assertSame( 3, $result['updated'] );
		$this->assertSame( array( '1', '', null ), $values( 'off' ) );
	}

	public function test_an_opml_file_without_settings_follows_the_choice(): void {
		$this->send(
			'/import',
			array(
				'file'     => '<opml version="2.0"><body><outline type="rss" text="Paper" xmlUrl="https://opml.example/feed"/></body></opml>',
				'fulltext' => true,
			)
		);
		$this->assertSame( '1', self::stored( 'https://opml.example/feed' ) );
	}

	public function test_a_search_follows_the_choice(): void {
		foreach ( array( true, false ) as $choice ) {
			$source = $this->send(
				'',
				array(
					'source_type'  => 'search',
					'feed_url'     => '',
					'search_query' => $choice ? 'floods' : 'storms',
					'fulltext'     => $choice,
				)
			);
			$this->assertSame( $choice, $source['fulltext'] );
		}
	}

	public function test_only_managers_of_the_newsroom_add_lists(): void {
		self::login( 'anh_editor_in_chief', $this->ids['general'] );
		$response = $this->call(
			'POST',
			self::BASE . '/pakete',
			array(
				'newsroom_id' => $this->ids['home'],
				'lists'       => array( 'agencies' ),
				'fulltext'    => true,
			)
		);
		$this->assertSame( 403, $response->get_status() );
	}
}
