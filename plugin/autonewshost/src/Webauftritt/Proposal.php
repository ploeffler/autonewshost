<?php
/**
 * What was found on a website, until somebody decides.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Webauftritt;

defined( 'ABSPATH' ) || exit;

/**
 * Kept for one day and for the user who asked. It has no effect on anything.
 *
 * Keys: id, url (start page), newsroom, time, items (found values by field: value, place, url),
 * texts (pages for the AI: url, title, text), pictures (addresses for the AI), thumbs (small
 * copies by field, as data URI), notes (what could not be read), asked (time of the AI answer,
 * or 0) and taken (fields taken over).
 */
final class Proposal {

	private const LIFETIME = DAY_IN_SECONDS;

	/**
	 * Fields in the order of the list, by target: draft of the station style, picture, newsroom.
	 */
	public const STYLE    = array( 'colors', 'fonts', 'imagery' );
	public const PICTURES = array( 'logo', 'preview' );
	public const NEWSROOM = array( 'name', 'description', 'language', 'tone', 'audience', 'region', 'topics_first' );
	public const FIELDS   = array( ...self::NEWSROOM, ...self::STYLE, ...self::PICTURES );

	/**
	 * Fields only the AI can propose.
	 */
	public const BY_AI = array( 'tone', 'audience', 'region', 'topics_first', 'imagery' );

	/**
	 * The proposal of the current user, null without one.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get(): ?array {
		$stored = get_transient( self::key() );
		return is_array( $stored ) && isset( $stored['id'] ) ? $stored : null;
	}

	/**
	 * Keeps a proposal for the current user.
	 *
	 * @param array<string,mixed> $proposal Proposal.
	 */
	public static function put( array $proposal ): void {
		set_transient( self::key(), $proposal, max( 1, $proposal['time'] + self::LIFETIME - time() ) );
	}

	/**
	 * Forgets the proposal of the current user.
	 */
	public static function forget(): void {
		delete_transient( self::key() );
	}

	/**
	 * One found value.
	 *
	 * @param mixed  $value Text or list.
	 * @param string $place Where on the page.
	 * @param string $url   Address of the page or file.
	 * @return array{value:mixed,place:string,url:string}
	 */
	public static function item( mixed $value, string $place, string $url ): array {
		return array(
			'value' => $value,
			'place' => $place,
			'url'   => $url,
		);
	}

	/**
	 * Name of the transient.
	 */
	private static function key(): string {
		return 'anh_webauftritt_' . get_current_user_id();
	}
}
