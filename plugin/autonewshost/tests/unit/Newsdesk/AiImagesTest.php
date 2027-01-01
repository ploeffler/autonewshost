<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Api\Ai;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AiWpStubs.php';

/** Pictures in tasks for the AI: only for services that take them, and nothing changes without. */
final class AiImagesTest extends TestCase {

	private const IMAGES = array(
		array( 'type' => 'image/jpeg', 'data' => 'SkZJRg==' ),
		array( 'type' => 'image/png', 'data' => 'UE5H' ),
	);

	protected function setUp(): void {
		anh_nd_test_reset();
		$GLOBALS['anh_nd_ai_calls'] = array();
		Registry::register();
		$this->answer( array() );
	}

	/** @param int[] $statuses Status of each call in turn, then 200. */
	private function answer( array $statuses ): void {
		$GLOBALS['anh_nd_ai_http'] = static function ( string $url ) use ( &$statuses ): array {
			$status = array_shift( $statuses ) ?? 200;
			if ( 200 !== $status ) {
				return array( $status, array( 'error' => array( 'message' => 'no' ) ) );
			}
			return array( 200, str_contains( $url, 'anthropic' )
				? array( 'content' => array( array( 'type' => 'text', 'text' => '{"text":"ok"}' ) ) )
				: array( 'choices' => array( array( 'message' => array( 'content' => '{"text":"ok"}' ) ) ) ) );
		};
	}

	/** @return array<string,mixed>|\WP_Error */
	private function ask( string $driver, array $more = array() ) {
		$settings = array( 'api_key' => 'key', 'model' => 'm' ) + ( 'openai_compatible' === $driver ? array( 'base_url' => 'https://ki.example.org/v1' ) : array() );
		Repository::save( Connection::from_array( array( 'id' => 'c', 'driver' => $driver, 'label' => 'KI', 'purposes' => array( 'check' ), 'limit_calls' => 10, 'settings' => $settings ) ) );
		return Ai::run( array( 'caller' => 'test', 'system' => 'Anweisung', 'prompt' => 'Aufgabe' ) + $more );
	}

	private function body( int $call = 0 ): array {
		return json_decode( $GLOBALS['anh_nd_ai_calls'][ $call ]['args']['body'], true );
	}

	/** The bodies were recorded before pictures were possible. */
	public function test_without_pictures_requests_are_the_same_as_before(): void {
		foreach ( array( 'anthropic', 'openai', 'openai_compatible' ) as $driver ) {
			$GLOBALS['anh_nd_ai_calls'] = array();
			$result                     = $this->ask( $driver );
			$this->assertSame( array( 'data', 'connection', 'provider', 'model', 'fallback', 'usage' ), array_keys( $result ), $driver );
			$this->assertSame( file_get_contents( __DIR__ . '/fixtures/ai-body-' . $driver . '.json' ), $GLOBALS['anh_nd_ai_calls'][0]['args']['body'], $driver );
		}
	}

	public function test_anthropic_gets_the_pictures_before_the_text(): void {
		$this->assertTrue( $this->ask( 'anthropic', array( 'images' => self::IMAGES ) )['images'] );
		$this->assertSame(
			array(
				array( 'type' => 'image', 'source' => array( 'type' => 'base64', 'media_type' => 'image/jpeg', 'data' => 'SkZJRg==' ) ),
				array( 'type' => 'image', 'source' => array( 'type' => 'base64', 'media_type' => 'image/png', 'data' => 'UE5H' ) ),
				array( 'type' => 'text', 'text' => 'Aufgabe' ),
			),
			$this->body()['messages'][0]['content']
		);
	}

	public function test_openai_gets_the_pictures_as_data_addresses(): void {
		$this->assertTrue( $this->ask( 'openai', array( 'images' => self::IMAGES ) )['images'] );
		$this->assertSame(
			array(
				array( 'type' => 'text', 'text' => 'Aufgabe' ),
				array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:image/jpeg;base64,SkZJRg==' ) ),
				array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:image/png;base64,UE5H' ) ),
			),
			$this->body()['messages'][1]['content']
		);
	}

	public function test_other_services_get_the_text_only(): void {
		$this->assertFalse( $this->ask( 'openai_compatible', array( 'images' => self::IMAGES ) )['images'] );
		$this->assertSame( 'Aufgabe', $this->body()['messages'][1]['content'] );
	}

	public function test_a_model_that_refuses_pictures_gets_the_text(): void {
		$this->answer( array( 400 ) );
		$result = $this->ask( 'anthropic', array( 'images' => self::IMAGES ) );
		$this->assertSame( array( array( 'text' => 'ok' ), false ), array( $result['data'], $result['images'] ) );
		$this->assertSame( 'Aufgabe', $this->body( 1 )['messages'][0]['content'] );

		$GLOBALS['anh_nd_ai_calls'] = array();
		$this->answer( array( 401 ) );
		$this->assertInstanceOf( \WP_Error::class, $this->ask( 'anthropic', array( 'images' => self::IMAGES ) ) );
		$this->assertCount( 1, $GLOBALS['anh_nd_ai_calls'] );
	}

	public function test_wrong_pictures_are_refused_before_anything_is_sent(): void {
		foreach ( array(
			'text',
			array( 'text' ),
			array( array( 'type' => 'image/svg+xml', 'data' => 'UE5H' ) ),
			array( array( 'type' => 'image/png', 'data' => 'https://example.org/x.png' ) ),
			array( array( 'type' => 'image/png', 'data' => '' ) ),
			array( array( 'type' => 'image/png', 'data' => str_repeat( 'A', Ai::MAX_IMAGE_BYTES + 1 ) ) ),
			array_fill( 0, Ai::MAX_IMAGES + 1, self::IMAGES[0] ),
		) as $images ) {
			$result = $this->ask( 'anthropic', compact( 'images' ) );
			$this->assertInstanceOf( \WP_Error::class, $result );
			$this->assertSame( 'anh_nd_invalid', $result->get_error_code() );
		}
		$this->assertSame( array(), $GLOBALS['anh_nd_ai_calls'] );
	}

	public function test_a_quote_asks_nobody(): void {
		$this->assertNull( Ai::quote( 0, 1000 ) );
		$this->ask( 'openai_compatible' );
		$this->assertSame( array( null, false ), array( Ai::quote( 0, 1000, 2 )['usd'], Ai::quote( 0, 1000, 2 )['images'] ) );
		Repository::save( Connection::from_array( array( 'id' => 'c', 'driver' => 'anthropic', 'label' => 'KI', 'purposes' => array( 'check' ), 'limit_calls' => 10, 'settings' => array( 'api_key' => 'key' ) ) ) );
		$this->assertTrue( Ai::quote( 0, 1000, 2 )['images'] );
		$this->assertGreaterThan( Ai::quote( 0, 1000 )['usd'], Ai::quote( 0, 1000, 2 )['usd'] );
		$this->assertCount( 1, $GLOBALS['anh_nd_ai_calls'] );
	}
}
