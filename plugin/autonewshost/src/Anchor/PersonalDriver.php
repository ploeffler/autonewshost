<?php
/**
 * An avatar service that films with the motion prompt of one person.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Render\Avatar\Request;
use Autonewshost\Render\Avatar\SoundDriver;
use Autonewshost\Render\Core\Status;

defined( 'ABSPATH' ) || exit;

/**
 * Hands everything on to the real driver. Only in the prompt of a video the sentence about
 * expression and movement is replaced; the rules for mouth, camera and picture stay.
 */
final class PersonalDriver implements SoundDriver {

	/**
	 * The sentence of Render\Avatar\Motion about expression and movement.
	 */
	private const GENERAL = 'Calm, trustworthy expression, natural blinking, subtle head movement, small nods on emphasis.';

	/**
	 * Constructor.
	 *
	 * @param SoundDriver $driver Real driver.
	 * @param string      $motion Expression and movement of the person, empty for the general ones.
	 */
	public function __construct( private readonly SoundDriver $driver, private readonly string $motion ) {}

	/**
	 * Puts the person's own sentences into a prompt.
	 *
	 * @param string $prompt Prompt from Render\Avatar\Motion.
	 * @param string $motion Expression and movement of the person.
	 */
	public static function personal( string $prompt, string $motion ): string {
		$motion = trim( $motion );
		if ( '' === $motion ) {
			return $prompt;
		}
		$motion .= preg_match( '/[.!?]$/', $motion ) ? '' : '.';
		return str_contains( $prompt, self::GENERAL ) ? str_replace( self::GENERAL, $motion, $prompt ) : $prompt . ' ' . $motion;
	}

	public function submit( Request $request, string $key ): string {
		$fields = array( 'motion' => self::personal( $request->motion, $this->motion ) ) + get_object_vars( $request );
		// The property names are the parameter names.
		return $this->driver->submit( new Request( ...$fields ), $key );
	}

	public function id(): string {
		return $this->driver->id();
	}

	public function label(): string {
		return $this->driver->label();
	}

	public function privacy_url(): string {
		return $this->driver->privacy_url();
	}

	public function poll( string $remote, string $key ): Status {
		return $this->driver->poll( $remote, $key );
	}

	public function download( string $remote, string $key, string $path ): void {
		$this->driver->download( $remote, $key, $path );
	}

	public function cancel( string $remote, string $key ): void {
		$this->driver->cancel( $remote, $key );
	}

	public function models(): array {
		return $this->driver->models();
	}

	public function speech(): array {
		return $this->driver->speech();
	}

	public function prices_from(): string {
		return $this->driver->prices_from();
	}

	public function speak( string $text, string $language, string $voice, string $key ): string {
		return $this->driver->speak( $text, $language, $voice, $key );
	}
}
