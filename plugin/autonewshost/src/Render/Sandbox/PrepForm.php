<?php
/**
 * "Initialize", "Rebuild", "Remove" and "Probe" for the sandbox of a provider.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;

defined( 'ABSPATH' ) || exit;

/**
 * The buttons below the settings of a sandbox. Nothing happens without a click: an installation
 * that is in use keeps running as before, and an order sets up what is missing by itself. No
 * request waits for the provider: a click does one step, and the page asks for the next one until
 * it is done, as the first start of OpenHands does.
 */
final class PrepForm {

	public const ACTION = 'anh_sandbox_prep';

	private const NOTE = 'anh_sandbox_prep_note_';

	/** Seconds between two steps that the page asks for. */
	private const NEXT = 3;

	/**
	 * The preparable drivers by id.
	 *
	 * @return array<string,Preparable>
	 */
	public static function drivers(): array {
		$found = array();
		foreach ( Drivers::all() as $id => $driver ) {
			if ( $driver instanceof Preparable ) {
				$found[ $id ] = $driver;
			}
		}
		return $found;
	}

	/**
	 * Takes a click, does one step and redirects back to the section.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, null ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer() ran.
		$id   = sanitize_key( NewsroomGuard::text( $_POST['driver'] ?? '' ) );
		$todo = sanitize_key( NewsroomGuard::text( $_POST['todo'] ?? '' ) );
		$sure = ! empty( $_POST['confirm'] );
		// phpcs:enable
		$driver = self::drivers()[ $id ] ?? null;
		if ( ! $driver ) {
			self::back( '', false, __( 'Unknown sandbox.', 'autonewshost' ) );
		}
		$busy = ( new Sandbox() )->open( $id ) > 0;

		try {
			if ( 'prepare' === $todo || 'rebuild' === $todo ) {
				if ( ! $driver->available()->ok ) {
					self::back( $id, false, __( 'Nothing prepared: switch the sandbox on and choose its connection first.', 'autonewshost' ) );
				}
				if ( 'rebuild' === $todo && ! $sure ) {
					self::back( $id, false, __( 'Nothing rebuilt: please confirm that the old one may be removed first.', 'autonewshost' ) );
				}
				if ( 'rebuild' === $todo && $busy ) {
					self::back( $id, false, __( 'Nothing rebuilt: a render is running in this sandbox. Try again when it is done.', 'autonewshost' ) );
				}
				Prepare::begin( $driver, 'rebuild' === $todo );
				$view = Prepare::advance( $driver );
				self::back( $id, Prep::READY === $view['state'], $view['text'] );
			}
			if ( 'remove' === $todo ) {
				if ( ! $sure ) {
					self::back( $id, false, __( 'Nothing removed: please confirm first.', 'autonewshost' ) );
				}
				if ( $busy ) {
					self::back( $id, false, __( 'Nothing removed: a render is running in this sandbox. Try again when it is done.', 'autonewshost' ) );
				}
				$driver->discard();
				Prepare::forget( $id );
				Probe::forget( $id );
				self::back( $id, true, __( 'Removed what this plugin had set up at the provider.', 'autonewshost' ) );
			}
			if ( 'probe' === $todo ) {
				if ( ! $driver->available()->ok ) {
					self::back( $id, false, __( 'Nothing probed: switch the sandbox on and choose its connection first.', 'autonewshost' ) );
				}
				Probe::begin( $driver );
				Probe::advance( $driver );
				$probe = Probe::view( $id );
				self::back( $id, $probe['ok'], $probe['text'] );
			}
			self::back( $id, false, __( 'Nothing done: the request was not understood.', 'autonewshost' ) );
		} catch ( RenderLimit $limit ) {
			self::back( $id, false, $limit->getMessage() );
		} catch ( RenderException $error ) {
			self::back( $id, false, $error->getMessage() );
		}
	}

	/**
	 * Prints the state and the buttons of one provider.
	 *
	 * @param string $id     Id of the driver.
	 * @param bool   $on     Whether the sandbox is switched on, which includes the data protection note.
	 * @param bool   $probe  Whether the way to a video is set up, so that a probe makes sense.
	 */
	public static function render( string $id, bool $on, bool $probe ): void {
		$driver = self::drivers()[ $id ] ?? null;
		if ( ! $driver ) {
			return;
		}
		$note = self::take_note();
		if ( $note ) {
			echo '<div class="notice notice-' . ( $note['ok'] ? 'success' : 'error' ) . ' inline"><p>' . esc_html( $note['text'] ) . '</p></div>';
		}
		$view  = Prepare::view( $driver );
		$tried = Probe::view( $id );
		echo '<h3>' . esc_html__( 'Prepare the sandbox', 'autonewshost' ) . '</h3>';
		echo '<p class="fc-starts fc-starts-' . esc_attr( self::tone( $view['state'] ) ) . '">' . esc_html( $view['text'] ) . '</p>';
		if ( '' !== $tried['text'] ) {
			echo '<p class="fc-starts fc-starts-' . esc_attr( $tried['failed'] ? 'bad' : ( $tried['running'] ? 'wait' : 'ok' ) ) . '">' . esc_html( $tried['text'] ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'Setting it up asks no model and starts no container, so it costs nothing according to the documentation of the providers. That is not yet confirmed at a real account. Without preparing, the first order sets everything up by itself, as before.', 'autonewshost' ) . '</p>';
		if ( ! $on ) {
			return;
		}
		$blocked = $view['running'] || $tried['running'] ? array( 'disabled' => 'disabled' ) : null;

		// One step per request: the page asks for the next one until the run is done.
		if ( $view['running'] ) {
			self::form( $id, 'prepare', '', __( 'Continue', 'autonewshost' ), null, true );
		} else {
			self::form( $id, 'prepare', '', $view['failed'] ? __( 'Try again', 'autonewshost' ) : __( 'Initialize', 'autonewshost' ), null );
		}
		self::form(
			$id,
			'rebuild',
			__( 'Yes, remove the old one and build it anew.', 'autonewshost' ),
			__( 'Rebuild', 'autonewshost' ),
			$blocked
		);
		self::form(
			$id,
			'remove',
			__( 'Yes, remove what this plugin set up at the provider.', 'autonewshost' ),
			__( 'Remove', 'autonewshost' ),
			$blocked
		);
		if ( $probe ) {
			if ( $tried['running'] ) {
				self::form( $id, 'probe', '', __( 'Continue', 'autonewshost' ), null, true );
				return;
			}
			$ceiling = $driver->ceiling( new Task( array(), 'true', 'out/probe.zip', 1, Probe::TIMEOUT ) );
			self::form(
				$id,
				'probe',
				sprintf(
					/* translators: %s: amount in US dollars */
					__( 'A probe run costs up to %s US dollars and counts against the limits.', 'autonewshost' ),
					number_format_i18n( max( 0, $ceiling ) / 1000000, 2 )
				),
				__( 'Probe run', 'autonewshost' ),
				$blocked
			);
		}
	}

	/**
	 * One button with its form.
	 *
	 * @param string                    $id      Id of the driver.
	 * @param string                    $todo    What the click does.
	 * @param string                    $note    Text next to the button.
	 * @param string                    $label   Text of the button.
	 * @param array<string,string>|null $blocked Attributes that block the button, null for none.
	 * @param bool                      $ask     Whether the page sends the form again by itself.
	 */
	private static function form( string $id, string $todo, string $note, string $label, ?array $blocked = null, bool $ask = false ): void {
		$name = 'anh-prep-' . $todo . '-' . $id;
		echo '<form method="post"' . ( $ask ? ' id="' . esc_attr( $name ) . '"' : '' ) . ' action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fc-inline">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="driver" value="' . esc_attr( $id ) . '">';
		echo '<input type="hidden" name="todo" value="' . esc_attr( $todo ) . '">';
		wp_nonce_field( self::ACTION );
		if ( 'rebuild' === $todo || 'remove' === $todo ) {
			echo '<label class="fc-confirm"><input type="checkbox" name="confirm" value="1" required> ' . esc_html( $note ) . '</label> ';
		} elseif ( '' !== $note ) {
			echo '<span class="description">' . esc_html( $note ) . '</span> ';
		}
		submit_button( $label, 'secondary', 'submit', false, $blocked );
		echo '</form>';
		if ( $ask ) {
			wp_print_inline_script_tag( 'setTimeout(function(){var f=document.getElementById(' . wp_json_encode( $name ) . ');if(f){f.submit();}},' . ( self::NEXT * 1000 ) . ');' );
		}
	}

	/**
	 * How the state looks: green when it is ready, red after a failure, grey otherwise.
	 *
	 * @param string $state State of Prep.
	 */
	private static function tone( string $state ): string {
		return match ( $state ) {
			Prep::READY     => 'ok',
			Prep::FAILED    => 'bad',
			Prep::STALE     => 'bad',
			Prep::PREPARING => 'wait',
			default         => 'none',
		};
	}

	/**
	 * Keeps the message for the next screen and goes back to the section.
	 *
	 * @param string $id   Id of the driver, empty for the top of the page.
	 * @param bool   $ok   Whether it worked.
	 * @param string $text What to say.
	 */
	private static function back( string $id, bool $ok, string $text ): void {
		set_transient(
			self::NOTE . get_current_user_id(),
			array(
				'ok'   => $ok,
				'text' => $text,
			),
			MINUTE_IN_SECONDS * 5
		);
		wp_safe_redirect( Backend::url( Backend::CONNECTIONS, '' === $id ? '' : 'sandbox-' . $id ) );
		exit;
	}

	/**
	 * Returns and forgets the message of the last click.
	 *
	 * @return array{ok:bool,text:string}|null
	 */
	private static function take_note(): ?array {
		$key  = self::NOTE . get_current_user_id();
		$note = get_transient( $key );
		if ( ! is_array( $note ) ) {
			return null;
		}
		delete_transient( $key );
		return array(
			'ok'   => ! empty( $note['ok'] ),
			'text' => (string) ( $note['text'] ?? '' ),
		);
	}
}
