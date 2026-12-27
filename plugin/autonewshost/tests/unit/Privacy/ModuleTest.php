<?php
/**
 * Tests for the suggested privacy and legal texts.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Privacy;

use Autonewshost\Privacy\Module;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class ModuleTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\stubs( array( 'wp_kses_post' ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_adds_the_section_to_the_policy_guide(): void {
		Functions\expect( 'wp_add_privacy_policy_content' )->once()->with( 'Autonewshost', Module::content() );
		Module::add_policy_content();
		$this->addToAssertionCount( 1 );
	}

	public function test_names_every_recipient_and_leaves_operator_details_open(): void {
		$content = Module::content();
		foreach ( array( 'OpenHands', 'AI service', 'avatar service', 'Telegram', 'Mastodon', 'YouTube', '[name, address, e-mail of the operator]', 'not legal advice' ) as $expected ) {
			$this->assertStringContainsString( $expected, $content );
		}
	}

	public function test_hints_are_not_part_of_the_copied_text(): void {
		$suggested = (string) preg_replace( '#<p class="privacy-policy-tutorial">.*?</p>#s', '', Module::content() );
		$this->assertStringNotContainsString( 'legal advice', $suggested );
		$this->assertStringContainsString( 'Automatically created news', $suggested );
	}
}
