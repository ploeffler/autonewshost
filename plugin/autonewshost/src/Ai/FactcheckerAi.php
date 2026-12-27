<?php
/**
 * AI access through Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the public interface of Cross-Source Fact Check 2.1 (Factchecker\Api::ai()).
 */
final class FactcheckerAi implements Gateway {

	private const CALLER = 'autonewshost';

	/**
	 * Replaces Factchecker\Api::ai() in tests.
	 *
	 * @var callable|null
	 */
	private $call;

	/**
	 * Records the usage: callable(string $call_type, array $data).
	 *
	 * @var callable|null
	 */
	private $record;

	/**
	 * Constructor.
	 *
	 * @param callable|null $call   callable(array $request): array|\WP_Error.
	 * @param callable|null $record Default: Data\Usage::add().
	 */
	public function __construct( ?callable $call = null, ?callable $record = null ) {
		$this->call   = $call;
		$this->record = $record;
	}

	public function complete( Request $request ): Response {
		$call = $this->call ?? self::api();
		if ( null === $call ) {
			throw new Unavailable( 'Cross-Source Fact Check 2.1 or newer is needed for AI tasks.' );
		}
		$result = $call(
			array(
				'caller' => self::CALLER,
				'prompt' => $request->prompt,
				'system' => $request->system,
				'schema' => $request->schema,
				'tier'   => $request->tier,
			)
		);
		if ( is_wp_error( $result ) ) {
			$code    = (string) $result->get_error_code();
			$message = (string) $result->get_error_message();
			// The interface does not tell a reached limit from a failing service; both pass.
			if ( 'factchecker_ai_failed' === $code ) {
				throw new LimitReached( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
			}
			throw new GatewayException( $code . ': ' . $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output.
		}
		if ( ! is_array( $result ) || ! is_array( $result['data'] ?? null ) ) {
			throw new GatewayException( 'The answer has no data.' );
		}
		$response = new Response(
			$result['data'],
			(string) ( $result['connection'] ?? '' ),
			(string) ( $result['provider'] ?? '' ),
			(float) ( $result['usage']['usd'] ?? 0 )
		);
		( $this->record ?? array( \Autonewshost\Data\Usage::class, 'add' ) )(
			'ai',
			array(
				'purpose'    => $request->purpose,
				'connection' => $response->connection,
				'cost_micro' => (int) round( $response->usd * 1000000 ),
				'currency'   => 'USD',
				'show_id'    => $request->show_id,
				'episode_id' => $request->episode_id,
			)
		);
		return $response;
	}

	/**
	 * The call of the public interface, null if this Factchecker has none.
	 */
	private static function api(): ?callable {
		if ( ! defined( 'FACTCHECKER_API_VERSION' )
			|| version_compare( (string) FACTCHECKER_API_VERSION, '1.0', '<' )
			|| version_compare( (string) FACTCHECKER_API_VERSION, '2.0', '>=' )
			|| ! is_callable( array( '\\Factchecker\\Api', 'ai' ) ) ) {
			return null;
		}
		return array( '\\Factchecker\\Api', 'ai' );
	}
}
