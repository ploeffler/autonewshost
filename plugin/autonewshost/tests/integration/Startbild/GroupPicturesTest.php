<?php
/**
 * The group picture of a discussion with three presenters: what the show needs, what an order is made
 * of, and that the wide shot of the video takes it.
 *
 * @package Autonewshost
 */

use Autonewshost\Fal\ImageMaker;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\RenderJob;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;
use Autonewshost\Startbild\Actions;
use Autonewshost\Startbild\Needs;
use Autonewshost\Startbild\Pictures;
use Autonewshost\Startbild\Production;
use Autonewshost\Startbild\Settings;
use Autonewshost\Studio\Repository as StudioRepository;
use Autonewshost\Studio\Room;
use Autonewshost\Studio\Seating;

require_once __DIR__ . '/StartbilderCase.php';

class GroupPicturesTest extends StartbilderCase {

	private const A = '11111111-2222-4333-8444-555555555555';

		/** The three presenters of the discussion, in the order they sit. */
	private array $cast = array();

		/** The discussion. */
	private int $group = 0;

	public function set_up(): void {
			parent::set_up();
			self::login( 'anh_editor_in_chief', $this->ids['home'] );
			$this->cast = array( $this->ids['member'] );
		foreach ( array( 'Zweite Moderation', 'Dritte Moderation' ) as $name ) {
				$id = Repository::save_staff(
					array(
						'newsroom_id' => $this->ids['home'],
						'role'        => 'presenter',
						'name'        => $name,
						'voice'       => 'bert',
					)
				);
				$this->person( (int) $id, array( $this->image() ) );
				$this->cast[] = (int) $id;
		}
			$this->group = (int) Template::save(
				array(
					'title'       => 'Runde',
					'newsroom_id' => $this->ids['home'],
					'format'      => 'discussion',
					'language'    => 'de',
					'studio_id'   => $this->ids['studio'],
					'sections'    => array(
						array(
							'section' => 'politik',
							'weight'  => 1,
						),
					),
				)
			);
			Presenters::save_show( $this->group, $this->cast, Rotation::FIXED, 3 );
			Settings::save( $this->group, array( 'on' => true ) );
	}

		/** The discussion as Show\Template describes it. */
	private function show(): array {
			return Template::get( $this->group );
	}

		/** Name of the group picture of the three. */
	private function group_key(): string {
			$keys = Needs::groups( $this->show() );
			$this->assertNotEmpty( $keys, 'Eine Diskussion mit drei Personen braucht ein Gruppenbild.' );
			return $keys[0];
	}

		/** Name of an own picture of the first presenter. */
	private function alone_key(): string {
		$people = Needs::people( $this->show() );
		return Needs::key( $this->cast[0], $people[ $this->cast[0] ][0], 'landscape' );
	}

	/** All pictures of the show, by name. */
	private function cells(): array {
			$data = $this->ask( 'GET', '/startbilder/' . $this->group );
			return array_column( $data['cells'], null, 'key' );
	}

	/** Gives the studio the round plan of three, so that the picture gets the places of the plan. */
	private function plan(): void {
		$studio = StudioRepository::get( $this->ids['studio'] );
		StudioRepository::save(
			array_merge(
				$studio,
				array(
					'room' => array(
						'template' => 'round_three',
						'places'   => Room::from_template( 'round_three' ),
					),
				)
			),
			$this->ids['studio']
		);
	}

	private function fal( string $day = '10' ): void {
			$this->connect_fal();
			ImageMaker::save_limits( $day, '20' );
	}

	public function test_a_discussion_of_three_needs_one_picture_of_them_all(): void {
			$key = $this->group_key();
			$this->assertSame( implode( '+', $this->cast ) . '-total-landscape', $key );
			$this->assertSame( $this->cast, Needs::parts( $key )['people'], 'Alle drei, in der Reihenfolge der Plätze.' );
			$this->assertSame( Seating::TOTAL, Needs::parts( $key )['scene'] );

			$this->assertContains( $key, Needs::of( $this->show() ), 'Die Liste der Sendung nennt es.' );
			$this->assertContains( $key, Production::groups_missing( $this->show() ) );
			$this->assertSame( Production::groups_missing( $this->show() ), $this->ask( 'GET', '/startbilder/' . $this->group )['groups_missing'] );

			$waiting = array_merge( array(), ...array_values( Production::waiting( $this->group ) ) );
			$this->assertNotContains( $key, $waiting, 'Ein Gruppenbild hält keine Folge auf.' );
	}

	public function test_the_workspace_names_the_people_of_a_group(): void {
			$cell = $this->cells()[ $this->group_key() ];
			$this->assertTrue( $cell['group'] );
			$this->assertSame( array( 'Geheim Presenter', 'Zweite Moderation', 'Dritte Moderation' ), $cell['names'] );
			$this->assertSame( '', $cell['left'], 'Links und rechts gibt es nur beim Zweierbild.' );
			$this->assertSame( '', $cell['right'] );

			$alone = $this->cells()[ $this->alone_key() ];
			$this->assertFalse( $alone['group'] );
			$this->assertSame( array(), $alone['names'] );
	}

	public function test_a_group_is_ordered_from_all_faces_and_the_studio(): void {
			$this->plan();
			$this->fal();
			$key    = $this->group_key();
			$orders = array( $key => self::A );
			$price  = $this->ask( 'POST', '/startbilder/' . $this->group . '/preis', array( 'cells' => array( $key ) ) );
			$this->assertSame( 1, $price['count'] );
			$this->assertSame( '', $price['refusal'] );
			$this->ask(
				'POST',
				'/startbilder/' . $this->group . '/bilder',
				array(
					'orders' => $orders,
					'usd'    => $price['usd'],
				)
			);
			$this->work( self::A );

			$sent = $this->orders[0];
			$this->assertCount( 4, $sent['image_urls'], 'Drei Gesichter, dann das Studio.' );
			$this->assertStringContainsString( 'exactly these 3 people', $sent['prompt'] );
			$this->assertStringContainsString( 'image 4 shows the studio', $sent['prompt'] );
			$this->assertStringContainsString( 'Exactly 3 people. No text, no logos, no other people.', $sent['prompt'] );
			$this->assertStringContainsString( 'The person from image 1 sits in the middle, at the place', $sent['prompt'] );
			$this->assertStringContainsString( 'The person from image 3 sits on the right, at the place', $sent['prompt'] );

			$cell = $this->cells()[ $key ];
			$this->assertSame( 'review', $cell['state'] );
			$this->ask(
				'POST',
				'/startbilder/' . $this->group . '/bilder/' . $key,
				array(
					'action' => 'take',
					'image'  => $cell['next']['id'],
				)
			);
			$this->assertNotContains( $key, Production::groups_missing( $this->show() ) );
	}

	public function test_the_wide_shot_of_the_video_takes_the_group_picture(): void {
			$key   = $this->group_key();
			$image = $this->image();
			Pictures::change(
				$this->group,
				static function ( array $all ) use ( $key, $image ): array {
							$all['cells'][ $key ] = array(
								'image' => $image,
								'state' => array(),
								'at'    => time(),
							);
							return $all;
				}
			);
			$job    = new RenderJob( 1, 2, $this->group, 'hash', 1, 'de', Availability::VIDEO, 'Runde', array(), array(), array( 'scenes' => array() ), array(), true, array() );
			$images = Production::images( $job );
			$this->assertNotNull( $images );
			$this->assertSame( $image, $images( $this->cast[0], Seating::TOTAL ), 'Die Totale zeigt alle drei.' );
			$this->assertSame( 0, $images( $this->cast[1], 'close' ), 'Die Nahe bleibt das Bild der Person, hier noch keins.' );
	}

	public function test_the_summary_counts_the_group_picture_without_waiting_for_it(): void {
			$summary = Actions::summary( $this->show() );
			$this->assertSame( count( Needs::of( $this->show() ) ), $summary['total'] );
			$this->assertNotEmpty( $summary['groups'] );
			$this->assertSame( $summary['groups'], Production::groups_missing( $this->show() ) );
	}
}
