<?php
/**
 * AI task.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * One task for the AI.
 */
final class Request {

	/**
	 * Purposes that count as writing for one newsroom. Only these may use a connection of the
	 * newsroom; every other purpose, also an unknown one, uses the shared connections.
	 */
	public const WRITING = array( 'script_story', 'writing_help', 'website_style', 'partner_writing' );

	/**
	 * Constructor.
	 *
	 * @param string              $purpose     What the task is for, e.g. "script_story".
	 * @param string              $prompt      Material and task.
	 * @param string              $system      Instructions.
	 * @param array<string,mixed> $schema      JSON schema of the answer.
	 * @param string              $tier        routine, check or hard.
	 * @param int                 $show_id     Show the costs belong to, 0 if none.
	 * @param int                 $episode_id  Episode the costs belong to, 0 if none.
	 * @param int                 $newsroom_id Newsroom it is for; 0 if the show tells it, or if there is none.
	 * @param array<int,array{type:string,data:string}> $images Pictures for the task: MIME type and base64 content. A
	 *                                         connection that cannot see pictures answers without them, see Response::$images.
	 */
	public function __construct(
		public readonly string $purpose,
		public readonly string $prompt,
		public readonly string $system = '',
		public readonly array $schema = array(),
		public readonly string $tier = 'check',
		public readonly int $show_id = 0,
		public readonly int $episode_id = 0,
		public readonly int $newsroom_id = 0,
		public readonly array $images = array()
	) {}

	/**
	 * Copy for a newsroom.
	 *
	 * @param int $newsroom_id Newsroom.
	 */
	public function for_newsroom( int $newsroom_id ): self {
		return new self( $this->purpose, $this->prompt, $this->system, $this->schema, $this->tier, $this->show_id, $this->episode_id, $newsroom_id, $this->images );
	}

	/**
	 * Whether the task is writing for a newsroom.
	 */
	public function writes(): bool {
		return in_array( $this->purpose, self::WRITING, true );
	}
}
