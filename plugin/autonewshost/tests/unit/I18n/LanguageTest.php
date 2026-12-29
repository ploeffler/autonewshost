<?php
/**
 * Tests for languages, profiles and default voices.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\I18n;

use Autonewshost\I18n\Language;
use Autonewshost\I18n\Module;
use Autonewshost\I18n\Profile;
use Autonewshost\I18n\Voices;
use Autonewshost\Script\Guard;
use Autonewshost\Script\Normalizer;
use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase {

	public function test_codes_and_locales_become_one_code(): void {
		$this->assertSame( 'de', Language::of( '' ) );
		$this->assertSame( 'de', Language::of( 'de_AT' ) );
		$this->assertSame( 'en', Language::of( 'EN-us' ) );
		$this->assertSame( 'fr', Language::of( 'fr' ) );
		$this->assertSame( 'de', Language::of( 'x!' ) );
		$this->assertSame( 'French', Language::name( 'fr' ) );
		$this->assertStringContainsString( 'eo', Language::name( 'eo' ) );
	}

	public function test_every_profile_has_the_same_phrases(): void {
		$keys = array_keys( Profile::texts( 'de' ) );
		foreach ( array( 'en', 'fr', 'es', 'it', 'eo' ) as $language ) {
			$this->assertSame( $keys, array_keys( Profile::texts( $language ) ), $language );
		}
		foreach ( array( 'en', 'fr', 'es', 'it' ) as $language ) {
			$this->assertSame( array_keys( Profile::texts( 'de' )['ratings'] ), array_keys( Profile::texts( $language )['ratings'] ), $language );
		}
	}

	public function test_a_rating_without_a_warning_phrase_cannot_be_told(): void {
		$this->assertTrue( Profile::can_say( 'fr', 'single' ) );
		$this->assertTrue( Profile::can_say( 'eo', 'multiple' ) );
		$this->assertFalse( Profile::can_say( 'eo', 'single' ) );
		$this->assertFalse( Profile::can_say( 'eo', 'contradictory' ) );
	}

	public function test_other_languages_keep_figures_and_are_still_cleaned(): void {
		$this->assertSame(
			'La ville compte 12 000 habitants.',
			Normalizer::speakable( '<p>La ville compte 12 000 habitants (recensement). https://example.org/x</p>', 'fr' )
		);
	}

	public function test_guard_of_other_languages_finds_new_figures_and_names(): void {
		$material = 'Le maire de Lyon annonce 1.200 logements.';
		$this->assertSame( array(), Guard::check( 'Selon le maire, Lyon aura 1200 logements.', $material, 'fr' ) );
		$this->assertSame( array(), Guard::check( 'L’annonce concerne Lyon.', $material, 'fr' ) );
		$this->assertSame( array( '1500', 'Paris' ), Guard::check( 'Le maire annonce 1500 logements à Paris.', $material, 'fr' ) );
	}

	public function test_slug_of_the_multilingual_plugin(): void {
		$languages = array(
			'de'    => 'de_AT',
			'pt-br' => 'pt_BR',
		);
		$this->assertSame( 'de', Module::slug_for( 'de', $languages ) );
		$this->assertSame( 'pt-br', Module::slug_for( 'pt', $languages ) );
		$this->assertSame( '', Module::slug_for( 'fr', $languages ) );
	}

	public function test_approved_voices_start_with_the_default_and_fit_the_language(): void {
		$this->assertSame( Voices::DEFAULTS, array_map( static fn( array $voices ): string => $voices[0], Voices::all() ) );
		foreach ( Voices::all() as $language => $voices ) {
			$this->assertSame( array_unique( $voices ), $voices );
			foreach ( $voices as $voice ) {
				$this->assertStringStartsWith( $language . '_', $voice );
				$this->assertTrue( Voices::allowed( $language, $voice ) );
			}
		}
		$this->assertGreaterThan( 1, count( Voices::all()['de'] ) );
		$this->assertGreaterThan( 1, count( Voices::all()['en'] ) );
	}

	public function test_other_voices_are_not_approved(): void {
		$this->assertFalse( Voices::allowed( 'en', 'de_DE-kerstin-medium' ) );
		$this->assertFalse( Voices::allowed( 'de', 'de_DE-thorsten-high' ) );
		$this->assertFalse( Voices::allowed( 'de', '' ) );
		$this->assertFalse( Voices::allowed( 'eo', 'eo_XX-any-medium' ) );
		$this->assertTrue( Voices::allowed( 'de', 'de_DE-mls-medium#148' ) );
		$this->assertFalse( Voices::allowed( 'de', 'de_DE-mls-medium#999' ) );
		$this->assertFalse( Voices::allowed( 'de', 'de_DE-mls-medium' ) );
		$this->assertSame( 'de_DE-mls-medium', Voices::model( 'de_DE-mls-medium#148' ) );
	}

	public static function casts(): array {
		$own  = 'de_DE-thorsten-medium';
		$next = 'de_DE-kerstin-medium';
		$mls  = 'de_DE-mls-medium#148';
		return array(
			'all different'          => array( 'de', array( $mls, $own ), array( $mls, $own ) ),
			'none'                   => array( 'de', array( '', '' ), array( $own, $next ) ),
			'twice the same'         => array( 'de', array( $next, $next, '' ), array( $next, $own, $mls ) ),
			'later one keeps theirs' => array( 'de', array( '', $own ), array( $next, $own ) ),
			'not approved'           => array( 'de', array( 'de_DE-mls-medium#999', $own ), array( $next, $own ) ),
			'only one there'         => array( 'fr', array( '', '' ), array( 'fr_FR-siwis-medium', 'fr_FR-siwis-medium' ) ),
			'not enough'             => array( 'en', array( '', 'en_US-kathleen-medium', '' ), array_fill( 0, 3, 'en_US-kathleen-medium' ) ),
			'language without any'   => array( 'eo', array( 'x', '' ), array( '', '' ) ),
		);
	}

	/**
	 * @dataProvider casts
	 */
	public function test_everybody_gets_a_voice_of_their_own( string $language, array $wanted, array $cast ): void {
		$this->assertSame( $cast, Voices::cast( $language, $wanted ) );
	}
}
