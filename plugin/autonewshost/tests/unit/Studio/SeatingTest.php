<?php
/**
 * The discussion: seats around the table, the line of the conversation and the cut of a block.
 *
 * @package Autonewshost
 */

use Autonewshost\Studio\Repository;
use Autonewshost\Studio\Room;
use Autonewshost\Studio\Seating;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class SeatingTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_json_encode' )->alias( static fn( $value ) => (string) json_encode( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- the alias stands for the WordPress function.
		Functions\when( 'sanitize_text_field' )->alias( static fn( $value ) => trim( (string) preg_replace( '/<[^>]*>/', '', (string) $value ) ) );
		Functions\when( 'sanitize_key' )->alias( static fn( $value ) => preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * The places of a plan.
	 *
	 * @param string[] $keys Places of the room plan.
	 * @return array<string,array<string,mixed>>
	 */
	private function places( array $keys ): array {
		$out = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = Room::PLACES[ $key ];
		}
		return $out;
	}

	/**
	 * Cameras as the room plan hands them out.
	 *
	 * @param array<string,array<string,float>> $moved Camera id with x and y.
	 * @return array<string,array<string,mixed>>
	 */
	private function cameras( array $moved = array() ): array {
		$out = array();
		foreach ( Repository::SCENES as $scene ) {
			$out[ $scene ] = array(
				'id'    => $scene,
				'name'  => $scene,
				'shot'  => Room::TOTAL,
				'aim'   => Room::GROUP,
				'x'     => $moved[ $scene ]['x'] ?? 0.5,
				'y'     => $moved[ $scene ]['y'] ?? 0.95,
				'dir'   => 0.0,
				'angle' => 90.0,
				'reach' => 1.2,
				'zoom'  => 1.0,
				'layer' => 0.5,
			);
		}
		return $out;
	}

	public function test_three_people_keep_their_seats(): void {
		$places = $this->places( array( 'round_1', 'round_2', 'round_3' ) );
		$order  = Seating::order( 3, $places );
		$this->assertSame( array( 'round_1', 'round_2', 'round_3' ), array_column( $order, 'place' ) );
		$this->assertSame( array( 1, 2, 3 ), array_column( $order, 'person' ) );
		$this->assertSame( Seating::LEADER, $order[0]['seat'] );
		$this->assertSame( 1, $order[1]['side'] );
		$this->assertSame( 2, $order[2]['side'] );
		// The same plan gives the same order, however often it is asked.
		$this->assertSame( $order, Seating::order( 3, $places ) );
	}

	public function test_four_people_get_the_place_opposite_the_leader(): void {
		$places = $this->places( array( 'round_1', 'round_2', 'round_3', 'round_4' ) );
		$order  = Seating::order( 4, $places );
		$this->assertCount( 4, $order );
		$this->assertSame( 'round_4', $order[3]['place'] );
		$this->assertSame( Seating::FRONT, $order[3]['seat'] );
		// The place opposite the leader belongs to the first side of the conversation.
		$this->assertSame( 1, $order[3]['side'] );
	}

	public function test_a_plan_without_the_table_names_the_seats_it_lacks(): void {
		$places = $this->places( array( 'desk_left', 'desk_right' ) );
		$this->assertSame( array(), Seating::order( 3, $places ) );
		$this->assertSame( array_values( Seating::seat_labels() ), Seating::missing( $places ) );
		$this->assertNull( Seating::axis( $places ) );
	}

	public function test_the_line_of_the_conversation_runs_through_the_outer_seats(): void {
		$places = $this->places( array( 'round_1', 'round_2', 'round_3', 'round_4' ) );
		$axis   = Seating::axis( $places );
		$this->assertNotNull( $axis );
		$this->assertEqualsWithDelta( 0.55, $axis['from']['y'], 0.0001 );
		$this->assertEqualsWithDelta( 0.55, $axis['to']['y'], 0.0001 );
		$this->assertEqualsWithDelta( 0.27, min( $axis['from']['x'], $axis['to']['x'] ), 0.0001 );
		$this->assertEqualsWithDelta( 0.73, max( $axis['from']['x'], $axis['to']['x'] ), 0.0001 );
	}

	public function test_cameras_in_front_of_the_line_do_not_cross_it(): void {
		$places = $this->places( array( 'round_1', 'round_2', 'round_3', 'round_4' ) );
		$this->assertSame( array(), Seating::crossing( $places, $this->cameras() ) );
	}

	public function test_a_camera_behind_the_line_crosses_it(): void {
		$places = $this->places( array( 'round_1', 'round_2', 'round_3', 'round_4' ) );
		$cross  = Seating::crossing(
			$places,
			$this->cameras(
				array(
					'close' => array(
						'x' => 0.5,
						'y' => 0.2,
					),
				)
			)
		);
		$this->assertSame( array( 'close' ), array_values( $cross ) );
	}

	public function test_a_camera_on_the_line_crosses_nothing(): void {
		$places = $this->places( array( 'round_1', 'round_2', 'round_3', 'round_4' ) );
		$this->assertSame(
			array(),
			Seating::crossing(
				$places,
				$this->cameras(
					array(
						'close' => array(
							'x' => 0.5,
							'y' => 0.55,
						),
					)
				)
			)
		);
	}

	public function test_a_round_begins_with_everybody_or_with_the_leader(): void {
		$this->assertSame( 'total', Seating::insert_for( 0 ) );
		$this->assertSame( 'pair', Seating::insert_for( 1 ) );
		$this->assertSame( 'total', Seating::insert_for( 2 ) );
		$this->assertSame( 'total', Seating::block( 'round', 0, false )[0]['shot'] );
		$this->assertSame( 'pair', Seating::block( 'round', 1, false )[0]['shot'] );
	}

	public function test_the_first_block_begins_with_everybody_and_ends_with_the_speaker(): void {
		$first = Seating::block( 'round', 0, true );
		$this->assertSame( array( 'total', 'total', 'close' ), array_column( $first, 'shot' ) );
		$this->assertSame( Seating::MIN_SECONDS['total'], $first[0]['min'] );
		$this->assertSame( 'speaker', end( $first )['aim'] );

		$later = Seating::block( 'position', 1, false );
		$this->assertSame( array( 'close' ), array_column( $later, 'shot' ) );
		$this->assertSame( Seating::MIN_SECONDS['close'], $later[0]['min'] );
	}

	public function test_the_sequence_counts_the_rounds_of_the_episode(): void {
		$sequence = Seating::sequence( array( 'round', 'position', 'round', 'summary' ), array( 1, 1, 2, 3 ) );
		$this->assertCount( 4, $sequence );
		$this->assertSame( 'total', $sequence[0]['shots'][0]['shot'] );
		$this->assertSame( 'pair', $sequence[2]['shots'][0]['shot'] );
		$this->assertSame( 3, $sequence[3]['person'] );
		$this->assertSame( array( 'close' ), array_column( $sequence[3]['shots'], 'shot' ) );
	}

	public function test_the_camera_set_of_a_discussion(): void {
		$cameras = Seating::cameras();
		$this->assertSame( array( 'total', 'pair', 'close' ), array_column( $cameras, 'shot' ) );
		$this->assertSame( array( 'group', 'leader_and_speaker', 'speaker' ), array_column( $cameras, 'aim' ) );
		foreach ( $cameras as $camera ) {
			$this->assertSame( Seating::MIN_SECONDS[ $camera['shot'] ], $camera['min'] );
		}
	}

	public function test_the_plan_of_a_discussion_carries_everything_the_page_shows(): void {
		$plan = Seating::plan( $this->places( array( 'round_1', 'round_2', 'round_3', 'round_4' ) ), $this->cameras() );
		$this->assertTrue( $plan['planned'] );
		$this->assertCount( 4, $plan['order'] );
		$this->assertSame( array(), $plan['missing'] );
		$this->assertNotNull( $plan['axis'] );
		$this->assertSame( array(), $plan['crossing'] );
		$this->assertSame( array( 'total', 'pair', 'close' ), array_column( $plan['cameras'], 'shot' ) );
		$this->assertSame( array( 'total', 'total', 'close' ), array_column( $plan['block'], 'shot' ) );
	}

	public function test_the_words_of_a_group_picture_follow_the_places_of_the_plan(): void {
		$words = Seating::group_words(
			array( 11, 12, 13, 14 ),
			$this->places( array( 'round_1', 'round_2', 'round_3', 'round_4' ) )
		);
		$this->assertCount( 4, $words );
		$this->assertStringContainsString( 'The person from image 1 sits in the middle', $words[0] );
		$this->assertStringContainsString( 'The person from image 2 sits on the left', $words[1] );
		$this->assertStringContainsString( 'The person from image 3 sits on the right', $words[2] );
		$this->assertStringContainsString( 'The person from image 4 sits opposite the moderation', $words[3] );
		$this->assertSame( array(), Seating::group_words( array( 11, 12, 13 ), array() ), 'ohne Plätze im Raumplan keine Sätze' );
	}

	public function test_a_group_of_three_leaves_the_place_opposite_empty(): void {
		$words = Seating::group_words( array( 11, 12, 13 ), $this->places( array( 'round_1', 'round_2', 'round_3' ) ) );
		$this->assertCount( 3, $words );
		$this->assertStringContainsString( 'The person from image 3 sits on the right', $words[2] );
	}

	public function test_the_room_plan_hands_the_discussion_out(): void {
		$studio = array(
			'id'     => 7,
			'title'  => 'Teststudio',
			'room'   => array(
				'template' => 'round_four',
				'places'   => Room::from_template( 'round_four' ),
				'cameras'  => array(),
			),
			'scenes' => array(),
		);
		$plan   = Room::plan( $studio );
		$this->assertArrayHasKey( 'discussion', $plan );
		$this->assertCount( 4, $plan['discussion']['order'] );
		$this->assertSame( array( 'round_1', 'round_2', 'round_3', 'round_4' ), array_column( $plan['discussion']['order'], 'place' ) );
	}
}
