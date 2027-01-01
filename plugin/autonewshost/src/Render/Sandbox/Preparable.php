<?php
/**
 * Contract of a provider that can set up a lasting part before the first order.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

defined( 'ABSPATH' ) || exit;

/**
 * Besides Driver, for providers that keep something for later orders: an environment and an
 * agent at Anthropic, a template at OpenAI. A driver that does not implement this works as
 * before and shows no button in the settings.
 *
 * Nothing here may cost money: no model is asked and no command runs while preparing.
 */
interface Preparable {

	/**
	 * Short value over everything the lasting part is built from: connection and key, model,
	 * network, packages and the render scripts. Changes mean the part is out of date.
	 */
	public function fingerprint(): string;

	/**
	 * What stands at the provider now, judged against fingerprint(). Cheap.
	 */
	public function prepared(): Prep;

	/**
	 * One short step towards a prepared set, so that a page does not hang. Repeated until it
	 * says ready or failed. Does nothing while one is ready.
	 *
	 * @throws \Autonewshost\Render\Core\RenderException If the provider refuses.
	 * @throws \Autonewshost\Render\Core\RenderLimit     If it may work later.
	 */
	public function prepare_step(): Prep;

	/**
	 * Deletes the environment, agent or template this plugin created. Nothing else.
	 *
	 * @throws \Autonewshost\Render\Core\RenderException If it has to be tried again.
	 */
	public function discard(): void;
}
