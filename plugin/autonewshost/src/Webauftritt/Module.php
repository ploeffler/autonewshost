<?php
/**
 * Wires "Take over from a website" into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Webauftritt;

defined( 'ABSPATH' ) || exit;

/**
 * A section of the admin page, tab "Website", for administrators only.
 */
final class Module {

	/**
	 * Key of the section. Link to it with Backend::url( Backend::WEBSITE, Module::SECTION ).
	 */
	public const SECTION = 'webauftritt';

	/**
	 * What was taken over last.
	 */
	public const OPTION = 'anh_webauftritt';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		foreach ( array(
			Page::READ    => 'handle_read',
			Page::ASK     => 'handle_ask',
			Page::APPLY   => 'handle_apply',
			Page::DISCARD => 'handle_discard',
			Page::TARGET  => 'handle_target',
		) as $action => $method ) {
			add_action( 'admin_post_' . $action, array( Page::class, $method ) );
		}
	}

	/**
	 * What was taken over last, for the setup assistant.
	 *
	 * @return array{time:int,url:string,newsroom:int,fields:string[]}|null Null if nothing was taken over
	 *         yet. `newsroom` is 0 for a takeover for the whole station. `fields` are keys of Proposal::FIELDS, and "scheme" for the colour scheme.
	 */
	public static function last(): ?array {
		$last = get_option( self::OPTION );
		if ( ! is_array( $last ) || empty( $last['time'] ) ) {
			return null;
		}
		return array(
			'time'     => (int) $last['time'],
			'url'      => (string) ( $last['url'] ?? '' ),
			'newsroom' => (int) ( $last['newsroom'] ?? 0 ),
			'fields'   => array_map( 'strval', (array) ( $last['fields'] ?? array() ) ),
		);
	}
}
