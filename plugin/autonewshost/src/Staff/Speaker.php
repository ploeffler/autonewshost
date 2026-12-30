<?php
/**
 * Who presents an episode.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Staff;

use Autonewshost\Approval\Episode;
use Autonewshost\I18n\Voices;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Script\Discussion;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Show\Breaking;

defined( 'ABSPATH' ) || exit;

/**
 * The presenter is fixed when an episode is handed to a renderer and kept for
 * that version of the script, so that a repeated attempt and the episode page
 * name the same one. An episode with several speakers names them in its script; cast()
 * hands all of them to the renderer.
 */
final class Speaker {

	/**
	 * Options of the plugin start with `anh_`; uninstalling removes them.
	 */
	public const PREFIX = 'anh_speaker_';

	/**
	 * The presenter of this version of an episode; chosen on the first call, and
	 * again if that one has been deactivated since.
	 *
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @return array{name:string,voice:string} Empty strings if the newsroom has no active presenter.
	 * @throws \RuntimeException If a speaker of the script is not active any more.
	 */
	public static function assign( Episode $episode, array $show ): array {
		if ( $episode->script?->speakers() ) {
			return self::assign_all( $episode, $show );
		}
		$stored = self::stored( $episode->id );
		// Breaking news keeps its presenter when the text is changed by hand.
		$same   = $stored && ( ( $stored['hash'] ?? '' ) === $episode->script_hash || Breaking::applies( $show ) );
		$member = $same ? Repository::member( (int) $stored['id'] ) : null;
		if ( ! $member || ! $member->active ) {
			$member = Presenters::choose( $episode->show_id, $show, $episode->planned_at ?? time() );
			if ( $member ) {
				update_post_meta( $episode->show_id, Presenters::META_LAST, $member->id );
			}
		}
		if ( ! $member ) {
			delete_option( self::PREFIX . $episode->id );
			return array(
				'name'  => '',
				'voice' => '',
			);
		}
		self::store( $episode, $member );
		return array(
			'name'  => $member->name,
			'voice' => $member->voice,
		);
	}

	/**
	 * Fixes the presenter of an episode before it is handed over.
	 *
	 * @param Episode $episode Episode with script.
	 * @param int     $id      Staff id.
	 */
	public static function keep( Episode $episode, int $id ): void {
		$member = Repository::member( $id );
		if ( $member ) {
			update_post_meta( $episode->show_id, Presenters::META_LAST, $id );
			self::store( $episode, $member );
		}
	}

	/**
	 * Stores the single presenter of an episode.
	 *
	 * @param Episode     $episode Episode with script.
	 * @param StaffMember $member  Presenter.
	 */
	private static function store( Episode $episode, StaffMember $member ): void {
		update_option(
			self::PREFIX . $episode->id,
			array(
				'hash'     => $episode->script_hash,
				'id'       => $member->id,
				'name'     => $member->name,
				'newsroom' => (string) ( Repository::find( $member->newsroom_id )?->name ),
			),
			false
		);
	}

	/**
	 * Stores everybody who speaks in the script of an episode.
	 *
	 * @param Episode             $episode Episode whose script has speakers.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @return array{name:string,voice:string} The first speaker.
	 * @throws \RuntimeException If one is not active any more and this version was never handed over.
	 */
	private static function assign_all( Episode $episode, array $show ): array {
		$ids = $episode->script->speakers();
		if ( ( self::stored( $episode->id )['hash'] ?? '' ) !== $episode->script_hash && self::active( $ids ) !== $ids ) {
			// Approval\Engine::recast_waiting() makes a new version before the next attempt.
			throw new \RuntimeException( 'A presenter of this episode has been deactivated.' );
		}
		$names = self::names( $episode );
		update_option(
			self::PREFIX . $episode->id,
			array(
				'hash'     => $episode->script_hash,
				'id'       => $ids[0],
				'name'     => $names[ $ids[0] ],
				'newsroom' => (string) ( Repository::find( (int) ( $show['newsroom_id'] ?? 0 ) )?->name ),
				'speakers' => $names,
			),
			false
		);
		return array(
			'name'  => $names[ $ids[0] ],
			'voice' => (string) ( Repository::member( $ids[0] )?->voice ),
		);
	}

	/**
	 * Everybody who speaks in an episode with several speakers, each with a voice of their
	 * own as far as there are enough approved ones (I18n\Voices::cast()).
	 *
	 * @param Episode $episode Episode with script.
	 * @return array<int,array{id:int,name:string,voice:string}> In the order of
	 *                                                          Script::speakers(); empty for one speaker.
	 */
	public static function cast( Episode $episode ): array {
		$names = self::names( $episode );
		if ( count( $names ) < 2 ) {
			return array();
		}
		$ids    = array_keys( $names );
		$voices = Voices::cast( $episode->script->language, array_map( static fn( int $id ): string => (string) Repository::member( $id )?->voice, $ids ) );
		return array_map(
			static fn( int $id, string $voice ): array => array(
				'id'    => $id,
				'name'  => $names[ $id ],
				'voice' => $voice,
			),
			$ids,
			$voices
		);
	}

	/**
	 * What a talk or discussion lacks right now: enough active people, or a voice for each.
	 *
	 * @param Episode $episode Episode with script.
	 * @return string presenters, voices or empty; always empty for other scripts.
	 */
	public static function missing( Episode $episode ): string {
		if ( ! $episode->script?->is_talk() ) {
			return '';
		}
		$needed = self::needed( $episode->script );
		if ( count( self::active( $episode->script->speakers() ) ) < $needed ) {
			return 'presenters';
		}
		return count( array_unique( array_column( self::cast( $episode ), 'voice' ) ) ) < $needed ? 'voices' : '';
	}

	/**
	 * How many people a script cannot do without: everybody who talks to another one.
	 *
	 * @param Script $script Script.
	 */
	public static function needed( Script $script ): int {
		if ( ! $script->is_talk() ) {
			return 1;
		}
		return max( $script->is_discussion() ? Discussion::LEAST : 2, count( $script->speakers() ) );
	}

	/**
	 * Names of the speakers of a script, as they were when it was handed over.
	 *
	 * @param Episode $episode Episode with script.
	 * @return array<int,string> By staff id; empty if the script names no speakers.
	 */
	public static function names( Episode $episode ): array {
		$stored = self::stored( $episode->id );
		$known  = ( $stored['hash'] ?? '' ) === $episode->script_hash ? (array) ( $stored['speakers'] ?? array() ) : array();
		$names  = array();
		foreach ( $episode->script?->speakers() ?? array() as $id ) {
			$names[ $id ] = (string) ( $known[ $id ] ?? Repository::member( $id )?->name );
		}
		return $names;
	}

	/**
	 * The script with the blocks of deactivated speakers given to the others. If none is
	 * left, the show chooses anew; without any presenter the script names nobody. A talk or
	 * discussion always needs somebody else instead and stays as it is, and waits, until there is one.
	 *
	 * @param Episode             $episode Episode with script.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @return Script|null Null if everybody is still active or a talk has nobody to take over.
	 */
	public static function recast( Episode $episode, array $show ): ?Script {
		$ids  = $episode->script->speakers();
		$left = self::active( $ids );
		$gone = array_values( array_diff( $ids, $left ) );
		if ( ! $gone ) {
			return null;
		}
		if ( $episode->script->is_talk() ) {
			$others = array_column( Presenters::cast( $episode->show_id, $show, $episode->planned_at ?? time() ), 'id' );
			// The one who stays may be among those the show would choose now, so look at the whole team too.
			$others = array_merge( $others, array_column( Repository::staff( (int) ( $show['newsroom_id'] ?? 0 ), Roles::PRESENTER ), 'id' ) );
			$left   = array_values( array_unique( array_diff( $others, $left ) ) );
			if ( count( $left ) < count( $gone ) ) {
				return null;
			}
		}
		if ( ! $left ) {
			$left = array_column( Presenters::cast( $episode->show_id, $show, $episode->planned_at ?? time() ), 'id' );
			$left = $left ? $left : array( 0 );
		}
		$new = array();
		foreach ( $gone as $i => $id ) {
			$new[ $id ] = $left[ $i % count( $left ) ];
		}
		return $episode->script->with_segments(
			array_map( static fn( Segment $s ): Segment => isset( $new[ $s->speaker ] ) ? $s->spoken_by( $new[ $s->speaker ] ) : $s, $episode->script->segments )
		);
	}

	/**
	 * Those who can still be on air.
	 *
	 * @param int[] $ids Staff ids.
	 * @return int[]
	 */
	private static function active( array $ids ): array {
		return array_values( array_filter( $ids, static fn( int $id ): bool => (bool) Repository::member( $id )?->active ) );
	}

	/**
	 * The stored assignment of an episode.
	 *
	 * @param int $episode_id Episode.
	 * @return array<string,mixed> Keys hash, id, name, newsroom, with several speakers also
	 *                             speakers (id => name); empty if none.
	 */
	public static function stored( int $episode_id ): array {
		$data = get_option( self::PREFIX . $episode_id, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * How a speaker is named to the audience.
	 *
	 * @param string $name Name of the staff member.
	 */
	public static function label( string $name ): string {
		/* translators: %s: name of a virtual presenter. */
		return sprintf( __( '%s (virtual)', 'autonewshost' ), $name );
	}

	/**
	 * The speaker line of an episode page, empty if the speaker of this version
	 * is not known.
	 *
	 * @param array<string,mixed> $record Result of Episode\Record::get().
	 */
	public static function line( array $record ): string {
		$stored = self::stored( (int) ( $record['episode_id'] ?? 0 ) );
		if ( ! $stored || ( $record['script_hash'] ?? null ) !== $stored['hash'] ) {
			return '';
		}
		$speakers = (array) ( $stored['speakers'] ?? array() );
		if ( count( $speakers ) > 1 ) {
			/* translators: 1: several presenters, each marked as virtual, 2: newsroom. */
			$text = sprintf( __( 'Presenters: %1$s. Newsroom: %2$s.', 'autonewshost' ), implode( ', ', array_map( array( self::class, 'label' ), $speakers ) ), $stored['newsroom'] );
		} else {
			/* translators: 1: presenter, 2: newsroom. */
			$text = sprintf( __( 'Presenter: %1$s (virtual). Newsroom: %2$s.', 'autonewshost' ), $stored['name'], $stored['newsroom'] );
		}
		return '<p class="anh-speaker">' . esc_html( $text ) . '</p>';
	}
}
