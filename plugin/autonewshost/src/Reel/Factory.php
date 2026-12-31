<?php
/**
 * Builds the job of a reel.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Reel;

use Autonewshost\Approval\Episode;
use Autonewshost\Disclosure\Label;
use Autonewshost\Script\Commentary;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\JobFactory;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Source\EventSource;
use Autonewshost\Staff\Speaker;
use Autonewshost\Startbild\Production as StartPictures;

defined( 'ABSPATH' ) || exit;

/**
 * The job of the whole episode, cut down to one story: same studio, and spoken by whoever
 * speaks the story there. The disclosure of the kind "reel" tells the render scripts to
 * make an upright video with burned-in subtitles.
 */
final class Factory {

	/**
	 * Constructor.
	 *
	 * @param EventSource $source Events.
	 */
	public function __construct( private readonly EventSource $source ) {}

	/**
	 * The job.
	 *
	 * @param int                 $job_id   Job in the queue.
	 * @param Episode             $episode  Approved episode with script.
	 * @param array<string,mixed> $show     Show.
	 * @param bool                $auto     Whether no person approved it.
	 * @param int                 $event_id Story.
	 * @throws RenderException If the episode has no such story or it is too long.
	 */
	public function build( int $job_id, Episode $episode, array $show, bool $auto, int $event_id ): RenderJob {
		// A short video of an analysis or a commentary would lose its label.
		if ( '' !== Commentary::kind( $episode->script ) ) {
			throw new RenderException( 'There are no short videos of an analysis or a commentary.' );
		}
		$whole   = ( new JobFactory( $this->source ) )->build( $job_id, $episode, $show, $auto, start: false );
		$label   = Label::for(
			Label::KIND_REEL,
			array(
				'language'      => $whole->language,
				'auto_approved' => $whole->disclosure['auto_approved'],
			)
		);
		$story   = null;
		$scene   = '';
		$speaker = 0;
		$person  = 0;
		foreach ( $whole->segments as $i => $segment ) {
			// In a talk the answer tells the story, not the question.
			if ( 'story' === $segment['type'] && $segment['event_id'] === $event_id && 'question' !== $episode->script->segments[ $i ]->role ) {
				$story   = $segment['text'];
				$scene   = $segment['scene'];
				$speaker = $segment['presenter'] ?? 0;
				$person  = $episode->script->segments[ $i ]->speaker;
				$person  = $person ? $person : (int) ( Speaker::stored( $episode->id )['id'] ?? 0 );
				break;
			}
		}
		if ( null === $story ) {
			throw new RenderException( 'The episode has no such story.' );
		}
		// The first story of an episode may carry the disclosure already.
		$story = trim( str_replace( $label['spoken'], '', $story ) );
		$short = Text::shorten( $story, $whole->language, Text::MAX_WORDS - Text::words( $label['spoken'] ) );
		if ( null === $short ) {
			throw new RenderException( 'The story is too long for a short video.' );
		}

		$change = array(
			'format'        => Availability::VIDEO,
			'presenter'     => $whole->people()[ $speaker ],
			'co_presenters' => array(),
			'segments'      => array(
				array(
					'type'     => 'story',
					'text'     => $label['spoken'] . ' ' . $short,
					'event_id' => $event_id,
					'scene'    => $scene,
				),
			),
			'sources'       => array_values( array_filter( $whole->sources, static fn( array $s ): bool => $s['event_id'] === $event_id ) ),
			'disclosure'    => $label,
		);
		// A picture in 9:16 has the presenter in it already.
		$upright = StartPictures::upright( $whole, $person, $scene );
		if ( $upright ) {
			$change = $upright + $change;
			unset( $change['segments'][0]['scene'] );
			$change['presenter'] = array_intersect_key( $change['presenter'], array_flip( array( 'name', 'voice' ) ) );
		}
		// The property names are the parameter names.
		return new RenderJob( ...array_merge( get_object_vars( $whole ), $change ) );
	}
}
