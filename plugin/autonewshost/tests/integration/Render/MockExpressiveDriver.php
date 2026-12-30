<?php
/**
 * Avatar service whose voices can be changed, for tests; no network.
 *
 * @package Autonewshost
 */

use Autonewshost\Render\Avatar\Expressive;

require_once __DIR__ . '/MockSoundDriver.php';

/**
 * Notes the settings of each sound as a third value.
 */
final class MockExpressiveDriver extends MockSoundDriver implements Expressive {

	public function voice_limits(): array {
		return array(
			'speed'    => array( 0.5, 2.0 ),
			'pitch'    => array( -12, 12 ),
			'emotions' => array( 'neutral', 'happy' ),
		);
	}

	public function speak_as( string $text, string $language, string $voice, array $settings, string $key ): string {
		$id                    = $this->speak( $text, $language, $voice, $key );
		$this->sounds[ $id ][] = $settings;
		return $id;
	}
}
