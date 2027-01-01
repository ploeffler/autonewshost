<?php
/**
 * Which place a file name asks for.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Import;

use Autonewshost\Import\Names;
use Brain\Monkey;
use PHPUnit\Framework\TestCase;

final class NamesTest extends TestCase {

	private const STUDIO = array( 'total', 'desk', 'screen', 'pair', 'talk', 'round', 'close', 'breaking' );

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_the_fixed_name_asks_for_its_place(): void {
		$this->assertSame( 'desk', Names::target( 'desk.png', self::STUDIO ) );
		$this->assertSame( 'breaking', Names::target( 'breaking.webp', self::STUDIO ) );
	}

	public function test_case_and_numbering_do_not_matter(): void {
		$this->assertSame( 'desk', Names::target( 'Desk.PNG', self::STUDIO ) );
		$this->assertSame( 'desk', Names::target( 'desk-2.jpg', self::STUDIO ) );
		$this->assertSame( 'desk', Names::target( '12-desk-landscape.jpeg', self::STUDIO ) );
		$this->assertSame( 'pair', Names::target( 'pair_2026.png', self::STUDIO ) );
	}

	public function test_a_folder_in_the_name_does_not_matter(): void {
		$this->assertSame( 'screen', Names::target( 'bilder/screen.png', self::STUDIO ) );
		$this->assertSame( 'screen', Names::target( 'bilder\\screen.png', self::STUDIO ) );
	}

	public function test_another_name_asks_for_no_place(): void {
		$this->assertSame( '', Names::target( 'urlaub.png', self::STUDIO ) );
		$this->assertSame( '', Names::target( 'deskette.png', self::STUDIO ) );
		$this->assertSame( '', Names::target( 'front.png', self::STUDIO ) );
	}

	public function test_a_place_of_another_group_is_unknown(): void {
		$this->assertSame( 'front', Names::target( 'front.png', array( 'front', 'side', 'full' ) ) );
		$this->assertSame( '', Names::target( 'desk.png', array() ) );
	}

	public function test_the_base_drops_folder_and_keeps_the_name(): void {
		$this->assertSame( 'desk.png', Names::base( 'a/b/c/desk.png' ) );
		$this->assertSame( 'desk.png', Names::base( 'desk.png' ) );
		$this->assertSame( 'desk.png', Names::base( 'c:\\bilder\\desk.png' ) );
	}
}
