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
}
