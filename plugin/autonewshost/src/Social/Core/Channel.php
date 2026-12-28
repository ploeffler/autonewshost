<?php
/**
 * Contract of a social channel driver.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Drivers register an instance with the filter `anh_social_channels`. They only talk to
 * their service: approval, AI disclosure, rights, repetition, storage and the log are the
 * module's job, and publish() is only ever called by it.
 *
 * Rules for drivers:
 * - Send `Message::$text` unchanged and complete; it carries the AI disclosure. A service
 *   that cannot take it whole must refuse (Result::failed), never shorten it.
 * - Report Result::unknown() whenever the post may have arrived (timeout, broken answer);
 *   such a post is never sent again by itself. An uncaught error counts as unknown.
 * - Keep quota limits; report them with Result::failed() and `retry_after`.
 * - Use wp_safe_remote_*() for addresses a person has entered.
 */
interface Channel {

	/**
	 * Permanent key of 1 to 20 characters: a-z, 0-9.
	 */
	public function id(): string;

	/**
	 * Translated name.
	 */
	public function label(): string;

	/**
	 * Settings the driver needs.
	 *
	 * @return array<string,array{label:string,secret?:bool,target?:bool,required?:bool,help?:string}> Field
	 *         key (a-z, 0-9, _) => definition. Secret fields are stored encrypted and never shown.
	 */
	public function fields(): array;

	/**
	 * Checks the connection without publishing anything.
	 *
	 * @param Credentials $credentials Settings of this channel.
	 */
	public function test( Credentials $credentials ): Result;

	/**
	 * Publishes one post. On success the result carries the id the service gave it.
	 *
	 * @param Message     $message     What to publish.
	 * @param Credentials $credentials Settings of this channel.
	 */
	public function publish( Message $message, Credentials $credentials ): Result;

	/**
	 * Deletes a published post. A post that no longer exists is a success.
	 *
	 * @param string      $remote_id   Id from publish().
	 * @param Credentials $credentials Settings of this channel.
	 * @return Result Result::unsupported() if the service cannot delete.
	 */
	public function delete( string $remote_id, Credentials $credentials ): Result;
}
