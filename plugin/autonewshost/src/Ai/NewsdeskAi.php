<?php
/**
 * AI access through the connections of the own newsdesk.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

use Autonewshost\Data\Log;
use Autonewshost\Newsdesk\Api;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Uses Newsdesk\Api::ai(). A paid connection without a limit is never asked. A text for a
 * newsroom is written with the connection, model and fallback model that the newsroom or its
 * show chose (Writing); the stored connection stays as it is, the model travels with the task.
 */
final class NewsdeskAi extends ApiGateway {

	protected const FAILED = 'anh_nd_ai_failed';

	protected static function api(): ?callable {
		return array( Api::class, 'ai' );
	}

	protected function newsroom( Request $request ): int {
		if ( $request->newsroom_id || ! $request->show_id ) {
			return $request->newsroom_id;
		}
		return (int) ( Template::get( $request->show_id )['newsroom_id'] ?? 0 );
	}

	protected function extra( Request $request, int $newsroom ): array {
		$extra = ( $newsroom && $request->writes() ? array( 'newsroom' => $newsroom ) : array() )
			+ ( $request->images ? array( 'images' => $request->images ) : array() );
		if ( ! $newsroom || ! $request->writes() ) {
			return $extra;
		}
		$choice = Writing::chosen( $request->show_id ? Template::get( $request->show_id ) : array( 'newsroom_id' => $newsroom ) );
		foreach ( array( 'connection', 'model', 'fallback_connection', 'fallback_model' ) as $field ) {
			if ( '' !== (string) ( $choice[ $field ] ?? '' ) ) {
				$extra[ $field ] = (string) $choice[ $field ];
			}
		}
		return $extra;
	}

	/**
	 * Records a model that had to stand in, so that the episode and its log name it with the reason.
	 *
	 * @param Request $request Task.
	 */
	public function complete( Request $request ): Response {
		$response = parent::complete( $request );
		if ( '' !== $response->fallback && $request->episode_id > 0 ) {
			Log::add(
				'episode',
				$request->episode_id,
				'writing_fallback',
				Log::VIRTUAL,
				0,
				array(
					'model'      => $response->model,
					'connection' => $response->connection,
					'reason'     => $response->fallback,
				)
			);
		}
		return $response;
	}
}
