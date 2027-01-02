<?php
/**
 * Which voice speaks an episode: the speech service or Piper on this server, per newsroom and per show.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Show first, then newsroom, then website (issue #563, part B). A newsroom without a choice of its
 * own speaks as before: the speech service of the connections, with Piper standing in when it cannot.
 * The choice of a newsroom counts only while it has an active member "Producer", as with Ways.
 *
 * Only the speech of the service is meant here, the finished sound that the ways building the picture
 * themselves get (Voiceover). A video of the avatar service brings its own sound.
 */
final class Sound {

	/**
	 * Post meta of a newsroom: which voice speaks its episodes.
	 */
	public const NEWSROOM_META = 'anh_production_sound';

	/**
	 * Post meta of a show: the same, for one show that deviates from its newsroom.
	 */
	public const SHOW_META = 'anh_show_sound';

	/**
	 * The speech service of the connections speaks, Piper stands in when it cannot.
	 */
	public const SERVICE = 'service';

	/**
	 * Piper on this server speaks; the service is never asked, not even after an error.
	 */
	public const SERVER = 'server';

	/**
	 * Choices read so far, by "post id: meta key".
	 *
	 * @var array<string,string>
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
	 * The voices one can choose.
	 *
	 * @return string[]
	 */
	public static function choices(): array {
		return array( '', self::SERVICE, self::SERVER );
	}

	/**
	 * The choice of a newsroom, empty when it has none.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function of_newsroom( int $newsroom ): string {
		return $newsroom > 0 ? self::read( $newsroom, self::NEWSROOM_META ) : '';
	}

	/**
	 * The choice of a show, empty when it has none.
	 *
	 * @param int $show Show id.
	 */
	public static function of_show( int $show ): string {
		return $show > 0 ? self::read( $show, self::SHOW_META ) : '';
	}

	/**
	 * Which voice speaks the episodes of a show: its own choice, else the newsroom's, else nothing
	 * (the website, as before).
	 *
	 * @param array<string,mixed> $show Show as Template::get() returns it.
	 */
	public static function chosen( array $show ): string {
		return self::choice( (int) ( $show['newsroom_id'] ?? 0 ), (int) ( $show['id'] ?? 0 ) );
	}

	/**
	 * The same for a newsroom and, if there is one, a show of it.
	 *
	 * @param int $newsroom Newsroom id.
	 * @param int $show     Show id, 0 when there is none.
	 */
	public static function choice( int $newsroom, int $show = 0 ): string {
		$own = self::of_show( $show );
		if ( '' !== $own ) {
			return $own;
		}
		$room = self::of_newsroom( $newsroom );
		return '' !== $room && self::produces( $newsroom ) ? $room : '';
	}

	/**
	 * The same for the id of a show, 0 when there is no such show.
	 *
	 * @param int $show Show id.
	 */
	public static function for_show( int $show ): string {
		$data = $show > 0 ? Template::get( $show ) : array();
		return $data ? self::chosen( $data ) : '';
	}

	/**
	 * Whether a voice costs money for every episode, as far as this plugin knows.
	 *
	 * @param string $value Choice.
	 */
	public static function costs( string $value ): bool {
		return self::SERVICE === $value;
	}

	/**
	 * Stores the choice of a newsroom; an empty value removes it, so that the website counts.
	 *
	 * @param int   $newsroom Newsroom id.
	 * @param mixed $value    '', SERVICE or SERVER.
	 * @param bool  $may_pay  Whether the actor may switch on the speech service.
	 * @return true|\WP_Error
	 */
	public static function save_newsroom( int $newsroom, mixed $value, bool $may_pay ) {
		if ( ! Repository::find( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		$checked = self::check( $value, $may_pay, self::of_newsroom( $newsroom ) );
		return is_wp_error( $checked ) ? $checked : self::store( $newsroom, self::NEWSROOM_META, $checked );
	}

	/**
	 * Stores the choice of one show; an empty value removes it.
	 *
	 * @param int   $show    Show id.
	 * @param mixed $value   '', SERVICE or SERVER.
	 * @param bool  $may_pay Whether the actor may switch on the speech service.
	 * @return true|\WP_Error
	 */
	public static function save_show( int $show, mixed $value, bool $may_pay ) {
		$data = Template::get( $show );
		if ( ! $data ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$checked = self::check( $value, $may_pay, self::of_show( $show ) );
		return is_wp_error( $checked ) ? $checked : self::store( $show, self::SHOW_META, $checked );
	}

	/**
	 * Why the choice of a newsroom does not count right now, empty when it does.
	 *
	 * @param int $newsroom Newsroom id.
	 * @param int $show     Show that is looked at, 0 for the newsroom alone.
	 */
	public static function hint( int $newsroom, int $show = 0 ): string {
		$own = '' !== self::of_newsroom( $newsroom ) || ( $show > 0 && '' !== self::of_show( $show ) );
		if ( ! $own || self::produces( $newsroom ) ) {
			return '';
		}
		return __( 'There is no active member "Producer" in this newsroom: the website\'s choice counts until there is one again.', 'autonewshost' );
	}

	/**
	 * The voice block of the page: what is chosen, what counts and what the actor may do.
	 *
	 * @param int  $newsroom Newsroom id.
	 * @param int  $show     Show id, 0 for the newsroom itself.
	 * @param bool $may_edit Whether the actor may change it.
	 * @param bool $may_pay  Whether the actor may switch on the speech service.
	 * @return array<string,mixed>
	 */
	public static function card( int $newsroom, int $show, bool $may_edit, bool $may_pay ): array {
		$own  = $show > 0 ? self::of_show( $show ) : self::of_newsroom( $newsroom );
		$room = self::of_newsroom( $newsroom );
		$from = 'website';
		if ( '' !== $own ) {
			$from = $show > 0 ? 'own' : 'newsroom';
		} elseif ( '' !== $room && self::produces( $newsroom ) ) {
			$from = 'newsroom';
		}
		return array(
			'chosen'    => $own,
			'effective' => self::choice( $newsroom, $show ),
			'from'      => $from,
			'newsroom'  => $room,
			'hint'      => self::hint( $newsroom, $show ),
			'options'   => array(
				array(
					'id'    => '',
					'label' => __( 'As the website', 'autonewshost' ),
					'note'  => __( 'The speech service speaks when it is set up, Piper stands in when it cannot.', 'autonewshost' ),
					'paid'  => false,
				),
				array(
					'id'    => self::SERVICE,
					'label' => __( 'Speech service', 'autonewshost' ),
					'note'  => __( 'The voice comes from the service of the connections and costs money; Piper speaks when it cannot.', 'autonewshost' ),
					'paid'  => true,
				),
				array(
					'id'    => self::SERVER,
					'label' => __( 'Piper on this server', 'autonewshost' ),
					'note'  => __( 'No speech is ordered, not even after an error. Without a Piper voice the episode has no sound.', 'autonewshost' ),
					'paid'  => false,
				),
			),
			'can'       => array(
				'edit' => $may_edit,
				'pay'  => $may_pay,
			),
		);
	}

	/**
	 * The value, checked.
	 *
	 * @param mixed  $value   Value as sent.
	 * @param bool   $may_pay Whether the actor may switch on the speech service.
	 * @param string $before  Choice that counts now.
	 * @return string|\WP_Error
	 */
	private static function check( mixed $value, bool $may_pay, string $before ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		if ( ! in_array( $value, self::choices(), true ) ) {
			return NewsroomGuard::invalid( array( __( 'This voice does not exist.', 'autonewshost' ) ) );
		}
		if ( ! $may_pay && self::SERVICE === $value && self::SERVICE !== $before ) {
			return NewsroomGuard::invalid( array( __( 'Only an administrator may switch on the speech service for a newsroom.', 'autonewshost' ) ) );
		}
		return $value;
	}

	/**
	 * Writes or removes a choice.
	 *
	 * @param int    $post Post id.
	 * @param string $key  Meta key.
	 * @param string $value Choice.
	 * @return true
	 */
	private static function store( int $post, string $key, string $value ): bool {
		if ( '' !== $value ) {
			update_post_meta( $post, $key, $value );
		} else {
			delete_post_meta( $post, $key );
		}
		self::$stored[ $post . ':' . $key ] = $value;
		return true;
	}

	/**
	 * A stored choice.
	 *
	 * @param int    $post Post id.
	 * @param string $key  Meta key.
	 */
	private static function read( int $post, string $key ): string {
		$index = $post . ':' . $key;
		if ( ! array_key_exists( $index, self::$stored ) ) {
			$value                  = sanitize_key( (string) get_post_meta( $post, $key, true ) );
			self::$stored[ $index ] = in_array( $value, array( self::SERVICE, self::SERVER ), true ) ? $value : '';
		}
		return self::$stored[ $index ];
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
