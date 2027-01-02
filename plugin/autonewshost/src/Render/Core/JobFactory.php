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
use Autonewshost\Script\Commentary;
use Autonewshost\Script\Segment;
use Autonewshost\Selection\Blocklist;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Scenes;
use Autonewshost\Source\EventSource;
use Autonewshost\Staff\Speaker;
use Autonewshost\Startbild\Production as StartPictures;
use Autonewshost\Style\Store;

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
	 * @param bool                $start   Whether missing start pictures make it wait. A short video does not need them.
	 * @throws RenderLimit If a talk or discussion has to wait for people or voices, or an episode for start pictures.
	 */
	public function build( int $job_id, Episode $episode, array $show, bool $auto, string $url = '', string $token = '', bool $start = true ): RenderJob {
		$script  = $episode->script;
		$missing = Speaker::missing( $episode );
		if ( '' !== $missing ) {
			throw new RenderLimit( 'missing: ' . $missing ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- fixed words.
		}
		$cast     = Speaker::cast( $episode );
		$type     = Formats::load()[ $show['format'] ?? '' ] ?? array();
		$breaking = 'breaking' === ( $type['kind'] ?? '' );
		$segments = array_map(
			fn( Segment $s, string $insert ): array => array(
				'type'     => $s->type,
				'text'     => $s->text,
				'event_id' => $s->event_id,
				'scene'    => Scenes::of( $s, $breaking, $script->is_talk(), count( $cast ) > 1, $this->has_picture( $s->event_id ), $script->is_discussion() ),
			) + ( '' === $insert ? array() : array( 'insert' => $insert ) )
				+ ( $s->data ? array( 'data' => $s->data ) : array() ),
			$script->segments,
			Scenes::inserts( $script->segments, $type )
		);
		// The service speaks the announcement with the voice of the station.
		$voice = Store::active()['voice'];
		foreach ( $script->segments as $i => $segment ) {
			if ( Segment::STATION === $segment->role && '' !== $voice ) {
				$segments[ $i ]['station_voice'] = $voice;
			}
		}
		if ( $cast ) {
			$places   = array_flip( array_column( $cast, 'id' ) );
			$segments = array_map(
				static fn( array $segment, Segment $s ): array => $segment + array( 'presenter' => $places[ $s->speaker ] ?? 0 ),
				$segments,
				$script->segments
			);
		}
		foreach ( $script->videos() as $i => $video ) {
			$segments[ $i ] = array(
				'type'     => Segment::VIDEO,
				'text'     => '',
				'event_id' => 0,
				'scene'    => '',
				'video'    => OwnVideos::data( $video, (int) $show['newsroom_id'], $script->language ),
			);
		}
		$staff  = Repository::staff( (int) $show['newsroom_id'], Roles::PRESENTER );
		$format = self::format( $show );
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
		if ( $cast && is_array( $presenter ) ) {
			$presenter['voice'] = $cast[0]['voice'];
		}
		/**
		 * Filters who else speaks in an episode with several speakers.
		 *
		 * @param array<int,array{id:int,name:string,voice:string}> $changed All but the first one, "id" is the staff member.
		 * @param array<string,mixed>                               $show    Show.
		 * @param Episode                                           $episode Episode.
		 */
		$changed = apply_filters( 'anh_render_co_presenters', array_slice( $cast, 1 ), $show, $episode );
		$others  = array();
		foreach ( array_slice( $cast, 1 ) as $i => $person ) {
			// The blocks name their speaker by position, so nobody may be added or left out.
			$others[] = self::person( (array) ( $changed[ $i ] ?? array() ) + $person );
		}
		if ( $start && Availability::AUDIO !== $format ) {
			// Who presents is certain only now, after the filters.
			StartPictures::check( $episode, $show, array_diff_key( $segments, $script->videos() ), $cast ? array_column( $cast, 'id' ) : array( (int) ( Speaker::stored( $episode->id )['id'] ?? 0 ) ) );
		}

		return new RenderJob(
			$job_id,
			$episode->id,
			$episode->show_id,
			$episode->script_hash,
			$episode->version,
			$script->language,
			$format,
			(string) $show['title'],
			array_values( $segments ),
			self::person( (array) $presenter ),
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
			$token,
			$others,
			// An analysis or a commentary is marked in the picture by the same insert and opener.
			Breaking::applies( $show ) ? Breaking::label( $script->language ) : Commentary::word( $script ),
			// The models of this episode stay with it, also when a choice changes meanwhile.
			Models::chosen( $show )
		);
	}

	/**
	 * Whether the post of an event has a picture.
	 *
	 * @param int $event_id Event, 0 for none.
	 */
	private function has_picture( int $event_id ): bool {
		$post = $event_id ? $this->source->post_for( $event_id ) : null;
		return $post && has_post_thumbnail( $post );
	}

	/**
	 * What a renderer gets to know about somebody who speaks.
	 *
	 * @param array<string,mixed> $person Result of the filters.
	 * @return array<string,mixed>
	 */
	private static function person( array $person ): array {
		return array(
			'name'  => (string) ( $person['name'] ?? '' ),
			'voice' => (string) ( $person['voice'] ?? '' ),
		) + array_intersect_key( $person, array_flip( array( 'figure', 'mouth', 'image_attachment' ) ) );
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

	/**
	 * The wanted format of the episodes of a show.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return string Availability::VIDEO or Availability::AUDIO.
	 */
	public static function format( array $show ): string {
		/**
		 * Filters the wanted format of an episode.
		 *
		 * @param string              $format "video" (default) or "audio".
		 * @param array<string,mixed> $show   Show.
		 */
		return Availability::AUDIO === apply_filters( 'anh_render_format', Availability::VIDEO, $show ) ? Availability::AUDIO : Availability::VIDEO;
	}
}
