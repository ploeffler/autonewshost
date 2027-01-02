<?php
/**
 * The video model of a newsroom and of a show: which one counts and that an order keeps it (#589).
 *
 * @package Autonewshost
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- local test files.

use Autonewshost\Data\Installer as DataInstaller;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Core\Models;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Render\Core\Ways;
use Autonewshost\Show\Template;

require_once __DIR__ . '/../Render/TwoModelSoundDriver.php';

/**
 * A choice of a newsroom counts only with an active member "Producer", a choice of a show beats it,
 * and both beat the website's model. An order keeps the model it was made with.
 */
class VideoModelsTest extends WP_UnitTestCase {

	private int $newsroom = 0;

	private int $show = 0;

	private int $other = 0;

	public function set_up(): void {
		parent::set_up();
		DataInstaller::maybe_upgrade();
		add_filter( 'anh_avatar_drivers', fn(): array => array( new TwoModelSoundDriver() ) );
		$this->on();
		$this->newsroom = Repository::save_newsroom(
			array(
				'name'   => 'Geheim Redaktion',
				'active' => true,
			)
		);
		$this->show     = (int) Template::save(
			array(
				'title'       => 'Geheim Sendung',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
			)
		);
		$this->other    = (int) Template::save(
			array(
				'title'       => 'Geheim Zweitsendung',
				'newsroom_id' => $this->newsroom,
				'format'      => 'short',
				'language'    => 'de',
			)
		);
		Ways::forget();
		Models::forget();
	}

	public function tear_down(): void {
		Ways::forget();
		Models::forget();
		parent::tear_down();
	}

	/**
	 * The service with the price of its usual model confirmed.
	 */
	private function on(): void {
		$this->assertTrue(
			Config::save(
				true,
				'mock-sound',
				'secret-key',
				50.0,
				1.0,
				false,
				array(
					'model'  => MockSoundDriver::MODEL,
					'prices' => array(
						MockSoundDriver::MODEL => 6.0,
						MockSoundDriver::MODEL . '@1280x720' => 8.0,
					),
				)
			)
		);
	}

	/**
	 * The second model of the service, with its price confirmed.
	 */
	private function confirm_other(): void {
		$config = Config::all();
		$config['prices'][ TwoModelSoundDriver::OTHER ] = 9.0;
		update_option( Config::OPTION, $config );
	}

	/**
	 * An active member of the newsroom with a role.
	 */
	private function producer( string $role = 'producer' ): void {
		$this->assertGreaterThan(
			0,
			Repository::save_staff(
				array(
					'newsroom_id' => $this->newsroom,
					'role'        => $role,
					'name'        => 'Geheim ' . $role,
				)
			)
		);
		Ways::forget();
	}

	/**
	 * A show as the code that builds an order gets it.
	 *
	 * @param int $id Show id.
	 * @return array<string,mixed>
	 */
	private function show_array( int $id ): array {
		return (array) Template::get( $id );
	}

	public function test_without_a_choice_the_model_of_the_website_counts(): void {
		$this->producer();
		$show = $this->show_array( $this->show );

		$this->assertSame( array(), Models::chosen( $show ) );
		$this->assertSame( MockSoundDriver::MODEL, Config::model_of( Models::for_show( $show, AvatarRenderer::ID ) ) );
		$this->assertSame( '', Models::for_show( $show, AvatarRenderer::ID )['size'], 'The usual size of the website counts.' );
	}

	public function test_a_newsroom_beats_the_website_and_a_show_beats_the_newsroom(): void {
		$this->producer();
		$this->confirm_other();
		Models::save_newsroom( $this->newsroom, array( AvatarRenderer::ID => array( 'model' => TwoModelSoundDriver::OTHER ) ) );
		Models::save_show(
			$this->show,
			array(
				AvatarRenderer::ID => array(
					'model' => MockSoundDriver::MODEL,
					'size'  => '1280x720',
				),
			)
		);

		$this->assertSame( TwoModelSoundDriver::OTHER, Config::model_of( Models::for_show( $this->show_array( $this->other ), AvatarRenderer::ID ) ), 'The newsroom counts for a show without a choice of its own.' );

		$own = Models::for_show( $this->show_array( $this->show ), AvatarRenderer::ID );
		$this->assertSame( MockSoundDriver::MODEL, $own['model'] );
		$this->assertSame( '1280x720', $own['size'] );
		$this->assertSame( '1280x720', Config::size_of( $own, $own['model'] ), 'The own picture size counts.' );
	}

	public function test_a_newsroom_without_an_active_producer_does_not_count(): void {
		$this->producer( 'script_editor' );
		$this->confirm_other();
		Models::save_newsroom( $this->newsroom, array( AvatarRenderer::ID => array( 'model' => TwoModelSoundDriver::OTHER ) ) );

		$this->assertSame( array(), Models::chosen_for_newsroom( $this->newsroom ) );
		$this->assertSame( MockSoundDriver::MODEL, Config::model_of( Models::for_newsroom( $this->newsroom, AvatarRenderer::ID ) ) );
		$this->assertFalse( Ways::counts( $this->newsroom ) );
	}

	public function test_a_model_without_a_confirmed_price_cannot_be_chosen(): void {
		$refused = Models::save_newsroom( $this->newsroom, array( AvatarRenderer::ID => array( 'model' => TwoModelSoundDriver::OTHER ) ) );

		$this->assertWPError( $refused );
		$this->assertStringContainsString( 'not confirmed', $refused->get_error_message() );
		$this->assertSame( array(), Models::of_newsroom( $this->newsroom ), 'Nothing is stored.' );
	}

	public function test_a_dropped_model_stays_chosen_and_is_refused(): void {
		$this->producer();
		$this->confirm_other();
		Models::save_show( $this->show, array( AvatarRenderer::ID => array( 'model' => TwoModelSoundDriver::OTHER ) ) );

		add_filter( 'anh_avatar_drivers', fn(): array => array( new MockSoundDriver() ), 20 );

		$this->assertSame( TwoModelSoundDriver::OTHER, Models::for_show( $this->show_array( $this->show ), AvatarRenderer::ID )['model'], 'The choice is not replaced by another model of the service.' );
		$this->assertStringContainsString( 'does not offer this model any more', Models::refusal( AvatarRenderer::ID, TwoModelSoundDriver::OTHER, '' ) );
	}

	public function test_an_order_keeps_the_model_of_its_show(): void {
		$this->producer();
		$this->confirm_other();
		Models::save_show( $this->show, array( AvatarRenderer::ID => array( 'model' => TwoModelSoundDriver::OTHER ) ) );
		$job = new RenderJob(
			1,
			2,
			$this->show,
			'hash',
			1,
			'de',
			'short',
			'Titel',
			array(),
			array(),
			array(),
			array(),
			false,
			array(),
			'',
			'',
			array(),
			'',
			Models::chosen( $this->show_array( $this->show ) )
		);

		$this->assertSame( TwoModelSoundDriver::OTHER, $job->model( AvatarRenderer::ID )['model'] );

		Models::save_show( $this->show, array() );
		$this->assertSame( TwoModelSoundDriver::OTHER, $job->model( AvatarRenderer::ID )['model'], 'A change of the choice does not touch a running order.' );
		$this->assertSame(
			array(
				'model' => '',
				'size'  => '',
			),
			$job->model( 'local' ),
			'A way without a model has none.'
		);
	}

	public function test_the_card_of_the_avatar_service_names_the_length_limit(): void {
		$this->producer();
		$card = Models::card(
			AvatarRenderer::ID,
			array(),
			array(
				'model' => TwoModelSoundDriver::OTHER,
				'size'  => '',
			),
			'website',
			true
		);

		$this->assertSame(
			array(
				'seconds' => 30,
				'known'   => true,
			),
			$card['limit'],
			'The card names how long one section may be with the model that counts.'
		);
	}

	public function test_the_model_that_counts_is_named_also_when_it_is_the_websites(): void {
		$this->producer();

		$this->assertSame( MockSoundDriver::MODEL, Models::effective( $this->show_array( $this->show ), AvatarRenderer::ID ), 'Without a choice of its own the show names the model of the website.' );

		$this->confirm_other();
		Models::save_show( $this->show, array( AvatarRenderer::ID => array( 'model' => TwoModelSoundDriver::OTHER ) ) );
		$this->assertSame( TwoModelSoundDriver::OTHER, Models::effective( $this->show_array( $this->show ), AvatarRenderer::ID ) );
		$this->assertSame( '', Models::effective( $this->show_array( $this->show ), 'local' ), 'A way without a model has none.' );
	}

	public function test_the_openhands_way_has_a_model_and_takes_a_typed_name_without_a_list(): void {
		$this->assertSame( Models::AGENT, Models::kind( 'openhands' ), 'OpenHands is a way with a model of its own.' );
		$this->assertSame( '', Models::refusal( 'openhands', 'qwen/qwen3-coder', '' ), 'A server that names no models leaves the typed name usable, as under "Connections".' );
		$this->assertSame( array(), Models::openhands()['models'], 'Without a list there is nothing to offer.' );
	}

	public function test_only_a_way_with_a_model_has_a_card(): void {
		$this->assertSame( Models::VIDEO, Models::kind( AvatarRenderer::ID ) );
		$this->assertSame( Models::AGENT, Models::kind( 'sandbox-anthropic' ) );
		$this->assertSame( '', Models::kind( 'local' ) );
		$this->assertSame( array( 'kind' => '' ), Models::card( 'local', array(), array(), 'website', true ) );
	}

	public function test_a_model_id_and_a_size_id_are_checked(): void {
		$this->assertSame( 'mock-30', Models::model_id( 'mock-30' ) );
		$this->assertSame( 'claude-x.1:beta/v2', Models::model_id( 'claude-x.1:beta/v2' ) );
		$this->assertSame( '', Models::model_id( '<script>' ) );
		$this->assertSame( '', Models::model_id( array() ) );
		$this->assertSame( '1280x720', Models::size_id( '1280x720' ) );
		$this->assertSame( '', Models::size_id( '1280 x 720' ) );
	}
}
