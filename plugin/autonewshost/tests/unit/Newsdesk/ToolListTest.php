<?php
/**
 * Fetching and ticking the tools of the connectors (#516), against made-up answers only.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Connectors\Admin;
use Autonewshost\Newsdesk\Connectors\Connector;
use Autonewshost\Newsdesk\Connectors\Repository;
use Autonewshost\Newsdesk\Connectors\ToolList;
use Autonewshost\Newsdesk\Fetch\ConnectorSource;
use Autonewshost\Newsdesk\Mcp\Client;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AiWpStubs.php';
require_once __DIR__ . '/Support/AdminWpStubs.php';

final class ToolListTest extends TestCase {

	/** @var array<int,array<int,mixed>> Pages of tools/list: names or full entries. */
	private array $pages = array();

	private int $status = 200;

	private int $listed = 0;

	private bool $endless = false;

	protected function setUp(): void {
		anh_nd_test_reset();
		Client::$resolve = false;
		$this->pages     = array();
		$this->status    = 200;
		$this->listed    = 0;
		$this->endless   = false;
		$GLOBALS['anh_nd_ai_calls'] = array();
		$GLOBALS['anh_nd_ai_http']  = function ( string $url, array $args ): array {
			$body = json_decode( (string) ( $args['body'] ?? '' ), true ) ?: array();
			if ( 'initialize' === ( $body['method'] ?? '' ) ) {
				return array( $this->status, array( 'result' => array() ) );
			}
			if ( 'tools/list' !== ( $body['method'] ?? '' ) ) {
				return array( 202, '' );
			}
			++$this->listed;
			$page   = (int) ( $body['params']['cursor'] ?? 0 );
			$result = array( 'tools' => array_map( static fn( $t ) => is_array( $t ) ? $t : array( 'name' => $t ), $this->pages[ $page ] ?? array() ) );
			if ( $this->endless || isset( $this->pages[ $page + 1 ] ) ) {
				$result['nextCursor'] = (string) ( $page + 1 );
			}
			return array( 200, array( 'result' => $result ) );
		};
	}

	private function connector( string $service, array $over = array() ): Connector {
		$k = Admin::new_connector( $service );
		return Repository::save( $k->with( array_merge( array( 'token' => 'TOKEN-0123456789', 'url' => '' !== $k->url ? $k->url : 'https://tools.example.org/mcp' ), $over ) ) );
	}

	private function fetch( Connector $k ): Connector {
		ToolList::fetch( Repository::get( $k->id ) );
		return Repository::get( $k->id );
	}

	public function test_the_first_fetch_reads_all_pages_and_ticks_all_names_unchanged(): void {
		$this->pages = array( array( 'tavily_search', 'tavily_extract' ), array( 'tavily_research', 'ns/do.thing' ) );
		$k           = $this->fetch( $this->connector( 'tavily' ) );
		$this->assertSame( array( 'tavily_search', 'tavily_extract', 'tavily_research', 'ns/do.thing' ), $k->listed() );
		$this->assertSame( $k->listed(), ToolList::offered( $k ) );
	}

	public function test_a_server_that_never_stops_paging_is_cut_off(): void {
		$this->pages   = array( array( 'a' ) );
		$this->endless = true;
		$k             = $this->connector( 'custom' );
		$this->assertSame( 'unusable', ToolList::fetch( $k ) );
		$this->assertSame( Client::MAX_PAGES, $this->listed );
		$this->assertNull( ToolList::offered( $k ) );
	}

	public function test_fal_is_ticked_without_the_locked_tools(): void {
		$this->pages = array( array( 'search_models', 'run_model', 'upload_file', 'library_update', 'submit_jobs' ) );
		$k           = $this->fetch( $this->connector( 'fal' ) );
		$this->assertSame( array( 'search_models' ), $k->listed() );
		$this->assertSame( 'never', ToolList::lock( $k, 'library_update' ) );
		$this->assertSame( 'switch', ToolList::lock( $k, 'run_model' ) );

		$ticked = Admin::apply_post( $k, array( 'boxes' => '1', 'tools' => array( 'search_models', 'run_model', 'library_update' ) ) );
		$this->assertSame( array( 'search_models' ), $ticked->allowed() );
		$this->assertSame( array(), $ticked->paid(), 'paid tools need the switch' );
		$on = Admin::apply_post( $k, array( 'select' => 'all', 'extended' => '1' ) );
		$this->assertSame( array( 'search_models', 'run_model', 'upload_file' ), $on->listed() );
	}

	public function test_elevenlabs_is_ticked_like_the_others(): void {
		$this->pages = array( array( 'creative_list_voices', 'creative_generate_image', 'creative_delete_brand_kit', 'account_get_usage' ) );
		$k           = $this->fetch( $this->connector( 'elevenlabs' ) );
		$this->assertCount( 4, $k->listed() );
		$this->assertSame( array( 'creative_list_voices', 'account_get_usage' ), Admin::apply_post( $k, array( 'select' => 'read' ) )->listed() );
		$this->assertSame( array( 'creative_generate_image', 'creative_delete_brand_kit' ), ToolList::risky( $k, $k->listed() ) );
	}

	public function test_a_later_fetch_keeps_the_selection_and_shows_the_difference(): void {
		$this->pages = array( array( 'alpha', 'beta' ) );
		$k           = $this->fetch( $this->connector( 'custom' ) );
		$k           = Repository::save( Admin::apply_post( $k, array( 'boxes' => '1', 'tools' => array( 'beta' ), 'f' => array( 'url' => $k->url ) ) ) );
		$this->pages = array( array( 'alpha', 'gamma' ) );
		$k           = $this->fetch( $k );
		$this->assertSame( array( 'beta' ), $k->listed() );
		$this->assertSame( array( 'gamma' ), ToolList::of( $k )['new'] );
		$this->assertStringContainsString( 'beta', implode( ' ', Admin::warning_lines( $k ) ) );
	}

	public function test_a_failed_fetch_keeps_list_and_selection_and_says_why(): void {
		$this->pages  = array( array( 'alpha' ) );
		$k            = $this->fetch( $this->connector( 'custom' ) );
		$this->status = 401;
		$this->assertSame( 'rejected', ToolList::fetch( $k ) );
		$this->assertSame( array( 'alpha' ), Repository::get( $k->id )->listed() );
		$this->assertSame( array( 'alpha' ), ToolList::offered( $k ) );
		$this->assertStringContainsString( 'rejected the token', implode( ' ', Admin::warning_lines( $k ) ) );

		$this->status = 200;
		$this->pages  = array( array() );
		$this->assertSame( 'empty', ToolList::fetch( $k ) );
		$this->assertSame( array( 'alpha' ), Repository::get( $k->id )->listed() );
	}

	public function test_an_update_replaces_former_defaults_and_nothing_else(): void {
		$old = array(
			'apify'  => 'apify--rag-web-browser',
			'tavily' => 'tavily-search,tavily-extract',
			'fal'    => 'search_models,get_model_schema,get_pricing,search_docs,recommend_model',
		);
		$ids = array();
		foreach ( $old as $service => $tools ) {
			$ids[ $service ] = $this->connector( $service, array( 'tools' => $tools ) )->id;
		}
		$own = $this->connector( 'tavily', array( 'tools' => 'tavily-search' ) )->id;
		Repository::replace_old_presets();
		$this->assertSame( array( 'apify--web-search', 'apify--web-fetch' ), Repository::get( $ids['apify'] )->listed() );
		$this->assertSame( array( 'tavily_search', 'tavily_extract', 'tavily_map' ), Repository::get( $ids['tavily'] )->listed() );
		$this->assertContains( 'estimate_cost', Repository::get( $ids['fal'] )->listed() );
		$this->assertNotContains( 'get_pricing', Repository::get( $ids['fal'] )->listed() );
		$this->assertSame( array( 'tavily-search' ), Repository::get( $own )->listed() );
	}

	public function test_with_everything_ticked_the_search_uses_the_search_tool(): void {
		foreach (
			array(
				'apify'  => array( array( 'search-actors', 'search-apify-docs', 'apify--web-search', 'apify--web-fetch' ), 'apify--web-search' ),
				'tavily' => array( array( 'tavily_research', 'tavily_search' ), 'tavily_search' ),
			) as $service => list( $names, $wanted )
		) {
			anh_nd_test_reset();
			$this->pages = array(
				array_map(
					static fn( string $n ): array => array(
						'name'        => $n,
						'inputSchema' => array( 'type' => 'object', 'properties' => array( 'query' => array( 'type' => 'string' ) ) ),
					),
					$names
				),
			);
			$this->fetch( $this->connector( $service, array( 'enabled' => true, 'per_day' => 5, 'max_calls' => 3, 'cost_limit' => '5', 'run_cap' => '0.5' ) ) );
			$used = '';
			$list = $GLOBALS['anh_nd_ai_http'];
			$GLOBALS['anh_nd_ai_http'] = static function ( string $url, array $args ) use ( $list, &$used ): array {
				$body = json_decode( (string) $args['body'], true );
				if ( 'tools/call' !== ( $body['method'] ?? '' ) ) {
					return $list( $url, $args );
				}
				$used = $body['params']['name'];
				return array( 200, array( 'result' => array( 'content' => array() ) ) );
			};
			ConnectorSource::set_client_factory( null );
			ConnectorSource::search( 'budget' );
			$GLOBALS['anh_nd_ai_http'] = $list;
			$this->assertSame( $wanted, $used, $service );
		}
	}

	public function test_an_own_connector_uses_only_the_chosen_tool_once_fetched(): void {
		$this->pages = array( array( 'site_search', 'do_research' ) );
		$k           = $this->fetch( $this->connector( 'custom', array( 'enabled' => true, 'per_day' => 5, 'max_calls' => 3, 'cost_limit' => '5' ) ) );
		ConnectorSource::set_client_factory( null );
		$this->assertFalse( ConnectorSource::available( 'search' ), 'nothing chosen yet' );
		Repository::save( $k->with( array( 'search_tool' => 'do_research' ) ) );
		$this->assertTrue( ConnectorSource::available( 'search' ) );
	}

	public function test_an_own_list_keeps_the_tool_it_searched_with(): void {
		$this->pages = array( array( 'site_search', 'do_research' ) );
		$k           = $this->fetch( $this->connector( 'custom', array( 'tools' => 'site_search' ) ) );
		$this->assertSame( array( 'site_search' ), $k->listed() );
		$this->assertSame( 'site_search', $k->search_tool );
	}
}
