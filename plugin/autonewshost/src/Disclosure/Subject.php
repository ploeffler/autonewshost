<?php
/**
 * Contract for things that can be labelled.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Disclosure;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented by episodes, reels and other published objects.
 */
interface Subject {

	/**
	 * One of the Label::KIND_* constants.
	 */
	public function disclosure_kind(): string;
}
