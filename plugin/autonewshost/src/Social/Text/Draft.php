<?php
/**
 * A finished post text.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Social\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Text for one network. A channel publishes it unchanged and passes it to History::record().
 */
final class Draft {

	/**
	 * Constructor.
	 *
	 * @param string              $network       Network id.
	 * @param string              $title         Separate title, empty if the network has none.
	 * @param string              $text          Post text or description, disclosure included.
	 * @param string              $link          Link contained in the text, may be empty.
	 * @param string[]            $hashtags      Hashtags contained in the text, without "#".
	 * @param array<string,mixed> $disclosure    Result of Disclosure\Label::for().
	 * @param bool                $long          Whether the text is a description.
	 * @param bool                $auto_approved Whether no human approved the episode.
	 * @param int                 $episode_id    Episode, 0 if unknown.
	 * @param array<int,int>      $events        Event id => version of the stories named in the text.
	 */
	public function __construct(
		public readonly string $network,
		public readonly string $title,
		public readonly string $text,
		public readonly string $link,
		public readonly array $hashtags,
		public readonly array $disclosure,
		public readonly bool $long = false,
		public readonly bool $auto_approved = false,
		public readonly int $episode_id = 0,
		public readonly array $events = array()
	) {}

	/**
	 * The content as Disclosure\Gate::assert() checks it.
	 *
	 * @return array<string,mixed>
	 */
	public function payload(): array {
		$field = $this->long ? 'description' : 'text';
		return array(
			'disclosure'    => $this->disclosure,
			'auto_approved' => $this->auto_approved,
			$field          => $this->text,
		);
	}
}
