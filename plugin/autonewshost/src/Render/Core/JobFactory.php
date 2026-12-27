<?php
/**
 * Builds the data of a job.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Approval\Episode;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Script\Segment;
use Autonewshost\Selection\Blocklist;
use Autonewshost\Source\EventSource;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an approved episode into a RenderJob.
 */
final class JobFactory {

	/**
	 * Constructor.
	 *
	 * @param EventSource $source Events.
	 */
	public function __construct( private readonly EventSource $source ) {}

	/**
	 * The job.
	 *
	 * @param int                 $job_id  Job in the queue.
	 * @param Episode             $episode Episode with script.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @param bool                $auto    Whether no person approved it.
	 * @param string              $url     Upload address.
	 * @param string              $token   Upload token.
	 */
	public function build( int $job_id, Episode $episode, array $show, bool $auto, string $url = '', string $token = '' ): RenderJob {
		$script   = $episode->script;
		$segments = array_map(
			static fn( Segment $s ): array => array(
				'type'     => $s->type,
				'text'     => $s->text,
				'event_id' => $s->event_id,
			),
			$script->segments
		);
		$staff    = Repository::staff( (int) $show['newsroom_id'], Roles::PRESENTER );
		/**
		 * Filters the wanted format of an episode.
		 *
		 * @param string              $format "video" (default) or "audio".
		 * @param array<string,mixed> $show   Show.
		 */
		$format = apply_filters( 'anh_render_format', Availability::VIDEO, $show );
		/**
		 * Filters the studio data handed to the renderer.
		 *
		 * @param array<string,mixed> $studio Empty for the default studio.
		 * @param array<string,mixed> $show   Show.
		 */
		$studio = apply_filters( 'anh_render_studio', array(), $show );

		/**
		 * Filters who presents the episode.
		 *
		 * @param array{name:string,voice:string} $presenter First active presenter of the newsroom.
		 * @param array<string,mixed>             $show      Show.
		 * @param Episode                         $episode   Episode.
		 */
		$presenter = apply_filters(
			'anh_render_presenter',
			array(
				'name'  => $staff ? $staff[0]->name : '',
				'voice' => $staff ? $staff[0]->voice : '',
			),
			$show,
			$episode
		);

		return new RenderJob(
			$job_id,
			$episode->id,
			$episode->show_id,
			$episode->script_hash,
			$episode->version,
			$script->language,
			Availability::AUDIO === $format ? Availability::AUDIO : Availability::VIDEO,
			(string) $show['title'],
			array_values( $segments ),
			array(
				'name'  => (string) ( $presenter['name'] ?? '' ),
				'voice' => (string) ( $presenter['voice'] ?? '' ),
			) + array_intersect_key( (array) $presenter, array_flip( array( 'figure', 'mouth', 'image_attachment' ) ) ),
			is_array( $studio ) ? $studio : array(),
			$this->sources( $segments, $show ),
			true,
			Label::for(
				Label::KIND_EPISODE,
				array(
					'language'      => $script->language,
					'auto_approved' => $auto || $script->auto_approved,
				)
			),
			$url,
			$token
		);
	}

	/**
	 * Reports behind the stories, without blocked ones.
	 *
	 * @param array<int,array{type:string,text:string,event_id:int}> $segments Segments.
	 * @param array<string,mixed>                                    $show     Show.
	 * @return array<int,array{event_id:int,title:string,publisher:string,url:string}>
	 */
	private function sources( array $segments, array $show ): array {
		$list = array();
		foreach ( $segments as $segment ) {
			if ( 'story' !== $segment['type'] ) {
				continue;
			}
			$event   = $this->source->event( $segment['event_id'] );
			$reports = $this->source->sources( $segment['event_id'] );
			$blocked = Blocklist::blocked( (array) ( $show['blocked_sources'] ?? array() ), $reports );
			foreach ( $reports as $report ) {
				if ( ! in_array( $report->id, $blocked, true ) ) {
					$list[] = array(
						'event_id'  => $segment['event_id'],
						'title'     => $event?->heading() ?? '',
						'publisher' => $report->publisher,
						'url'       => $report->url,
					);
				}
			}
		}
		return $list;
	}
}
