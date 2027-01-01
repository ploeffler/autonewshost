<?php
/**
 * Which model writes the texts of a newsroom, and a show that deviates from it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Ai;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Pricing;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Show\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Show first, then newsroom, then the website: without a choice of its own a newsroom writes
 * with what the page "Connections" sets, exactly as before. The choice of a newsroom counts only
 * while it has an active member "Script editor", so that a missing or deactivated role never
 * holds an episode.
 *
 * The stored connection is never changed: the model travels with the task (see NewsdeskAi).
 */
final class Writing {

	/**
	 * Post meta of a newsroom: its connection, model and fallback model.
	 */
	public const NEWSROOM_META = 'anh_writing_model';

	/**
	 * Post meta of a show: the same, for one show that deviates from its newsroom.
	 */
	public const SHOW_META = 'anh_show_writing_model';

	/**
	 * Option with the models an administrator chose, which others may choose too.
	 */
	public const RELEASED_OPTION = 'anh_writing_released';

	/**
	 * Fields of a choice.
	 */
	private const FIELDS = array( 'connection', 'model', 'fallback_connection', 'fallback_model' );

	/**
	 * Choices read so far, by "post id: meta key".
	 *
	 * @var array<string,array<string,string>>
	 */
	private static array $stored = array();

	/**
	 * Newsrooms that have an active member "Script editor".
	 *
	 * @var array<int,bool>
	 */
	private static array $writing = array();

	/**
	 * Forgets what was read so far; tests need it after changing a choice.
	 */
	public static function forget(): void {
		self::$stored  = array();
		self::$writing = array();
	}

	/**
	 * Choice of a newsroom, empty when it has none.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array<string,string>
	 */
	public static function of_newsroom( int $newsroom ): array {
		return $newsroom > 0 ? self::read( $newsroom, self::NEWSROOM_META ) : array();
	}

	/**
	 * Choice of a show, empty when it has none.
	 *
	 * @param int $show Show id.
	 * @return array<string,string>
	 */
	public static function of_show( int $show ): array {
		return $show > 0 ? self::read( $show, self::SHOW_META ) : array();
	}

	/**
	 * The choice an episode's show writes with; empty means the website's connection counts.
	 *
	 * @param array<string,mixed> $show Show as Template::get() returns it.
	 * @return array<string,string>
	 */
	public static function chosen( array $show ): array {
		$newsroom = (int) ( $show['newsroom_id'] ?? 0 );
		$own      = self::of_show( (int) ( $show['id'] ?? 0 ) );
		$choice   = $own ? $own : self::of_newsroom( $newsroom );
		return $choice && self::writes( $newsroom ) ? $choice : array();
	}

	/**
	 * The choice a newsroom writes with; empty means the website's connection counts.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array<string,string>
	 */
	public static function chosen_for_newsroom( int $newsroom ): array {
		$choice = self::of_newsroom( $newsroom );
		return $choice && self::writes( $newsroom ) ? $choice : array();
	}

	/**
	 * Why the choice of a newsroom does not count right now, empty when it does.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function hint( int $newsroom ): string {
		if ( ! self::of_newsroom( $newsroom ) || self::writes( $newsroom ) ) {
			return '';
		}
		return __( 'This newsroom has no active member "Script editor": what the page "Connections" sets counts until it has one again.', 'autonewshost' );
	}

	/**
	 * Name of the virtual member whose model this is, empty when the newsroom has none.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	public static function member( int $newsroom ): string {
		foreach ( self::members( $newsroom ) as $member ) {
			return (string) $member->name;
		}
		return '';
	}

	/**
	 * What an episode says about its text: the virtual person, the model and the reason it may
	 * write with something else.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array{name:string,virtual:bool,model:string,connection:string,fallback_model:string}
	 */
	public static function state( array $show ): array {
		$newsroom = (int) ( $show['newsroom_id'] ?? 0 );
		$choice   = self::chosen( $show );
		$own      = Registry::writer( $newsroom );
		return array(
			'name'           => self::member( $newsroom ),
			'virtual'        => true,
			// Without a choice the connection that answers names its model; the card says it too.
			'model'          => (string) ( $choice['model'] ?? '' ),
			'connection'     => (string) ( $choice['connection'] ?? ( $own ? $own->id : '' ) ),
			'fallback_model' => (string) ( $choice['fallback_model'] ?? '' ),
		);
	}

	/**
	 * Stores the choice of a newsroom. An empty choice removes it, so that the website's counts.
	 *
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $choice   Fields as sent.
	 * @param bool                $may_all  Whether the actor may choose any model.
	 * @return array<string,string>|\WP_Error The stored choice.
	 */
	public static function save_newsroom( int $newsroom, array $choice, bool $may_all ) {
		if ( ! Repository::find( $newsroom ) ) {
			return NewsroomGuard::invalid( array( __( 'This newsroom does not exist.', 'autonewshost' ) ) );
		}
		$checked = self::check( $choice, $may_all );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		self::store( $newsroom, self::NEWSROOM_META, $checked );
		return $checked;
	}

	/**
	 * Stores the choice of one show. An empty choice removes it.
	 *
	 * @param int                 $show   Show id.
	 * @param array<string,mixed> $choice Fields as sent.
	 * @param bool                $may_all Whether the actor may choose any model.
	 * @return array<string,string>|\WP_Error The stored choice.
	 */
	public static function save_show( int $show, array $choice, bool $may_all ) {
		if ( ! Template::get( $show ) ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$checked = self::check( $choice, $may_all );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		self::store( $show, self::SHOW_META, $checked );
		return $checked;
	}

	/**
	 * The card at the virtual member and at the show: the choice and the models of all switched-on
	 * connections, grouped by connection, with price and state.
	 *
	 * @param array<string,string> $choice  The choice that counts here.
	 * @param bool                 $may_all Whether the actor may choose any model.
	 * @param bool                 $refresh Whether the lists are fetched again.
	 * @return array<string,mixed>
	 */
	public static function card( array $choice, bool $may_all, bool $refresh = false ): array {
		return array(
			'chosen'   => $choice,
			'models'   => Models::all( $refresh ),
			'released' => $may_all ? array() : self::released(),
			'can'      => array(
				'edit' => true,
				'all'  => $may_all,
			),
		);
	}

	/**
	 * Models an administrator chose; others may choose these too, because a model can cost money.
	 *
	 * @return string[] "connection|model".
	 */
	public static function released(): array {
		$list = get_option( self::RELEASED_OPTION, array() );
		return is_array( $list ) ? array_values( array_filter( $list, 'is_string' ) ) : array();
	}

	/**
	 * Why a model cannot be chosen here, empty when it can.
	 *
	 * @param string               $connection Connection id.
	 * @param string               $model      Model id.
	 * @param array<string,string> $choice     The whole choice, for the price of a pair.
	 * @param bool                 $may_all    Whether the actor may choose any model.
	 */
	public static function refusal( string $connection, string $model, array $choice, bool $may_all ): string {
		$c = self::connection( $connection );
		if ( ! $c ) {
			return __( 'This connection does not exist any more.', 'autonewshost' );
		}
		if ( ! $c->enabled ) {
			return __( 'This connection is switched off.', 'autonewshost' );
		}
		if ( ! $may_all && ! in_array( $connection . '|' . $model, self::released(), true ) ) {
			return __( 'Only an administrator may choose this model. It may cost money.', 'autonewshost' );
		}
		if ( null === Pricing::price( $model ) && ! $c->has_limit() ) {
			return __( 'The price of this model is unknown, and the connection has no limit for calls.', 'autonewshost' );
		}
		$own_connection = (string) ( $choice['connection'] ?? '' );
		$own_model      = (string) ( $choice['model'] ?? '' );
		if ( $choice && $connection === $own_connection && $model === $own_model && '' !== ( $choice['fallback_model'] ?? '' ) ) {
			return __( 'The same model of the same connection cannot stand in for itself.', 'autonewshost' );
		}
		return '';
	}

	/**
	 * The choice, checked and cleaned. An empty model removes the whole choice.
	 *
	 * @param array<string,mixed> $choice  Fields as sent.
	 * @param bool                $may_all Whether the actor may choose any model.
	 * @return array<string,string>|\WP_Error
	 */
	private static function check( array $choice, bool $may_all ) {
		$clean = array();
		foreach ( self::FIELDS as $field ) {
			$value           = $choice[ $field ] ?? '';
			$clean[ $field ] = 'model' === $field || 'fallback_model' === $field
				? self::model_id( $value )
				: sanitize_key( is_string( $value ) ? $value : '' );
		}
		if ( '' === $clean['model'] ) {
			return array();
		}
		if ( '' === $clean['connection'] || ! self::connection( $clean['connection'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose the connection the model belongs to.', 'autonewshost' ) ) );
		}
		$refusal = self::refusal( $clean['connection'], $clean['model'], array(), $may_all );
		if ( '' !== $refusal ) {
			return NewsroomGuard::invalid( array( $refusal ) );
		}
		if ( '' !== $clean['fallback_model'] ) {
			if ( '' === $clean['fallback_connection'] ) {
				$clean['fallback_connection'] = $clean['connection'];
			}
			if ( $clean['fallback_connection'] === $clean['connection'] && $clean['fallback_model'] === $clean['model'] ) {
				return NewsroomGuard::invalid( array( __( 'The same model of the same connection cannot stand in for itself.', 'autonewshost' ) ) );
			}
			$refusal = self::refusal( $clean['fallback_connection'], $clean['fallback_model'], $clean, $may_all );
			if ( '' !== $refusal ) {
				return NewsroomGuard::invalid( array( $refusal ) );
			}
		} else {
			$clean['fallback_connection'] = '';
		}
		self::release( $clean, $may_all );
		return array_filter( $clean, static fn( string $value ): bool => '' !== $value );
	}

	/**
	 * Remembers what an administrator chose, so that others may choose it too.
	 *
	 * @param array<string,string> $choice  Stored choice.
	 * @param bool                 $may_all Whether the actor may choose any model.
	 */
	private static function release( array $choice, bool $may_all ): void {
		if ( ! $may_all ) {
			return;
		}
		$list = self::released();
		foreach ( array( array( $choice['connection'], $choice['model'] ), array( $choice['fallback_connection'] ?? '', $choice['fallback_model'] ?? '' ) ) as $pair ) {
			if ( '' !== $pair[0] && '' !== $pair[1] && ! in_array( $pair[0] . '|' . $pair[1], $list, true ) ) {
				$list[] = $pair[0] . '|' . $pair[1];
			}
		}
		update_option( self::RELEASED_OPTION, $list, false );
	}

	/**
	 * A connection by id, null if there is none.
	 *
	 * @param string $id Connection id.
	 */
	public static function connection( string $id ): ?Connection {
		// Also a connection that is switched off, so that its refusal can say so.
		foreach ( Registry::connections() as $c ) {
			if ( $c->id === $id ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * Model id as providers write it: letters, digits, ".", "_", "-", ":", "/" and "~".
	 *
	 * @param mixed $model Model as sent or stored.
	 */
	public static function model_id( $model ): string {
		return is_string( $model ) && preg_match( '#\A~?[A-Za-z0-9][A-Za-z0-9._:/~-]{0,190}\z#', $model ) ? $model : '';
	}

	/**
	 * Writes or removes a choice.
	 *
	 * @param int                  $post Post id.
	 * @param string               $key  Meta key.
	 * @param array<string,string> $choice Choice.
	 */
	private static function store( int $post, string $key, array $choice ): void {
		if ( $choice ) {
			update_post_meta( $post, $key, $choice );
		} else {
			delete_post_meta( $post, $key );
		}
		self::$stored[ $post . ':' . $key ] = $choice;
	}

	/**
	 * A stored choice.
	 *
	 * @param int    $post Post id.
	 * @param string $key  Meta key.
	 * @return array<string,string>
	 */
	private static function read( int $post, string $key ): array {
		$index = $post . ':' . $key;
		if ( ! array_key_exists( $index, self::$stored ) ) {
			$meta  = get_post_meta( $post, $key, true );
			$clean = array();
			foreach ( self::FIELDS as $field ) {
				$value           = is_array( $meta ) && is_string( $meta[ $field ] ?? null ) ? $meta[ $field ] : '';
				$clean[ $field ] = 'model' === $field || 'fallback_model' === $field ? self::model_id( $value ) : sanitize_key( $value );
			}
			self::$stored[ $index ] = '' === $clean['model'] ? array() : $clean;
		}
		return self::$stored[ $index ];
	}

	/**
	 * Whether a newsroom has an active member "Script editor".
	 *
	 * @param int $newsroom Newsroom id.
	 */
	private static function writes( int $newsroom ): bool {
		if ( $newsroom <= 0 ) {
			return false;
		}
		if ( ! array_key_exists( $newsroom, self::$writing ) ) {
			self::$writing[ $newsroom ] = array() !== self::members( $newsroom );
		}
		return self::$writing[ $newsroom ];
	}

	/**
	 * Active members "Script editor" of a newsroom.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return object[]
	 */
	private static function members( int $newsroom ): array {
		return $newsroom > 0 ? Repository::staff( $newsroom, Roles::SCRIPT_EDITOR ) : array();
	}
}
