<?php
/**
 * Channel that only records what it is asked to do.
 *
 * @package Autonewshost
 */

use Autonewshost\Social\Core\Channel;
use Autonewshost\Social\Core\Credentials;
use Autonewshost\Social\Core\Message;
use Autonewshost\Social\Core\Result;

/**
 * Test double; nothing leaves the process.
 */
class MockChannel implements Channel {

	/**
	 * Published messages.
	 *
	 * @var Message[]
	 */
	public array $published = array();

	/**
	 * Ids asked to be deleted.
	 *
	 * @var string[]
	 */
	public array $deleted = array();

	public ?Result $answer = null;

	public ?Result $delete_answer = null;

	public ?\Throwable $error = null;

	public string $seen_token = '';

	public function id(): string {
		return 'mock';
	}

	public function label(): string {
		return 'Mock';
	}

	public function fields(): array {
		return array(
			'server' => array(
				'label'    => 'Server',
				'required' => true,
			),
			'token'  => array(
				'label'    => 'Token',
				'secret'   => true,
				'required' => true,
			),
		);
	}

	public function test( Credentials $credentials ): Result {
		$this->seen_token = $credentials->get( 'token' );
		if ( $this->error ) {
			throw $this->error;
		}
		return $this->answer ?? Result::ok();
	}

	public function publish( Message $message, Credentials $credentials ): Result {
		$this->seen_token  = $credentials->get( 'token' );
		$this->published[] = $message;
		if ( $this->error ) {
			throw $this->error;
		}
		return $this->answer ?? Result::ok( 'remote-' . count( $this->published ), 'https://social.example/1' );
	}

	public function delete( string $remote_id, Credentials $credentials ): Result {
		$this->deleted[] = $remote_id;
		return $this->delete_answer ?? Result::ok();
	}
}
