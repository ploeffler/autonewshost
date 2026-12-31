<?php
/**
 * Contract of a newsletter plugin that takes a released edition.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter\Handover;

defined( 'ABSPATH' ) || exit;

/**
 * Targets register with the filter `anh_newsletter_handover_targets`, keyed by id. They only
 * talk to their plugin: choosing the target, the once-only rule and the report in the newsroom
 * are the module's job, and hand() is only ever called by it.
 *
 * Rules for targets:
 * - Hand the edition over as a draft; send only when $send is true.
 * - Read and store no subscriber addresses, only the id and the name of a list.
 * - Let the plugin add its own unsubscribe link; never build one.
 */
interface Target {

	/**
	 * Permanent key of 1 to 20 characters: a-z, 0-9.
	 */
	public function id(): string;

	/**
	 * Name of the plugin, as its users know it.
	 */
	public function label(): string;

	/**
	 * Whether the plugin is active and usable.
	 */
	public function installed(): bool;

	/**
	 * The lists the plugin offers.
	 *
	 * @return array<int,array{id:string,name:string}>
	 */
	public function lists(): array;

	/**
	 * Hands one released edition over.
	 *
	 * @param array{id:int,newsroom_id:int,week:string,subject:string,html:string,url:string} $edition See Editions::output().
	 * @param string                                                                        $list_id Id of a list from lists().
	 * @param bool                                                                          $send    Whether the plugin shall send it now.
	 */
	public function hand( array $edition, string $list_id, bool $send ): Outcome;
}
