<?php
/**
 * Tests for the disclosure texts.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Disclosure;

use Autonewshost\Disclosure\Label;
use Autonewshost\Disclosure\Subject;
use PHPUnit\Framework\TestCase;

final class LabelTest extends TestCase {

	public function test_every_kind_language_and_approval_has_all_texts(): void {
		foreach ( array( 'episode', 'reel', 'post' ) as $kind ) {
			foreach ( array( 'de', 'en' ) as $language ) {
				foreach ( array( false, true ) as $auto ) {
					$label = Label::for(
						$kind,
						array(
							'language'      => $language,
							'auto_approved' => $auto,
						)
					);
					foreach ( array( 'short', 'description', 'subtitle', 'overlay', 'spoken' ) as $entry ) {
						$this->assertNotSame( '', trim( $label[ $entry ] ), "$kind/$language/$entry" );
					}
					$this->assertSame( 'true', $label['metadata']['anh_ai_generated'] );
					$this->assertSame( $language, $label['language'] );
				}
			}
		}
	}

	public function test_automatic_approval_is_stated_in_german_and_english(): void {
		$facts = array( 'auto_approved' => true );
		$this->assertStringContainsString( 'Automatisch erstellt und freigegeben', Label::for( 'post', $facts )['description'] );
		$this->assertStringContainsString( 'Created and approved automatically', Label::for( 'post', array( 'language' => 'en_US' ) + $facts )['description'] );
		$this->assertStringNotContainsString( 'freigegeben', Label::for( 'post' )['description'] );
	}

	public function test_language_falls_back_without_becoming_empty(): void {
		$this->assertSame( 'de', Label::for( 'post' )['language'] );
		$this->assertSame( 'de', Label::for( 'post', array( 'language' => 'de_AT' ) )['language'] );
		$this->assertSame( 'en', Label::for( 'post', array( 'language' => 'fr' ) )['language'] );
	}

	public function test_media_states_synthetic_voice_and_presenters(): void {
		$this->assertStringContainsString( 'synthetisch', Label::for( 'reel' )['description'] );
	}

	public function test_subject_objects_are_accepted(): void {
		$subject = new class() implements Subject {
			public function disclosure_kind(): string {
				return Label::KIND_REEL;
			}
		};
		$this->assertSame( 'reel', Label::for( $subject )['kind'] );
	}

	public function test_unknown_kind_is_rejected(): void {
		$this->expectException( \InvalidArgumentException::class );
		Label::for( 'podcast' );
	}

	public function test_no_fact_switches_the_label_off(): void {
		$label = Label::for(
			'episode',
			array(
				'disclosure' => false,
				'disabled'   => true,
				'short'      => '',
				'overlay'    => '',
			)
		);
		$this->assertSame( Label::for( 'episode' ), $label );
	}

	/**
	 * Without WordPress hooks nothing can filter the texts to an empty string.
	 */
	public function test_module_has_no_hooks_options_or_translation_calls(): void {
		$files = glob( dirname( __DIR__, 3 ) . '/src/Disclosure/*.php' );
		$this->assertNotEmpty( $files );
		foreach ( $files as $file ) {
			$calls = array();
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
			foreach ( \PhpToken::tokenize( (string) file_get_contents( $file ) ) as $token ) {
				if ( $token->is( array( T_STRING, T_NAME_FULLY_QUALIFIED ) ) ) {
					$calls[] = ltrim( $token->text, '\\' );
				}
			}
			$forbidden = array( 'apply_filters', 'apply_filters_ref_array', 'do_action', 'get_option', '__', '_x', 'esc_html__', 'translate', 'wp_strip_all_tags' );
			$this->assertSame( array(), array_values( array_intersect( $calls, $forbidden ) ), basename( $file ) );
		}
	}
}
