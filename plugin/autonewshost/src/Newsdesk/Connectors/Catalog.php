<?php
/**
 * Curated list of connector services (MCP servers) with default settings and the text for "External services".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connectors;

defined( 'ABSPATH' ) || exit;

/**
 * Known services. Extend with the filter anh_nd_connector_catalog (anh_nd_connector_services stays the host map of AI\Connectors).
 */
final class Catalog {

	/**
	 * Services by key. Each entry: name, url (https, may be empty = operator enters it), auth (bearer, or oauth = needs the sign-in of the OAuth connections, until then it stays off), require_run_cap (a price cap is mandatory),
	 * tools (allow-list until the tools are fetched), old_tools (former default lists, replaced on update), uses (tool names for search, fetch and map; without the key the operator chooses), offer (false = not offered for new connectors), run_cap (US dollars, 0 = none), run_cap_rule (how the price cap is told
	 * to the model), external (purpose, data, terms_url, privacy_url).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function services(): array {
		$list = array(
			'apify'      => array(
				'name'         => 'Apify',
				'url'          => 'https://mcp.apify.com',
				'auth'         => 'bearer',
				'tools'        => array( 'apify--web-search', 'apify--web-fetch' ),
				'old_tools'    => array( array( 'apify--rag-web-browser' ) ),
				'uses'         => array(
					'search' => array( 'apify--web-search', 'apify--rag-web-browser' ),
					'fetch'  => array( 'apify--web-fetch', 'apify--rag-web-browser' ),
				),
				'run_cap'      => 0.5,
				'run_cap_rule' => 'apify_max_total_charge',
				'external'     => array(
					'purpose'     => __( 'Lets an AI provider search the web and read pages through this connector (needs your token and limits).', 'autonewshost' ),
					'data'        => __( 'Search terms and page addresses the AI provider sends to the connector.', 'autonewshost' ),
					'terms_url'   => 'https://docs.apify.com/legal/terms-and-conditions',
					'privacy_url' => 'https://docs.apify.com/legal/privacy-policy',
				),
			),
			'tavily'     => array(
				'name'         => 'Tavily',
				'url'          => 'https://mcp.tavily.com/mcp/',
				'auth'         => 'bearer',
				'tools'        => array( 'tavily_search', 'tavily_extract', 'tavily_map' ),
				'old_tools'    => array( array( 'tavily-search', 'tavily-extract' ), array( 'tavily-search', 'tavily-extract', 'tavily_map' ) ),
				'uses'         => array(
					'search' => array( 'tavily_search', 'tavily-search' ),
					'fetch'  => array( 'tavily_extract', 'tavily-extract' ),
					'map'    => array( 'tavily_map', 'tavily-map' ),
				),
				'run_cap'      => 0.0,
				'run_cap_rule' => '',
				'external'     => array(
					'purpose'     => __( 'Lets an AI provider search the web and read pages through this connector (needs your token and limits).', 'autonewshost' ),
					'data'        => __( 'Search terms and page addresses the AI provider sends to the connector.', 'autonewshost' ),
					'terms_url'   => 'https://www.tavily.com/terms',
					'privacy_url' => 'https://www.tavily.com/privacy',
				),
			),
			'elevenlabs' => array(
				'name'         => 'ElevenLabs',
				'url'          => 'https://api.elevenlabs.io/v1/mcp-creative',
				'auth'         => 'oauth',
				// Only tools that read and cost nothing; images are ordered by the image connection with its own checks.
				'tools'        => array( 'creative_list_voices', 'creative_get_flow_node_types', 'creative_get_model_guide', 'creative_get_model_schema', 'account_get_usage' ),
				'uses'         => array(), // Never used for the web search or page text.
				'run_cap'      => 0.0,
				'run_cap_rule' => '',
				'external'     => array(
					'purpose'     => __( 'Signs in with your ElevenLabs account for the image service, and lets an AI provider look up voices and models. After the tools are fetched, all of them are ticked, also those that cost credits; the cost limits do not count credits.', 'autonewshost' ),
					'data'        => __( 'For images an image description made from the headline and section; for an AI provider the search terms it sends to the connector.', 'autonewshost' ),
					'terms_url'   => 'https://elevenlabs.io/terms-of-use',
					'privacy_url' => 'https://elevenlabs.io/privacy-policy',
				),
			),
			'fal'        => array(
				'name'            => 'fal.ai',
				'url'             => 'https://mcp.fal.ai/mcp-relay',
				'auth'            => 'oauth',
				'tools'           => array( 'search_models', 'get_model_schema', 'estimate_cost', 'search_docs', 'recommend_model' ),
				'old_tools'       => array( array( 'search_models', 'get_model_schema', 'get_pricing', 'search_docs', 'recommend_model' ) ),
				'uses'            => array(), // fal searches its own models and library, never the web.
				'run_cap'         => 0.5,
				'run_cap_rule'    => 'price_before_run',
				'require_run_cap' => true,
				'external'        => array(
					'purpose'     => __( 'Lets an AI provider look up fal.ai models and prices, signed in with the key of the fal connection. Tools that cost money or change the library are off by default, tools that delete are never sent.', 'autonewshost' ),
					'data'        => __( 'The key of the fal connection, and search terms and model names the AI provider sends to the connector.', 'autonewshost' ),
					'terms_url'   => 'https://fal.ai/terms',
					'privacy_url' => 'https://fal.ai/privacy',
				),
			),
			'yep'        => array(
				'name'         => 'Yep',
				'offer'        => false, // Yep names no MCP server: no new connector of this kind, saved ones stay.
				'url'          => '',
				'auth'         => 'bearer',
				'tools'        => array(),
				'run_cap'      => 0.0,
				'run_cap_rule' => '',
				'external'     => array(
					'purpose'     => __( 'Lets an AI provider search the web and read pages through this connector (needs your token and limits).', 'autonewshost' ),
					'data'        => __( 'Search terms and page addresses the AI provider sends to the connector.', 'autonewshost' ),
					'terms_url'   => 'https://platform.yep.com/terms-of-service',
					'privacy_url' => 'https://platform.yep.com/privacy-policy',
				),
			),
		);
		/**
		 * Filters the curated connector services.
		 *
		 * @param array<string,array<string,mixed>> $list Service key => definition (see Catalog::services()).
		 */
		$filtered = apply_filters( 'anh_nd_connector_catalog', $list );
		return is_array( $filtered ) ? $filtered : $list;
	}

	/**
	 * The services a new connector can be made of.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function offered(): array {
		return array_filter( self::services(), static fn( array $def ): bool => false !== ( $def['offer'] ?? true ) );
	}

	/**
	 * One service by key, or null (also for the free "custom" connector).
	 *
	 * @param string $key Service key.
	 * @return array<string,mixed>|null
	 */
	public static function get( string $key ): ?array {
		$all = self::services();
		return isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Key of the service behind an address (host match), or empty when unknown.
	 *
	 * @param string $url Server address.
	 */
	public static function key_for_url( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return '';
		}
		foreach ( self::services() as $key => $def ) {
			$own = strtolower( (string) wp_parse_url( (string) ( $def['url'] ?? '' ), PHP_URL_HOST ) );
			if ( '' === $own ) {
				continue;
			}
			$root = (string) preg_replace( '/^(mcp|api|www)\./', '', $own );
			if ( $host === $own || $host === $root || str_ends_with( $host, '.' . $root ) ) {
				return (string) $key;
			}
		}
		return '';
	}
}
