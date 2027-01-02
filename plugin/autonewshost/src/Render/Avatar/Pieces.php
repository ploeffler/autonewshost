<?php
/**
 * Splits an episode into the clips an avatar service makes.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Sound;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\PiperSpeech;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Local\Text;
use Autonewshost\Source\Provider;
use Autonewshost\Staff\Speaker;
use Autonewshost\Startbild\Production as StartPictures;
use Autonewshost\Studio\RenderData;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not output; AvatarRenderer masks and stores the text.

/**
 * At least one clip per block, one person in each. A block that is longer than the model takes is
 * split between two sentences, never inside one. Nothing is ordered here: whoever cannot be
 * shown or heard, or a sentence no model takes, is found before the first order.
 *
 * A piece: block, type, event_id, person (staff id), name, sentences and more in clip (class
 * Clip), pictures (insert, head, tail: files), state, tries, retry_at, failed_at, error, paid
 * (millionths of a US dollar), round (how often it was asked for), agreed (price of a click),
 * length (seconds of speech), video and size (file in the folder), cut (what was made of it).
 */
final class Pieces {

	public const OPEN   = 'open';
	public const DONE   = 'done';
	public const FAILED = 'failed';

	/**
	 * Characters spoken in one minute, for estimates.
	 */
	public const CHARS_PER_MINUTE = 800;

	/**
	 * Share of the longest sound of a model that is used, as the length is only estimated.
	 */
	private const SHARE = 0.9;

	/**
	 * The pieces of a job.
	 *
	 * @param RenderJob   $job     Job.
	 * @param SoundDriver $driver  Service.
	 * @param Host        $host    Programs.
	 * @param Process     $process Starts programs.
	 * @return array<int,array<string,mixed>>
	 * @throws RenderException If this service cannot make the episode.
	 */
	public static function of( RenderJob $job, SoundDriver $driver, Host $host, Process $process ): array {
		// The model this episode keeps, so that a change of the choice never touches a running one.
		$choice = $job->model( AvatarRenderer::ID );
		$picked = Config::model_of( $choice );
		$model  = $driver->models()[ $picked ] ?? null;
		$starts = StartPictures::images( $job );
		$here   = Sound::for_show( $job->show_id );
		$people = self::people( $job, $driver, $host, $process, null !== $starts, Sound::SERVER === $here );
		if ( ! $model ) {
			throw new RenderException( 'The model of the avatar service does not exist any more.' );
		}
		// Two in one picture need FFmpeg on this server; without it they take turns.
		$shared = $starts && $host->features()['video'] ? Pair::blocks( $job, array_column( $people, 'id' ) ) : array();
		$pieces = array();
		foreach ( $job->segments as $block => $segment ) {
			if ( ! empty( $segment['video'] ) ) {
				continue; // An own video costs nothing here, see Production::plan().
			}
			$person = $people[ count( $people ) > 1 ? (int) ( $segment['presenter'] ?? 0 ) : 0 ] ?? $people[0];
			$both   = (int) ( $shared[ $block ] ?? 0 );
			$insert = (string) ( $segment['insert'] ?? '' );
			if ( $starts && $person['id'] ) {
				$scene                = (string) ( $segment['scene'] ?? '' );
				$person['attachment'] = $starts( $person['id'], $scene );
				$person['picture']    = Looks::picture( $person['attachment'] );
				if ( '' === $person['picture'] ) {
					// JobFactory has waited for all of them, so this one is gone since a moment ago.
					throw new RenderException( 'The start picture of ' . $person['presenter'] . ' for the scene ' . $scene . ' is missing.' );
				}
			}
			$insert = in_array( $insert, RenderData::INSERTS, true ) ? RenderData::scene_file( $job->studio, $insert ) : '';
			$left   = $both && min( array_column( $people, 'id' ) ) === $person['id'];
			$names  = array_column( $people, 'presenter', 'id' );
			ksort( $names );
			foreach ( self::split( Text::sentences( (string) $segment['text'] ), $model, false !== $person['local'], self::speed( $person ) ) as $sentences ) {
				$order = array(
					'sentences' => $sentences,
					'language'  => $job->language,
					'model'     => $picked,
					'title'     => $job->title,
					'overlay'   => (string) ( $job->disclosure['overlay'] ?? '' ),
					'person'    => $person['id'],
				) + array_diff_key( $person, array( 'id' => 0 ) );
				$size  = Config::size_of( $choice, $picked );
				$order = $order + ( '' === $size ? array() : array( 'size' => $size ) );
				$clip  = Clip::create( $order + ( $both ? array() : Figure::for_clip( $model, $person['id'], $person['picture'] ) ) );
				if ( $both ) {
					// The picture shows two, so the clip belongs to neither of them alone.
					$turn = array( 'side' => $left ? 0 : 1 ) + $clip;
					$clip = Pair::clip(
						array(
							'person'     => 0,
							'attachment' => $both,
							'picture'    => Looks::picture( $both ),
							'motion'     => '',
						) + $clip,
						array( $turn )
					);
				}
				$pieces[] = self::piece(
					array(
						'block'    => (int) $block,
						'type'     => (string) ( $segment['type'] ?? '' ),
						'event_id' => (int) ( $segment['event_id'] ?? 0 ),
						'person'   => $both ? 0 : $person['id'],
						'name'     => $both ? implode( ' + ', $names ) : $person['presenter'],
						'pictures' => array_filter( array( 'insert' => $insert ) ),
					) + ( $both ? array( 'names' => array_values( $names ) ) : array() ),
					$clip
				);
				$insert   = '';
			}
		}
		$after = array();
		foreach ( $job->segments as $block => $segment ) {
			if ( empty( $segment['video'] ) && ! empty( $job->segments[ $block - 1 ]['video'] ) ) {
				$after[ $block ] = true;
			}
		}
		if ( $shared ) {
			$pieces = Pair::merge( $pieces, (int) ( $model['max_seconds'] * self::SHARE * self::CHARS_PER_MINUTE / 60 ) );
		}
		return self::cover( $pieces, $after );
	}

	/**
	 * A new piece.
	 *
	 * @param array<string,mixed> $about block, type, event_id, person, name and pictures.
	 * @param array<string,mixed> $clip  Result of Clip::create().
	 * @return array<string,mixed>
	 */
	public static function piece( array $about, array $clip ): array {
		return $about + array(
			'state'     => self::OPEN,
			'tries'     => 0,
			'retry_at'  => 0,
			'failed_at' => 0,
			'error'     => '',
			'paid'      => 0,
			'round'     => 0,
			'agreed'    => 0,
			'length'    => 0.0,
			'video'     => '',
			'size'      => array(),
			'cut'       => '',
			'clip'      => $clip,
		);
	}

	/**
	 * Splits a piece that has turned out to be too long into two, or tells that it cannot be.
	 *
	 * @param array<string,mixed> $piece Piece.
	 * @return array<int,array<string,mixed>>|null Two new pieces.
	 */
	public static function halve( array $piece ): ?array {
		$sentences = $piece['clip']['sentences'];
		$turns     = $piece['clip']['turns'] ?? array();
		if ( count( $turns ) > 1 ) {
			// Between two voices; what is spoken already stays.
			$at = intdiv( count( $turns ) + 1, 2 );
			return array(
				self::part( $piece, Pair::clip( $piece['clip'], array_slice( $turns, 0, $at ) ), $piece['pictures'] ),
				self::part( $piece, Pair::clip( $piece['clip'], array_slice( $turns, $at ) ), array_diff_key( $piece['pictures'], array( 'insert' => '' ) ) ),
			);
		}
		if ( count( $sentences ) < 2 || ( $turns && false === $piece['clip']['local'] ) ) {
			return null;
		}
		$half = array_sum( array_map( 'mb_strlen', $sentences ) ) / 2;
		$last = count( $sentences ) - 1;
		$at   = 0;
		$sum  = 0;
		do {
			$sum += mb_strlen( $sentences[ $at ] );
			++$at;
		} while ( $at < $last && $sum + mb_strlen( $sentences[ $at ] ) / 2 < $half );
		$make   = static function ( array $part, array $pictures ) use ( $piece, $turns ): array {
			$clip = array( 'sentences' => $part ) + $piece['clip'];
			if ( $turns ) {
				$turn = array( 'sentences' => $part ) + array_diff_key( $turns[0], array_flip( array( 'step', 'order', 'file', 'seconds', 'times', 'misses', 'via' ) ) );
				$clip = Pair::clip( $clip, array( Clip::create( $turn ) ) );
			}
			return self::part( $piece, $clip, $pictures );
		};
		$second = array_diff_key( $piece['pictures'], array( 'insert' => '' ) );
		return array( $make( array_slice( $sentences, 0, $at ), $piece['pictures'] ), $make( array_slice( $sentences, $at ), $second ) );
	}

	/**
	 * One of the two pieces a piece is split into.
	 *
	 * @param array<string,mixed>  $piece    Piece.
	 * @param array<string,mixed>  $clip     Its new clip.
	 * @param array<string,string> $pictures Its pictures.
	 * @return array<string,mixed>
	 */
	private static function part( array $piece, array $clip, array $pictures ): array {
		$about = array_intersect_key( $piece, array_flip( array( 'block', 'type', 'event_id', 'person', 'name', 'names' ) ) );
		$order = array_diff_key( $clip, array_flip( array( 'step', 'order', 'file', 'seconds', 'times', 'misses', 'via', 'left_out', 'spans', 'orders', 'split' ) ) );
		return self::piece( array( 'pictures' => $pictures ) + $about, Clip::create( $order ) );
	}

	/**
	 * Puts the picture of the report over every cut inside a story while the same person goes
	 * on speaking; all other cuts are hard, and so is one with an own video in between.
	 *
	 * @param array<int,array<string,mixed>> $pieces Pieces.
	 * @param array<int,mixed>               $videos By number, blocks an own video runs right before.
	 * @return array<int,array<string,mixed>>
	 */
	public static function cover( array $pieces, array $videos = array() ): array {
		$found = array();
		for ( $i = 1, $count = count( $pieces ); $i < $count; $i++ ) {
			$event = $pieces[ $i ]['event_id'];
			if ( isset( $videos[ $pieces[ $i ]['block'] ] ) && $pieces[ $i ]['block'] !== $pieces[ $i - 1 ]['block'] ) {
				continue;
			}
			if ( ! $event || $event !== $pieces[ $i - 1 ]['event_id'] || $pieces[ $i ]['person'] !== $pieces[ $i - 1 ]['person'] ) {
				continue;
			}
			$found[ $event ] ??= self::picture_of( $event );
			if ( '' !== $found[ $event ] ) {
				$pieces[ $i - 1 ]['pictures']['tail'] = $found[ $event ];
				$pieces[ $i ]['pictures']['head']     = $found[ $event ];
			}
		}
		return $pieces;
	}

	/**
	 * What makes a clip what it is. Two pieces with the same mark are the same clip. Clips made
	 * before version 1.3 know neither attachment nor person.
	 *
	 * @param array<string,mixed> $clip Clip.
	 */
	public static function mark( array $clip ): string {
		return md5( (string) wp_json_encode( array_diff_key( $clip, array_flip( array( 'step', 'order', 'file', 'seconds', 'times', 'misses', 'via', 'title', 'attachment', 'person', 'left_out', 'spans', 'orders', 'split', 'turns' ) ) ) + self::turn_marks( $clip ) ) );
	}

	/**
	 * What makes the turns of a clip with two presenters what they are; nothing for others.
	 *
	 * @param array<string,mixed> $clip Clip.
	 * @return array<string,string[]>
	 */
	private static function turn_marks( array $clip ): array {
		return empty( $clip['turns'] ) ? array() : array( 'turns' => array_map( array( self::class, 'mark' ), $clip['turns'] ) );
	}

	/**
	 * Estimated seconds of a clip that has not been spoken yet.
	 *
	 * @param array<string,mixed> $clip Clip.
	 */
	public static function estimate( array $clip ): float {
		return max( Clip::MIN_SECONDS, mb_strlen( implode( ' ', $clip['sentences'] ) ) * 60 / self::CHARS_PER_MINUTE / self::speed( $clip ) );
	}

	/**
	 * How much faster than usual a clip is spoken. This server knows no other speed than 1.
	 *
	 * @param array<string,mixed> $clip Clip, or a person of people().
	 */
	private static function speed( array $clip ): float {
		return false === ( $clip['local'] ?? true ) ? (float) ( $clip['voice_settings']['speed'] ?? 1 ) : 1.0;
	}

	/**
	 * Everybody who speaks, with picture and voice.
	 *
	 * @param RenderJob   $job     Job.
	 * @param SoundDriver $driver  Service.
	 * @param Host        $host    Programs.
	 * @param Process     $process Starts programs.
	 * @param bool        $starts  Whether the clips begin with start pictures, so that nobody needs a portrait.
	 * @param bool        $here_only Whether the newsroom lets Piper speak, so that nobody is ordered.
	 * @return array<int,array<string,mixed>> id, presenter, picture, attachment, motion, voice, paid_voice, local,
	 *                                        and voice_settings if there are some.
	 * @throws Missing If somebody lacks one of them.
	 */
	private static function people( RenderJob $job, SoundDriver $driver, Host $host, Process $process, bool $starts, bool $here_only = false ): array {
		$stored = Speaker::stored( $job->episode_id );
		$ids    = array_keys( (array) ( $stored['speakers'] ?? array() ) );
		$people = $job->people();
		$single = count( $people ) < 2;
		$speech = Clip::local_speech( $host, $process );
		$server = PersonVoice::server_speaks( $host, $process );
		$result = array();
		$used   = array();
		$wanted = array();
		foreach ( $people as $number => $person ) {
			$id      = (int) ( $ids[ $number ] ?? ( $single ? $stored['id'] ?? 0 : 0 ) );
			$name    = (string) ( $person['name'] ?? '' );
			$voice   = (string) ( $person['voice'] ?? '' );
			$paid    = (string) ( Config::all()['voices'][ $id ] ?? '' );
			$image   = (int) ( $person['image_attachment'] ?? 0 );
			$picture = Looks::picture( $image );
			if ( '' === $picture && ! ( $starts && $id ) ) {
				throw new Missing( Missing::PICTURE, $name, ( $single ? 'The presenter' : $name ) . ' has no picture of their own.' );
			}
			// Alone, any voice of the language will do. In a talk everybody needs a voice of their
			// own, so another one must not stand in unnoticed.
			$here  = PersonVoice::here( $id, $server );
			$local = $here_only || ( $here && ( $single || ( ! isset( $used[ $voice ] ) && ( ! $speech instanceof PiperSpeech || in_array( $voice, $host->voices(), true ) ) ) ) );
			// Two people never share a voice of the service; this server then speaks for the second.
			if ( ! $local && $server && ! $here && isset( $used[ $paid ] ) ) {
				$local = true;
			}
			if ( ! $local ) {
				if ( ! isset( $driver->speech()['voices'][ $paid ] ) || isset( $used[ $paid ] ) ) {
					throw new Missing( Missing::VOICE, $name, 'No voice of the avatar service is chosen for ' . $name . '.' );
				}
				if ( (float) Config::all()['usd_per_1000'] <= 0 ) {
					throw new Missing( Missing::PRICE, '', 'The price of the speech is missing.' );
				}
			}
			$used[ $local ? $voice : $paid ] = true;
			if ( $server && ! $here && ! $here_only ) {
				$wanted[] = $paid;
			}
			$settings = PersonVoice::for_order( $id, $driver );

			$result[] = array(
				'id'         => $id,
				'presenter'  => $name,
				'picture'    => $picture,
				'attachment' => $image,
				'motion'     => Motion::of( $id ),
				'voice'      => $voice,
				'paid_voice' => $paid,
				'local'      => $local,
			) + ( $settings ? array( 'voice_settings' => $settings ) : array() ) + ( $here_only ? array( 'server' => true ) : array() );
		}
		foreach ( $result as $i => $person ) {
			// Should this server fail, nobody may go on in the voice another person has by choice.
			if ( $person['local'] && in_array( $person['paid_voice'], $wanted, true ) ) {
				$result[ $i ]['paid_voice'] = '';
			}
		}
		return $result;
	}

	/**
	 * Groups the sentences of a block so that each group fits the model.
	 *
	 * @param string[]            $sentences Sentences.
	 * @param array<string,mixed> $model     Entry of SoundDriver::models().
	 * @param bool                $exact     Whether the length is measured before anything is paid.
	 * @param float               $speed     Result of speed().
	 * @return array<int,string[]>
	 * @throws RenderException If a sentence is too long on its own.
	 */
	private static function split( array $sentences, array $model, bool $exact, float $speed ): array {
		$usual = self::CHARS_PER_MINUTE * $speed;
		$pace  = $exact ? Clip::FASTEST : $usual;
		foreach ( $sentences as $sentence ) {
			$seconds = mb_strlen( $sentence ) * 60 / $pace;
			if ( $seconds > $model['max_seconds'] ) {
				throw new RenderException( sprintf( 'One sentence takes %d seconds or more, %s gets at most %d: %s', (int) ceil( $seconds ), $model['label'], $model['max_seconds'], mb_substr( $sentence, 0, 80 ) . '…' ) );
			}
		}
		if ( ! $sentences ) {
			return array();
		}
		$limit  = $model['max_seconds'] * self::SHARE * $usual / 60;
		$total  = mb_strlen( implode( ' ', $sentences ) );
		$groups = (int) ceil( $total / $limit );
		// Groups of about the same length, so that no short rest is left.
		$aim    = $total / $groups;
		$result = array( array() );
		$length = 0;
		foreach ( $sentences as $sentence ) {
			$next = mb_strlen( $sentence ) + 1;
			if ( $length && ( $length + $next > $limit + 1 || ( $length + $next / 2 > $aim && count( $result ) < $groups ) ) ) {
				$result[] = array();
				$length   = 0;
			}
			$result[ count( $result ) - 1 ][] = $sentence;

			$length += $next;
		}
		return $result;
	}

	/**
	 * File of the picture of a report, empty if there is none.
	 *
	 * @param int $event_id Event.
	 */
	private static function picture_of( int $event_id ): string {
		$post = (int) Provider::get()?->post_for( $event_id );
		return $post ? Looks::picture( (int) get_post_thumbnail_id( $post ) ) : '';
	}
}
