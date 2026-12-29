<?php
/**
 * Tests for the check for real persons.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Writing;

use Autonewshost\Writing\Persons;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PersonsTest extends TestCase {

	/**
	 * Text and whether it names somebody as a model.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	public static function texts(): array {
		$cases = array();
		foreach ( array(
			'wie Jane Beispiel',
			'Spricht wie Jane Beispiel, nur schneller.',
			'locker wie der Max Mustermann',
			'klingt wie Jane',
			'soll wie Jane klingen',
			'Sieht ein bisschen aus wie Jane',
			'WIE Jane Beispiel',
			'im Stil von Jane Beispiel',
			'mit der Stimme von Jane',
			'imitiert Jane Beispiel',
			'talks like Jane Example',
			'sounds like Jane',
			'in the style of Jane',
			'à la Jane Beispiel',
		) as $text ) {
			$cases[ $text ] = array( $text, true );
		}
		foreach ( array(
			'',
			'ruhig und sachlich, kurze Sätze',
			'wie ein guter Freund',
			'spricht wie Nachbarn am Gartenzaun',
			'klingt wie im Radio',
			'so wie Sie es kennen',
			'erklärt Fachwörter wie Inflation',
			'like a good friend',
			'speaks like a British teacher',
			'explains terms like inflation',
			'Alltagssprache statt Behördendeutsch',
		) as $text ) {
			$cases[ $text ] = array( $text, false );
		}
		return $cases;
	}

	/**
	 * @dataProvider texts
	 */
	#[DataProvider( 'texts' )]
	public function test_comparisons_with_a_name_are_found( string $text, bool $named ): void {
		$this->assertSame( $named, Persons::named( $text ) );
	}
}
