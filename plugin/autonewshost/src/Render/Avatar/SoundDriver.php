<?php
/**
 * Contract of an avatar service that gets a finished sound file.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

defined( 'ABSPATH' ) || exit;

/**
 * Its videos are as long as the sound, so the price is known before the video is ordered.
 * Request::$sound, $seconds, $start_picture, $motion and $model are filled for it.
 *
 * submit() and speak() are paid. They throw Rejected if the service has certainly not taken the
 * order; any other error counts as paid and the order is not repeated. poll(), download() and
 * cancel() take the ids of both and can be repeated for free.
 */
interface SoundDriver extends Driver {

	/**
	 * Models by id, the default first. `usd_per_minute` is the list price, `max_seconds` the
	 * longest sound; `max_known` is false if that is a careful value of this plugin. `sizes` are
	 * the picture sizes that can be ordered, by id, the usual one first, each with its `label`
	 * and `usd_per_minute`; `untested` marks a model never ordered with this plugin.
	 *
	 * @return array<string,array{label:string,usd_per_minute:float,max_seconds:int,max_known:bool,sizes?:array<string,array<string,mixed>>,untested?:bool}>
	 */
	public function models(): array;

	/**
	 * Speech of the service, for servers without one of their own.
	 *
	 * @return array{voices:array<string,string>,usd_per_1000:float} Voices id => name, and the list price of 1000 characters.
	 */
	public function speech(): array;

	/**
	 * Day the list prices were read, as Y-m-d.
	 */
	public function prices_from(): string;

	/**
	 * Orders the sound (MP3) of a text.
	 *
	 * @param string $text     Text.
	 * @param string $language Language code.
	 * @param string $voice    One of speech()['voices'].
	 * @param string $key      Key of the account.
	 * @return string Id of the order, not empty.
	 */
	public function speak( string $text, string $language, string $voice, string $key ): string;
}
