<?php
/**
 * Value object: one event.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Data of one checked event. Missing data is an empty string, 0 or an empty list.
 */
final class Event {

	/**
	 * Constructor.
	 *
	 * @param int      $id              Event id.
	 * @param string   $title           Title of the check, in the target language; empty before the check.
	 * @param string   $headline        Headline of the event; may be in the language of a source.
	 * @param string   $summary         Summary of the check.
	 * @param string   $status          new, pending, held or checked.
	 * @param string   $rating          multiple, official, single, contradictory, unverifiable, held or empty.
	 * @param int      $first_at        Time of the first report.
	 * @param int      $last_at         Time of the latest report.
	 * @param int      $updated_at      Last change of the event.
	 * @param int      $checked_at      Time of the check, 0 if unchecked.
	 * @param int      $publisher_count Number of media.
	 * @param int      $article_count   Number of reports.
	 * @param int      $post_id         Published post, 0 if none.
	 * @param bool     $breaking        Whether it is breaking news now.
	 * @param int      $breaking_at     Time it became breaking news, 0 if never.
	 * @param string   $breaking_reason marked, severe, office, regional or empty.
	 * @param string[] $section_path    Section of the post, top level first.
	 * @param string   $language        Two-letter code.
	 * @param int      $modified_at     Last change of the post, 0 if unknown.
	 * @param string   $url             Address of the post.
	 * @param int[]|null $newsrooms     Newsrooms whose sources report on it; null if the source of the event does not tell.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $title = '',
		public readonly string $headline = '',
		public readonly string $summary = '',
		public readonly string $status = 'new',
		public readonly string $rating = '',
		public readonly int $first_at = 0,
		public readonly int $last_at = 0,
		public readonly int $updated_at = 0,
		public readonly int $checked_at = 0,
		public readonly int $publisher_count = 0,
		public readonly int $article_count = 0,
		public readonly int $post_id = 0,
		public readonly bool $breaking = false,
		public readonly int $breaking_at = 0,
		public readonly string $breaking_reason = '',
		public readonly array $section_path = array(),
		public readonly string $language = '',
		public readonly int $modified_at = 0,
		public readonly string $url = '',
		public readonly ?array $newsrooms = null
	) {}

	/**
	 * Title of the check, otherwise the headline.
	 */
	public function heading(): string {
		return '' !== trim( $this->title ) ? $this->title : $this->headline;
	}

	/**
	 * Whether a newsroom gets this event. Without information every newsroom does.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public function belongs_to( int $newsroom ): bool {
		return null === $this->newsrooms || in_array( $newsroom, $this->newsrooms, true );
	}

	/**
	 * Time of the latest change known here.
	 */
	public function activity_at(): int {
		return max( $this->last_at, $this->updated_at, $this->checked_at, $this->breaking_at, $this->modified_at );
	}
}
