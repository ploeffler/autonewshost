<?php
/**
 * The connector "fal.ai": it signs in with the key of the fal connection and lets only known tools through.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connectors;

use Autonewshost\Data\Usage;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\Library;
use Autonewshost\Fal\Relay;
use Autonewshost\Newsdesk\Connections\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * Rules for every connector whose address belongs to fal. The server of fal can also start paid runs
 * and delete entries, so what is not named here is never sent, whatever the allow-list says.
 */
final class FalConnector {

	/**
	 * Tools that only look something up. No switch needed.
	 */
	public const LOOKUP = array( 'search_models', 'get_model_schema', 'get_pricing', 'estimate_cost', 'search_docs', 'recommend_model', 'library_search', 'check_job', 'get_job_result', 'check_account_status' );

	/**
	 * Tools that change the account. Only with the switch of the administration.
	 * library_update is missing on purpose: the same tool also deletes entries.
	 */
	public const CHANGE = array( 'library_create', 'upload_file' );

	/**
	 * Tools that start one paid run each. Only with the switch, and only where the plugin runs the calls itself.
	 */
	public const PAID = array( 'run_model', 'submit_job' );

	/**
	 * Whether a connector talks to fal.
	 *
	 * @param Connector $k Connector.
	 */
	public static function applies( Connector $k ): bool {
		$host = rtrim( strtolower( (string) wp_parse_url( $k->url, PHP_URL_HOST ) ), '.' );
		return 'fal' === $k->service || (bool) preg_match( '/(^|\.)fal\.(ai|run)$/', $host );
	}

	/**
	 * The fal connection whose key this connector uses: only for the server of fal for assistants,
	 * so the key goes nowhere else. Null when there is none; the connector then needs its own sign-in.
	 *
	 * @param Connector $k Connector.
	 */
	public static function connection( Connector $k ): ?Connection {
		$parts = (array) wp_parse_url( $k->url );
		if ( 'fal' !== $k->service || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) )
			|| strtolower( (string) ( $parts['host'] ?? '' ) ) !== (string) wp_parse_url( Relay::URL, PHP_URL_HOST )
			|| isset( $parts['port'] ) || isset( $parts['user'] ) ) {
			return null;
		}
		return Library::connection();
	}

	/**
	 * Why a paid run may not start now, or an empty string. The price of a run is only known as the
	 * highest price per run of the connector, so that is what counts against the limits.
	 *
	 * @param Connector $k Connector.
	 */
	public static function refusal( Connector $k ): string {
		$config = $k->config();
		$usd    = null === $config ? 0.0 : (float) $config['run_cap'];
		$limits = ImageMaker::limits();
		if ( null === $config || $usd <= 0 || null === $limits['day'] || null === $limits['month'] ) {
			return 'no limits for paid runs';
		}
		$spent = ImageMaker::spent();
		if ( $spent['day'] + $usd > $limits['day'] + 1e-9 || $spent['month'] + $usd > $limits['month'] + 1e-9 ) {
			return 'fal limit';
		}
		if ( Budget::cost_today( $k ) + $usd > $config['cost_limit_usd'] + 1e-9 ) {
			return 'connector limit';
		}
		$total = Budget::total_cost_limit_usd();
		return $total > 0 && Budget::total_cost_today() + $usd > $total + 1e-9 ? 'total limit' : '';
	}

	/**
	 * Counts one paid run before it is sent: an unclear result counts as paid.
	 *
	 * @param Connector $k Connector.
	 */
	public static function book( Connector $k ): void {
		$config = $k->config();
		if ( null === $config ) {
			return;
		}
		$usd = (float) $config['run_cap'];
		Budget::add_cost( $k, $usd );
		Usage::add(
			'image',
			array(
				'purpose'    => ImageMaker::PURPOSE,
				'connection' => $k->id,
				'cost_micro' => (int) ceil( $usd * 1000000 - 1e-6 ),
				'currency'   => 'USD',
			)
		);
	}
}
