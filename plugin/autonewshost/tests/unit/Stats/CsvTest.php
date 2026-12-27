<?php
/**
 * CSV export and totals per show.
 *
 * @package Autonewshost
 */

use Autonewshost\Stats\Csv;
use Autonewshost\Stats\Report;
use PHPUnit\Framework\TestCase;

/**
 * Numbers arrive unchanged and titles cannot run as formulas.
 */
class CsvTest extends TestCase {

	/**
	 * One row of Report::episodes().
	 *
	 * @param array<string,mixed> $data Values that differ.
	 * @return array<string,mixed>
	 */
	private function episode( array $data = array() ): array {
		return $data + array(
			'id'           => 1,
			'show_id'      => 5,
			'time'         => 0,
			'status'       => 'approved',
			'published'    => false,
			'views'        => null,
			'costs'        => array(),
			'unpriced'     => 0,
			'failed_jobs'  => 0,
			'failed_posts' => 0,
			'posts'        => 0,
		);
	}

	public function test_csv_has_a_column_per_currency(): void {
		$csv   = Csv::build(
			array(
				$this->episode(
					array(
						'costs'     => array( 'USD' => 1500000 ),
						'published' => true,
						'views'     => 7,
						'posts'     => 2,
					)
				),
				$this->episode(
					array(
						'id'          => 2,
						'costs'       => array( 'EUR' => 20 ),
						'unpriced'    => 1,
						'failed_jobs' => 3,
					)
				),
			),
			array( 5 => 'Kurz, "neu"' )
		);
		$lines = explode( "\r\n", trim( substr( $csv, 3 ) ) );

		$this->assertSame( 'episode_id,show_id,show,due_utc,status,published,views,cost_eur,cost_usd,calls_without_price,posts_sent,posts_failed,jobs_failed', $lines[0] );
		$this->assertSame( '1,5,"Kurz, ""neu""",1970-01-01 00:00,approved,1,7,0.000000,1.500000,0,2,0,0', $lines[1] );
		$this->assertSame( '2,5,"Kurz, ""neu""",1970-01-01 00:00,approved,0,,0.000020,0.000000,1,0,0,3', $lines[2] );
	}

	public function test_titles_cannot_run_as_formulas(): void {
		foreach ( array( '=1+1', '+1', '-1', '@x' ) as $title ) {
			$csv = Csv::build( array( $this->episode() ), array( 5 => $title ) );
			$this->assertStringContainsString( ",'" . $title . ',', $csv );
		}
	}

	public function test_totals_per_show(): void {
		$sums = Report::by_show(
			array(
				$this->episode(
					array(
						'costs'     => array( 'USD' => 300 ),
						'published' => true,
						'views'     => 4,
					)
				),
				$this->episode(
					array(
						'id'           => 2,
						'costs'        => array( 'USD' => 100 ),
						'failed_posts' => 1,
					)
				),
				$this->episode(
					array(
						'id'     => 3,
						'status' => 'skipped',
					)
				),
				$this->episode(
					array(
						'id'      => 4,
						'show_id' => 6,
					)
				),
			)
		);

		$this->assertSame( 3, $sums[5]['episodes'] );
		$this->assertSame( 1, $sums[5]['published'] );
		$this->assertSame( 4, $sums[5]['views'] );
		$this->assertSame( array( 'USD' => 400 ), $sums[5]['costs'] );
		$this->assertSame( array( 'USD' => 200 ), $sums[5]['average'] );
		$this->assertSame( 1, $sums[5]['failed_posts'] );
		$this->assertNull( $sums[6]['views'] );
	}
}
