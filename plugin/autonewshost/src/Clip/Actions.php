<?php
/**
 * What a person does with the clip of a story: write, change, order.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Data\Jobs;
use Autonewshost\Disclosure\Label;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Reel\Reels;
use Autonewshost\Rest\Controller;
use Autonewshost\Social\Core\Channels;
use Autonewshost\Source\Event;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\Provider;
use Autonewshost\Source\SourceRef;
use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- names of own options.

/**
 * Nothing is ordered without the id of an offer the person has seen, and never twice for one
 * click: an order under way or a finished one with the same offer is just answered again.
 * The rights are checked by the caller.
 */
final class Actions {

	private const LOCK = 'anh_clip_order_';

	/**
	 * Constructor.
	 *
	 * @param EventSource $source Stories.
	 * @param Way         $way    Who makes the video.
	 */
	public function __construct( private readonly EventSource $source, private readonly Way $way = new Way() ) {}

	/**
	 * With the stories of this site; null without a usable source.
	 */
	public static function create(): ?self {
		$source = Provider::get();
		return $source ? new self( $source ) : null;
	}

	/**
	 * Everything the window of a clip shows.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function state( int $newsroom, int $event ) {
		$story = Gate::story( $this->source, $newsroom, $event );
		if ( ! $story ) {
			return self::missing();
		}
		$record   = Record::get( $newsroom, $event );
		$settings = Settings::get( $newsroom );
		$defaults = $record ? array_intersect_key( $record, $settings ) + $settings : $settings;
		unset( $defaults['daily_usd'] );
		return array(
			'locked'   => Gate::locked( $story, $newsroom ),
			'defaults' => $defaults,
			'choices'  => array(
				'people'  => Settings::people( $newsroom ),
				'studios' => array_map( static fn( array $studio ): string => $studio['title'], Studios::all() ),
				'formats' => Settings::FORMATS,
				'seconds' => array( Settings::MIN_SECONDS, Settings::MAX_SECONDS ),
			),
			'clip'     => $record ? $this->show( $newsroom, $story, $record ) : null,
			'reels'    => $this->reels( $newsroom, $event ),
		);
	}

	/**
	 * Writes the text of a clip from the story, and tells what making it would cost.
	 *
	 * @param Actor               $actor    Who asks.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $input    person, studio, format, seconds.
	 * @return array<string,mixed>|\WP_Error state().
	 */
	public function write( Actor $actor, int $newsroom, int $event, array $input ) {
		$ready = $this->ready( $newsroom, $event );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		list( $story, $record ) = $ready;
		$choice                 = $this->choice( $newsroom, $input, $record );
		if ( is_wp_error( $choice ) ) {
			return $choice;
		}
		$language = Gate::language( $newsroom );
		$text     = new Text( $this->source );
		$written  = $text->write( $story, $language, $newsroom, $choice['seconds'] );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		$this->store( $newsroom, $story, $language, $choice, $written['core'], $written['origin'] );
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'clip_written', array( 'event_id' => $event ) );
		return $this->state( $newsroom, $event );
	}

	/**
	 * Takes over a changed text or choice. A changed core is checked against the story.
	 *
	 * @param Actor               $actor    Who asks.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $input    core, person, studio, format, seconds.
	 * @return array<string,mixed>|\WP_Error state().
	 */
	public function change( Actor $actor, int $newsroom, int $event, array $input ) {
		$ready = $this->ready( $newsroom, $event );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		list( $story, $record ) = $ready;
		if ( ! isset( $record['core'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Write the text first.', 'autonewshost' ) ) );
		}
		$choice = $this->choice( $newsroom, $input, $record );
		if ( is_wp_error( $choice ) ) {
			return $choice;
		}
		$language = $record['language'];
		$core     = isset( $input['core'] ) ? sanitize_textarea_field( NewsroomGuard::text( $input['core'] ) ) : $record['core'];
		$core     = trim( (string) preg_replace( '/\s+/u', ' ', $core ) );
		if ( '' === $core || mb_strlen( $core ) > Text::MAX_CORE ) {
			/* translators: %d: longest number of characters. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The text must have between 1 and %d characters.', 'autonewshost' ), Text::MAX_CORE ) ) );
		}
		$found = ( new Text( $this->source ) )->unsupported( $story, $language, $core );
		if ( $found ) {
			/* translators: %s: words or numbers. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The story does not support these words or numbers: %s', 'autonewshost' ), implode( ', ', $found ) ) ) );
		}
		$this->store( $newsroom, $story, $language, $choice, $core, $core === $record['core'] ? $record['origin'] : 'person' );
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'clip_changed', array( 'event_id' => $event ) );
		return $this->state( $newsroom, $event );
	}

	/**
	 * Orders the clip that was offered.
	 *
	 * @param Actor               $actor    Who asks.
	 * @param int                 $newsroom Newsroom.
	 * @param int                 $event    Story.
	 * @param array<string,mixed> $input    quote: id of the offer; again: order once more although
	 *                                      a clip of this offer exists or failed.
	 * @return array<string,mixed>|\WP_Error state().
	 */
	public function order( Actor $actor, int $newsroom, int $event, array $input ) {
		$id    = sanitize_key( NewsroomGuard::text( $input['quote'] ?? '' ) );
		$again = filter_var( $input['again'] ?? false, FILTER_VALIDATE_BOOLEAN );
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( self::LOCK . $newsroom, 60 ) ) {
			return self::conflict( __( 'Another order is being taken. Try again in a moment.', 'autonewshost' ) );
		}
		try {
			$done = $this->place( $newsroom, $event, $id, $again );
		} finally {
			\WP_Upgrader::release_lock( self::LOCK . $newsroom );
		}
		if ( true === $done ) {
			NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'clip_ordered', array( 'event_id' => $event ) );
		}
		return is_wp_error( $done ) ? $done : $this->state( $newsroom, $event );
	}

	/**
	 * Path of the video or the subtitles of the finished clip.
	 *
	 * @param int    $newsroom Newsroom.
	 * @param int    $event    Story.
	 * @param string $file     Files::VIDEO or SUBTITLES.
	 */
	public static function file( int $newsroom, int $event, string $file ): string {
		return Files::file( (string) ( Record::get( $newsroom, $event )['media']['folder'] ?? '' ), $file );
	}

	/**
	 * Whether the finished clip no longer matches its story, e.g. after a correction.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 */
	public function outdated( int $newsroom, int $event ): bool {
		$basis = (string) ( Record::get( $newsroom, $event )['media']['basis'] ?? '' );
		$story = Gate::story( $this->source, $newsroom, $event );
		return '' !== $basis && ( ! $story || ( new Text( $this->source ) )->basis( $story ) !== $basis );
	}

	/**
	 * Takes the order, inside the lock of the newsroom.
	 *
	 * @param int    $newsroom Newsroom.
	 * @param int    $event    Story.
	 * @param string $id       Offer.
	 * @param bool   $again    Whether to order once more.
	 * @return true|false|\WP_Error False if nothing had to be done.
	 */
	private function place( int $newsroom, int $event, string $id, bool $again ) {
		$record = Record::get( $newsroom, $event );
		if ( $record && ( $record['ordered'] ?? '' ) === $id && '' !== $id && ( Record::busy( $record ) || ! $again ) && Record::TEXT !== $record['status'] ) {
			return false;
		}
		$ready = $this->ready( $newsroom, $event );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		list( $story, $record ) = $ready;
		if ( ! isset( $record['core'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Write the text first.', 'autonewshost' ) ) );
		}
		if ( ( new Text( $this->source ) )->basis( $story ) !== $record['basis'] ) {
			return self::conflict( __( 'The story has changed since the text was written. Write it again.', 'autonewshost' ) );
		}
		if ( Text::seconds( $record['text'] ) > Settings::MAX_SECONDS ) {
			return NewsroomGuard::invalid( array( __( 'The text is too long for a clip of 20 seconds. Shorten it.', 'autonewshost' ) ) );
		}
		$quote = $this->way->quote( $newsroom, $record );
		if ( '' === $quote['way'] ) {
			return NewsroomGuard::invalid( array( $quote['reason'] ) );
		}
		if ( $quote['id'] !== $id ) {
			return self::conflict( __( 'The offer has changed. Look at the price again and confirm it.', 'autonewshost' ) );
		}
		if ( Way::AVATAR === $quote['way'] ) {
			$refusal = Budget::refusal( $newsroom, (int) $quote['most'], $event );
			if ( '' !== $refusal ) {
				return NewsroomGuard::invalid( array( $refusal ) );
			}
		}
		$try = (int) ( $record['try'] ?? 0 ) + 1;
		$job = Jobs::enqueue(
			Runner::JOB,
			array(
				'newsroom' => $newsroom,
				'event_id' => $event,
			),
			array( 'dedupe_key' => "clip:{$newsroom}:{$event}:{$try}:{$id}" )
		);
		if ( ! $job ) {
			return new \WP_Error( 'anh_clip_queue', __( 'The job could not be created.', 'autonewshost' ) );
		}
		Record::update(
			$newsroom,
			$event,
			array(
				'status'        => Record::QUEUED,
				'ordered'       => $id,
				'quote'         => $quote,
				'try'           => $try,
				'job_id'        => $job,
				'folder'        => Files::name(),
				'piece'         => array(),
				'remote'        => '',
				'sent'          => false,
				'paid'          => 0,
				'error'         => '',
				'misses'        => 0,
				'waiting_since' => 0,
				'submitted_at'  => 0,
			)
		);
		Module::schedule();
		return true;
	}

	/**
	 * A story that is not locked and whose clip is not being made.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 * @return array{0:Event,1:array<string,mixed>}|\WP_Error Story and record.
	 */
	private function ready( int $newsroom, int $event ) {
		$story = Gate::story( $this->source, $newsroom, $event );
		if ( ! $story ) {
			return self::missing();
		}
		$locked = Gate::locked( $story, $newsroom );
		if ( '' !== $locked ) {
			return new \WP_Error( 'anh_clip_locked', $locked );
		}
		$record = Record::get( $newsroom, $event );
		if ( Record::busy( $record ) ) {
			return self::conflict( __( 'The clip of this story is being made.', 'autonewshost' ) );
		}
		return array( $story, $record );
	}

	/**
	 * The choice of this request over that of the record and of the newsroom.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $input    Request.
	 * @param array<string,mixed> $record   Record.
	 * @return array{person:int,studio:int,format:string,seconds:int}|\WP_Error
	 */
	private function choice( int $newsroom, array $input, array $record ) {
		$keys   = array( 'person', 'studio', 'format', 'seconds' );
		$values = array_intersect_key( $input, array_flip( $keys ) ) + array_intersect_key( $record, array_flip( $keys ) ) + Settings::get( $newsroom );
		$choice = Settings::choice( $newsroom, $values );
		if ( is_string( $choice ) ) {
			return NewsroomGuard::invalid( array( $choice ) );
		}
		if ( ! $choice['person'] ) {
			return NewsroomGuard::invalid( array( __( 'Choose a presenter of this newsroom.', 'autonewshost' ) ) );
		}
		return $choice;
	}

	/**
	 * Stores a text with the choice.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param Event               $story    Story.
	 * @param string              $language Language.
	 * @param array<string,mixed> $choice   person, studio, format, seconds.
	 * @param string              $core     Editable part.
	 * @param string              $origin   ai, source or person.
	 */
	private function store( int $newsroom, Event $story, string $language, array $choice, string $core, string $origin ): void {
		$text  = new Text( $this->source );
		$label = Label::for( Settings::PORTRAIT === $choice['format'] ? Label::KIND_REEL : Label::KIND_EPISODE, array( 'language' => $language ) );
		$name  = (string) ( Repository::member( $choice['person'] )->name ?? '' );
		Record::update(
			$newsroom,
			$story->id,
			$choice + $text->compose( $story, $language, $core ) + array(
				'status'      => Record::TEXT,
				'core'        => $core,
				'origin'      => $origin,
				'language'    => $language,
				'basis'       => $text->basis( $story ),
				'title'       => $story->heading(),
				'overlay'     => $label['overlay'],
				'metadata'    => $label['metadata'],
				'person_name' => $name . ( 'de' === $label['language'] ? ' (virtuell)' : ' (virtual)' ),
				'sources'     => array_map(
					static fn( SourceRef $s ): array => array(
						'event_id'  => $story->id,
						'title'     => $story->heading(),
						'publisher' => $s->publisher,
						'url'       => $s->url,
					),
					array_values( $this->source->sources( $story->id ) )
				),
				'ordered'     => '',
				'error'       => '',
			)
		);
	}

	/**
	 * A record as the window gets it.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param Event               $story    Story.
	 * @param array<string,mixed> $record   Record.
	 * @return array<string,mixed>
	 */
	private function show( int $newsroom, Event $story, array $record ): array {
		$quote = Record::TEXT === $record['status'] ? $this->way->quote( $newsroom, $record ) : ( $record['quote'] ?? array() );
		$basis = ( new Text( $this->source ) )->basis( $story );
		$media = $record['media'] ?? array();
		return array_intersect_key( $record, array_flip( array( 'status', 'person', 'studio', 'format', 'seconds', 'language', 'core', 'label', 'attribution', 'rating', 'text', 'origin', 'sources', 'error', 'ordered' ) ) ) + array(
			'length'     => round( Text::seconds( $record['text'] ), 1 ),
			'too_long'   => Text::seconds( $record['text'] ) > Settings::MAX_SECONDS,
			'stale_text' => $basis !== $record['basis'],
			'quote'      => array_intersect_key( $quote, array_flip( array( 'way', 'reason', 'estimate', 'most', 'id' ) ) ),
			'video'      => $media ? array(
				'id'       => Release::version( $media['folder'] ),
				'duration' => $media['duration'],
				'done_at'  => $media['done_at'],
				'outdated' => $media['basis'] !== $basis,
				'url'      => rest_url( "autonewshost/v1/redaktion/$newsroom/meldungen/{$story->id}/clip/datei" ),
			) : null,
			'release'    => self::released( $newsroom, $record ),
			'posts'      => self::posts( $newsroom, $story->id ),
		);
	}

	/**
	 * The release of the present video, null without one.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $record   Record.
	 * @return array{at:int,person:string,url:string}|null
	 */
	private static function released( int $newsroom, array $record ): ?array {
		$release = $record['release'] ?? array();
		if ( ! $release || ( $record['media']['folder'] ?? '' ) !== $release['folder'] ) {
			return null;
		}
		$user = get_userdata( (int) $release['user'] );
		return array(
			'at'     => (int) $release['at'],
			'person' => $user ? $user->display_name : '',
			'url'    => 'publish' === get_post_status( (int) $release['post'] ) ? (string) get_permalink( (int) $release['post'] ) : '',
		);
	}

	/**
	 * The posts of the clip on the channels.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 * @return array<int,array{channel:string,name:string,state:string,url:string,error:string}>
	 */
	private static function posts( int $newsroom, int $event ): array {
		$list = array();
		foreach ( Outlets::of( $newsroom, $event ) as $channel => $post ) {
			$driver = Channels::get( $channel );
			$list[] = array(
				'channel' => $channel,
				'name'    => $driver ? $driver->label() : ( Outlets::TELEGRAM === $channel ? 'Telegram' : $channel ),
				'state'   => (string) $post['state'],
				'url'     => (string) $post['url'],
				'error'   => (string) $post['error'],
			);
		}
		return $list;
	}

	/**
	 * Short videos of episodes of this newsroom that already tell the story.
	 *
	 * @param int $newsroom Newsroom.
	 * @param int $event    Story.
	 * @return array<int,array{episode_id:int,status:string}>
	 */
	private function reels( int $newsroom, int $event ): array {
		global $wpdb;
		$shows = Repository::shows( $newsroom );
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( \Autonewshost\Approval\Store::PREFIX . 'reel_' ) . '%' . $wpdb->esc_like( '_' . $event ) ) );
		$found = array();
		foreach ( $names as $name ) {
			if ( preg_match( '/reel_(\d+)_(\d+)$/', (string) $name, $m ) && (int) $m[2] === $event ) {
				$row = \Autonewshost\Data\Episodes::get( (int) $m[1] );
				if ( $row && in_array( (int) $row['show_id'], $shows, true ) ) {
					$found[] = array(
						'episode_id' => (int) $m[1],
						'status'     => (string) ( Reels::state( (int) $m[1], $event )['status'] ?? '' ),
					);
				}
			}
		}
		return $found;
	}

	/**
	 * Error for a story this newsroom does not have.
	 */
	private static function missing(): \WP_Error {
		return new \WP_Error( Controller::MISSING, __( 'Not found.', 'autonewshost' ) );
	}

	/**
	 * Error answered with 409.
	 *
	 * @param string $message Message.
	 */
	private static function conflict( string $message ): \WP_Error {
		return new \WP_Error( Desk::CONFLICT, $message );
	}
}
