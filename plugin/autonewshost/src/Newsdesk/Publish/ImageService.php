<?php
/**
 * The one image service: exactly one image connection is chosen, and the plugin never switches on its own.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Publish;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Publish\Image\ElevenLabs;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Which image connection makes the AI images: one for the whole website, and one per newsroom with a
 * show that may deviate from it (issue #563, part B). Show first, then newsroom, then website; the
 * choice of a newsroom counts only while it has an active member "Producer", as with Ways.
 */
final class ImageService {

	public const OPTION = 'anh_nd_image_service';

	/**
	 * Post meta of a newsroom: the image connection of its pictures, or NONE.
	 */
	public const NEWSROOM_META = 'anh_production_picture';

	/**
	 * Post meta of a show: the same, for one show that deviates from its newsroom.
	 */
	public const SHOW_META = 'anh_show_picture';

	/**
	 * This newsroom orders no picture at all.
	 */
	public const NONE = 'none';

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
	 * Newsrooms and show of the task that runs now, so that the choice counts in every call below.
	 *
	 * @var array{newsrooms:int[],show:int}
	 */
	private static array $context = array(
		'newsrooms' => array(),
		'show'      => 0,
	);

	/**
	 * Keeps the service that was first in turn when the choice did not exist yet.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'adopt' ), 102 );
	}

	/**
	 * Stores the choice once: the first image connection that could run now.
	 */
	public static function adopt(): void {
		if ( '' !== (string) get_option( self::OPTION, '' ) ) {
			return;
		}
		foreach ( Repository::for_purpose( 'image' ) as $c ) {
			if ( null === Gate::check( $c, 0.0 ) ) {
				update_option( self::OPTION, $c->id, false );
				return;
			}
		}
	}

	/**
	 * The image connections one can choose from.
	 *
	 * @return Connection[]
	 */
	public static function choices(): array {
		$drivers = Repository::drivers();
		return array_values( array_filter( Repository::all(), static fn( Connection $c ): bool => isset( $drivers[ $c->driver ] ) && 'image' === $drivers[ $c->driver ]::type() ) );
	}

	/**
	 * The chosen connection. As long as nothing was chosen: the first one that could run, else the first
	 * one switched on. A chosen connection that was deleted is not replaced by another one.
	 */
	public static function chosen(): ?Connection {
		return self::chosen_for( self::$context['newsrooms'], self::$context['show'] );
	}

	/**
	 * The connection that makes the pictures of a context: the show's choice, else the newsroom's, else
	 * the website's. Null when the choice is NONE or the connection is gone.
	 *
	 * @param int[] $newsrooms Newsrooms the picture belongs to.
	 * @param int   $show      Show, 0 when there is none.
	 */
	public static function chosen_for( array $newsrooms, int $show = 0 ): ?Connection {
		$choice = self::choice( $newsrooms, $show );
		if ( '' !== $choice ) {
			return self::NONE === $choice ? null : Repository::get( $choice );
		}
		$id = (string) get_option( self::OPTION, '' );
		if ( '' !== $id ) {
			return Repository::get( $id );
		}
		$list = Repository::for_purpose( 'image' );
		foreach ( $list as $c ) {
			if ( null === Gate::check( $c, 0.0 ) ) {
				return $c;
			}
		}
		return $list[0] ?? null;
	}

	/**
	 * Which connection a context wants: its id, NONE, or '' for the website's choice.
	 *
	 * An event that belongs to several newsrooms follows them only while they agree; a picture that
	 * could go to two different services stays with the website's.
	 *
	 * @param int[] $newsrooms Newsrooms the picture belongs to.
	 * @param int   $show      Show, 0 when there is none.
	 */
	public static function choice( array $newsrooms, int $show = 0 ): string {
		if ( $show > 0 ) {
			$own = self::of_show( $show );
			if ( '' !== $own ) {
				return $own;
			}
		}
		$found = array();
		foreach ( array_unique( array_map( 'intval', $newsrooms ) ) as $newsroom ) {
			$choice = self::of_newsroom( $newsroom );
			if ( '' !== $choice && self::produces( $newsroom ) ) {
				$found[] = $choice;
			}
		}
		$found = array_unique( $found );
		return 1 === count( $found ) ? $found[0] : '';
	}

	/**
	 * The same for a show as Template::get() returns it.
	 *
	 * @param array<string,mixed> $show Show.
	 */
	public static function choice_of_show( array $show ): string {
		return self::choice( array( (int) ( $show['newsroom_id'] ?? 0 ) ), (int) ( $show['id'] ?? 0 ) );
	}

	/**
	 * Sets the newsrooms and the show of the task that runs now; the choices below apply to it.
	 *
	 * @param int[] $newsrooms Newsrooms.
	 * @param int   $show      Show, 0 when there is none.
	 */
	public static function context( array $newsrooms, int $show = 0 ): void {
		self::$context = array(
			'newsrooms' => array_values( array_map( 'intval', $newsrooms ) ),
			'show'      => $show,
		);
	}

	/**
	 * Forgets the context of a task.
	 */
	public static function forget_context(): void {
		self::$context = array(
			'newsrooms' => array(),
			'show'      => 0,
		);
	}

	/**
	 * Forgets everything that was read; tests need it after changing a choice.
	 */
	public static function forget(): void {
		self::forget_context();
		self::$stored    = array();
		self::$producing = array();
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
	 * Stores the choice of a newsroom; an empty value removes it, so that the website counts.
	 *
	 * @param int   $newsroom Newsroom id.
	 * @param mixed $value    Connection id, NONE, or '' for the website.
	 * @param bool  $may_pay  Whether the actor may switch on a service that costs money.
	 * @return true|\WP_Error
	 */
	public static function save_newsroom_choice( int $newsroom, mixed $value, bool $may_pay ) {
		if ( ! Newsrooms::find( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		$checked = self::check( $value, $may_pay, self::of_newsroom( $newsroom ) );
		return is_wp_error( $checked ) ? $checked : self::store( $newsroom, self::NEWSROOM_META, $checked );
	}

	/**
	 * Stores the choice of one show; an empty value removes it.
	 *
	 * @param int   $show    Show id.
	 * @param mixed $value   Connection id, NONE, or '' for the website.
	 * @param bool  $may_pay Whether the actor may switch on a service that costs money.
	 * @return true|\WP_Error
	 */
	public static function save_show_choice( int $show, mixed $value, bool $may_pay ) {
		if ( ! Template::get( $show ) ) {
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
	 * The picture block of the page: what is chosen, what counts and what the actor may do.
	 *
	 * @param int  $newsroom Newsroom id.
	 * @param int  $show     Show id, 0 for the newsroom itself.
	 * @param bool $may_edit Whether the actor may change it.
	 * @param bool $may_pay  Whether the actor may switch on a service that costs money.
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
		$options   = array(
			array(
				'id'    => '',
				'label' => __( 'As the website', 'autonewshost' ),
				'note'  => __( 'The service chosen under "Connections" makes the pictures.', 'autonewshost' ),
				'paid'  => false,
			),
			array(
				'id'    => self::NONE,
				'label' => __( 'No image service', 'autonewshost' ),
				'note'  => __( 'No picture is ordered; the message appears without one.', 'autonewshost' ),
				'paid'  => false,
			),
		);
		foreach ( self::choices() as $connection ) {
			$options[] = array(
				'id'    => $connection->id,
				'label' => $connection->label,
				'note'  => self::blocker_of( $connection ) ?? __( 'Ready.', 'autonewshost' ),
				'paid'  => true,
			);
		}
		return array(
			'chosen'    => $own,
			'effective' => self::choice( array( $newsroom ), $show ),
			'from'      => $from,
			'newsroom'  => $room,
			'hint'      => self::hint( $newsroom, $show ),
			'options'   => $options,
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
	 * @param bool   $may_pay Whether the actor may switch on a service that costs money.
	 * @param string $before  Choice that counts now.
	 * @return string|\WP_Error
	 */
	private static function check( mixed $value, bool $may_pay, string $before ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		if ( '' !== $value && self::NONE !== $value && ! in_array( $value, array_map( static fn( Connection $c ): string => $c->id, self::choices() ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'This image service does not exist.', 'autonewshost' ) ) );
		}
		// Every image service costs money, so switching one on - also for another one - needs an administrator.
		$paid = '' !== $value && self::NONE !== $value;
		if ( ! $may_pay && $paid && $value !== $before ) {
			return NewsroomGuard::invalid( array( __( 'Only an administrator may switch on an image service for a newsroom.', 'autonewshost' ) ) );
		}
		return $value;
	}

	/**
	 * Writes or removes a choice.
	 *
	 * @param int    $post  Post id.
	 * @param string $key   Meta key.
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
			self::$stored[ $index ] = '' === $value ? '' : $value;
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
			self::$producing[ $newsroom ] = array() !== Newsrooms::staff( $newsroom, Roles::PRODUCER );
		}
		return self::$producing[ $newsroom ];
	}

	/**
	 * Chooses a connection.
	 *
	 * @param string $id Connection id.
	 */
	public static function choose( string $id ): bool {
		if ( ! in_array( $id, array_map( static fn( Connection $c ): string => $c->id, self::choices() ), true ) ) {
			return false;
		}
		update_option( self::OPTION, $id, false );
		return true;
	}

	/**
	 * Why the chosen service cannot make an image now; null if it can.
	 */
	public static function blocker(): ?string {
		return self::blocker_for( self::$context['newsrooms'], self::$context['show'] );
	}

	/**
	 * The same for a context: the show's choice, else the newsroom's, else the website's.
	 *
	 * @param int[] $newsrooms Newsrooms the picture belongs to.
	 * @param int   $show      Show, 0 when there is none.
	 */
	public static function blocker_for( array $newsrooms, int $show = 0 ): ?string {
		$choice = self::choice( $newsrooms, $show );
		if ( self::NONE === $choice ) {
			return __( 'This newsroom orders no picture: its image service is set to "none".', 'autonewshost' );
		}
		$c = self::chosen_for( $newsrooms, $show );
		if ( ! $c ) {
			if ( '' !== $choice ) {
				return __( 'The image service of this newsroom does not exist any more. Choose one under Connections.', 'autonewshost' );
			}
			return self::choices() ? __( 'The chosen image service does not exist any more. Choose one under Connections.', 'autonewshost' ) : __( 'no image connection with key and limit left', 'autonewshost' );
		}
		return self::blocker_of( $c );
	}

	/**
	 * Why this connection cannot make an image now; null if it can.
	 *
	 * @param Connection $c Connection.
	 */
	public static function blocker_of( Connection $c ): ?string {
		if ( ! in_array( 'image', $c->purposes, true ) ) {
			/* translators: %s: name of the connection. */
			return sprintf( __( 'The image service “%s” is not used for images.', 'autonewshost' ), $c->label );
		}
		$code = Gate::check( $c, 0.0 );
		if ( null !== $code ) {
			return $c->label . ': ' . Gate::reason_text( $code, $c );
		}
		if ( ElevenLabs::id() === $c->driver ) {
			$why = ElevenLabs::blocked( $c );
			return null === $why ? null : $c->label . ': ' . $why;
		}
		return null;
	}

	/**
	 * The chosen connection if it can run now.
	 */
	public static function ready(): ?Connection {
		return null === self::blocker() ? self::chosen() : null;
	}
}
