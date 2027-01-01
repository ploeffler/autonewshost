<?php
/**
 * Which model writes the texts: how a choice is read, cleaned and refused.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Tests\Unit\Ai;

use Autonewshost\Ai\Models;
use Autonewshost\Ai\Writing;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class WritingTest extends TestCase {

	/**
	 * Connections the tests see, by id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $connections = array();

	/**
	 * What is stored as a choice, by "post:key".
	 *
	 * @var array<string,mixed>
	 */
	private array $meta = array();

	/**
	 * What an administrator released, "connection|model".
	 *
	 * @var mixed
	 */
	private $released = array();

	/**
	 * The lists of models kept for a day, by connection id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $lists = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'sanitize_key' )->alias(
			static fn( $key ): string => strtolower( (string) preg_replace( '~[^a-zA-Z0-9_\-]~', '', (string) $key ) )
		);
		Functions\when( 'get_option' )->alias(
			function ( $name, $fallback = false ) {
				if ( 'anh_nd_connections' === $name ) {
					return array_values( $this->connections );
				}
				if ( Writing::RELEASED_OPTION === $name ) {
					return $this->released;
				}
				if ( str_starts_with( $name, Models::OPTION ) ) {
					return $this->lists[ substr( $name, strlen( Models::OPTION ) ) ] ?? $fallback;
				}
				return $fallback;
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			function ( $post, $key ) {
				return $this->meta[ $post . ':' . $key ] ?? '';
			}
		);
		Writing::forget();
		Models::forget();
	}

	protected function tearDown(): void {
		Writing::forget();
		Models::forget();
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * A connection row as the page "Connections" stores it.
	 *
	 * @param string     $id        Connection id.
	 * @param bool       $on        Whether it is switched on.
	 * @param int        $calls     Limit in calls, 0 for none.
	 * @param int[]|null $newsrooms Newsrooms it writes for alone, null for all.
	 * @return array<string,mixed>
	 */
	private function connection( string $id, bool $on = true, int $calls = 0, ?array $newsrooms = null ): array {
		return array(
			'id'          => $id,
			'driver'      => 'openai',
			'label'       => $id,
			'enabled'     => $on,
			'limit_calls' => 0 === $calls ? null : $calls,
			'newsrooms'   => $newsrooms,
		);
	}

	/**
	 * Keeps a list of models for a connection, so that the card reads it instead of asking a provider.
	 *
	 * @param string   $id     Connection id.
	 * @param string[] $models Model ids.
	 */
	private function list_for( string $id, array $models ): void {
		$this->lists[ $id ] = array(
			'checked' => time(),
			'models'  => array_map(
				static fn( string $model ): array => array(
					'id'   => $model,
					'name' => strtoupper( $model ),
				),
				$models
			),
		);
	}

	public function test_a_model_id_is_taken_only_as_providers_write_it(): void {
		$this->assertSame( 'claude-sonnet-5', Writing::model_id( 'claude-sonnet-5' ) );
		$this->assertSame( 'anthropic/claude-sonnet-5', Writing::model_id( 'anthropic/claude-sonnet-5' ) );
		$this->assertSame( 'qwen2.5:7b-instruct-q4_K_M', Writing::model_id( 'qwen2.5:7b-instruct-q4_K_M' ) );
		$this->assertSame( 'ft:gpt-4o-mini:acme::abc', Writing::model_id( 'ft:gpt-4o-mini:acme::abc' ) );
		$this->assertSame( '', Writing::model_id( 'openai/gpt-5~latest' ) );

		$this->assertSame( '', Writing::model_id( '' ) );
		$this->assertSame( '', Writing::model_id( ' model' ) );
		$this->assertSame( '', Writing::model_id( '../etc/passwd' ) );
		$this->assertSame( '', Writing::model_id( 'modell;rm -rf' ) );
		$this->assertSame( '', Writing::model_id( array( 'gpt-5' ) ) );
		$this->assertSame( '', Writing::model_id( 42 ) );
		$this->assertSame( str_repeat( 'a', 191 ), Writing::model_id( str_repeat( 'a', 191 ) ) );
		$this->assertSame( '', Writing::model_id( str_repeat( 'a', 192 ) ) );
		$this->assertSame( str_repeat( 'a', 190 ), Writing::model_id( str_repeat( 'a', 190 ) ) );
	}

	public function test_a_stored_choice_is_read_and_cleaned(): void {
		$this->meta[ '7:' . Writing::SHOW_META ] = array(
			'connection'          => 'OpenAI',
			'model'               => 'gpt-6.2-sol',
			'fallback_model'      => 'gpt-5-mini',
			'fallback_connection' => 'OpenAI',
			'porcelain'           => 'dropped',
		);

		$this->assertSame(
			array(
				'connection'          => 'openai',
				'model'               => 'gpt-6.2-sol',
				'fallback_connection' => 'openai',
				'fallback_model'      => 'gpt-5-mini',
			),
			Writing::of_show( 7 )
		);
	}

	public function test_a_choice_without_a_model_counts_as_none(): void {
		$this->meta[ '7:' . Writing::SHOW_META ] = array(
			'connection' => 'openai',
			'model'      => '',
		);

		$this->assertSame( array(), Writing::of_show( 7 ) );
		$this->assertSame( array(), Writing::of_newsroom( 0 ) );
	}

	public function test_a_choice_is_read_once_until_it_is_forgotten(): void {
		$this->meta[ '9:' . Writing::NEWSROOM_META ] = array(
			'connection' => 'openai',
			'model'      => 'gpt-6.3-astra',
		);
		Writing::of_newsroom( 9 );
		$this->meta[ '9:' . Writing::NEWSROOM_META ] = array(
			'connection' => 'openai',
			'model'      => 'gpt-5',
		);
		$this->assertSame( 'gpt-6.3-astra', Writing::of_newsroom( 9 )['model'] );

		Writing::forget();
		$this->assertSame( 'gpt-5', Writing::of_newsroom( 9 )['model'] );
	}

	public function test_models_an_administrator_released_are_read_as_pairs(): void {
		$this->released = array( 'openai|gpt-6.3-astra', 5, null, 'openai|gpt-5' );

		$this->assertSame( array( 'openai|gpt-6.3-astra', 'openai|gpt-5' ), Writing::released() );
	}

	public function test_the_card_carries_the_right_of_its_place(): void {
		$this->connections['openai'] = $this->connection( 'openai' );
		$this->list_for( 'openai', array( 'gpt-6.2-sol' ) );

		$read = Writing::card( array(), 0, false, false );
		$this->assertSame(
			array(
				'edit' => false,
				'all'  => false,
			),
			$read['can']
		);
		$this->assertSame( '', $read['own'] );
		$this->assertSame( array( 'gpt-6.2-sol' ), array_column( $read['models'][0]['models'], 'id' ) );

		$write = Writing::card( array(), 0, true, true );
		$this->assertSame(
			array(
				'edit' => true,
				'all'  => true,
			),
			$write['can']
		);
	}

	public function test_the_card_lists_the_connections_of_its_newsroom_alone(): void {
		$this->connections['shared'] = $this->connection( 'shared' );
		$this->connections['own']    = $this->connection( 'own', true, 0, array( 7 ) );
		$this->connections['other']  = $this->connection( 'other', true, 0, array( 9 ) );
		foreach ( array( 'shared', 'own', 'other' ) as $id ) {
			$this->list_for( $id, array( 'gpt-6.2-sol' ) );
		}

		$card = Writing::card( array(), 7, true, true );
		$this->assertSame( array( 'shared', 'own' ), array_column( $card['models'], 'id' ) );
		$this->assertSame( 'own', $card['own'] );
		$this->assertSame( array( 'shared' ), array_column( Writing::card( array(), 0, true, true )['models'], 'id' ), 'Without a newsroom only the connections for all count' );
	}

	public function test_a_choice_of_a_show_brings_the_hint_too(): void {
		Functions\when( 'get_posts' )->justReturn( array() );
		$this->meta[ '4:' . Writing::SHOW_META ] = array(
			'connection' => 'shared',
			'model'      => 'gpt-6.2-sol',
		);

		$this->assertSame( '', Writing::hint( 7 ), 'The newsroom alone has no choice of its own.' );
		$this->assertNotSame( '', Writing::hint( 7, 4 ), 'A show with a choice of its own needs the hint as well.' );
		$this->assertSame( '', Writing::hint( 7, 5 ), 'A show without a choice needs none.' );
	}

	public function test_a_connection_of_another_newsroom_is_refused(): void {
		$this->connections['own'] = $this->connection( 'own', true, 0, array( 7 ) );

		$this->assertSame( '', Writing::refusal( 'own', 'gpt-6.2-sol', array(), true, 7 ) );
		$this->assertSame( 'This connection writes for another newsroom.', Writing::refusal( 'own', 'gpt-6.2-sol', array(), true, 8 ) );
		$this->assertSame( 'This connection does not exist any more.', Writing::refusal( 'gone', 'gpt-6.2-sol', array(), true, 7 ) );
	}

	public function test_a_model_of_a_switched_off_connection_is_refused(): void {
		$this->connections['off'] = $this->connection( 'off', false );

		$this->assertSame( 'This connection is switched off.', Writing::refusal( 'off', 'gpt-6.2-sol', array(), true ) );
		$this->assertSame( 'This connection does not exist any more.', Writing::refusal( 'gone', 'gpt-6.2-sol', array(), true ) );
	}

	public function test_a_model_without_a_known_price_needs_a_limit_for_calls(): void {
		$this->connections['openai']  = $this->connection( 'openai' );
		$this->connections['limited'] = $this->connection( 'limited', true, 100 );

		$this->assertSame(
			'The price of this model is unknown, and the connection has no limit for calls.',
			Writing::refusal( 'openai', 'some-model-nobody-knows', array(), true )
		);
		$this->assertSame( '', Writing::refusal( 'limited', 'some-model-nobody-knows', array(), true ) );
		$this->assertSame( '', Writing::refusal( 'openai', 'gpt-6.2-sol', array(), true ) );
	}

	public function test_only_an_administrator_chooses_a_model_nobody_chose_before(): void {
		$this->connections['openai'] = $this->connection( 'openai' );
		$this->released              = array( 'openai|gpt-6.3-astra' );

		$this->assertSame(
			'Only an administrator may choose this model. It may cost money.',
			Writing::refusal( 'openai', 'gpt-6.2-sol', array(), false )
		);
		$this->assertSame( '', Writing::refusal( 'openai', 'gpt-6.3-astra', array(), false ) );
		$this->assertSame( '', Writing::refusal( 'openai', 'gpt-6.2-sol', array(), true ) );
	}

	public function test_a_model_does_not_stand_in_for_itself(): void {
		$this->connections['openai'] = $this->connection( 'openai' );
		$choice                      = array(
			'connection'     => 'openai',
			'model'          => 'gpt-6.2-sol',
			'fallback_model' => 'gpt-5-mini',
		);

		$this->assertSame(
			'The same model of the same connection cannot stand in for itself.',
			Writing::refusal( 'openai', 'gpt-6.2-sol', $choice, true )
		);
		$this->assertSame( '', Writing::refusal( 'openai', 'gpt-5-mini', $choice, true ) );
	}
}
