<?php
/**
 * Tests for the fact guard.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Script;

use Autonewshost\Script\Guard;
use PHPUnit\Framework\TestCase;

final class GuardTest extends TestCase {

	private const DE = 'In Graz brannte am 12.03. eine Lagerhalle der Firma Huber. 3 Menschen wurden verletzt, Schaden 1,5 Mio. Euro.';
	private const EN = 'A fire in London destroyed a warehouse owned by Smith on 12 March. 42 people were hurt.';

	public function test_supported_wordings_pass(): void {
		$this->assertSame( array(), Guard::check( 'Bei einem Brand in der Grazer Lagerhalle von Huber wurden drei Menschen verletzt.', self::DE . ' Brand Grazer', 'de' ) );
		$this->assertSame( array(), Guard::check( 'Der Schaden beträgt eineinhalb oder 1,5 Millionen Euro.', self::DE, 'de' ) );
		$this->assertSame( array(), Guard::check( 'Forty-two people were hurt in London.', self::EN, 'en' ) );
	}

	public function test_invented_numbers_are_found(): void {
		$this->assertSame( array( 'siebzehn' ), Guard::check( 'Es wurden 17 Menschen verletzt.', self::DE, 'de' ) );
		$this->assertSame( array( 'fünf' ), Guard::check( 'Es wurden fünf Menschen verletzt.', self::DE, 'de' ) );
		$this->assertNotSame( array(), Guard::check( 'Der Schaden beträgt 1,5 Milliarden Euro.', self::DE, 'de' ) );
		$this->assertNotSame( array(), Guard::check( 'Forty-three people were hurt.', self::EN, 'en' ) );
	}

	public function test_invented_names_and_places_are_found(): void {
		$this->assertSame( array( 'Wien' ), Guard::check( 'In Wien brannte eine Lagerhalle.', self::DE, 'de' ) );
		$this->assertSame( array( 'Maier' ), Guard::check( 'Maier sagte, die Lagerhalle brannte.', self::DE, 'de' ) );
		$this->assertContains( 'Paris', Guard::check( 'The fire in Paris destroyed a warehouse.', self::EN, 'en' ) );
		$this->assertSame( array( 'Monday' ), Guard::check( 'On Monday a warehouse burned.', 'A warehouse burned.', 'en' ) );
	}

	public function test_invented_month_is_found(): void {
		$this->assertContains( 'April', Guard::check( 'The fire was in April.', self::EN, 'en' ) );
	}
}
