<?php
/**
 * The writing model a newsroom and a show choose: its rights, its connections and what is refused.
 *
 * @package Autonewshost
 */

use Autonewshost\Ai\LimitReached;
use Autonewshost\Ai\Models;
use Autonewshost\Ai\NewsdeskAi;
use Autonewshost\Ai\Request;
use Autonewshost\Ai\Writing;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsroom\Repository;

require_once __DIR__ . '/RestCase.php';

/**
 * The connections here answer with a list of models and with one text; nothing else leaves the test.
 */
class WritingModelTest extends RestCase {

	/**
	 * Requests by host and path, as "host/path".
	 *
	 * @var array<string,int>
	 */
	private array $asked = array();

	/**
	 * The card at the virtual member "Script editor" of a newsroom.
	 */
	private const CARD = '/redaktion/mitarbeiter/{writer}/schreiben';

	public function set_up(): void {
		parent::set_up();
		$this->ids['writer'] = Repository::save_staff(
			array(
				'newsroom_id' => $this->ids['home'],
				'role'        => 'script_editor',
				'name'        => 'Geheim Skript',
			)
		);
		Writing::forget();
		Models::forget();
		// Answers take the place of the offline filter of RestCase, which ignores what another filter said.
		remove_filter( 'pre_http_request', array( RestCase::class, 'offline' ), 10 );
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	public function tear_down(): void {
		Writing::forget();
		Models::forget();
		parent::tear_down();
	}

	/**
	 * An AI connection for all newsrooms, or for the ones told alone.
	 *
	 * @param string     $name      Name, host and model.
	 * @param int[]|null $newsrooms Newsrooms it writes for alone, null for all.
	 */
	private function connection( string $name, ?array $newsrooms = null ): Connection {
		return Connections::save(
			new Connection(
				'',
				'openai_compatible',
				ucfirst( $name ),
				true,
				array( 'check', 'group', 'translate', 'categorize' ),
				array(
					'base_url' => "https://$name.example.org/v1",
					'api_key'  => "key-of-$name",
					'model'    => "model-of-$name",
				),
				50,
				newsrooms: $newsrooms
			)
		);
	}

	/**
	 * Answers the list of models and the text; everything else stays offline.
	 *
	 * @param mixed               $response Response so far.
	 * @param array<string,mixed> $args     Request.
	 * @param string              $url      Address.
	 * @return mixed
	 */
	public function answer( $response, $args, $url ) {
		$host = strtok( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' );
		$path = str_contains( $url, '/models' ) ? 'models' : ( str_contains( $url, '/chat/completions' ) ? 'chat' : '' );
		if ( '' === $path ) {
			return $response;
		}
		$this->asked[ $host . '/' . $path ] = ( $this->asked[ $host . '/' . $path ] ?? 0 ) + 1;
		$body                               = 'models' === $path
			? array( 'data' => array( array( 'id' => "model-of-$host" ), array( 'id' => "second-of-$host" ) ) )
			: array(
				'choices' => array( array( 'message' => array( 'content' => '{"text":"Die Bruecke ist wieder offen."}' ) ) ),
				'usage'   => array(
					'prompt_tokens'     => 100,
					'completion_tokens' => 50,
				),
			);
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Sends a request that must succeed.
	 *
	 * @param array<string,mixed>|null $body Body.
	 * @return array<string,mixed>
	 */
	private function ok( string $method, string $path, ?array $body = null ): array {
		$response = $this->call( $method, $path, $body );
		$this->assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return (array) $response->get_data();
	}

	/**
	 * Sends a request that must be refused as a mistake in the input, and returns why.
	 *
	 * @param array<string,mixed>|null $body Body.
	 */
	private function refused( string $method, string $path, ?array $body = null ): string {
		$response = $this->call( $method, $path, $body );
		$this->assertSame( 400, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return (string) ( $response->get_data()['message'] ?? '' );
	}

	public function test_the_card_at_the_script_editor_carries_the_right_of_this_place(): void {
		self::login( 'administrator' );
		$card = $this->ok( 'GET', self::CARD );
		$this->assertSame(
			array(
				'edit' => true,
				'all'  => true,
			),
			$card['can']
		);

		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$card = $this->ok( 'GET', self::CARD );
		$this->assertSame(
			array(
				'edit' => true,
				'all'  => false,
			),
			$card['can'],
			'Managing staff may change it, choosing any model may not'
		);

		// Those who only read the newsroom see the card and may not change it.
		self::login( 'anh_editor', $this->ids['home'] );
		$card = $this->ok( 'GET', self::CARD );
		$this->assertSame(
			array(
				'edit' => false,
				'all'  => false,
			),
			$card['can']
		);
		$this->assertSame(
			403,
			$this->call(
				'POST',
				self::CARD,
				array(
					'connection' => '',
					'model'      => '',
				)
			)->get_status()
		);
	}

	public function test_the_lists_are_read_again_only_when_asked_to(): void {
		$this->connection( 'shared' );
		self::login( 'administrator' );

		Models::forget();
		$card = $this->ok( 'GET', self::CARD );
		$this->assertTrue( $card['models'][0]['ok'], (string) ( $card['models'][0]['error'] ?? '' ) );
		$this->assertSame( 1, $this->asked['shared/models'] ?? 0 );

		// The list of the day is kept, so a second visit does not ask the provider again.
		Models::forget();
		$card = $this->ok( 'GET', self::CARD );
		$this->assertSame( array( 'model-of-shared', 'second-of-shared' ), array_column( $card['models'][0]['models'] ?? array(), 'id' ) );
		$this->assertSame( 1, $this->asked['shared/models'] ?? 0, 'The list of the day counts, not a new one' );

		Models::forget();
		$this->ok( 'GET', self::CARD . '?refresh=1' );
		$this->assertSame( 2, $this->asked['shared/models'] ?? 0, 'refresh=1 reads the lists again' );
	}

	public function test_a_writing_connection_of_another_newsroom_is_neither_shown_nor_taken(): void {
		$shared  = $this->connection( 'shared' );
		$foreign = $this->connection( 'foreign', array( $this->ids['general'] ) );
		self::login( 'administrator' );

		$card = $this->ok( 'GET', self::CARD );
		$this->assertSame( array( $shared->id ), array_column( $card['models'], 'id' ) );
		$this->assertSame( 0, $this->asked['foreign/models'] ?? 0, 'The models of another newsroom are not even read' );

		$message = $this->refused( 'POST', self::CARD, array( 'connection' => $foreign->id, 'model' => 'model-of-foreign' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short body of one test.
		$this->assertStringContainsString( 'Choose the connection the model belongs to.', $message );
		$this->assertSame( '', (string) get_post_meta( $this->ids['home'], Writing::NEWSROOM_META, true ) );
	}

	public function test_a_newsroom_with_a_writing_connection_of_its_own_writes_only_with_it(): void {
		$shared = $this->connection( 'shared' );
		$own    = $this->connection( 'own', array( $this->ids['home'] ) );
		self::login( 'administrator' );

		$card = $this->ok( 'GET', self::CARD );
		$this->assertSame( $own->id, $card['own'] );
		$this->assertSame( array( $shared->id, $own->id ), array_column( $card['models'], 'id' ) );

		$message = $this->refused( 'POST', self::CARD, array( 'connection' => $shared->id, 'model' => 'model-of-shared' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short body of one test.
		$this->assertStringContainsString( 'own connection', $message );

		// The first model comes from the own connection, the model that stands in may come from another one.
		$card = $this->ok(
			'POST',
			self::CARD,
			array(
				'connection'          => $own->id,
				'model'               => 'model-of-own',
				'fallback_connection' => $shared->id,
				'fallback_model'      => 'model-of-shared',
			)
		);
		$this->assertSame( 'model-of-own', $card['chosen']['model'] );
		$this->assertSame( 'model-of-shared', $card['chosen']['fallback_model'] );
	}

	public function test_a_chosen_model_whose_connection_is_gone_never_gives_way_to_the_website(): void {
		$this->connection( 'shared' );
		// As if the chosen connection had been deleted after the choice was made.
		update_post_meta(
			$this->ids['home'],
			Writing::NEWSROOM_META,
			array(
				'connection' => 'gone',
				'model'      => 'gpt-5',
			)
		);
		Writing::forget();

		try {
			( new NewsdeskAi() )->complete( new Request( 'script_story', 'x', newsroom_id: $this->ids['home'] ) );
			$this->fail( 'A text with a chosen model must not be written by another model.' );
		} catch ( LimitReached $e ) {
			$this->assertStringContainsString( 'The chosen model is gone with its connection.', $e->getMessage() );
		}
		$this->assertSame( array(), $this->asked, 'The connection of the website is not asked instead' );
	}

	public function test_a_task_never_writes_through_the_connection_of_another_newsroom(): void {
		$foreign = $this->connection( 'foreign', array( $this->ids['general'] ) );
		// A choice that names it, as if it had been kept before the connection was given to another newsroom.
		update_post_meta(
			$this->ids['home'],
			Writing::NEWSROOM_META,
			array(
				'connection' => $foreign->id,
				'model'      => 'model-of-foreign',
			)
		);
		Writing::forget();

		try {
			( new NewsdeskAi() )->complete( new Request( 'script_story', 'x', newsroom_id: $this->ids['home'] ) );
			$this->fail( 'The connection of another newsroom must not answer.' );
		} catch ( LimitReached $e ) {
			$this->assertStringContainsString( 'The chosen connection writes for another newsroom.', $e->getMessage() );
		}
		$this->assertSame( array(), $this->asked, 'Nothing is asked' );
	}

	public function test_the_model_that_stands_in_answers_and_the_reason_is_named(): void {
		$this->connection( 'shared' );
		$second = $this->connection( 'second' );
		update_post_meta(
			$this->ids['home'],
			Writing::NEWSROOM_META,
			array(
				'connection'          => 'gone',
				'model'               => 'gpt-5',
				'fallback_connection' => $second->id,
				'fallback_model'      => 'model-of-second',
			)
		);
		Writing::forget();

		$answer = ( new NewsdeskAi() )->complete( new Request( 'script_story', 'x', newsroom_id: $this->ids['home'] ) );
		$this->assertSame( 'model-of-second', $answer->model );
		$this->assertStringContainsString( 'The chosen model is gone with its connection.', $answer->fallback );
		$this->assertSame( array( 'second/chat' => 1 ), $this->asked );
	}
}
