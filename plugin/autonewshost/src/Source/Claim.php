<?php
/**
 * Value object: one claim.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

/**
 * One checked claim with its evidence.
 */
final class Claim {

	/**
	 * Constructor.
	 *
	 * @param int                                                          $id       Claim id.
	 * @param int                                                          $event_id Event id.
	 * @param int                                                          $position Order within the event.
	 * @param string                                                       $text     Claim text.
	 * @param string                                                       $kind     Kind of the claim (tatsache for a fact).
	 * @param string                                                       $rating   Rating key or empty.
	 * @param string[]                                                     $flags    Flags of the check.
	 * @param array<int,array{source_id:int,publisher?:string,url?:string,stance:string,quote:string}> $evidence Verbatim evidence; source_id is SourceRef::$id.
	 * @param string                                                       $editorial_verdict Verdict of the editors: richtig, falsch, nicht_pruefbar or empty.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $event_id,
		public readonly int $position = 0,
		public readonly string $text = '',
		public readonly string $kind = '',
		public readonly string $rating = '',
		public readonly array $flags = array(),
		public readonly array $evidence = array(),
		public readonly string $editorial_verdict = ''
	) {}
}
