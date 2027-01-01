<?php
/**
 * AI access over a public interface with the shape of Newsdesk\Api.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * What the own newsdesk and Cross-Source Fact Check have in common. Connections, keys and
 * limits stay behind the interface.
 */
abstract class ApiGateway implements Gateway {

	/**
	 * Error code of the interface if no connection answered.
	 */
	protected const FAILED = '';

	private const CALLER = 'autonewshost';

	/**
	 * Replaces ai() of the interface in tests.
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
		$call = $this->call ?? static::api();
		if ( null === $call ) {
			throw new Unavailable( 'Cross-Source Fact Check is active but too old for AI tasks (2.1 or newer is needed).' );
		}
		$newsroom = $this->newsroom( $request );
		$result   = $call(
			array(
				'caller' => self::CALLER,
				'prompt' => $request->prompt,
				'system' => $request->system,
				'schema' => $request->schema,
				'tier'   => $request->tier,
			) + $this->extra( $request, $newsroom )
		);
		if ( is_wp_error( $result ) ) {
			$code    = (string) $result->get_error_code();
			$message = (string) $result->get_error_message();
			// The interface does not tell a reached limit from a failing service; both pass.
			if ( static::FAILED === $code ) {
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
			(float) ( $result['usage']['usd'] ?? 0 ),
			$request->images && ! empty( $result['images'] ),
			(string) ( $result['model'] ?? '' ),
			(string) ( $result['fallback'] ?? '' )
		);
		( $this->record ?? array( \Autonewshost\Data\Usage::class, 'add' ) )(
			'ai',
			array(
				'purpose'     => $request->purpose,
				'connection'  => $response->connection,
				'cost_micro'  => (int) round( $response->usd * 1000000 ),
				'currency'    => 'USD',
				'show_id'     => $request->show_id,
				'episode_id'  => $request->episode_id,
				'newsroom_id' => $newsroom,
			)
		);
		return $response;
	}

	/**
	 * Newsroom a task is for, 0 if unknown.
	 *
	 * @param Request $request Task.
	 */
	protected function newsroom( Request $request ): int {
		return $request->newsroom_id;
	}

	/**
	 * What only one of the interfaces understands.
	 *
	 * @param Request $request  Task.
	 * @param int     $newsroom Result of newsroom().
	 * @return array<string,mixed>
	 */
	protected function extra( Request $request, int $newsroom ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		return array();
	}

	/**
	 * The call of the interface, null if there is none.
	 */
	abstract protected static function api(): ?callable;
}
