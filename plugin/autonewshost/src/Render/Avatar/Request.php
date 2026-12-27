<?php
/**
 * What an avatar service gets.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

defined( 'ABSPATH' ) || exit;

/**
 * Everything that leaves this site for the service, nothing else.
 */
final class Request {

	/**
	 * Constructor.
	 *
	 * @param string $text      Spoken text of the whole episode, disclosure included.
	 * @param string $language  Language code.
	 * @param string $title     Title of the show.
	 * @param string $presenter Name of the virtual presenter.
	 * @param string $voice     Voice of the presenter, may be empty.
	 * @param string $picture   File of the presenter picture, empty if none.
	 * @param string $overlay   Disclosure; this plugin burns it into the video itself.
	 */
	public function __construct(
		public readonly string $text,
		public readonly string $language,
		public readonly string $title,
		public readonly string $presenter,
		public readonly string $voice,
		public readonly string $picture,
		public readonly string $overlay
	) {}
}
