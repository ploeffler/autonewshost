<?php
/**
 * Logics of the specialist editors, without WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\OnThisDay\Settings as OnThisDay;
use Autonewshost\Saying\Settings as Saying;
use Autonewshost\Special\Logics;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class PartnerSettings {

	public const META = '_anh_partner';

		/**
		 * @return array<string,mixed>
		 */
	public static function defaults(): array {
			return array( 'partner' => '' );
	}

		/**
		 * @param array<string,mixed> $input Fields, raw.
		 * @return array<string,mixed>
		 */
	public static function clean( array $input ): array {
			return array( 'partner' => (string) ( $input['partner'] ?? '' ) );
	}
}

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class BrokenSettings {

	public const META = '';

		/**
		 * @return array<string,mixed>
		 */
	public static function defaults(): array {
			return array();
	}

		/**
		 * @param array<string,mixed> $input Fields, raw.
		 * @return array<string,mixed>
		 */
	public static function clean( array $input ): array {
			return $input;
	}
}

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
final class LogicsTest extends TestCase {

	protected function setUp(): void {
			parent::setUp();
			Monkey\setUp();
			Functions\when( 'apply_filters' )->justReturn( array() );
			Functions\when( '__' )->returnArg( 1 );
	}

	protected function tearDown(): void {
			Monkey\tearDown();
			parent::tearDown();
	}

	public function test_the_three_logics_of_this_version_are_there(): void {
			$this->assertSame( array( 'saying', 'weather', 'on_this_day' ), Logics::ids() );
			$this->assertTrue( Logics::has( 'saying' ) );
			$this->assertFalse( Logics::has( 'unknown' ) );
			$this->assertSame( 'weather', Logics::source( 'weather' ) );
			$this->assertSame( 'unknown', Logics::label( 'unknown' ) );
	}

	public function test_a_logic_names_its_settings_class_and_its_meta_key(): void {
			$this->assertSame( Saying::class, Logics::settings_class( 'saying' ) );
			$this->assertSame( Saying::META, Logics::meta( 'saying' ) );
			$this->assertSame( OnThisDay::META, Logics::meta( 'on_this_day' ) );
			$this->assertSame( 'saying', Logics::for_meta( Saying::META ) );
			$this->assertSame( 'weather', Logics::for_source( 'weather' ) );
			$this->assertSame( '', Logics::for_source( 'unknown' ) );
	}

	public function test_the_filter_adds_a_further_logic(): void {
			Functions\when( 'apply_filters' )->justReturn(
				array(
					'partner' => array(
						'label'    => 'Partner newsroom',
						'source'   => 'partner',
						'settings' => PartnerSettings::class,
					),
				)
			);
			$this->assertTrue( Logics::has( 'partner' ) );
			$this->assertSame( 'Partner newsroom', Logics::label( 'partner' ) );
			$this->assertSame( 'partner', Logics::for_source( 'partner' ) );
			$this->assertSame( PartnerSettings::META, Logics::meta( 'partner' ) );
			$this->assertSame( array( 'partner' => '' ), Logics::defaults( 'partner' ) );
			$this->assertSame(
				array( 'partner' => 'x' ),
				Logics::clean(
					'partner',
					array(
						'partner' => 'x',
						'other'   => 'y',
					)
				)
			);
	}

	public function test_an_entry_of_the_filter_that_does_not_fit_is_left_out(): void {
			Functions\when( 'apply_filters' )->justReturn(
				array(
					'no_label'   => array(
						'source'   => 'partner',
						'settings' => PartnerSettings::class,
					),
					'bad_source' => array(
						'label'    => 'Partner',
						'source'   => 'Partner Newsroom',
						'settings' => PartnerSettings::class,
					),
					'no_class'   => array(
						'label'    => 'Partner',
						'source'   => 'partner',
						'settings' => 'Autonewshost\Special\Missing',
					),
					'empty_meta' => array(
						'label'    => 'Partner',
						'source'   => 'partner',
						'settings' => BrokenSettings::class,
					),
					'Bad Id'     => array(
						'label'    => 'Partner',
						'source'   => 'partner',
						'settings' => PartnerSettings::class,
					),
					'weather'    => array(
						'label'    => 'Weather again',
						'source'   => 'weather',
						'settings' => PartnerSettings::class,
					),
				)
			);
			$this->assertSame( array( 'saying', 'weather', 'on_this_day' ), Logics::ids() );
	}
}
