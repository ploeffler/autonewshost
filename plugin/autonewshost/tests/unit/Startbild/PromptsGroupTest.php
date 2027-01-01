<?php
/**
 * The prompt of a start picture that shows three or four presenters together: the group picture of a
 * discussion. Every person and the studio are told apart by the number of their image, and the places
 * of the room plan are part of it.
 *
 * @package Autonewshost
 */

use Autonewshost\Style\Prompt;
use Autonewshost\Startbild\Prompts;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class PromptsGroupTest extends TestCase {

	protected function setUp(): void {
			parent::setUp();
			Monkey\setUp();
			Functions\when( '__' )->returnArg();
			Functions\when( 'wp_json_encode' )->alias( static fn( $value ) => (string) json_encode( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- the alias stands for the WordPress function.
	}

	protected function tearDown(): void {
			Monkey\tearDown();
			parent::tearDown();
	}

		/**
		 * Style of a show without a style of its own.
		 *
		 * @return array<string,array<string,mixed>>
		 */
	private function layers(): array {
			return array(
				Prompt::STATION => array( 'rules' => 'Station rules.' ),
				Prompt::SHOW    => array( 'look' => 'Show look.' ),
			);
	}

		/**
		 * Where the people of a group sit.
		 *
		 * @param int $people How many.
		 * @return string[]
		 */
	private function places( int $people ): array {
			$words = array(
				'The person from image 1 sits in the middle, at the place "Round, place 1" of the room plan.',
				'The person from image 2 sits on the left, at the place "Round, place 2" of the room plan.',
				'The person from image 3 sits on the right, at the place "Round, place 3" of the room plan.',
				'The person from image 4 sits opposite the moderation, at the place "Round, place 4" of the room plan.',
			);
			return array_slice( $words, 0, $people );
	}

	public function test_a_group_of_three_tells_three_people_and_the_studio_apart(): void {
			$prompt = Prompts::group_snapshot( $this->layers(), '', 'total', 'landscape', 'photorealistic', null, 3, implode( ' ', $this->places( 3 ) ) );

			$this->assertStringContainsString( 'exactly these 3 people', $prompt['text'] );
			$this->assertStringContainsString( 'image 4 shows the studio', $prompt['text'] );
			$this->assertStringContainsString( 'Exactly 3 people. No text, no logos, no other people.', $prompt['text'] );
			$this->assertStringContainsString( 'the other people from images 2 to 3', $prompt['text'] );
			$this->assertStringContainsString( 'the studio from image 4', $prompt['text'] );
			$this->assertStringContainsString( 'The person from image 1 sits in the middle', $prompt['text'] );
			$this->assertStringContainsString( 'The person from image 3 sits on the right', $prompt['text'] );
			$this->assertStringNotContainsString( 'The person from image 4 sits', $prompt['text'] );
	}

	public function test_a_group_of_four_counts_one_image_more(): void {
			$prompt = Prompts::group_snapshot( $this->layers(), '', 'total', 'landscape', 'photorealistic', null, 4, implode( ' ', $this->places( 4 ) ) );

			$this->assertStringContainsString( 'exactly these 4 people', $prompt['text'] );
			$this->assertStringContainsString( 'image 5 shows the studio', $prompt['text'] );
			$this->assertStringContainsString( 'the studio from image 5', $prompt['text'] );
			$this->assertStringContainsString( 'Exactly 4 people.', $prompt['text'] );
			$this->assertStringContainsString( 'The person from image 4 sits opposite the moderation', $prompt['text'] );
	}

	public function test_a_group_picture_in_nine_by_sixteen_keeps_its_own_words(): void {
			$portrait = Prompts::group_snapshot( $this->layers(), '', 'total', 'portrait', 'photorealistic', null, 3, implode( ' ', $this->places( 3 ) ) );

			$this->assertStringContainsString( 'Vertical 9:16 picture', $portrait['text'] );
			$this->assertStringContainsString( 'Exactly 3 people.', $portrait['text'] );
	}

	public function test_a_correction_of_a_group_picture_counts_all_people(): void {
			$prompt = Prompts::fix( $this->layers(), 'everyone laughs', 4 );

			$this->assertStringContainsString( 'finished picture of 4 presenters in a studio, images 2 to 5 show the people', $prompt['text'] );
			$this->assertStringContainsString( 'Change only this in image 1: "everyone laughs"', $prompt['text'] );
			$this->assertStringContainsString( 'The faces stay those of images 2 to 5', $prompt['text'] );
			$this->assertStringContainsString( 'Exactly 4 people.', $prompt['text'] );
	}

	public function test_a_correction_of_one_person_stays_as_it_was(): void {
			$prompt = Prompts::fix( $this->layers(), 'the jacket is red' );

			$this->assertStringContainsString( 'finished picture of a presenter in a studio', $prompt['text'] );
			$this->assertStringContainsString( 'Exactly one person.', $prompt['text'] );
			$this->assertStringContainsString( 'The face stays', $prompt['text'] );
	}
}
