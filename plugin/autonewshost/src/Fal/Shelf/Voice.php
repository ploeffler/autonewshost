<?php
/**
 * Keeps the voice of every presenter at fal, with speed, pitch and mood.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\RelayError;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\PersonVoice;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- plain text, escaped on output.

/**
 * The settings are the description of a collection "<name>, voice" inside that of the newsroom.
 * It is known by its id only: it is made once and keeps its name and place. Whether the service
 * is preferred to this server is not kept there, because that causes costs.
 *
 * Class People calls this for each person, with a state of its own. What is read from fal is
 * foreign input: it is stored only by PersonVoice::save(), which checks it.
 */
final class Voice {

	/**
	 * What is known, by connection id; see blank().
	 */
	public const META = '_anh_fal_shelf_voice';

	/**
	 * What somebody has chosen and the queue has not carried out yet: action and version.
	 */
	private const CHOICE = '_anh_fal_shelf_voice_choice';

	/**
	 * Take the voice from fal, for a person who has none or whose character has one.
	 */
	public const TAKE = 'take';

	private const MAX_NAME = 255;
	private const FORMAT   = 1;

	/**
	 * Lines of the description after the first one.
	 */
	private const LINES = array(
		'format'  => array( 'Format', '\d{1,3}' ),
		'model'   => array( 'Model', '\S{1,200}' ),
		'voice'   => array( 'Voice', '\S{1,200}' ),
		'speed'   => array( 'Speed', '\d{1,3}(?:\.\d{1,6})?' ),
		'pitch'   => array( 'Pitch', '-?\d{1,3}' ),
		'emotion' => array( 'Emotion', '[A-Za-z_-]{1,40}' ),
	);

	/**
	 * Hooks everything that can change a voice.
	 */
	public static function register(): void {
		add_action( 'update_option_' . Config::OPTION, array( self::class, 'changed' ), 10, 2 );
		add_action( 'add_option_' . Config::OPTION, array( self::class, 'added' ), 10, 2 );
	}

	/**
	 * The settings of the avatar service were stored for the first time.
	 *
	 * @param mixed $option Unused.
	 * @param mixed $value  Value.
	 */
	public static function added( $option, $value ): void {
		self::changed( array(), $value );
	}

	/**
	 * Marks the people as due whose voice is another one now. The option holds much more.
	 *
	 * @param mixed $before Value before.
	 * @param mixed $after  Value now.
	 */
	public static function changed( $before, $after ): void {
		$c = Shelf::connection();
		if ( ! $c ) {
			return;
		}
		$before = self::settings( $before );
		$after  = self::settings( $after );
		foreach ( array_keys( $before + $after ) as $id ) {
			if ( ( $before[ $id ] ?? null ) === ( $after[ $id ] ?? null ) || PostTypes::STAFF !== get_post_type( $id ) ) {
				continue;
			}
			$known = self::read( $id, $c );
			if ( '' !== $known['note'] ) {
				self::write( $id, $c, array( 'note' => '' ) + $known );
			}
			Queue::add( $id );
		}
	}

	/**
	 * Voices in a value of the option, in a form that can be compared.
	 *
	 * @param mixed $value Value.
	 * @return array<int,string> By staff id; empty while the service is not fal.
	 */
	private static function settings( mixed $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$voices = FalDriver::ID === ( $value['driver'] ?? '' ) && is_array( $value['voices'] ?? null ) ? array_filter( $value['voices'] ) : array();
		$found  = array();
		foreach ( $voices as $id => $voice ) {
			$stored       = $value['voice_settings'][ $id ] ?? array();
			$stored       = ( is_array( $stored ) ? $stored : array() ) + PersonVoice::DEFAULTS;
			$found[ $id ] = (string) wp_json_encode( array( (string) $voice, (float) $stored['speed'], (int) $stored['pitch'], (string) $stored['emotion'] ) );
		}
		return $found;
	}

	/**
	 * State of the voice of a person.
	 *
	 * @param int        $id Staff id.
	 * @param Connection $c  Connection.
	 */
	public static function state( int $id, Connection $c ): string {
		return self::read( $id, $c )['state'];
	}

	/**
	 * Whether a voice of the person is at fal, as far as is known.
	 *
	 * @param int $id Staff id.
	 */
	public static function kept( int $id ): bool {
		$all = get_post_meta( $id, self::META, true );
		foreach ( is_array( $all ) ? $all : array() as $known ) {
			if ( '' !== (string) ( $known['id'] ?? '' ) && Shelf::GONE !== ( $known['state'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Brings the voice of a person up to date, see Handler::process().
	 *
	 * @param int        $id Staff id.
	 * @param Connection $c  Connection.
	 * @throws RelayError If it fails.
	 */
	public static function process( int $id, Connection $c ): void {
		$member = Repository::member( $id );
		if ( ! $member ) {
			return;
		}
		$ours  = self::ours( $id );
		$known = self::read( $id, $c );
		if ( '' === $ours['voice'] ) {
			// What is at fal stays; it can be taken over from there.
			self::write( $id, $c, self::at_rest( '' ) + $known );
			return;
		}
		$choice = get_post_meta( $id, self::CHOICE, true );
		$action = is_array( $choice ) ? (string) ( $choice['action'] ?? '' ) : '';
		$reason = self::objection( $member );
		$found  = '' === $known['id'] ? null : Shelf::provider( $c )->collection( $known['id'] );
		if ( ! $found && '' !== $known['id'] ) {
			if ( People::ANEW !== $action ) {
				self::write( $id, $c, self::at_rest( Shelf::GONE ) + $known );
				return;
			}
			$known = self::blank();
			self::write( $id, $c, $known );
		}
		if ( ! $found ) {
			$parent = Rooms::collection( $member->newsroom_id, $c );
			if ( '' === $reason && '' === $parent ) {
				$reason = __( 'The newsroom has no collection at fal yet.', 'autonewshost' );
			}
			// Something may have been sent before the reason came up.
			$found = '' === $reason || $known['open'] ? self::make( $member, $c, $known, $ours, '' === $reason ? $parent : '' ) : null;
			$known = self::read( $id, $c );
			if ( ! $found ) {
				self::write( $id, $c, self::at_rest( Shelf::HELD, $reason ) + $known );
				self::done( $id, $choice );
				return;
			}
		}
		$version = self::version( $found['description'] );
		$theirs  = self::parse( $found['description'] );
		$chosen  = People::OURS === $action && $choice['version'] === $version;
		if ( $theirs !== $ours && ! $chosen && ! in_array( $version, array( $known['remote'], $known['trying'] ), true ) ) {
			$change = array(
				'voice'   => $theirs,
				'usable'  => $theirs && self::usable( $id, $theirs ),
				'version' => $version,
			);
			self::write( $id, $c, array( 'theirs' => $change ) + self::at_rest( Shelf::CHANGED ) + $known );
			self::done( $id, $choice );
			return;
		}
		$known = array(
			'remote' => $version,
			'trying' => '',
			'theirs' => array(),
		) + $known;
		self::write( $id, $c, $known );
		if ( $theirs !== $ours ) {
			if ( '' !== $reason ) {
				self::write( $id, $c, self::at_rest( Shelf::HELD, $reason ) + $known );
				self::done( $id, $choice );
				return;
			}
			$known = self::change( $id, $c, $known, $ours );
		}
		self::done( $id, $choice );
		self::write( $id, $c, array( 'at' => time() ) + self::at_rest( Shelf::STORED ) + $known );
	}

	/**
	 * Notes that it did not work, see Handler::failed().
	 *
	 * @param int        $id     Staff id.
	 * @param Connection $c      Connection.
	 * @param string     $reason Text for people.
	 * @param int        $again  When it is tried again, 0 for not by itself.
	 */
	public static function failed( int $id, Connection $c, string $reason, int $again ): void {
		if ( '' !== self::ours( $id )['voice'] ) {
			self::write( $id, $c, array( 'again' => $again ) + self::at_rest( Shelf::FAILED, $reason ) + self::read( $id, $c ) );
		}
	}

	/**
	 * What the page of a person shows. Asks fal nothing.
	 *
	 * @param StaffMember $member Member.
	 * @return array<string,mixed>|null Null while the shelf is off or the voice is not one of fal.
	 */
	public static function data( StaffMember $member ): ?array {
		$c = Shelf::connection();
		if ( ! $c || ! Config::driver() instanceof FalDriver ) {
			return null;
		}
		$known = self::read( $member->id, $c );
		return array(
			'state'     => '' !== self::ours( $member->id )['voice'] && Queue::waits( $member->id ) ? Shelf::PENDING : $known['state'],
			'reason'    => $known['reason'],
			'again'     => $known['again'],
			'at'        => $known['at'],
			'note'      => $known['note'],
			'linked'    => '' !== $known['id'],
			'theirs'    => $known['theirs'] ? $known['theirs'] : null,
			'source'    => '' !== self::source( $member->id, $c ),
			'link'      => Shelf::LINK,
			'statement' => Statement::of( $member->id ),
		);
	}

	/**
	 * Takes a decision about the voice.
	 *
	 * @param Actor               $actor  Who acts; the caller has checked the right to manage settings.
	 * @param StaffMember         $member Member.
	 * @param array<string,mixed> $input  action (check, TAKE, or OURS, THEIRS or ANEW of class People) and
	 *                                    version (of the entry at fal, as seen on the page).
	 */
	public static function decide( Actor $actor, StaffMember $member, array $input ): ?\WP_Error {
		$c = Shelf::connection();
		if ( ! $c ) {
			return NewsroomGuard::invalid( array( __( 'Keeping people at fal is switched off in the fal connection.', 'autonewshost' ) ) );
		}
		$action  = NewsroomGuard::text( $input['action'] ?? '' );
		$version = NewsroomGuard::text( $input['version'] ?? '' );
		$known   = self::read( $member->id, $c );
		$differs = Shelf::CHANGED === $known['state'] && $version === $known['theirs']['version'];
		$allowed = array(
			'check'        => true,
			self::TAKE     => '' !== self::source( $member->id, $c ),
			People::OURS   => $differs,
			People::THEIRS => $differs,
			People::ANEW   => Shelf::GONE === $known['state'],
		);
		if ( ! ( $allowed[ $action ] ?? false ) ) {
			return self::outdated();
		}
		if ( self::TAKE === $action || People::THEIRS === $action ) {
			$error = self::pull( $actor, $member->id, $c, self::TAKE === $action ? self::source( $member->id, $c ) : $known['id'], self::TAKE === $action ? '' : $version );
			if ( $error ) {
				return $error;
			}
		} elseif ( 'check' !== $action ) {
			update_post_meta( $member->id, self::CHOICE, compact( 'action', 'version' ) );
		}
		if ( 'check' !== $action ) {
			NewsroomGuard::log( $actor, 'staff', $member->id, 'fal_voice_' . $action );
		}
		Queue::add( $member->id );
		return null;
	}

	/**
	 * Gives a person the voice of their character, if they have none yet. If that is not possible,
	 * a note at the person says why.
	 *
	 * @param Actor      $actor Who acts.
	 * @param int        $id    Staff id.
	 * @param Connection $c     Connection.
	 */
	public static function adopt( Actor $actor, int $id, Connection $c ): void {
		$source = '' === PersonVoice::of( $id )['voice'] && Roles::PRESENTER === Repository::member( $id )?->role && Config::driver() instanceof FalDriver ? self::source( $id, $c ) : '';
		$error  = '' === $source ? null : self::pull( $actor, $id, $c, $source );
		if ( $error ) {
			self::write( $id, $c, array( 'note' => $error->get_error_message() ) + self::read( $id, $c ) );
		}
	}

	/**
	 * Reads a voice at fal and stores it for a person. The switch who speaks stays as it is.
	 *
	 * @param Actor      $actor      Who acts.
	 * @param int        $id         Staff id.
	 * @param Connection $c          Connection.
	 * @param string     $collection Id of the collection.
	 * @param string     $version    Version the person has seen, empty for any.
	 */
	private static function pull( Actor $actor, int $id, Connection $c, string $collection, string $version = '' ): ?\WP_Error {
		try {
			$found = Shelf::provider( $c )->collection( $collection );
		} catch ( RelayError $e ) {
			return new \WP_Error( 'anh_unavailable', $e->getMessage() );
		}
		if ( ! $found || ! in_array( $version, array( '', self::version( $found['description'] ) ), true ) ) {
			Queue::add( $id );
			return self::outdated();
		}
		$voice = self::parse( $found['description'] );
		if ( ! $voice || ! self::usable( $id, $voice ) ) {
			return NewsroomGuard::invalid( array( __( 'The voice noted at fal cannot be read or is not supported. The person keeps the voice they had.', 'autonewshost' ) ) );
		}
		$saved = PersonVoice::save( $actor, $id, $voice );
		return is_wp_error( $saved ) ? $saved : null;
	}

	/**
	 * Collection a person can take a voice from: the own one if they have no voice here, else that
	 * of another person who is the same character, such as in another newsroom.
	 *
	 * @param int        $id Staff id.
	 * @param Connection $c  Connection.
	 * @return string Id at fal, empty if there is none.
	 */
	private static function source( int $id, Connection $c ): string {
		$known = self::read( $id, $c );
		if ( '' !== $known['id'] && Shelf::GONE !== $known['state'] && '' === self::ours( $id )['voice'] ) {
			return $known['id'];
		}
		$character = People::entry( $id, $c );
		foreach ( '' === $character ? array() : Shelf::posts( array( PostTypes::STAFF ) ) as $other ) {
			$known = self::read( $other, $c );
			if ( $other !== $id && '' !== $known['id'] && Shelf::GONE !== $known['state'] && People::entry( $other, $c ) === $character ) {
				return $known['id'];
			}
		}
		return '';
	}

	/**
	 * Makes the collection, or finds the one of an attempt whose outcome was unclear.
	 *
	 * @param StaffMember         $member Member.
	 * @param Connection          $c      Connection.
	 * @param array<string,mixed> $known  What is known.
	 * @param array<string,mixed> $voice  Voice.
	 * @param string              $within Collection of the newsroom, empty if a new one must not be made.
	 * @return array<string,mixed>|null The collection, null if there is none and none may be made.
	 * @throws RelayError If it fails.
	 */
	private static function make( StaffMember $member, Connection $c, array $known, array $voice, string $within ): ?array {
		$provider = Shelf::provider( $c );
		if ( $known['open'] ) {
			$found = $provider->find_collection( $known['mark'] );
			$item  = $found['collection'];
			if ( $item ) {
				// What was sent then stays noted in `trying`, so a change since then is seen.
				self::write(
					$member->id,
					$c,
					array(
						'id'   => $item['id'],
						'open' => 0,
					) + $known
				);
				return $item;
			}
			if ( ! $found['complete'] || $known['open'] > time() - People::SETTLED ) {
				throw new RelayError( __( 'It is unclear whether fal has made the entry. Autonewshost looks for it before it sends anything again.', 'autonewshost' ) );
			}
		}
		if ( '' === $within ) {
			self::write( $member->id, $c, array( 'open' => 0 ) + $known );
			return null;
		}
		$known['mark']   = '' === $known['mark'] ? 'anh-' . bin2hex( random_bytes( 8 ) ) : $known['mark'];
		$known['open']   = time();
		$text            = self::describe( $known['mark'], $voice );
		$known['trying'] = self::version( $text );
		self::write( $member->id, $c, $known );
		try {
			$made = $provider->create_collection( mb_substr( $member->name, 0, self::MAX_NAME - 7 ) . ', voice', $text, $within );
		} catch ( RelayError $e ) {
			if ( ! $e->unclear ) {
				self::write( $member->id, $c, array( 'open' => 0 ) + $known );
			}
			if ( 404 === $e->status ) {
				Queue::add( $member->newsroom_id ); // The collection may be gone; its newsroom shows that.
			}
			throw $e;
		}
		self::write(
			$member->id,
			$c,
			array(
				'id'     => $made['id'],
				'open'   => 0,
				'remote' => self::version( $made['description'] ),
				'trying' => '',
			) + $known
		);
		return $made;
	}

	/**
	 * Writes the voice into the description at fal.
	 *
	 * @param int                 $id    Staff id.
	 * @param Connection          $c     Connection.
	 * @param array<string,mixed> $known What is known.
	 * @param array<string,mixed> $voice Voice.
	 * @return array<string,mixed> What is known now.
	 * @throws RelayError If it fails.
	 */
	private static function change( int $id, Connection $c, array $known, array $voice ): array {
		$text = self::describe( $known['mark'], $voice );
		self::write( $id, $c, array( 'trying' => self::version( $text ) ) + $known );
		try {
			$made = Shelf::provider( $c )->describe_collection( $known['id'], $text );
		} catch ( RelayError $e ) {
			if ( ! $e->unclear ) {
				self::write( $id, $c, $known );
			}
			throw $e;
		}
		return array( 'remote' => self::version( $made['description'] ) ) + $known;
	}

	/**
	 * Why the voice of a person stays here, empty if it may be transferred.
	 *
	 * @param StaffMember $member Member.
	 */
	private static function objection( StaffMember $member ): string {
		if ( ! $member->active || ! Repository::find( $member->newsroom_id ) ) {
			return __( 'The person or the newsroom is deactivated.', 'autonewshost' );
		}
		return Statement::voice_objection( $member->id );
	}

	/**
	 * The voice as the service would be asked for it now.
	 *
	 * @param int $id Staff id.
	 * @return array{voice:string,speed:float,pitch:int,emotion:string} `voice` is empty if fal does not speak for the person.
	 */
	private static function ours( int $id ): array {
		$driver = Config::driver();
		$voice  = PersonVoice::of( $id )['voice'];
		$known  = $driver instanceof FalDriver && isset( $driver->speech()['voices'][ $voice ] );
		$values = ( $known ? PersonVoice::for_order( $id, $driver ) : array() ) + PersonVoice::DEFAULTS;
		return array(
			'voice'   => $known ? $voice : '',
			'speed'   => (float) $values['speed'],
			'pitch'   => (int) $values['pitch'],
			'emotion' => (string) $values['emotion'],
		);
	}

	/**
	 * Whether a voice from outside is a known one with settings that are allowed.
	 *
	 * @param int                 $id    Staff id.
	 * @param array<string,mixed> $voice voice, speed, pitch and emotion.
	 */
	public static function usable( int $id, array $voice ): bool {
		$driver = Config::driver();
		return $driver instanceof FalDriver && isset( $driver->speech()['voices'][ $voice['voice'] ] ) && null !== PersonVoice::read( $driver, $id, $voice );
	}

	/**
	 * The description at fal: for people, and in the form parse() reads.
	 *
	 * @param string              $mark  Mark by which the collection is found again.
	 * @param array<string,mixed> $voice Voice.
	 */
	private static function describe( string $mark, array $voice ): string {
		$values = array(
			'format' => self::FORMAT,
			'model'  => str_starts_with( (string) $voice['voice'], FalDriver::ELEVEN_PREFIX ) ? FalDriver::ELEVEN : FalDriver::SPEECH,
		) + $voice;
		$text   = 'Voice of a presenter, kept by Autonewshost (' . $mark . ')';
		foreach ( self::LINES as $name => $line ) {
			$text .= "\n" . $line[0] . ': ' . $values[ $name ];
		}
		return $text;
	}

	/**
	 * Reads a description. Anybody with access to the account can have written it.
	 *
	 * @param string $text Description.
	 * @return array{voice:string,speed:float,pitch:int,emotion:string}|null Null if it is not one of a voice of this model.
	 */
	private static function parse( string $text ): ?array {
		$values = array();
		foreach ( self::LINES as $name => list( $label, $pattern ) ) {
			// Every line once: two of them would leave open which one counts.
			if ( 1 !== preg_match_all( '/^' . $label . ':(.*)$/m', self::plain( $text ), $lines ) || ! preg_match( '/^' . $pattern . '$/D', trim( $lines[1][0] ) ) ) {
				return null;
			}
			$values[ $name ] = trim( $lines[1][0] );
		}
		if ( self::FORMAT !== (int) $values['format'] || ! in_array( $values['model'], array( FalDriver::SPEECH, FalDriver::ELEVEN ), true ) ) {
			return null;
		}
		return array(
			'voice'   => $values['voice'],
			'speed'   => round( (float) $values['speed'], 2 ),
			'pitch'   => (int) $values['pitch'],
			'emotion' => $values['emotion'],
		);
	}

	/**
	 * Fingerprint of a description.
	 *
	 * @param string $text Description.
	 */
	private static function version( string $text ): string {
		return md5( self::plain( $text ) );
	}

	/**
	 * A description without what a form may change in it.
	 *
	 * @param string $text Description.
	 */
	private static function plain( string $text ): string {
		return trim( str_replace( array( "\r\n", "\r" ), "\n", $text ) );
	}

	/**
	 * The error if the page shows something that is no longer so.
	 */
	private static function outdated(): \WP_Error {
		return NewsroomGuard::invalid( array( __( 'The state of this entry has changed in the meantime. Look at it again.', 'autonewshost' ) ) );
	}

	/**
	 * Forgets a choice once it is carried out, unless there is a newer one.
	 *
	 * @param int   $id     Staff id.
	 * @param mixed $choice Choice as read at the start.
	 */
	private static function done( int $id, mixed $choice ): void {
		if ( $choice ) {
			delete_post_meta( $id, self::CHOICE, $choice );
		}
	}

	/**
	 * Fields of a state in which nothing is waiting.
	 *
	 * @param string $state  State.
	 * @param string $reason Text for people.
	 * @return array{state:string,reason:string,again:int}
	 */
	private static function at_rest( string $state, string $reason = '' ): array {
		return array(
			'state'  => $state,
			'reason' => $reason,
			'again'  => 0,
		);
	}

	/**
	 * Nothing known.
	 *
	 * @return array<string,mixed>
	 */
	private static function blank(): array {
		return array(
			'state'  => '',
			'reason' => '',
			'again'  => 0,       // When the next attempt is due.
			'at'     => 0,       // When it was found current the last time.
			'note'   => '',      // Why the voice at fal could not be taken over with the character.
			'id'     => '',      // Id of the collection.
			'mark'   => '',      // Part of its description, to find it again.
			'open'   => 0,       // When making it was sent, until the outcome is clear.
			'remote' => '',      // Fingerprint of the description as left the last time.
			'trying' => '',      // The one it gets by a request whose outcome is unclear.
			'theirs' => array(), // What fal has instead, if it was changed there: voice (null if unreadable), usable, version.
		);
	}

	/**
	 * What is known about a person.
	 *
	 * @param int        $id Staff id.
	 * @param Connection $c  Connection.
	 * @return array<string,mixed> As from blank().
	 */
	private static function read( int $id, Connection $c ): array {
		return Shelf::read( $id, self::META, $c->id ) + self::blank();
	}

	/**
	 * Notes what is known.
	 *
	 * @param int                 $id    Staff id.
	 * @param Connection          $c     Connection.
	 * @param array<string,mixed> $known As from blank().
	 */
	private static function write( int $id, Connection $c, array $known ): void {
		Shelf::write( $id, self::META, $c->id, $known );
	}
}
