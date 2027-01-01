<?php
/**
 * Whether a breaking news show could go on air right now.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Show;

use Autonewshost\I18n\Language;
use Autonewshost\I18n\Voices;
use Autonewshost\Newsdesk\AI\OpenHands as OpenHandsProvider;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Render\Avatar\Limits;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\PersonVoice;
use Autonewshost\Render\Avatar\Pieces;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Models;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Local\Host;
use Autonewshost\Render\Local\Process;
use Autonewshost\Render\Sandbox\Editor;
use Autonewshost\Render\OpenHands\Renderer as OpenHands;
use Autonewshost\Selection\Length;
use Autonewshost\Staff\Presenters;
use Autonewshost\Startbild\Material;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Startbild\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Only looks: nothing is ordered, produced or stored here. lacks() also decides in production
 * whether the deputy takes over (Staff\Presenters).
 */
final class Readiness {

	public const PICTURE = 'picture';
	public const START   = 'start';
	public const VOICE   = 'voice';

	/**
	 * What somebody lacks to present an episode of a show.
	 *
	 * @param int                 $id   Staff id.
	 * @param array<string,mixed> $show Result of Template::get().
	 * @return string[] PICTURE, START and VOICE; empty if everything is there.
	 */
	public static function lacks( int $id, array $show ): array {
		$member = Repository::member( $id );
		$lacks  = array();
		$starts = self::with_clips() && Settings::uses( (int) $show['id'], Settings::LANDSCAPE );
		if ( $starts && self::missing_starts( $id, $show ) ) {
			$lacks[] = self::START;
		}
		// Clips that begin with a start picture need no portrait.
		if ( ! $starts && ! self::has_picture( $id, (int) $show['id'] ) ) {
			$lacks[] = self::PICTURE;
		}
		// Whoever is to speak with the voice of the service does not speak with that of this server.
		$voiced = self::with_clips() && PersonVoice::of( $id )['prefer']
			? PersonVoice::SERVICE === PersonVoice::speaker( $id, Config::driver(), false )
			: Voices::allowed( self::language( $show ), (string) $member?->voice ) || self::has_paid_voice( $id );
		if ( ! $voiced ) {
			$lacks[] = self::VOICE;
		}
		return $lacks;
	}

	/**
	 * Person and deputy of a show: the first two chosen presenters that are still there.
	 *
	 * @param array<string,mixed> $show Result of Template::get().
	 * @return int[] At most two staff ids.
	 */
	public static function people( array $show ): array {
		$active = array_column( Repository::staff( (int) $show['newsroom_id'], Roles::PRESENTER ), 'id' );
		return array_slice( array_values( array_intersect( Presenters::of_show( (int) $show['id'] )['ids'], $active ) ), 0, 2 );
	}

	/**
	 * Everything the show page says.
	 *
	 * @param array<string,mixed> $show Result of Template::get().
	 * @return array{ready:bool,checks:array<int,array<string,mixed>>,ways:array<int,array<string,mixed>>}
	 *         ready: an episode with picture and sound could be made now. checks: key, ok and what
	 *         it depends on. ways: what is tried in which order.
	 */
	public static function of( array $show ): array {
		$people = self::people( $show );
		$ways   = self::ways( $show );
		$first  = array_values( array_filter( $ways, static fn( array $way ): bool => $way['ok'] ) )[0]['id'] ?? '';
		$checks = array(
			self::check( 'person', $people[0] ?? 0, $show ),
			self::check( 'deputy', $people[1] ?? 0, $show ),
			array(
				'key'    => 'service',
				'ok'     => '' !== $first,
				'way'    => $first,
				'reason' => $ways[0]['reason'] ?? '',
			),
		);
		if ( '' === Config::missing() ) {
			$checks[] = self::costs( $show );
		}
		return array(
			'ready'  => ! in_array( false, array_column( $checks, 'ok' ), true ),
			'checks' => $checks,
			'ways'   => $ways,
		);
	}

	/**
	 * State of a person.
	 *
	 * @param string              $key  person or deputy.
	 * @param int                 $id   Staff id, 0 if nobody is chosen.
	 * @param array<string,mixed> $show Show.
	 * @return array{key:string,ok:bool,id:int,name:string,lacks:string[]}
	 */
	private static function check( string $key, int $id, array $show ): array {
		$lacks = $id ? self::lacks( $id, $show ) : array();
		return array(
			'key'   => $key,
			'ok'    => $id && ! $lacks,
			'id'    => $id,
			'name'  => $id ? (string) Repository::member( $id )?->name : '',
			'lacks' => $lacks,
		);
	}

	/**
	 * Whether an episode of the usual length fits into all limits of the avatar service. The model
	 * is the one this show chose, or the one the caller names, so that the page "Production" can
	 * show what every model would cost (issue #589, point 2).
	 *
	 * @param array<string,mixed>             $show   Show.
	 * @param array{model:string,size:string} $choice Model and size, empty for the show's choice.
	 * @return array{key:string,ok:bool,usd:float,reason:string}
	 */
	public static function costs( array $show, array $choice = array() ): array {
		$format  = Formats::load()[ $show['format'] ] ?? array( 'segments' => array() );
		$seconds = max( (int) $show['length'], Length::of_frame( $format ) );
		$config  = Config::all();
		$sound   = Config::driver() instanceof SoundDriver;
		$choice  = $choice ? $choice : Models::for_show( $show, AvatarRenderer::ID );
		$model   = Config::model_of( $choice );
		$size    = Config::size_of( $choice, $model );
		$usd     = $seconds / 60 * ( $sound ? Config::price( $model, $size ) * self::slowness( $show ) : (float) $config['usd_per_minute'] );
		if ( $sound ) {
			// Should this server not speak, the service has to.
			$usd += $seconds / 60 * Pieces::CHARS_PER_MINUTE * (float) $config['usd_per_1000'] / 1000;
			$usd += self::figure( $show, $seconds, $model );
		}
		$reason = '';
		// Without FFmpeg here the cut takes one run of a sandbox.
		$sandbox = $sound ? Editor::driver( new Host() ) : null;
		try {
			Limits::check( (int) ceil( $usd * 1000000 ), (int) $show['id'] );
			if ( $sandbox ) {
				Editor::check( $sandbox, (int) $show['id'], 0 );
				$usd += Editor::ceiling( $sandbox ) / 1000000;
			}
		} catch ( RenderException | RenderLimit $error ) {
			$reason = $error->getMessage();
		}
		return array(
			'key'    => 'costs',
			'ok'     => '' === $reason,
			'usd'    => round( $usd, 2 ),
			'reason' => $reason,
		);
	}

	/**
	 * What the further pictures of the whole digital figure add to an episode. The service takes
	 * them along to every order that shows the person and includes 4096 reference tokens in the
	 * price of each order; anything above them is charged. A careful value: it charges every token
	 * of the further pictures.
	 *
	 * @param array<string,mixed> $show    Show.
	 * @param int                 $seconds Length of the episode.
	 * @param string              $picked  Model that counts.
	 */
	private static function figure( array $show, int $seconds, string $picked ): float {
		$driver = Config::driver();
		$model  = $driver instanceof SoundDriver ? ( $driver->models()[ $picked ] ?? null ) : null;
		$room   = $model ? Figure::capacity( $model ) - 1 : 0;
		if ( $room < 1 ) {
			return 0.0;
		}
		// One person speaks at a time, so the person with the most pictures counts.
		$tokens = 0;
		foreach ( array_unique( array( ...self::people( $show ), ...array_keys( Needs::people( $show ) ) ) ) as $id ) {
			$sum = 0;
			foreach ( array_slice( Figure::of( (int) $id ), 0, $room, true ) as $image ) {
				$sum += Figure::tokens( Looks::picture( (int) $image ) ) ?? 2560;
			}
			$tokens = max( $tokens, $sum );
		}
		// One order for each part of the length the model takes at most, as Pieces splits it.
		$orders = max( 1, (int) ceil( $seconds / max( 1, (int) floor( $model['max_seconds'] * 0.9 ) ) ) );
		return $tokens * $orders * Figure::USD_PER_1000 / 1000;
	}

	/**
	 * How many times longer than usual the videos get, because the service speaks slowly for
	 * somebody who can be on air. The slowest one counts, and it is never less than 1.
	 *
	 * @param array<string,mixed> $show Show.
	 */
	private static function slowness( array $show ): float {
		$driver  = Config::driver();
		$process = new Process();
		$speeds  = array( 1.0 );
		$server  = null;
		foreach ( array_unique( array( ...self::people( $show ), ...array_keys( Needs::people( $show ) ) ) ) as $id ) {
			$speed = PersonVoice::for_order( $id, $driver )['speed'] ?? 1.0;
			if ( $speed < 1 ) {
				$server ??= PersonVoice::server_speaks( new Host( $process ), $process );
				$speeds[] = PersonVoice::here( $id, $server ) ? 1.0 : $speed;
			}
		}
		return 1 / min( $speeds );
	}

	/**
	 * The ways to an episode in the order they are tried; the text always comes last.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array<int,array{id:string,ok:bool,video:bool,reason:string}>
	 */
	private static function ways( array $show ): array {
		$ways = array();
		if ( '' !== Config::missing() ) {
			$ways[] = array(
				'id'     => AvatarRenderer::ID,
				'ok'     => false,
				'video'  => true,
				'reason' => Config::missing(),
			);
		}
		foreach ( Renderers::all( $show ) as $id => $renderer ) {
			$available = $renderer->available();
			$reason    = $available->ok && $renderer instanceof OpenHands ? self::without_openhands() : $available->reason;
			$ways[]    = array(
				'id'     => (string) $id,
				'ok'     => $available->ok && '' === $reason,
				'video'  => in_array( Availability::VIDEO, $available->formats, true ),
				'reason' => $reason,
			);
		}
		return $ways;
	}

	/**
	 * Why OpenHands would refuse a job. The renderer itself learns that only from the first one
	 * it hands over, as Newsdesk\Api\Jobs decides it.
	 *
	 * @return string Reason, empty if nothing stands against it or Factchecker does the work.
	 */
	private static function without_openhands(): string {
		if ( Newsdesk::blocked() ) {
			return '';
		}
		$found = array_values( array_filter( Registry::connections(), static fn( Connection $c ): bool => OpenHandsProvider::id() === $c->driver && $c->enabled && OpenHandsProvider::makes_videos( $c ) ) );
		$used  = Registry::active_connection();
		$used  = in_array( $used->id, array_column( $found, 'id' ), true ) ? $used : ( $found[0] ?? null );
		if ( ! $used || '' === (string) get_option( OpenHandsProvider::OPT_CONVERSATION, '' ) ) {
			return 'OpenHands is not set up and initialized under Connections.';
		}
		$code = Gate::check( $used, 0.0 );
		return null === $code ? '' : Gate::reason_text( $code, $used );
	}

	/**
	 * Whether the avatar service makes clips from a picture and a sound.
	 */
	private static function with_clips(): bool {
		return '' === Config::missing() && Config::driver() instanceof SoundDriver;
	}

	/**
	 * Whether a start picture is missing for a scene somebody can speak in.
	 *
	 * @param int                 $id   Staff id.
	 * @param array<string,mixed> $show Show.
	 */
	private static function missing_starts( int $id, array $show ): bool {
		foreach ( Needs::people( $show )[ $id ] ?? array() as $scene ) {
			if ( ! Pictures::picture( (int) $show['id'], $id, $scene ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether somebody can be shown: with a picture, or without the service as a drawn figure.
	 *
	 * @param int $id   Staff id.
	 * @param int $show Show.
	 */
	private static function has_picture( int $id, int $show ): bool {
		$figure = in_array( Looks::get( $id )['look'], Looks::FIGURES, true );
		$person = Material::person( $id, $show );
		if ( ! self::with_clips() ) {
			return $figure || $person['image'];
		}
		// The service gets the outfit of the show, else the picture if it is the chosen appearance.
		return $person['outfit'] || ( Looks::PICTURE === Looks::get( $id )['look'] && $person['image'] );
	}

	/**
	 * Whether the avatar service can speak for somebody.
	 *
	 * @param int $id Staff id.
	 */
	private static function has_paid_voice( int $id ): bool {
		return self::with_clips() && isset( Config::driver()->speech()['voices'][ (string) ( Config::all()['voices'][ $id ] ?? '' ) ] );
	}

	/**
	 * Language of a show, else of its newsroom.
	 *
	 * @param array<string,mixed> $show Show.
	 */
	private static function language( array $show ): string {
		return Language::of( (string) ( $show['language'] ?? '' ) ?: (string) Repository::find( (int) $show['newsroom_id'] )?->language );
	}
}
