<?php
/**
 * Data of one render job.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Everything a renderer needs. to_array() is the job.json of the render scripts.
 */
final class RenderJob {

	public const VERSION = 1;

	/**
	 * Constructor.
	 *
	 * @param int                                                          $job_id         Job in the queue.
	 * @param int                                                          $episode_id     Episode.
	 * @param int                                                          $show_id        Show.
	 * @param string                                                       $script_hash    Approved version of the script.
	 * @param int                                                          $script_version Its number.
	 * @param string                                                       $language       de or en.
	 * @param string                                                       $format         Wanted: Availability::VIDEO or AUDIO.
	 * @param string                                                       $title          Title of the show.
	 * @param array<int,array{type:string,text:string,event_id:int,scene:string}> $segments  Script in order, each block with its scene of the studio (Show\Scenes), optionally "insert": a scene (Studio\RenderData::INSERTS) shown over its beginning; with several speakers also "presenter": 0 for $presenter, 1 for the first of $co_presenters. A block of the type "video" has no text but "video" (OwnVideos::data()).
	 * @param array<string,mixed>                                          $presenter      Who speaks: name, voice, optionally figure, mouth, image_attachment.
	 * @param array<string,mixed>                                          $studio         Studio data, empty for the default.
	 * @param array<int,array{event_id:int,title:string,publisher:string,url:string}> $sources Reports of the stories.
	 * @param bool                                                         $subtitles      Whether subtitles are wanted.
	 * @param array<string,mixed>                                          $disclosure     Result of Disclosure\Label::for().
	 * @param string                                                       $upload_url     Only for an UploadRenderer.
	 * @param string                                                       $upload_token   Secret, header X-Anh-Token. Never log or store it.
	 * @param array<int,array<string,mixed>>                               $co_presenters  Who else speaks, fields as in $presenter; empty with one speaker.
	 * @param string                                                       $breaking       Words of the insert and the opener for breaking news (Show\Breaking), empty for all other shows.
	 * @param array<string,array{model:string,size:string}>                $models         Model and picture size of each way this episode keeps (Models); empty for the website's.
	 */
	public function __construct(
		public readonly int $job_id,
		public readonly int $episode_id,
		public readonly int $show_id,
		public readonly string $script_hash,
		public readonly int $script_version,
		public readonly string $language,
		public readonly string $format,
		public readonly string $title,
		public readonly array $segments,
		public readonly array $presenter,
		public readonly array $studio,
		public readonly array $sources,
		public readonly bool $subtitles,
		public readonly array $disclosure,
		public readonly string $upload_url = '',
		public readonly string $upload_token = '',
		public readonly array $co_presenters = array(),
		public readonly string $breaking = '',
		public readonly array $models = array()
	) {}

	/**
	 * The job as data, without the upload address and token.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		$data = array(
			'version'        => self::VERSION,
			'job_id'         => (string) $this->job_id,
			'episode_id'     => $this->episode_id,
			'script_hash'    => $this->script_hash,
			'script_version' => $this->script_version,
			'language'       => $this->language,
			'format'         => $this->format,
			'title'          => $this->title,
			'segments'       => $this->segments,
			'presenter'      => $this->presenter,
			'studio'         => (object) $this->studio,
			'sources'        => $this->sources,
			'subtitles'      => $this->subtitles,
			'disclosure'     => $this->disclosure,
		);
		if ( $this->co_presenters ) {
			$data['co_presenters'] = $this->co_presenters;
		}
		if ( '' !== $this->breaking ) {
			$data['breaking'] = $this->breaking;
		}
		return $data;
	}


	/**
	 * Model and picture size of one way that this episode keeps.
	 *
	 * @param string $way Way id.
	 * @return array{model:string,size:string}
	 */
	public function model( string $way ): array {
		$chosen = (array) ( $this->models[ $way ] ?? array() );
		return array(
			'model' => (string) ( $chosen['model'] ?? '' ),
			'size'  => (string) ( $chosen['size'] ?? '' ),
		);
	}

	/**
	 * Everybody who speaks, in the order the blocks count them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function people(): array {
		return array_merge( array( $this->presenter ), $this->co_presenters );
	}
}
