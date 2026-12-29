<?php
namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Publish\Brackets;
use PHPUnit\Framework\TestCase;

final class BracketsTest extends TestCase {

	public function test_brackets_of_others_become_text(): void {
		$this->assertSame( '<p title="&#91;gallery]">&#91;gallery ids="1"] &#91;/gallery]</p>', Brackets::escape( '<p title="[gallery]">[gallery ids="1"] [/gallery]</p>' ) );
	}

	public function test_references_stay(): void {
		$this->assertSame( '<p>[Q1] [12] &#91;Q1 x]</p>', Brackets::escape( '<p>[Q1] [12] [Q1 x]</p>' ) );
	}

	public function test_block_attributes_scripts_and_styles_stay(): void {
		$html = "<!-- wp:list {\"a\":[\"b\"]} --><script>var a = ['b'];</script><style>a[href]{}</style>";
		$this->assertSame( $html . '&#91;x]', Brackets::escape( $html . '[x]' ) );
	}

	public function test_only_own_blocks_are_changed(): void {
		$this->assertSame( '&#91;x]', Brackets::on_block( '[x]', array( 'blockName' => 'factchecker/events' ) ) );
		$this->assertSame( '[x]', Brackets::on_block( '[x]', array( 'blockName' => 'core/shortcode' ) ) );
	}
}
