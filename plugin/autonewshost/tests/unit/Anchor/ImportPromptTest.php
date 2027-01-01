<?php
/**
 * The prompt to copy for another service, with the three views an import knows.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Anchor;

use Autonewshost\Anchor\Prompts;
use Autonewshost\Import\Targets;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ImportPromptTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A draft with the fields that describe the person.
	 *
	 * @return array<string,mixed>
	 */
	private function draft(): array {
		return array(
			'fields' => array(
				'age'        => 'in their forties',
				'looks'      => 'a man with a slim build',
				'hair'       => 'short dark hair',
				'clothing'   => 'a navy blazer over a white shirt',
				'expression' => 'warm, slight smile',
				'light'      => 'soft studio broadcast lighting',
			),
		);
	}

	public function test_the_prompt_names_the_three_views_as_the_import_knows_them(): void {
		$text = Prompts::import_text( $this->draft() );
		foreach ( Targets::keys( Targets::PERSON ) as $view ) {
			$this->assertStringContainsString( $view . '.png', $text, $view );
		}
	}

	public function test_the_prompt_uses_the_fields_of_the_description(): void {
		$text = Prompts::import_text( $this->draft() );
		$this->assertStringContainsString( 'a man with a slim build', $text );
		$this->assertStringContainsString( 'short dark hair', $text );
		$this->assertStringContainsString( 'a navy blazer over a white shirt', $text );
		$this->assertStringContainsString( 'Warm, slight smile', $text );
	}

	public function test_the_prompt_says_that_the_person_is_invented(): void {
		$this->assertStringContainsString( Prompts::INVENTED, Prompts::import_text( $this->draft() ) );
	}

	public function test_a_draft_without_clothes_still_asks_for_the_three_views(): void {
		$text = Prompts::import_text( array( 'fields' => array() ) );
		$this->assertStringContainsString( 'front.png', $text );
		$this->assertStringNotContainsString( 'Wearing', $text );
	}
}
