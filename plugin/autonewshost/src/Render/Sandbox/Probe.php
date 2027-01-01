<?php
/**
 * One short run that shows what a sandbox can do.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

use Autonewshost\Disclosure\Label;
use Autonewshost\Render\Core\RenderException;
use Autonewshost\Render\Core\RenderLimit;
use Autonewshost\Render\Core\Status;
use Autonewshost\Render\OpenHands\Package;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the fixed install command and a short example once, and checks what a render needs:
 * FFmpeg with drawtext, libx264 and aac, the font, the voice and the AI disclosure in the
 * picture and in the metadata. It is an order like any other: the limits apply and the costs
 * are counted. Only the button in the settings starts it.
 */
final class Probe {

	/** Name of the costs in the evaluation. */
	public const PURPOSE = 'sandbox_probe';

	/** Longest the probe may run and the longest time limit it asks for. */
	public const TIMEOUT = 1800;

	private const RESULT = 'out/probe.zip';
	private const MAX    = 20971520; // A short video and five stills.

	private const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';

	/**
	 * Runs the probe and checks its result.
	 *
	 * @param Driver $driver Provider.
	 * @return array{ok:bool,text:string,seconds:int}
	 * @throws RenderLimit     If the limits say the run has to wait.
	 * @throws RenderException If the sandbox cannot make a video with the disclosure.
	 */
	public function run( Driver $driver ): array {
		$label   = Label::for( Label::KIND_EPISODE, array( 'language' => 'de' ) );
		$overlay = (string) $label['overlay'];
		$words   = (string) $label['description'];
		$script  = self::script();
		$plan    = md5( $script . '|' . $overlay . '|' . $words );

		$files = array(
			array(
				'name' => 'setup/probe.sh',
				'text' => $script,
			),
			array(
				'name' => 'in/overlay.txt',
				'text' => $overlay,
			),
			array(
				'name' => 'in/words.txt',
				'text' => $words,
			),
			array(
				'name' => 'in/receipt.json',
				'text' => (string) wp_json_encode( array( 'plan' => $plan ) ),
			),
		);
		foreach ( Package::locate()->files() as $file ) {
			if ( 'install.py' === $file['name'] ) {
				$files[] = array( 'name' => 'setup/' . $file['name'] ) + $file;
			}
		}

		$sandbox = new Sandbox();
		$started = time();
		$handle  = $sandbox->start(
			$driver,
			new Task(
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
			)
		);
		try {
			$status = $sandbox->state( $handle );
			while ( in_array( $status->state, array( Status::RUNNING, Status::WAITING ), true ) && time() - $started < self::TIMEOUT ) {
				sleep( 5 );
				$status = $sandbox->state( $handle );
			}
			if ( Status::DONE !== $status->state ) {
				throw new RenderException(
					esc_html(
						sprintf(
							/* translators: %s: what the provider said */
							__( 'The probe did not finish: %s', 'autonewshost' ),
							'' === $status->message ? __( 'the sandbox gave no reason.', 'autonewshost' ) : $status->message
						)
					)
				);
			}
			$zip    = $sandbox->fetch( $handle );
			$target = get_temp_dir() . 'anh-probe-' . wp_generate_uuid4() . '.mp4';
			try {
				Proof::video( $zip, $plan, $overlay, $words, $target );
			} finally {
				wp_delete_file( $zip );
				wp_delete_file( $target );
			}
		} finally {
			$sandbox->close( $handle );
		}

		return array(
			'ok'      => true,
			'seconds' => max( 1, time() - $started ),
			'text'    => __( 'The probe passed: FFmpeg with drawtext, libx264 and aac, the font, the voice and the AI disclosure are there.', 'autonewshost' ),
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
