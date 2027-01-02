<?php
/**
 * A partner and what the newsroom agreed with it, without WordPress.
 *
 * @package Autonewshost
 */

use Autonewshost\Partner\Partner;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * What a partner starts with, what a mistaken field becomes, and when the newsroom may use a text.
 */
final class PartnerTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'absint' )->alias( static fn( $value ): int => abs( (int) $value ) );
		Functions\when( 'sanitize_key' )->alias( static fn( $value ): string => (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) );
		Functions\when( 'wp_strip_all_tags' )->alias( static fn( $value ): string => trim( strip_tags( (string) $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the stand-in for wp_strip_all_tags.
		Functions\when( 'sanitize_text_field' )->alias( static fn( $value ): string => trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) $value ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the stand-in for sanitize_text_field.
		Functions\when( 'sanitize_textarea_field' )->alias( static fn( $value ): string => trim( strip_tags( (string) $value ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- the stand-in for sanitize_textarea_field.
		Functions\when( 'esc_url_raw' )->alias( static fn( $value ): string => preg_match( '#^https?://#i', (string) $value ) ? (string) $value : '' );
		Functions\when( 'wp_timezone' )->justReturn( new DateTimeZone( 'Europe/Vienna' ) );
		Functions\when( '__' )->returnArg( 1 );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_a_new_partner_is_only_linked_and_never_counts(): void {
		$defaults = Partner::defaults();
		$this->assertSame( Partner::USE_LINK, $defaults['use'] );
		$this->assertFalse( $defaults['confirms'] );
		$this->assertFalse( $defaults['images'] );
		$this->assertTrue( $defaults['active'] );
		$this->assertSame( 0, $defaults['agreement_until'] );
	}

	public function test_a_use_nobody_offers_becomes_only_link(): void {
		$this->assertSame(
			Partner::USE_LINK,
			Partner::clean(
				array(
					'name' => 'Verein',
					'use'  => 'everything',
				)
			)['use']
		);
		$this->assertSame(
			Partner::USE_ACCEPT,
			Partner::clean(
				array(
					'name' => 'Verein',
					'use'  => 'accept',
				)
			)['use']
		);
		$this->assertSame(
			Partner::USE_MATERIAL,
			Partner::clean(
				array(
					'name' => 'Verein',
					'use'  => 'material',
				)
			)['use']
		);
	}

	public function test_pictures_without_a_text_for_the_credit_are_switched_off(): void {
		$clean = Partner::clean(
			array(
				'name'         => 'Verein',
				'images'       => true,
				'image_credit' => '',
			)
		);
		$this->assertFalse( $clean['images'] );

		$clean = Partner::clean(
			array(
				'name'         => 'Verein',
				'images'       => true,
				'image_credit' => 'Bild: %author% (%license%)',
			)
		);
		$this->assertTrue( $clean['images'] );
		$this->assertSame( 'Bild: %author% (%license%)', $clean['image_credit'] );
	}

	public function test_fields_are_cleaned_and_a_wrong_address_is_dropped(): void {
		$clean = Partner::clean(
			array(
				'name'    => '  <b>Verein</b>  für  Recherche ',
				'site'    => 'https://partner.example.org/',
				'contact' => '<script>x</script>Frau Muster',
				'note'    => '<p>Nur <b>Sonntags</b> erreichbar</p>',
			)
		);
		$this->assertSame( 'Verein für Recherche', $clean['name'] );
		$this->assertSame( 'https://partner.example.org/', $clean['site'] );
		$this->assertSame( 'xFrau Muster', $clean['contact'] );
		$this->assertSame( 'Nur Sonntags erreichbar', $clean['note'] );

		$this->assertSame(
			'',
			Partner::clean(
				array(
					'name' => 'Verein',
					'site' => 'javascript:alert(1)',
				)
			)['site']
		);
	}

	public function test_a_date_that_cannot_be_read_becomes_no_end(): void {
		$this->assertSame(
			0,
			Partner::clean(
				array(
					'name'            => 'Verein',
					'agreement_until' => 'irgendwann',
				)
			)['agreement_until']
		);
		$this->assertSame(
			0,
			Partner::clean(
				array(
					'name'            => 'Verein',
					'agreement_until' => '',
				)
			)['agreement_until']
		);
		$until = Partner::clean(
			array(
				'name'            => 'Verein',
				'agreement_until' => '2027-06-30',
			)
		)['agreement_until'];
		$this->assertSame( '2027-06-30', gmdate( 'Y-m-d', $until ) );
	}

	public function test_a_partner_is_used_only_as_far_as_it_was_agreed(): void {
		$link    = array(
			'name'            => 'Verein',
			'use'             => Partner::USE_LINK,
			'active'          => true,
			'agreement_until' => 0,
		);
		$accept  = array(
			'name'            => 'Verein',
			'use'             => Partner::USE_ACCEPT,
			'active'          => true,
			'agreement_until' => 0,
		);
		$expired = array(
			'name'            => 'Verein',
			'use'             => Partner::USE_ACCEPT,
			'active'          => true,
			'agreement_until' => 1000,
		);
		$off     = array(
			'name'            => 'Verein',
			'use'             => Partner::USE_ACCEPT,
			'active'          => false,
			'agreement_until' => 0,
		);

		$this->assertTrue( Partner::allows( $link, Partner::USE_LINK ) );
		$this->assertFalse( Partner::allows( $link, Partner::USE_ACCEPT ) );
		$this->assertFalse( Partner::allows( $link, Partner::USE_MATERIAL ) );
		$this->assertTrue( Partner::allows( $accept, Partner::USE_ACCEPT ) );
		$this->assertFalse( Partner::allows( $expired, Partner::USE_ACCEPT ) );
		$this->assertFalse( Partner::allows( $off, Partner::USE_LINK ) );
	}

	public function test_the_partner_is_named_with_its_address(): void {
		$this->assertSame(
			'Verein',
			Partner::attribution(
				array(
					'name' => 'Verein',
					'site' => '',
				)
			)
		);
		$this->assertSame(
			'Verein (https://partner.example.org/)',
			Partner::attribution(
				array(
					'name' => 'Verein',
					'site' => 'https://partner.example.org/',
				)
			)
		);
	}
}
