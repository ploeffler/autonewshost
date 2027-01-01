<?php
/**
 * One short run that shows what a sandbox can do.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Disclosure\Label;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\OpenHands\Package;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the fixed install command and a short example once, and checks what a render needs:
 * FFmpeg with drawtext, libx264 and aac, the font, the voice and the AI disclosure in the
 * picture and in the metadata. It is an order like any other: the limits apply and the costs
 * are counted. Only the button in the settings starts it, and no request waits for it: one call
 * starts the order, and the page asks for the next step until the result is there.
 */
final class Probe {

	/** Name of the costs in the evaluation. */
	public const PURPOSE = 'sandbox_probe';

	/** Longest the probe may run and the longest time limit it asks for. */
	public const TIMEOUT = 1800;

	private const OPTION = 'anh_sandbox_probe_';
	private const RESULT = 'out/probe.zip';
	private const MAX    = 20971520; // A short video and five stills.

	private const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';

	/** How it stands. */
	private const RUN  = 'run';
	private const TAKE = 'take';
	private const DONE = 'done';
	private const BAD  = 'failed';

	/**
	 * Name of the option of a provider.
	 *
	 * @param string $driver Id of the driver.
	 */
	public static function option( string $driver ): string {
		return self::OPTION . $driver;
	}

	/**
	 * Plans the run: starts the order, unless one is on its way already.
	 *
	 * @param Driver $driver Provider.
	 */
	public static function begin( Driver $driver ): void {
		$state = self::state( $driver->id() );
		if ( $state && in_array( (string) $state['step'], array( self::RUN, self::TAKE ), true ) ) {
			return; // Already running.
		}
		try {
			$handle = ( new Sandbox() )->start( $driver, self::task() );
		} catch ( \Throwable $error ) {
			self::save(
				$driver->id(),
				array(
					'step' => self::BAD,
					'text' => self::reason( $error ),
				)
			);
			return;
		}
		self::save(
			$driver->id(),
			array(
				'step'    => self::RUN,
				'handle'  => $handle,
				'started' => time(),
				'text'    => __( 'The probe is running in the sandbox.', 'autonewshost' ),
			)
		);
	}

	/**
	 * Does the next step: looks at the order, then fetches and checks what came out.
	 *
	 * @param Driver $driver Provider.
	 */
	public static function advance( Driver $driver ): void {
		$state = self::state( $driver->id() );
		if ( ! $state || ! in_array( (string) $state['step'], array( self::RUN, self::TAKE ), true ) ) {
			return;
		}
		$sandbox = new Sandbox();
		$handle  = (string) $state['handle'];
		try {
			if ( self::RUN === $state['step'] ) {
				$status = $sandbox->state( $handle );
				if ( Status::FAILED === $status->state ) {
					/* translators: %s: what the provider said */
					throw new RenderException( esc_html( sprintf( __( 'The probe did not finish: %s', 'autonewshost' ), '' === $status->message ? __( 'the sandbox gave no reason.', 'autonewshost' ) : $status->message ) ) );
				}
				if ( Status::DONE !== $status->state ) {
					if ( time() - (int) $state['started'] > self::TIMEOUT ) {
						/* translators: %d: minutes */
						throw new RenderException( esc_html( sprintf( __( 'The probe did not finish within %d minutes.', 'autonewshost' ), (int) ( self::TIMEOUT / 60 ) ) ) );
					}
					return; // The page asks again.
				}
				self::save(
					$driver->id(),
					array(
						'step' => self::TAKE,
						'text' => __( 'The result is there and is being checked.', 'autonewshost' ),
					) + $state
				);
				return;
			}

			$zip    = $sandbox->fetch( $handle );
			$target = get_temp_dir() . 'anh-probe-' . wp_generate_uuid4() . '.mp4';
			try {
				Proof::video( $zip, self::plan(), self::overlay(), self::words(), $target );
			} finally {
				wp_delete_file( $zip );
				wp_delete_file( $target );
			}
			self::save(
				$driver->id(),
				array(
					'step'    => self::DONE,
					'text'    => __( 'The probe passed: FFmpeg with drawtext, libx264 and aac, the font, the voice and the AI disclosure are there.', 'autonewshost' ),
					'seconds' => max( 1, time() - (int) $state['started'] ),
				)
			);
			$sandbox->close( $handle );
		} catch ( \Throwable $error ) {
			self::save(
				$driver->id(),
				array(
					'step' => self::BAD,
					'text' => self::reason( $error ),
				)
			);
			try {
				$sandbox->close( $handle );
			} catch ( \Throwable $second ) {
				unset( $second ); // Nothing is left to do about it.
			}
		}
	}

	/**
	 * How it stands, in words for the page.
	 *
	 * @param string $id Id of the driver.
	 * @return array{text:string,running:bool,ok:bool,failed:bool,seconds:int}
	 */
	public static function view( string $id ): array {
		$state = self::state( $id );
		$step  = $state ? (string) $state['step'] : '';
		return array(
			'text'    => $state ? (string) $state['text'] : '',
			'running' => in_array( $step, array( self::RUN, self::TAKE ), true ),
			'ok'      => self::DONE === $step,
			'failed'  => self::BAD === $step,
			'seconds' => $state ? (int) $state['seconds'] : 0,
		);
	}

	/**
	 * Forgets the run of a provider.
	 *
	 * @param string $id Id of the driver.
	 */
	public static function forget( string $id ): void {
		delete_option( self::option( $id ) );
	}

	/**
	 * The order of the probe: the fixed script, the disclosure and the render scripts.
	 */
	private static function task(): Task {
		$files = array(
			array(
				'name' => 'setup/probe.sh',
				'text' => self::script(),
			),
			array(
				'name' => 'in/overlay.txt',
				'text' => self::overlay(),
			),
			array(
				'name' => 'in/words.txt',
				'text' => self::words(),
			),
			array(
				'name' => 'in/receipt.json',
				'text' => (string) wp_json_encode( array( 'plan' => self::plan() ) ),
			),
		);
		foreach ( Package::locate()->files() as $file ) {
			if ( 'install.py' === $file['name'] ) {
				$files[] = array( 'name' => 'setup/' . $file['name'] ) + $file;
			}
		}
		return new Task(
			$files,
			'sh setup/probe.sh',
			self::RESULT,
			self::MAX,
			self::TIMEOUT,
			EpisodeTask::HOSTS,
			'',
			0,
			0,
			0,
			self::PURPOSE
		);
	}

	/**
	 * Tells a result apart from the one of another order.
	 */
	private static function plan(): string {
		return md5( self::script() . '|' . self::overlay() . '|' . self::words() );
	}

	/**
	 * The AI disclosure that has to be in the picture.
	 */
	private static function overlay(): string {
		return (string) Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) )['overlay'];
	}

	/**
	 * The AI disclosure that has to be in the metadata.
	 */
	private static function words(): string {
		return (string) Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) )['description'];
	}

	/**
	 * Why it did not work, without a key.
	 *
	 * @param \Throwable $error Error.
	 */
	private static function reason( \Throwable $error ): string {
		return $error instanceof RenderException ? $error->getMessage() : __( 'The provider did not answer.', 'autonewshost' );
	}

	/**
	 * Stored state with all fields.
	 *
	 * @param string $id Id of the driver.
	 * @return array<string,mixed>|null
	 */
	private static function state( string $id ): ?array {
		$state = get_option( self::option( $id ) );
		if ( ! is_array( $state ) ) {
			return null;
		}
		return $state + array(
			'step'    => '',
			'handle'  => '',
			'started' => 0,
			'text'    => '',
			'seconds' => 0,
		);
	}

	/**
	 * Stores the state.
	 *
	 * @param string              $id    Id of the driver.
	 * @param array<string,mixed> $state State.
	 */
	private static function save( string $id, array $state ): void {
		update_option(
			self::option( $id ),
			$state + array(
				'handle'  => '',
				'started' => 0,
				'seconds' => 0,
			),
			false
		);
	}

	/**
	 * The fixed command of the probe. Nothing in it comes from people or from a model.
	 */
	private static function script(): string {
		return implode(
			"\n",
			array(
				'#!/bin/sh',
				'set -e',
				'python3 setup/install.py',
				'python3 -c "import piper"',
				'FONT="' . self::FONT . '"',
				'test -f "$FONT"',
				'ffmpeg -hide_banner -loglevel error -y -f lavfi -i color=c=black:s=1280x720:d=1'
					. ' -vf "drawtext=fontfile=$FONT:expansion=none:fontcolor=white:textfile=in/overlay.txt:fontsize=h/28'
					. ':box=1:boxcolor=black@0.7:boxborderw=12:x=w-text_w-h/30:y=h-text_h-h/30,format=yuv420p"'
					. ' -frames:v 1 out/still.png',
				'ffmpeg -hide_banner -loglevel error -y -f lavfi -i color=c=black:s=1280x720:d=2'
					. ' -f lavfi -i sine=frequency=440:duration=2 -c:v libx264 -pix_fmt yuv420p -c:a aac -shortest'
					. ' -metadata comment="$(cat in/words.txt)" out/media.mp4',
				'n=1',
				'while [ "$n" -le 5 ]; do cp out/still.png "out/still-$n.png"; n=$((n+1)); done',
				'cp in/receipt.json out/receipt.json',
				'python3 -m zipfile -c ' . self::RESULT . ' out/receipt.json out/still-1.png out/still-2.png out/still-3.png out/still-4.png out/still-5.png out/media.mp4',
				'',
			)
		);
	}
}
