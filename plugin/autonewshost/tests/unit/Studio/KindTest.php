<?php
/**
 * The kinds of a studio: viewpoints, names, poses and the pieces of the appearance.
 *
 * @package Autonewshost
 */

use Autonewshost\Studio\Kind;
use Autonewshost\Studio\Repository;
use Autonewshost\Studio\Scenes;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class KindTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( 'sanitize_text_field' )->alias( static fn( $value ) => trim( (string) preg_replace( '/<[^>]*>/', '', (string) $value ) ) );
		Functions\when( 'sanitize_textarea_field' )->alias( static fn( $value ) => trim( (string) preg_replace( '/<[^>]*>/', '', (string) $value ) ) );
		Functions\when( 'sanitize_key' )->alias( static fn( $value ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_every_kind_has_a_name(): void {
		$names = Kind::catalogue();
		$this->assertSame( Kind::KINDS, array_keys( $names ) );
		foreach ( $names as $kind => $name ) {
			$this->assertNotSame( '', trim( $name ), $kind );
			$this->assertTrue( Kind::exists( $kind ) );
			$this->assertNotSame( '', Kind::setting( $kind ) );
		}
	}

	public function test_an_unknown_kind_becomes_the_news_desk(): void {
		$this->assertSame( Kind::DESK, Kind::sanitize( '' ) );
		$this->assertSame( Kind::DESK, Kind::sanitize( 'garage' ) );
		$this->assertSame( Kind::DESK, Kind::sanitize( null ) );
		$this->assertSame( Kind::SOFA, Kind::sanitize( 'SOFA' ) );
	}

	public function test_only_the_news_desk_has_a_desk(): void {
		$this->assertTrue( Kind::has_desk( Kind::DESK ) );
		foreach ( Kind::DESKLESS as $kind ) {
			$this->assertFalse( Kind::has_desk( $kind ), $kind );
			$this->assertNotSame( Kind::DESK, $kind );
		}
	}

	public function test_the_news_desk_keeps_the_viewpoints_of_every_studio(): void {
		$this->assertSame( Scenes::VIEWPOINTS, Kind::viewpoints( Kind::DESK ) );
		$this->assertSame( Repository::scene_labels(), Kind::labels( Kind::DESK ) );
		$this->assertSame( '', Kind::pose( Kind::DESK, 'desk' ) );
	}

	public function test_every_other_kind_sees_all_scenes_without_a_desk(): void {
		foreach ( Kind::KINDS as $kind ) {
			$views = Kind::viewpoints( $kind );
			$this->assertSame( Repository::SCENES, array_keys( $views ), $kind );
			foreach ( $views as $scene => $viewpoint ) {
				$this->assertNotSame( '', trim( $viewpoint ), $kind . '/' . $scene );
				if ( Kind::has_desk( $kind ) ) {
					continue;
				}
				$this->assertStringNotContainsStringIgnoringCase( 'desk', $viewpoint, $kind . '/' . $scene );
				$this->assertStringNotContainsStringIgnoringCase( 'pult', $viewpoint, $kind . '/' . $scene );
				if ( Kind::OUTDOOR === $kind || Kind::STANDING === $kind ) {
					$this->assertStringNotContainsStringIgnoringCase( 'table', $viewpoint, $kind . '/' . $scene );
				}
			}
		}
	}

	public function test_a_studio_without_a_desk_names_the_other_scenes(): void {
		$this->assertNotSame( Repository::scene_labels()['desk'], Kind::labels( Kind::SOFA )['desk'] );
		foreach ( Kind::KINDS as $kind ) {
			$labels = Kind::labels( $kind );
			$this->assertSame( Repository::SCENES, array_keys( $labels ), $kind );
			foreach ( $labels as $scene => $label ) {
				$this->assertNotSame( '', trim( $label ), $kind . '/' . $scene );
			}
			$hints = Kind::hints( $kind );
			$this->assertSame( Repository::SCENES, array_keys( $hints ), $kind );
			foreach ( $hints as $scene => $hint ) {
				$this->assertNotSame( '', trim( $hint ), $kind . '/' . $scene );
			}
		}
	}

	public function test_the_person_is_placed_without_a_desk(): void {
		foreach ( Kind::DESKLESS as $kind ) {
			foreach ( Repository::SCENES as $scene ) {
				foreach ( array( false, true ) as $pair ) {
					$pose = Kind::pose( $kind, $scene, $pair );
					$this->assertNotSame( '', $pose, $kind . '/' . $scene );
					$this->assertStringNotContainsStringIgnoringCase( 'desk', $pose, $kind . '/' . $scene );
				}
			}
			$this->assertNotSame( Kind::pose( $kind, 'pair' ), Kind::pose( $kind, 'pair', true ), $kind );
		}
	}

	public function test_every_piece_of_the_appearance_has_a_name_and_words(): void {
		$pieces = Kind::suggestions();
		$this->assertSame( array_keys( Kind::fields() ), array_keys( $pieces ) );
		foreach ( $pieces as $field => $choices ) {
			$this->assertNotEmpty( $choices, $field );
			foreach ( $choices as $key => $piece ) {
				$this->assertNotSame( '', trim( $piece['label'] ), $field . '/' . $key );
				$this->assertNotSame( '', trim( $piece['text'] ), $field . '/' . $key );
			}
		}
	}

	public function test_unknown_pieces_are_dropped_and_the_own_text_is_shortened(): void {
		$this->assertSame( array(), Kind::look( null ) );
		$this->assertSame(
			array(),
			Kind::look(
				array(
					'room'  => 'garage',
					'light' => 'sun',
				)
			)
		);
		$this->assertSame( array( 'room' => 'loft' ), Kind::look( array( 'room' => 'LOFT' ) ) );
		$long = Kind::look( array( 'own' => str_repeat( 'a', Kind::MAX_OWN + 20 ) ) );
		$this->assertSame( Kind::MAX_OWN, mb_strlen( $long['own'] ) );
		$this->assertSame( array(), Kind::look( array( 'own' => '   ' ) ) );
	}

	public function test_the_appearance_is_a_sentence_for_the_model(): void {
		$this->assertSame( '', Kind::appearance( array() ) );
		$text = Kind::appearance(
			array(
				'room'  => 'loft',
				'light' => 'warm',
			)
		);
		$this->assertStringContainsString( 'The room is an open loft with large windows.', $text );
		$this->assertStringContainsString( 'Light: warm artificial light.', $text );
		$this->assertStringContainsString( 'Own text.', Kind::appearance( array( 'own' => 'Own text.' ) ) );
		$this->assertStringNotContainsString( '..', Kind::appearance( array( 'own' => 'Own text' ) ) );
	}

	public function test_the_prompt_for_a_zip_names_every_scene(): void {
		$prompt = Scenes::zip_prompt( Kind::SOFA, Kind::viewpoints( Kind::SOFA ) );
		foreach ( Repository::SCENES as $scene ) {
			$this->assertStringContainsString( $scene . '.png: ', $prompt );
		}
		$this->assertStringContainsString( Kind::setting( Kind::SOFA ), $prompt );
		$this->assertStringContainsString( 'ZIP', $prompt );
	}

	public function test_the_studio_keeps_its_kind_and_the_appearance(): void {
		$data = Repository::sanitize(
			array(
				'title' => 'Nachtstudio',
				'kind'  => Kind::SOFA,
				'look'  => array(
					'room' => 'loft',
					'own'  => 'A carpet on the floor.',
				),
			)
		);
		$this->assertSame( Kind::SOFA, $data['kind'] );
		$this->assertSame(
			array(
				'room' => 'loft',
				'own'  => 'A carpet on the floor.',
			),
			$data['look']
		);
		$this->assertSame( array(), Repository::validate( $data ) );
	}

	public function test_an_unknown_kind_is_refused(): void {
		$data         = Repository::sanitize( array( 'title' => 'Nachtstudio' ) );
		$data['kind'] = 'garage';
		$errors       = Repository::validate( $data );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'kind of studio', $errors[0] );
	}
}
