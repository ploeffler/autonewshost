<?php
/**
 * The cut of one episode: rules per section kind, the camera of a single block, and the limits that
 * no rule may cross.
 *
 * @package Autonewshost
 */

use Autonewshost\Data\Log;

use Autonewshost\Studio\Cut;

require_once __DIR__ . '/RestCase.php';

/**
 * A rule of the cut only ever makes a shot longer, and only a person of the newsroom may set it.
 */
final class FolgenSchnittTest extends RestCase {

	private const URL = '/sendungen/folgen/{episode}';

	/**
	 * Sends a request and checks the status.
	 *
	 * @param int                      $status Expected status.
	 * @param string                   $method Method.
	 * @param string                   $path   Path below the episode.
	 * @param array<string,mixed>|null $body   Body.
	 * @return array<string|int,mixed>
	 */
	private function answers( int $status, string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, self::URL . $path, $body );
		$this->assertSame( $status, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return (array) $response->get_data();
	}

	/**
	 * Gives the studio of the show two cameras: the desk and the wide view.
	 */
	private function cameras(): void {
		$scenes = array();
		foreach ( array( 'desk', 'total' ) as $scene ) {
			$upload = $this->call( 'POST', '/sendungen/studios/dateien', array( 'slot' => 'scene' ), self::picture() );
			$this->assertSame( 200, $upload->get_status(), (string) wp_json_encode( $upload->get_data() ) );
			$scenes[ $scene ] = array(
				'id'     => (int) $upload->get_data()['id'],
				'source' => 'own photo',
				'rights' => 'all rights',
			);
		}
		$saved = $this->call( 'POST', '/sendungen/studios/{studio}', array( 'scenes' => $scenes ) );
		$this->assertSame( 200, $saved->get_status(), (string) wp_json_encode( $saved->get_data() ) );
	}

	/**
	 * The rule of one section kind in the answer of the route.
	 *
	 * @param array<string,mixed> $episode Answer of the route.
	 * @param string              $kind    Section kind.
	 * @return array<string,mixed>
	 */
	private static function rule( array $episode, string $kind ): array {
		return array_column( $episode['cut']['list'], null, 'kind' )[ $kind ];
	}

	public function test_a_rule_and_the_camera_of_a_block_are_stored_and_shown(): void {
		self::login( 'administrator' );
		$this->cameras();

		$before = $this->answers( 200, 'GET', '' );
		$this->assertEqualsCanonicalizing( array( 'desk', 'total' ), array_keys( $before['cut']['cameras'] ) );
		$this->assertTrue( $before['cut']['can'] );
		$this->assertFalse( self::rule( $before, 'known' )['own'] );
		$this->assertSame( Cut::SHOTS['known'], self::rule( $before, 'known' )['shot'] );
		$block = $before['cut']['blocks'][0];
		$this->assertSame( 'standard', $block['by'] );

		$after = $this->answers(
			200,
			'POST',
			'/schnitt',
			array(
				'hash'    => $before['hash'],
				'rules'   => array(
					'known' => array(
						'shot' => 'total',
						'min'  => 4,
					),
				),
				'cameras' => array( 0 => 'desk' ),
			)
		);
		$this->assertTrue( self::rule( $after, 'known' )['own'] );
		$this->assertSame( 'total', self::rule( $after, 'known' )['shot'] );
		$this->assertSame( 4.0, (float) self::rule( $after, 'known' )['min'] );
		$this->assertSame( 'desk', $after['cut']['own']['cameras'][0] );
		$this->assertSame( 'person', $after['cut']['blocks'][0]['by'] );
		$this->assertSame( 'desk', $after['cut']['blocks'][0]['camera'] );
		// The script itself is untouched: the cut is no change of the text.
		$this->assertSame( $before['hash'], $after['hash'] );
		$log = array_values( array_filter( Log::of( 'episode', $this->ids['episode'] ), static fn( array $row ): bool => 'cut' === $row['action'] ) );
		$this->assertCount( 1, $log );
	}

	public function test_a_hold_below_the_floor_of_the_camera_is_refused(): void {
		self::login( 'administrator' );
		$this->cameras();

		$episode = $this->answers( 200, 'GET', '' );
		// The wide view stays four seconds; a rule may only make it longer.
		$this->answers(
			400,
			'POST',
			'/schnitt',
			array(
				'hash'  => $episode['hash'],
				'rules' => array(
					'known' => array(
						'shot' => 'total',
						'min'  => 3,
					),
				),
			)
		);
		$kept = $this->answers( 200, 'GET', '' );
		$this->assertFalse( self::rule( $kept, 'known' )['own'], 'A refused rule changes nothing.' );
	}

	public function test_a_camera_the_studio_does_not_have_is_refused(): void {
		self::login( 'administrator' );
		$this->cameras();

		$episode = $this->answers( 200, 'GET', '' );
		$this->answers(
			400,
			'POST',
			'/schnitt',
			array(
				'hash'  => $episode['hash'],
				'rules' => array( 'known' => array( 'shot' => 'breaking' ) ),
			)
		);
		$this->answers(
			400,
			'POST',
			'/schnitt',
			array(
				'hash'    => $episode['hash'],
				'cameras' => array( 0 => 'breaking' ),
			)
		);
		$this->answers(
			400,
			'POST',
			'/schnitt',
			array(
				'hash'    => $episode['hash'],
				'cameras' => array( 999 => 'desk' ),
			)
		);
		$this->answers(
			400,
			'POST',
			'/schnitt',
			array(
				'hash'  => $episode['hash'],
				'rules' => array(
					'known' => array(
						'shot'       => 'desk',
						'transition' => 'dissolve',
					),
				),
			)
		);
	}

	public function test_an_empty_body_puts_the_standard_cut_back(): void {
		self::login( 'administrator' );
		$this->cameras();

		$episode = $this->answers( 200, 'GET', '' );
		$own     = $this->answers(
			200,
			'POST',
			'/schnitt',
			array(
				'hash'    => $episode['hash'],
				'rules'   => array( 'known' => array( 'shot' => 'desk' ) ),
				'cameras' => array( 0 => 'desk' ),
			)
		);
		$this->assertTrue( self::rule( $own, 'known' )['own'] );

		$back = $this->answers( 200, 'POST', '/schnitt', array( 'hash' => $episode['hash'] ) );
		$this->assertFalse( self::rule( $back, 'known' )['own'] );
		$this->assertSame( array(), $back['cut']['own']['cameras'] );
		$this->assertSame( 'standard', $back['cut']['blocks'][0]['by'] );
	}

	public function test_an_approved_episode_cannot_be_cut(): void {
		self::login( 'administrator' );
		$this->cameras();

		$episode  = $this->answers( 200, 'GET', '' );
		$approved = $this->answers( 200, 'POST', '/freigeben', array( 'hash' => $episode['hash'] ) );
		$this->assertSame( 'approved', $approved['status'] );
		$this->assertFalse( $approved['cut']['can'] );
		$this->answers(
			403,
			'POST',
			'/schnitt',
			array(
				'hash'    => $approved['hash'],
				'cameras' => array( 0 => 'desk' ),
			)
		);
	}

	public function test_only_a_person_of_the_newsroom_may_cut(): void {
		self::login( 'administrator' );
		$this->cameras();
		$episode = (array) $this->call( 'GET', self::URL )->get_data();

		wp_set_current_user( 0 );
		$this->answers(
			401,
			'POST',
			'/schnitt',
			array(
				'hash'    => $episode['hash'],
				'cameras' => array( 0 => 'desk' ),
			)
		);

		self::login( 'anh_editor', $this->ids['other'] );
		$this->answers(
			403,
			'POST',
			'/schnitt',
			array(
				'hash'    => $episode['hash'],
				'cameras' => array( 0 => 'desk' ),
			)
		);
	}

	public function test_a_changed_script_refuses_the_old_hash(): void {
		self::login( 'administrator' );
		$this->cameras();

		$episode = $this->answers( 200, 'GET', '' );
		$this->answers(
			400,
			'POST',
			'/schnitt',
			array(
				'hash'    => 'veraltet',
				'cameras' => array( 0 => 'desk' ),
			)
		);
		$this->assertSame( 'standard', $this->answers( 200, 'GET', '' )['cut']['blocks'][0]['by'] );
	}

	public function test_the_workspace_of_the_studio_shows_the_standard_cut(): void {
		self::login( 'administrator' );
		$areas = $this->call( 'GET', '/sendungen/studios/flaechen?studio={studio}' );
		$this->assertSame( 200, $areas->get_status(), (string) wp_json_encode( $areas->get_data() ) );
		$cut = $areas->get_data()['cut'];
		$this->assertSame( array_keys( Cut::SHOTS ), array_column( $cut['list'], 'kind' ) );
		$this->assertSame( Cut::INSERT, $cut['insert'] );
		$this->assertContains( Cut::CUT, $cut['transitions'] );
	}
}
