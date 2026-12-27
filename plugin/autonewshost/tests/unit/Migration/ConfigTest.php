<?php
/**
 * Reading the configuration of the former Python version.
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- test files.

use Autonewshost\Migration\Config;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubs(
			array(
				'sanitize_text_field' => static fn( $v ) => trim( strip_tags( (string) $v ) ),
				'sanitize_key'        => static fn( $v ) => preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $v ) ),
				'sanitize_title'      => static fn( $v ) => preg_replace( '/[^a-z0-9_-]+/', '-', strtolower( (string) $v ) ),
				'get_locale'          => static fn() => 'de_AT',
				'wp_timezone_string'  => static fn() => 'Europe/Vienna',
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * One of the files in the repository.
	 *
	 * @return array<string,mixed>
	 */
	private function example( string $name ): array {
		return json_decode( file_get_contents( dirname( ANH_DIR, 2 ) . '/' . $name ), true );
	}

	public function test_show_example_becomes_newsroom_presenters_and_shows(): void {
		$result = Config::read( $this->example( 'config.shows.example.json' ) );

		$this->assertSame( 'PersonalNewsHost', $result['newsroom']['name'] );
		$this->assertSame( 'Willkommen bei PersonalNewsHost. Hier sind die Nachrichten.', $result['newsroom']['style']['greeting'] );
		$this->assertSame( array( 'newshost', 'tech' ), array_keys( $result['presenters'] ) );
		$this->assertSame( 'de_DE-thorsten-high', $result['presenters']['tech']['voice'] );
		$this->assertSame( array( 'main', 'technology' ), array_keys( $result['shows'] ) );
		$this->assertSame( 'Technik kompakt', $result['shows']['technology']['data']['title'] );
		$this->assertSame( 'short', $result['shows']['technology']['data']['format'] );
		$this->assertSame( array( 'tech', 'newshost' ), $result['shows']['technology']['presenters'] );
		$this->assertNull( $result['shows']['technology']['schedule'] );
	}

	public function test_automation_becomes_a_schedule_that_is_off(): void {
		$result   = Config::read( $this->example( 'config.json' ) );
		$schedule = $result['shows']['main']['schedule'];

		$this->assertFalse( $schedule['enabled'] );
		$this->assertSame( array( '00:00', '03:00', '06:00', '09:00', '12:00', '15:00', '18:00', '21:00' ), $schedule['times'] );
		$this->assertSame( array( 'website', 'telegram' ), $result['shows']['main']['data']['channels'] );
		$this->assertSame( array( '' ), array_keys( $result['presenters'] ) );
	}

	public function test_every_top_level_setting_is_taken_over_or_listed(): void {
		foreach ( array( 'config.json', 'config.example.json', 'config.shows.example.json' ) as $name ) {
			$config = $this->example( $name );
			$result = Config::read( $config );
			$read   = array( 'title', 'language', 'max_items', 'target_duration_seconds', 'category_filter', 'source_policy', 'telegram', 'automation', 'presenter_settings', 'hosts', 'shows' );
			foreach ( array_diff( array_keys( $config ), $read ) as $key ) {
				$this->assertContains( $key, $result['not_imported'], "$name: $key" );
			}
		}
		$this->assertContains( 'shows.technology.studio_id', $result['not_imported'] );
		$this->assertContains( 'feeds', $result['not_imported'] );
	}

	public function test_report_holds_no_values_of_unused_settings(): void {
		$result = Config::read(
			array(
				'title'       => 'News',
				'api_token'   => 'sk-very-secret',
				'telegram'    => array(
					'enabled'   => true,
					'bot_token' => '123:secret',
				),
				'providers'   => array( array( 'secret_name' => 'MY_KEY' ) ),
				'feed_weight' => array( 'https://user:pass@example.org/feed' => 1 ),
			)
		);

		$this->assertContains( 'api_token', $result['not_imported'] );
		$this->assertContains( 'telegram.bot_token', $result['not_imported'] );
		$this->assertStringNotContainsString( 'secret', json_encode( $result['shows'] ) . json_encode( $result['newsroom'] ) );
		$this->assertStringNotContainsString( 'sk-very', json_encode( $result ) );
		$this->assertStringNotContainsString( 'pass@', json_encode( $result ) );
	}

	public function test_broken_values_are_reported_and_skipped(): void {
		$result = Config::read(
			array(
				'title'      => array( 'x' ),
				'hosts'      => array( 'a' => array( 'voice_model' => '../../etc' ) ),
				'automation' => array( 'interval_hours' => 5 ),
				'shows'      => array(
					'no object',
					array(
						'id'       => 'x',
						'title'    => 'Same',
						'host_id'  => 'nobody',
						'language' => array(),
					),
					array(
						'id'    => 'y',
						'title' => 'Same',
					),
				),
			)
		);

		$this->assertSame( array(), $result['presenters'] );
		$this->assertSame( array( 'Same', 'Same (y)' ), array_column( array_column( $result['shows'], 'data' ), 'title' ) );
		$this->assertNull( $result['shows']['x']['schedule'] );
		$this->assertCount( 5, $result['notes'] );
	}
}
