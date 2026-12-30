<?php
/**
 * AI access of one newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the newsroom to every task, for work that belongs to no show.
 */
final class ForNewsroom implements Gateway {

	/**
	 * Constructor.
	 *
	 * @param Gateway $gateway     AI access.
	 * @param int     $newsroom_id Newsroom.
	 */
	public function __construct( private readonly Gateway $gateway, private readonly int $newsroom_id ) {}

	public function complete( Request $request ): Response {
		return $this->gateway->complete( $request->for_newsroom( $this->newsroom_id ) );
	}
}
