<?php
/**
 * What an avatar service gets.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

defined( 'ABSPATH' ) || exit;

/**
 * Everything that leaves this site for the service, nothing else. Only $attachment and $person
 * stay here: they tell where the start picture comes from.
 */
final class Request {

	/**
	 * Constructor.
	 *
	 * The fields after $overlay are only filled for a SoundDriver.
	 *
	 * @param string $text          Spoken text of the whole episode, disclosure included.
	 * @param string $language      Language code.
	 * @param string $title         Title of the show.
	 * @param string $presenter     Name of the virtual presenter.
	 * @param string $voice         Voice of the presenter, may be empty.
	 * @param string $picture       File of the presenter picture, empty if none.
	 * @param string $overlay       Disclosure; this plugin burns it into the video itself.
	 * @param string $sound         WAV file with the spoken text.
	 * @param float  $seconds       Its length.
	 * @param string $start_picture File of the picture the video starts with.
	 * @param string $motion        Prompt for movement and expression, see Motion.
	 * @param string $model         One of SoundDriver::models().
	 * @param int    $attachment    Attachment of the start picture, 0 if unknown.
	 * @param int    $person        Staff id of who is in it, 0 if unknown.
	 * @param array<string,string> $references  Role => file of further pictures of the person, see Figure.
	 * @param string               $appearance  Description of the looks; only with references.
	 * @param int                  $extra_micro What the references add to the price.
	 * @param string               $size        One of the sizes of the model, empty for its first.
	 */
	public function __construct(
		public readonly string $text,
		public readonly string $language,
		public readonly string $title,
		public readonly string $presenter,
		public readonly string $voice,
		public readonly string $picture,
		public readonly string $overlay,
		public readonly string $sound = '',
		public readonly float $seconds = 0.0,
		public readonly string $start_picture = '',
		public readonly string $motion = '',
		public readonly string $model = '',
		public readonly int $attachment = 0,
		public readonly int $person = 0,
		public readonly array $references = array(),
		public readonly string $appearance = '',
		public readonly int $extra_micro = 0,
		public readonly string $size = ''
	) {}
}
