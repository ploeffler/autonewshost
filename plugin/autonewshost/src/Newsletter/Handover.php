<?php
/**
 * Hands released editions over to a newsletter plugin.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter;

use Autonewshost\Newsletter\Handover\FluentCrm;
use Autonewshost\Newsletter\Handover\MailPoet;
use Autonewshost\Newsletter\Handover\NewsletterPlugin;
use Autonewshost\Newsletter\Handover\Outcome;
use Autonewshost\Newsletter\Handover\Target;

defined( 'ABSPATH' ) || exit;

/**
 * The newsroom chooses one plugin and one list; every released edition goes there once, as a
 * draft, or sent at once when the newsroom asked for that. ANH reads and stores no subscriber
 * addresses. A refusal is kept with the edition and shown in the newsroom; the release itself
 * stands.
 */
final class Handover {

	public const META = '_anh_newsletter_handover';

	/**
	 * Names of the lists already asked for, per plugin.
	 *
	 * @var array<string,array<string,string>>
	 */
	private static array $list_names = array();

	/**
	 * Hooks the release.
	 */
	public static function register(): void {
		add_action( 'anh_newsletter_released', array( self::class, 'released' ), 10, 2 );
	}

	/**
	 * The plugins that can take an edition, whether they are active or not.
	 *
	 * @return array<string,Target> Keyed by id.
	 */
	public static function targets(): array {
		$targets = array();
		foreach ( array( new MailPoet(), new NewsletterPlugin(), new FluentCrm() ) as $target ) {
			$targets[ $target->id() ] = $target;
		}
		/**
		 * Newsletter plugins that take a released edition.
		 *
		 * @param array<string,Target> $targets Keyed by id.
		 */
		$filtered = apply_filters( 'anh_newsletter_handover_targets', $targets );
		return is_array( $filtered ) ? array_filter( $filtered, static fn( $target ): bool => $target instanceof Target ) : $targets;
	}

	/**
	 * The plugins the newsroom can choose: only those that are active.
	 *
	 * @return array<string,string> Id => name.
	 */
	public static function available(): array {
		$available = array();
		foreach ( self::targets() as $id => $target ) {
			if ( $target->installed() ) {
				$available[ $id ] = $target->label();
			}
		}
		return $available;
	}

	/**
	 * The lists of every active plugin.
	 *
	 * @return array<string,array<int,array{id:string,name:string}>> Id => lists.
	 */
	public static function lists(): array {
		$lists = array();
		foreach ( self::targets() as $id => $target ) {
			if ( $target->installed() ) {
				$lists[ $id ] = $target->lists();
			}
		}
		return $lists;
	}

	/**
	 * Hands a released edition over, at most once. Action `anh_newsletter_released`.
	 *
	 * @param int $edition  Edition id.
	 * @param int $newsroom Newsroom id.
	 */
	public static function released( int $edition, int $newsroom ): void {
		$settings = Settings::get( $newsroom );
		$target   = self::targets()[ (string) $settings['plugin'] ] ?? null;
		if ( ! $target instanceof Target ) {
			return;
		}
		$attempt = array(
			'plugin'    => $target->id(),
			'list'      => (string) $settings['list'],
			'send'      => (bool) $settings['send'],
			'time'      => time(),
			'ok'        => false,
			'remote_id' => '',
			'error'     => '',
		);
		// The first write wins: a second release of the same edition, or a repeated action, finds it.
		if ( ! add_post_meta( $edition, self::META, $attempt, true ) ) {
			return;
		}
		self::store( $edition, $attempt, self::deliver( $target, $edition, $attempt ) );
	}

	/**
	 * What the newsroom shows about the hand-over of an edition.
	 *
	 * @param int $edition Edition id.
	 * @return array{plugin:string,label:string,list:string,list_name:string,send:bool,ok:bool,remote_id:string,error:string,time:int}|null
	 *         Null when the edition was never handed over.
	 */
	public static function state( int $edition ): ?array {
		$stored = get_post_meta( $edition, self::META, true );
		if ( ! is_array( $stored ) || '' === (string) ( $stored['plugin'] ?? '' ) ) {
			return null;
		}
		$id     = (string) $stored['plugin'];
		$list   = (string) ( $stored['list'] ?? '' );
		$target = self::targets()[ $id ] ?? null;
		return array(
			'plugin'    => $id,
			'label'     => $target instanceof Target ? $target->label() : $id,
			'list'      => $list,
			'list_name' => $target instanceof Target ? self::list_name( $target, $list ) : '',
			'send'      => (bool) ( $stored['send'] ?? false ),
			'ok'        => (bool) ( $stored['ok'] ?? false ),
			'remote_id' => (string) ( $stored['remote_id'] ?? '' ),
			'error'     => (string) ( $stored['error'] ?? '' ),
			'time'      => (int) ( $stored['time'] ?? 0 ),
		);
	}

	/**
	 * Passes the edition to the plugin and keeps what came of it.
	 *
	 * @param Target $target  Chosen plugin.
	 * @param int    $edition Edition id.
	 * @param array{plugin:string,list:string,send:bool,time:int,ok:bool,remote_id:string,error:string} $attempt What was tried.
	 */
	private static function deliver( Target $target, int $edition, array $attempt ): Outcome {
		if ( ! $target->installed() ) {
			return Outcome::failed( __( 'The chosen newsletter plugin is not active.', 'autonewshost' ) );
		}
		$output = Editions::output( $edition );
		if ( null === $output ) {
			return Outcome::failed( __( 'The edition is not released.', 'autonewshost' ) );
		}
		try {
			return $target->hand( $output, $attempt['list'], $attempt['send'] );
		} catch ( \Throwable $error ) {
			return Outcome::failed( $error->getMessage() );
		}
	}

	/**
	 * Writes the result next to the edition.
	 *
	 * @param int     $edition Edition id.
	 * @param array{plugin:string,list:string,send:bool,time:int,ok:bool,remote_id:string,error:string} $attempt What was tried.
	 * @param Outcome $outcome What came of it.
	 */
	private static function store( int $edition, array $attempt, Outcome $outcome ): void {
		$attempt['ok']        = $outcome->ok;
		$attempt['remote_id'] = $outcome->remote_id;
		$attempt['error']     = $outcome->error;
		update_post_meta( $edition, self::META, $attempt );
	}

	/**
	 * Name of a list, empty when the plugin no longer has it.
	 *
	 * @param Target $target  Chosen plugin.
	 * @param string $list_id Id of the list.
	 */
	private static function list_name( Target $target, string $list_id ): string {
		if ( ! $target->installed() || '' === $list_id ) {
			return '';
		}
		$known = self::$list_names[ $target->id() ] ?? null;
		if ( null === $known ) {
			$known = array();
			foreach ( $target->lists() as $entry ) {
				$known[ $entry['id'] ] = $entry['name'];
			}
			self::$list_names[ $target->id() ] = $known;
		}
		return $known[ $list_id ] ?? '';
	}
}
