<?php
/**
 * Who makes a clip, and what it costs.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Clip;

use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\Clip as Piece;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Motion;
use Autonewshost\Render\Avatar\PersonVoice;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Render\Core\Models;
use Autonewshost\Render\Core\Renderer;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Core\Sound;
use Autonewshost\Render\Core\Ways;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Show\Scenes;
use Autonewshost\Show\Template;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Startbild\Settings as PictureSettings;

defined( 'ABSPATH' ) || exit;

/**
 * First the avatar service, else OpenHands, as for short videos, unless the newsroom chose ways
 * of its own (Ways). The way is chosen with the price; a clip that was paid at one is never
 * ordered at the other.
 */
final class Way {

	public const AVATAR    = 'avatar';
	public const OPENHANDS = 'openhands';

	/**
	 * Share by which the sound may be longer than estimated, for the highest price.
	 */
	private const RESERVE = 1.25;

	/**
	 * Longest sound that is still a clip.
	 */
	public const LONGEST = 20.5;

	/**
	 * Constructor.
	 *
	 * @param Host    $host    Programs.
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Host $host = new Host(), private readonly Process $process = new Process() ) {}

	/**
	 * How a clip would be made now.
	 *
	 * @param int                 $newsroom Newsroom.
	 * @param array<string,mixed> $record   person, studio, format, text, language.
	 * @return array<string,mixed> way, reason if there is none; estimate and most in millionths of
	 *                             a US dollar, null if the way tells no price; id of this offer.
	 */
	public function quote( int $newsroom, array $record ): array {
		$person = Repository::member( (int) $record['person'] );
		if ( ! $person || $person->newsroom_id !== $newsroom || ! $person->active ) {
			return $this->none( __( 'Choose a presenter of this newsroom.', 'autonewshost' ) );
		}
		$picture  = $this->picture( $newsroom, (int) $record['person'], (int) $record['studio'], $record['format'] );
		$chosen   = Ways::chosen_for_newsroom( $newsroom );
		$avatar   = self::wants( $chosen, self::AVATAR )
			? $this->avatar( (int) $record['person'], $record, $picture['path'], $newsroom )
			: __( 'This newsroom does not use the avatar service for videos.', 'autonewshost' );
		$renderer = $this->renderer( $chosen );
		$first    = self::first( $chosen, is_array( $avatar ), $renderer );
		if ( self::AVATAR === $first ) {
			return $this->offer( $record, $avatar + array( 'way' => self::AVATAR ), $picture );
		}
		if ( self::OPENHANDS === $first && $renderer ) {
			$offer = array(
				'way'      => self::OPENHANDS,
				'estimate' => null,
				'most'     => null,
			);
			return $this->offer( $record, $offer, $picture );
		}
		return $this->none(
			sprintf(
				/* translators: %s: reason why the avatar service cannot be used. */
				__( 'No way to make a video is set up. %s', 'autonewshost' ),
				is_array( $avatar ) ? __( 'The avatar service is set up, but this newsroom allows no way that makes clips.', 'autonewshost' ) : $avatar
			)
		);
	}

	/**
	 * A renderer that makes clips and can work now.
	 *
	 * @param string[] $chosen Choice of the newsroom in its order; empty for all ways. A running job
	 *                         calls this without it, so that it keeps the way it went.
	 */
	public function renderer( array $chosen = array() ): ?Renderer {
		$ids       = self::clip_ids();
		$renderers = Renderers::all();
		if ( $chosen ) {
			// In the order of the choice; a way that cannot make a clip stays out.
			$allowed = array();
			foreach ( $chosen as $id ) {
				if ( isset( $renderers[ $id ] ) && in_array( $id, $ids, true ) ) {
					$allowed[ $id ] = $renderers[ $id ];
				}
			}
			$renderers = $allowed;
		}
		foreach ( $renderers as $renderer ) {
			if ( in_array( $renderer->id(), $ids, true ) && $renderer->available()->ok ) {
				return $renderer;
			}
		}
		return null;
	}

	/**
	 * Ids of the renderers that make the clip of a single story when the avatar service cannot.
	 *
	 * @return string[]
	 */
	public static function clip_ids(): array {
		/**
		 * Filters the ids of the renderers that make the clip of a single story when the avatar
		 * service cannot.
		 *
		 * @param string[] $ids Default: OpenHands.
		 */
		return (array) apply_filters( 'anh_clip_renderers', array( self::OPENHANDS ) );
	}

	/**
	 * Whether a choice allows a way; without a choice all of them are allowed.
	 *
	 * @param string[] $chosen Choice of the newsroom, empty for the website's.
	 * @param string   $way    Way.
	 */
	private static function wants( array $chosen, string $way ): bool {
		return ! $chosen || in_array( $way, $chosen, true );
	}

	/**
	 * Which way comes first: the avatar service, a renderer for clips, or none.
	 *
	 * @param string[]      $chosen   Choice of the newsroom, empty for the website's order.
	 * @param bool          $avatar   Whether the avatar service can make the clip now.
	 * @param Renderer|null $renderer Renderer for clips that can work, null if there is none.
	 * @return string self::AVATAR, self::OPENHANDS or empty.
	 */
	private static function first( array $chosen, bool $avatar, ?Renderer $renderer ): string {
		if ( ! $chosen ) {
			return $avatar ? self::AVATAR : ( $renderer ? self::OPENHANDS : '' );
		}
		foreach ( $chosen as $id ) {
			if ( self::AVATAR === $id && $avatar ) {
				return self::AVATAR;
			}
			if ( $renderer && $renderer->id() === $id ) {
				return self::OPENHANDS;
			}
		}
		return '';
	}

	/**
	 * The picture of a person: the start picture of a show of the newsroom with this studio, in
	 * the format of the clip, else their own picture.
	 *
	 * @param int    $newsroom Newsroom.
	 * @param int    $person   Staff id.
	 * @param int    $studio   Studio, 0 for the standard one.
	 * @param string $format   9:16 or 16:9.
	 * @return array{path:string,attachment:int,show:int}
	 */
	public function picture( int $newsroom, int $person, int $studio, string $format ): array {
		$kind = Settings::PORTRAIT === $format ? PictureSettings::PORTRAIT : PictureSettings::LANDSCAPE;
		$show = 0;
		foreach ( Repository::shows( $newsroom ) as $id ) {
			if ( (int) ( Template::get( $id )['studio_id'] ?? 0 ) !== $studio ) {
				continue;
			}
			$show  = $show ? $show : $id;
			$image = Pictures::picture( $id, $person, Scenes::DESK, $kind );
			if ( $image ) {
				return array(
					'path'       => Looks::picture( $image ),
					'attachment' => $image,
					'show'       => $id,
				);
			}
		}
		$image = (int) ( Repository::member( $person )->images[0] ?? 0 );
		return array(
			'path'       => Looks::picture( $image ),
			'attachment' => $image,
			'show'       => $show,
		);
	}

	/**
	 * The entry of a model, empty if the service has none.
	 *
	 * @param string $model Model id.
	 * @return array<string,mixed>
	 */
	private static function model( string $model ): array {
		$driver = Config::driver();
		return $driver instanceof SoundDriver ? ( $driver->models()[ $model ] ?? array() ) : array();
	}

	/**
	 * Model and picture size that count for a newsroom, empty for the website's (issue #589).
	 *
	 * @param int $newsroom Newsroom.
	 * @return array{model:string,size:string}
	 */
	private static function choice( int $newsroom ): array {
		return Models::for_newsroom( $newsroom, self::AVATAR );
	}

	/**
	 * The order of the sound and video at the avatar service, without the price.
	 *
	 * @param array<string,mixed> $record  Record.
	 * @param array<string,mixed> $voice   Result of avatar()['voice'].
	 * @param array<string,mixed> $picture Result of picture().
	 * @return array<string,mixed> Result of Render\Avatar\Clip::create().
	 */
	public function piece( array $record, array $voice, array $picture ): array {
		// An offer carries the model it was priced with, so that a change of the choice meanwhile
		// never makes the order another one than the quote said (issue #589, point 7).
		$choice = array(
			'model' => (string) ( $record['quote']['model'] ?? '' ),
			'size'  => (string) ( $record['quote']['size'] ?? '' ),
		);
		$choice = '' !== $choice['model'] ? $choice : self::choice( (int) ( $record['newsroom'] ?? 0 ) );
		$model  = Config::model_of( $choice );
		$size   = Config::size_of( $choice, $model );
		return Piece::create(
			array(
				'sentences'  => \Autonewshost\Render\Local\Text::sentences( $record['text'] ),
				'language'   => $record['language'],
				'model'      => $model,
				'picture'    => $picture['path'],
				'title'      => $record['title'],
				'overlay'    => $record['overlay'],
				'attachment' => $picture['attachment'],
				'person'     => (int) $record['person'],
			) + ( '' === $size ? array() : array( 'size' => $size ) ) + $voice + Figure::for_clip( self::model( $model ), (int) $record['person'], $picture['path'] )
		);
	}

	/**
	 * The voice and price of a person at the avatar service.
	 *
	 * @param int                 $person   Staff id.
	 * @param array<string,mixed> $record   Record.
	 * @param string              $picture  Picture file.
	 * @param int                 $newsroom Newsroom whose choice counts.
	 * @return array<string,mixed>|string estimate, most, voice, model and size, or why the service cannot.
	 */
	private function avatar( int $person, array $record, string $picture, int $newsroom ) {
		$missing = Config::missing();
		if ( '' !== $missing ) {
			return $missing;
		}
		$driver = Config::driver();
		if ( ! $driver instanceof SoundDriver ) {
			return __( 'The avatar service cannot speak a text of this length.', 'autonewshost' );
		}
		if ( ! $this->host->features()['video'] ) {
			return __( 'This server cannot put videos together: FFmpeg is missing.', 'autonewshost' );
		}
		if ( '' === $picture ) {
			return __( 'This presenter has no picture.', 'autonewshost' );
		}
		$member    = Repository::member( $person );
		$server    = PersonVoice::server_speaks( $this->host, $this->process );
		$here_only = Sound::SERVER === Sound::choice( $newsroom );
		// A newsroom that lets Piper speak orders no speech, not even after an error (issue #563, part B).
		if ( $here_only && ! $server ) {
			return __( 'The newsroom lets Piper speak, and this server cannot.', 'autonewshost' );
		}
		$local = $here_only || PersonVoice::here( $person, $server );
		$paid  = (string) ( Config::all()['voices'][ $person ] ?? '' );
		$usd   = (float) Config::all()['usd_per_1000'];
		if ( ! $local && ( ! isset( $driver->speech()['voices'][ $paid ] ) || $usd <= 0 ) ) {
			return __( 'No voice of the avatar service and no price of the speech are set for this presenter.', 'autonewshost' );
		}
		$settings = PersonVoice::for_order( $person, $driver );
		$voice    = array(
			'presenter'  => $member->name,
			'voice'      => $member->voice,
			'paid_voice' => $paid,
			'local'      => $local,
			'motion'     => Motion::of( $person ),
		) + ( $settings ? array( 'voice_settings' => $settings ) : array() ) + ( $here_only ? array( 'server' => true ) : array() );

		$choice  = self::choice( $newsroom );
		$picked  = Config::model_of( $choice );
		$size    = Config::size_of( $choice, $picked );
		$clip    = $this->piece( $record + array( 'quote' => array( 'model' => $picked, 'size' => $size ) ), $voice, array( 'path' => $picture, 'attachment' => 0 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$pricer  = $this->clip(
			static function (): void {},
			static function (): void {},
			static function (): void {},
			array(),
			array(
				'model' => $picked,
				'size'  => $size,
			)
		);
		$seconds = max( Piece::MIN_SECONDS, Text::seconds( $record['text'] ) / ( $local ? 1 : (float) ( $settings['speed'] ?? 1 ) ) );
		$usual   = $pricer->price( $clip, $seconds );
		$worst   = $pricer->price( $clip, min( self::LONGEST, $seconds * self::RESERVE ) );
		return array(
			'estimate' => $usual['video'] + ( $local ? 0 : $usual['sound'] ),
			'most'     => $worst['video'] + ( $local ? 0 : $worst['sound'] ),
			'voice'    => $voice,
			// The order keeps what the offer was priced with (issue #589, point 7).
			'model'    => $picked,
			'size'     => $size,
		);
	}

	/**
	 * The class that makes the pieces at the chosen service.
	 *
	 * @param \Closure $check Gets a price; throws if it does not fit.
	 * @param \Closure $count Records a cost.
	 * @param \Closure $save  Stores the piece.
	 * @param array<string,mixed> $piece  An order that exists: its model and size set the price.
	 * @param array<string,mixed> $choice Model and size of a way, empty for the website's.
	 */
	public function clip( \Closure $check, \Closure $count, \Closure $save, array $piece = array(), array $choice = array() ): Piece {
		return new Piece(
			Config::driver(), // @phpstan-ignore-line -- checked by avatar().
			Config::key(),
			array(
				'usd_per_minute' => $piece ? Config::price( (string) $piece['model'], (string) ( $piece['size'] ?? '' ) ) : Config::price( Config::model_of( $choice ), Config::size_of( $choice, Config::model_of( $choice ) ) ),
				'usd_per_1000'   => (float) Config::all()['usd_per_1000'],
			),
			$check,
			$count,
			$save,
			$this->host,
			$this->process
		);
	}

	/**
	 * An offer with its id; a change of anything in it needs a new click.
	 *
	 * @param array<string,mixed> $record  Record.
	 * @param array<string,mixed> $offer   way, estimate, most and more.
	 * @param array<string,mixed> $picture Picture.
	 * @return array<string,mixed>
	 */
	private function offer( array $record, array $offer, array $picture ): array {
		$offer['reason']  = '';
		$offer['picture'] = $picture;
		$offer['id']      = md5( (string) wp_json_encode( array( $offer['way'], $offer['most'], $record['person'], $record['studio'], $record['format'], $record['text'], $picture['attachment'], $offer['voice'] ?? '' ) ) );
		return $offer;
	}

	/**
	 * No way.
	 *
	 * @param string $reason Why.
	 * @return array<string,mixed>
	 */
	private function none( string $reason ): array {
		return array(
			'way'      => '',
			'reason'   => $reason,
			'estimate' => null,
			'most'     => null,
			'id'       => '',
		);
	}
}
