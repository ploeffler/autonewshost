<?php
/**
 * Value object: why an event is not part of a selection.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Selection;

defined( 'ABSPATH' ) || exit;

/**
 * One omission.
 */
final class Reason {

	public const NO_POST        = 'no_post';
	public const HELD           = 'held';
	public const EDITORIAL      = 'editorial_false';
	public const OUTDATED       = 'outdated';
	public const NOT_BREAKING   = 'not_breaking';
	public const LANGUAGE       = 'language';
	public const NEWSROOM       = 'newsroom';
	public const SECTION        = 'section';
	public const RATING         = 'rating';
	public const ALREADY_SENT   = 'already_sent';
	public const BLOCKED_TERM   = 'blocked_term';
	public const BLOCKED_SOURCE = 'blocked_source';
	public const MAX_ITEMS      = 'max_items';
	public const TOO_LONG       = 'too_long';
	public const FOCUS          = 'focus';
	public const FEW_MEDIA      = 'few_media';
	public const NO_POSITIONS   = 'no_positions';

	/**
	 * Constructor.
	 *
	 * @param int    $event_id Event.
	 * @param string $code     One of the constants.
	 * @param string $detail   Value that decided, e.g. the rating or the blocked term.
	 */
	public function __construct(
		public readonly int $event_id,
		public readonly string $code,
		public readonly string $detail = ''
	) {}
}
