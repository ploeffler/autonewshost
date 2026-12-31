<?php
/**
 * What the whole digital figure adds to the price shown for a show.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Newsroom\PostTypes;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Roles\Installer;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Readiness;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;

/**
 * The surcharge of the further pictures of a person counts in the estimate of a show (#520).
 */
class CostFigureTest extends WP_UnitTestCase {

	private int $newsroom;

	private int $show;

	private int $member;

	public function set_up(): void {
		parent::set_up();
		PostTypes::register();
		PostType::register_post_type();
		DataInstaller::maybe_upgrade();
		delete_option( Seeder::DONE_OPTION );
		Seeder::maybe_seed();
		delete_option( Installer::OPTION );
		Installer::maybe_sync();
		$this->newsroom = Repository::find( 'allgemein' )->id;
		$this->member   = Repository::save_staff(
			array(
				'newsroom_id' => $this->newsroom,
				'role'        => Roles::PRESENTER,
				'name'        => 'Erste Stimme',
			)
		);
		$this->show     = (int) Template::save(
			array(
				'title'       => 'Am Abend',
				'newsroom_id' => $this->newsroom,
				'format'      => 'main',
				'language'    => 'de',
				'length'      => 300,
				'speakers'    => array( $this->member ),
			) + Template::defaults_for( 'main' )
		);
		Presenters::save_show( $this->show, array( $this->member ), Rotation::FIXED, 1 );
	}

	public function tear_down(): void {
		delete_option( Config::OPTION );
		parent::tear_down();
	}

	/**
	 * The service with the model that takes further pictures.
	 */
	private function service( string $model = FalDriver::H3 ): void {
		$this->assertTrue(
			Config::save(
				true,
				'fal',
				'key',
				5.0,
				0.0,
				false,
				array(
					'model'        => $model,
					'prices'       => array(
						FalDriver::HEYGEN => 3.0,
						FalDriver::H3     => 4.8,
					),
					'usd_per_1000' => 0.1,
					'voices'       => array(),
				)
			)
		);
	}

	/**
	 * The estimate of the show page.
	 */
	private function costs(): float {
		$checks = array_column( Readiness::of( Template::get( $this->show ) )['checks'], null, 'key' );
		$this->assertArrayHasKey( 'costs', $checks );
		return (float) $checks['costs']['usd'];
	}

	private function picture(): int {
		return (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
	}

	/**
	 * Two further pictures of the presenter.
	 */
	private function figure(): void {
		$front = $this->picture();
		$side  = $this->picture();
		Repository::save_staff(
			array(
				'id'     => $this->member,
				'images' => array( $front, $side ),
			)
		);
		Figure::save(
			$this->member,
			array(
				Figure::FRONT => $front,
				Figure::SIDE  => $side,
			)
		);
	}

	public function test_the_further_pictures_count_in_the_estimate(): void {
		$this->service();
		$before = $this->costs();
		$this->figure();
		// canola.jpg has 1376 tokens each, the model takes 15 seconds per order, so 300 seconds are
		// 24 orders of 0.02 US dollars per 1000 tokens.
		$this->assertSame( round( $before + 2 * 1376 * 24 * 0.02 / 1000, 2 ), $this->costs() );
	}

	public function test_a_model_with_one_picture_has_no_surcharge(): void {
		$this->service( FalDriver::HEYGEN );
		$before = $this->costs();
		$this->figure();
		$this->assertSame( $before, $this->costs() );
	}
}
