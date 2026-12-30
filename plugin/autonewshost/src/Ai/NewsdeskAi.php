<?php
/**
 * AI access through the connections of the own newsdesk.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

use Autonewshost\Newsdesk\Api;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Uses Newsdesk\Api::ai(). A paid connection without a limit is never asked. What is written
 * for a newsroom goes through the connection of that newsroom if it has one.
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
		return ( $newsroom && $request->writes() ? array( 'newsroom' => $newsroom ) : array() )
			+ ( $request->images ? array( 'images' => $request->images ) : array() );
	}
}
