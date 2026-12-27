<?php
/**
 * Tests for the speech normalisation.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Script;

use Autonewshost\Script\Normalizer;
use Autonewshost\Script\Numbers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NormalizerTest extends TestCase {

	public static function texts(): array {
		return array(
			array( 'de', 'Die Partei (SPÖ) kam auf 21,2 % [1].', 'Die Partei kam auf einundzwanzig Komma zwei Prozent.' ),
			array( 'de', 'am 12.03.2026', 'am zwölften März zweitausendsechsundzwanzig' ),
			array( 'de', 'Der 3. Mai war im Jahr 1999.', 'Der dritte Mai war im Jahr neunzehnhundertneunundneunzig.' ),
			array( 'de', 'um 14:30 Uhr und um 9 Uhr', 'um vierzehn Uhr dreißig und um neun Uhr' ),
			array( 'de', '€ 5 Mio. für 1.000.000 Menschen', 'fünf Millionen Euro für eine Million Menschen' ),
			array( 'de', 'z. B. Obst, Gemüse usw.', 'zum Beispiel Obst, Gemüse und so weiter.' ),
			array( 'de', 'Er kam im 2. Stock an, bei -5 °C.', 'Er kam im zweiten Stock an, bei minus fünf Grad Celsius.' ),
			array( 'de', 'Die A380 & G7', 'Die A dreihundertachtzig und G sieben' ),
			array( 'de', 'Info: https://orf.at/x?y=1.', 'Info.' ),
			array( 'en', 'March 3rd at 2:05 pm', 'March third at two oh five p m' ),
			array( 'en', '$5m (about £4m) in 2026', 'five million dollars in twenty twenty-six' ),
			array( 'en', '1,250.5 km', 'one thousand two hundred fifty point five kilometres' ),
			array( 'en', 'the 21st floor', 'the twenty-first floor' ),
		);
	}

	/**
	 * PHPUnit 9 reads these annotations, PHPUnit 10 the attributes.
	 *
	 * @dataProvider texts
	 */
	#[DataProvider( 'texts' )]
	public function test_speakable( string $language, string $input, string $expected ): void {
		$this->assertSame( $expected, Normalizer::speakable( $input, $language ) );
	}

	public function test_number_words_are_read_back(): void {
		foreach ( array( 'de', 'en' ) as $language ) {
			foreach ( array( 0, 1, 7, 21, 100, 101, 999 ) as $n ) {
				$this->assertSame( $n, Numbers::value( Numbers::words( $n, $language ), $language ), "$language $n" );
			}
		}
		$this->assertSame( 12345, Numbers::value( Numbers::words( 12345, 'de' ), 'de' ) );
		$this->assertSame( 12, Numbers::value( 'zwölften', 'de' ) );
		$this->assertNull( Numbers::value( 'ein', 'de' ) );
		$this->assertNull( Numbers::value( 'jahrtausend', 'de' ) );
	}
}
