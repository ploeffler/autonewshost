<?php
/**
 * Error messages of outside services.
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Fetch\Drivers\Http;

class HttpErrorTest extends WP_UnitTestCase {

	/**
	 * Bodies and the message they give.
	 *
	 * @return array<string,array{0:mixed,1:string}>
	 */
	public static function answers(): array {
		$input = array( 'input' => 'data:image/png;base64,SECRETPICTURE' );
		return array(
			'list of mistakes'  => array(
				array(
					'detail' => array(
						array(
							'loc' => array( 'body', 'image_urls', 0 ),
							'msg' => 'Failed to load the image',
							'ctx' => $input,
						) + $input,
						array( 'msg' => 'Second mistake' ) + $input,
					),
				),
				'HTTP 422: image_urls.0: Failed to load the image; Second mistake',
			),
			'plain text'        => array( array( 'detail' => 'Not <b>found</b>' ), 'HTTP 422: Not <b>found</b>' ),
			'text as error'     => array( array( 'error' => 'Bad key' ), 'HTTP 422: Bad key' ),
			'message in error'  => array( array( 'error' => array( 'message' => 'No credit' ) ), 'HTTP 422: No credit' ),
			'nested object'     => array( array( 'detail' => array( 'error' => 'Limit reached' ) + $input ), 'HTTP 422: Limit reached' ),
			'number'            => array( array( 'message' => 17 ), 'HTTP 422: 17' ),
			'unknown list'      => array( array( 'detail' => array( 'a', array( 'loc' => 'x' ) + $input, array( 'msg' => array( 'b' ) ) ) ), 'HTTP 422' ),
			'unknown object'    => array( array( 'detail' => array( 'code' => array( 1 ) ) + $input ), 'HTTP 422' ),
			'object as message' => array( array( 'error' => array( 'message' => array( 'x' => $input ) ) ), 'HTTP 422' ),
			'empty list'        => array( array( 'detail' => array() ), 'HTTP 422' ),
			'no JSON'           => array( '<html>', 'HTTP 422' ),
			'long text'         => array( array( 'detail' => array( array( 'msg' => str_repeat( 'ä', 300 ) ) ) ), 'HTTP 422: ' . str_repeat( 'ä', 200 ) ),
		);
	}

	/**
	 * @dataProvider answers
	 *
	 * @param mixed  $body Answer.
	 * @param string $text Expected message.
	 */
	public function test_an_error_is_readable_and_repeats_nothing_of_the_request( $body, string $text ): void {
		add_filter(
			'pre_http_request',
			static fn(): array => array(
				'headers'  => array(),
				'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
				'response' => array(
					'code'    => 422,
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => null,
			)
		);
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessageMatches( '/^' . preg_quote( $text, '/' ) . '$/Du' );
		Http::json( 'POST', 'https://fal.run/x', 'key' );
	}
}
