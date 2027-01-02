<?php
/**
 * Which ways to a video a newsroom allows, and a show that deviates from it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Show first, then newsroom, then website. A newsroom without a choice of its own uses what the
 * page "Connections" set for the whole site, exactly as before. The choice of a newsroom counts
 * only while it has an active member "Producer", so that a missing or deactivated role never keeps
 * an episode from being made.
 */
final class Ways {

	/**
	 * Post meta of a newsroom: the ids of the ways it allows, in their order.
	 */
	public const NEWSROOM_META = 'anh_production_ways';

	/**
	 * Post meta of a show: the same, for one show that deviates from its newsroom.
	 */
	public const SHOW_META = 'anh_show_ways';

	/**
	 * A way that costs money for every video.
	 */
	public const PAID = 'paid';

	/**
	 * A way that costs nothing per video.
	 */
	public const FREE = 'free';

	/**
	 * Choices read so far, by "post id: meta key".
	 *
	 * @var array<string,string[]>
	 */
	private static array $stored = array();

	/**
	 * Newsrooms that have an active member "Producer".
	 *
	 * @var array<int,bool>
	 */
	private static array $producing = array();

	/**
	 * Forgets what was read so far; tests need it after changing a choice.
	 */
	public static function forget(): void {
		self::$stored    = array();
		self::$producing = array();
	}

	/**
	 * Ways a newsroom chose, empty when it has none.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return string[]
	 */
	public static function of_newsroom( int $newsroom ): array {
		return $newsroom > 0 ? self::read( $newsroom, self::NEWSROOM_META ) : array();
	}

	/**
	 * Ways a show chose, empty when it has none.
	 *
	 * @param int $show Show id.
	 * @return string[]
	 */
	public static function of_show( int $show ): array {
		return $show > 0 ? self::read( $show, self::SHOW_META ) : array();
	}

	/**
	 * Ways an episode's show may use, in their order; empty means the website's choice counts.
	 *
	 * @param array<string,mixed> $show Show as Template::get() returns it.
	 * @return string[]
	 */
	public static function chosen( array $show ): array {
		$newsroom = (int) ( $show['newsroom_id'] ?? 0 );
		$own      = self::of_show( (int) ( $show['id'] ?? 0 ) );
		$ids      = $own ? $own : self::of_newsroom( $newsroom );
		return $ids && self::produces( $newsroom ) ? $ids : array();
	}

	/**
	 * Ways a newsroom may use for short videos and clips; empty means the website's choice counts.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return string[]
	 */
	public static function chosen_for_newsroom( int $newsroom ): array {
		$ids = self::of_newsroom( $newsroom );
		return $ids && self::produces( $newsroom ) ? $ids : array();
	}

	/**
	 * Keeps the chosen ways of a list, in the order of the choice. Without a choice the list stays
	 * as it is.
	 *
	 * @param array<string,Renderer> $renderers Renderers in the order of the website.
	 * @param string[]               $ids       Choice.
	 * @return array<string,Renderer>
	 */
	public static function only( array $renderers, array $ids ): array {
		if ( ! $ids ) {
			return $renderers;
		}
		$kept = array();
		foreach ( $ids as $id ) {
			if ( isset( $renderers[ $id ] ) ) {
				$kept[ $id ] = $renderers[ $id ];
			}
		}
		return $kept;
	}

	/**
	 * Whether a way costs money for every video, as far as this plugin knows.
	 *
	 * @param string $id Renderer id.
	 */
	public static function cost( string $id ): string {
		return LocalRenderer::ID === $id ? self::FREE : self::PAID;
	}

	/**
	 * Stores the choice of a newsroom. An empty list removes it, so that the website's choice counts.
	 *
	 * @param int      $newsroom Newsroom id.
	 * @param string[] $ids      Ids in the wanted order.
	 * @param bool     $may_pay  Whether the actor may switch on a way that costs money.
	 * @return true|\WP_Error
	 */
	public static function save_newsroom( int $newsroom, array $ids, bool $may_pay ) {
		if ( ! Repository::find( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		$before  = self::chosen( array( 'newsroom_id' => $newsroom ) );
		$checked = self::check( $ids, $may_pay, $before ? $before : array_keys( Renderers::all() ) );
		return is_wp_error( $checked ) ? $checked : self::store( $newsroom, self::NEWSROOM_META, $checked );
	}

	/**
	 * Stores the choice of one show. An empty list removes it.
	 *
	 * @param int      $show    Show id.
	 * @param string[] $ids     Ids in the wanted order.
	 * @param bool     $may_pay Whether the actor may switch on a way that costs money.
	 * @return true|\WP_Error
	 */
	public static function save_show( int $show, array $ids, bool $may_pay ) {
		$data = Template::get( $show );
		if ( ! $data ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$before  = self::chosen( $data );
		$checked = self::check( $ids, $may_pay, $before ? $before : array_keys( Renderers::all() ) );
		return is_wp_error( $checked ) ? $checked : self::store( $show, self::SHOW_META, $checked );
	}

	/**
	 * Whether a choice of this newsroom counts right now: it needs an active member "Producer".
	 * The models of a way hang on the same condition (Models).
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function counts( int $newsroom ): bool {
		return self::produces( $newsroom );
	}

	/**
	 * Why the choice of a newsroom does not count right now, empty when it does. A show with a choice
	 * of its own is a choice too, so the hint appears for it as well (issue #589).
	 *
	 * @param int $newsroom Newsroom id.
	 * @param int $show     Show that is looked at, 0 for the newsroom alone.
	 */
	public static function hint( int $newsroom, int $show = 0 ): string {
		$own = self::of_newsroom( $newsroom ) || ( $show > 0 && self::of_show( $show ) );
		if ( ! $own || self::produces( $newsroom ) ) {
			return '';
		}
		return __( 'There is no active member "Producer" in this newsroom: the website\'s choice counts until there is one again.', 'autonewshost' );
	}

	/**
	 * The active member "Producer" of a newsroom, 0 for none: where its choice is set.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function member_id( int $newsroom ): int {
		foreach ( Repository::staff( $newsroom, Roles::PRODUCER ) as $member ) {
			return (int) $member->id;
		}
		return 0;
	}

	/**
	 * Ids that name a known way, without duplicates; unknown ones are left out.
	 *
	 * @param mixed  $ids     Ids as sent or stored.
	 * @param string $missing Set to true if an id was dropped.
	 * @return string[]
	 */
	private static function known( array $ids, bool &$missing = false ): array {
		$ways  = array_keys( Renderers::all() );
		$kept  = array();
		$clean = self::clean( $ids );
		foreach ( $clean as $id ) {
			if ( in_array( $id, $ways, true ) ) {
				$kept[] = $id;
			} else {
				$missing = true;
			}
		}
		return $kept;
	}

	/**
	 * The choice, checked.
	 *
	 * @param array<int|string,mixed> $ids     Ids.
	 * @param bool                    $may_pay Whether the actor may switch on a way that costs money.
	 * @param string[]                $before  Ways that are allowed now; empty stands for the website's.
	 * @return string[]|\WP_Error
	 */
	private static function check( array $ids, bool $may_pay, array $before ) {
		$missing = false;
		$kept    = self::known( $ids, $missing );
		if ( $missing ) {
			return NewsroomGuard::invalid( array( __( 'One of the ways to a video does not exist.', 'autonewshost' ) ) );
		}
		// An empty list means the website's ways again, so it can bring a paid way back.
		$after = $kept ? $kept : array_keys( Renderers::all() );
		if ( ! $may_pay && array_diff( self::paid( $after ), self::paid( $before ) ) ) {
			return NewsroomGuard::invalid( array( __( 'Only an administrator may switch on a way that costs money for every video.', 'autonewshost' ) ) );
		}
		return $kept;
	}

	/**
	 * The ways of a list that cost money for every video.
	 *
	 * @param string[] $ids Ids.
	 * @return string[]
	 */
	private static function paid( array $ids ): array {
		return array_values( array_filter( $ids, static fn( string $id ): bool => self::PAID === self::cost( $id ) ) );
	}

	/**
	 * Writes or removes a choice.
	 *
	 * @param int      $post Post id.
	 * @param string   $key  Meta key.
	 * @param string[] $ids  Ids.
	 * @return true
	 */
	private static function store( int $post, string $key, array $ids ): bool {
		if ( $ids ) {
			update_post_meta( $post, $key, $ids );
		} else {
			delete_post_meta( $post, $key );
		}
		self::$stored[ $post . ':' . $key ] = $ids;
		return true;
	}

	/**
	 * A stored choice.
	 *
	 * @param int    $post Post id.
	 * @param string $key  Meta key.
	 * @return string[]
	 */
	private static function read( int $post, string $key ): array {
		$index = $post . ':' . $key;
		if ( ! array_key_exists( $index, self::$stored ) ) {
			self::$stored[ $index ] = self::clean( (array) get_post_meta( $post, $key, true ) );
		}
		return self::$stored[ $index ];
	}

	/**
	 * Ids as renderer ids are written: lower case letters, digits, "_" and "-", each once.
	 *
	 * @param mixed $ids Ids as sent or stored.
	 * @return string[]
	 */
	private static function clean( $ids ): array {
		$clean = array();
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			if ( ! is_string( $id ) && ! is_int( $id ) ) {
				continue;
			}
			$id = sanitize_key( (string) $id );
			if ( '' !== $id && ! in_array( $id, $clean, true ) ) {
				$clean[] = $id;
			}
		}
		return $clean;
	}

	/**
	 * Whether a newsroom has an active member "Producer".
	 *
	 * @param int $newsroom Newsroom id.
	 */
	private static function produces( int $newsroom ): bool {
		if ( $newsroom <= 0 ) {
			return false;
		}
		if ( ! array_key_exists( $newsroom, self::$producing ) ) {
			self::$producing[ $newsroom ] = array() !== Repository::staff( $newsroom, Roles::PRODUCER );
		}
		return self::$producing[ $newsroom ];
	}
}
