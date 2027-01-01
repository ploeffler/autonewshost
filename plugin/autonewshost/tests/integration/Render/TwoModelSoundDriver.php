<?php
/**
 * Avatar service with two models and two picture sizes, for tests; no network.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

require_once __DIR__ . '/MockSoundDriver.php';

/**
 * Like MockSoundDriver, but with a second model and a second picture size, so that a choice of a
 * newsroom or a show can be seen in the video and in the price (issue #589).
 */
class TwoModelSoundDriver extends MockSoundDriver {

	public const OTHER = 'mock-30';

	public function models(): array {
		return array(
			self::MODEL => array(
				'label'          => 'Mock 15',
				'usd_per_minute' => 6.0,
				'max_seconds'    => 15,
				'max_known'      => true,
				'sizes'          => array(
					'320x180'  => array( 'label' => 'Klein' ),
					'1280x720' => array( 'label' => 'Groß' ),
				),
			),
			self::OTHER => array(
				'label'          => 'Mock 30',
				'usd_per_minute' => 9.0,
				'max_seconds'    => 30,
				'max_known'      => true,
				'sizes'          => array(
					'320x180' => array( 'label' => 'Klein' ),
				),
			),
		);
	}
}
