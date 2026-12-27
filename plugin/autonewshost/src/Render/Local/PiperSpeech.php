<?php
/**
 * Speech with Piper on this server.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Local;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

/**
 * The text goes to Piper on standard input, never into the command line.
 */
final class PiperSpeech implements Speech {

	/**
	 * Voice per language if the presenter has none, the same as in worker/.
	 */
	private const DEFAULTS = array(
		'de' => 'de_DE-thorsten-medium',
		'en' => 'en_US-joe-medium',
	);

	/**
	 * Constructor.
	 *
	 * @param Host    $host    Programs and voices.
	 * @param Process $process Starts programs.
	 */
	public function __construct( private readonly Host $host, private readonly Process $process ) {}

	public function unavailable_reason(): string {
		if ( '' === $this->host->piper() ) {
			return 'Piper is not installed.';
		}
		return $this->host->voices() ? '' : 'No Piper voice is installed.';
	}

	public function synthesize( string $text, string $language, string $voice, string $target, int $timeout ): void {
		$model = $this->host->voices_dir() . '/' . $this->voice( $language, $voice ) . '.onnx';
		$this->process->run(
			array( $this->host->piper(), '-m', $model, '-f', $target ),
			$timeout,
			'',
			(string) preg_replace( '/\s+/u', ' ', $text ) . "\n"
		);
	}

	/**
	 * An installed voice of the right language: the wanted one, else the default, else
	 * any other. Only names from the list of installed voices are used.
	 *
	 * @param string $language de or en.
	 * @param string $wanted   Voice of the presenter.
	 * @throws RenderException If there is no voice of this language.
	 */
	public function voice( string $language, string $wanted ): string {
		$installed = $this->host->voices();
		$fitting   = array_values( array_filter( $installed, static fn( string $v ): bool => str_starts_with( $v, $language . '_' ) ) );
		// A voice named like "en_…" is not used for another language.
		if ( in_array( $wanted, $installed, true )
			&& ( in_array( $wanted, $fitting, true ) || ! preg_match( '/^[a-z]{2}_/', $wanted ) ) ) {
			return $wanted;
		}
		if ( in_array( self::DEFAULTS[ $language ] ?? '', $fitting, true ) ) {
			return self::DEFAULTS[ $language ];
		}
		if ( ! $fitting ) {
			throw new RenderException( esc_html( 'No Piper voice for the language "' . $language . '" is installed.' ) );
		}
		return $fitting[0];
	}
}
