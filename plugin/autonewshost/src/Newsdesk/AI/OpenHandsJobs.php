<?php
/**
 * The parts of the OpenHands driver that jobs with a file result need.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

defined( 'ABSPATH' ) || exit;

/**
 * A job runs in its own conversation on the sandbox of the anchor, so checks go
 * on meanwhile and no further sandbox start is used. Files travel and check
 * commands run over the agent server of that sandbox; its session key never
 * leaves WordPress.
 */
trait OpenHandsJobs {

	/**
	 * Wakes the sandbox and returns what is needed to talk to it.
	 *
	 * @return array{sandbox_id:string,base:string,key:string}
	 * @throws AiException When there is no sandbox or it does not answer.
	 */
	public function job_runtime(): array {
		$anchor = $this->ensure_running();
		$record = $this->conversation( $anchor );
		if ( null === $record ) {
			throw new AiException( esc_html__( 'OpenHands: the anchor conversation no longer exists. Please initialize again.', 'autonewshost' ) );
		}
		$runtime = self::runtime_of( $record );
		if ( null === $runtime ) {
			throw new AiException( esc_html__( 'OpenHands: the server names no address for the sandbox.', 'autonewshost' ) );
		}
		return $runtime;
	}

	/**
	 * Agent server address and session key from a conversation record.
	 *
	 * @param array<mixed> $record Conversation record.
	 * @return array{sandbox_id:string,base:string,key:string}|null
	 */
	public static function runtime_of( array $record ): ?array {
		$url  = (string) ( $record['conversation_url'] ?? '' );
		$base = (string) preg_replace( '#/api/(v1/)?conversations?/[^/]*/?$#', '', $url );
		if ( '' === $base || $base === $url || ! preg_match( '#^https?://#', $base ) ) {
			return null;
		}
		return array(
			'sandbox_id' => (string) ( $record['sandbox_id'] ?? '' ),
			'base'       => $base,
			'key'        => (string) ( $record['session_api_key'] ?? '' ),
		);
	}

	/**
	 * Hands a job to its conversation, starting that conversation when it is still missing.
	 *
	 * Video jobs share the fixed conversation "Video" of the sender, so a second job waits
	 * until the first one is over (see Api\Jobs::busy()). Scenes of a job get conversations
	 * of their own, which the caller names through $slot after #557.
	 *
	 * @param string $sandbox_id Sandbox.
	 * @param string $text       Job message.
	 * @param string $slot       Slot: video for the fixed conversation.
	 * @return string Conversation id.
	 * @throws AiException On failure.
	 */
	public function job_start( string $sandbox_id, string $text, string $slot = OpenHands::SLOT_VIDEO ): string {
		$conversation_id = $this->job_conversation( $sandbox_id, $slot );
		$this->send( $conversation_id, $text, $slot );
		$this->count_task( $slot );
		return $conversation_id;
	}

	/**
	 * The conversation a job of this task starts in: one that runs with another model is exchanged
	 * first, so that the chosen model of the way is the one that starts the render (#589, point 3).
	 * That holds both ways: a job with a choice leaves the conversation of the connection behind, and a
	 * job without a choice leaves the one of a former choice, which would otherwise keep counting with
	 * that model. Video jobs run one after another (Api\Jobs::busy), so the conversation is idle here;
	 * the old one is deleted once the new one runs. Without any choice nothing differs, so nothing is
	 * exchanged.
	 *
	 * @param string $sandbox_id Sandbox.
	 * @param string $slot       Slot.
	 * @return string Conversation id.
	 * @throws AiException On failure.
	 */
	private function job_conversation( string $sandbox_id, string $slot ): string {
		$record = $this->conversation_record( $slot );
		if ( null !== $record && (string) ( $record['model'] ?? '' ) !== $this->slot_model( $slot ) ) {
			return $this->renew( $slot, $sandbox_id );
		}
		return $this->ensure_conversation( $sandbox_id, $slot );
	}

	/**
	 * Hands a job to a conversation of its own below "Video" (#557, Umsetzung 3).
	 *
	 * @param string                             $sandbox_id Sandbox.
	 * @param string                             $text       Job message.
	 * @param array{episode:int,part:int,of:int} $scene      Scene, see Api\Jobs.
	 * @return string Conversation id.
	 * @throws AiException On failure.
	 */
	public function job_start_scene( string $sandbox_id, string $text, array $scene ): string {
		$parent = $this->conversation_id_of( OpenHands::SLOT_VIDEO );
		if ( '' === $parent ) {
			throw new AiException( esc_html__( 'OpenHands: the conversation "Video" is missing. Please initialize again.', 'autonewshost' ) );
		}
		$conversation_id = $this->create_scene( $sandbox_id, $parent, self::scene_title( $scene ) );
		$this->scene_send( $conversation_id, $text );
		return $conversation_id;
	}

	/**
	 * Sends one message to the conversation of a scene.
	 *
	 * It belongs to none of the three fixed conversations: a lost scene is dropped by
	 * Api\Jobs::cleanup() together with the job, never by clearing a slot here.
	 *
	 * @param string $conversation_id Conversation.
	 * @param string $text            Message.
	 * @throws AiException On failure.
	 */
	private function scene_send( string $conversation_id, string $text ): void {
		list( $status ) = Http::request(
			'POST',
			$this->base() . '/api/v1/app-conversations/' . rawurlencode( $conversation_id ) . '/send-message',
			$this->headers(),
			array(
				'role'    => 'user',
				'content' => array(
					array(
						'type' => 'text',
						'text' => $text,
					),
				),
				'run'     => true,
			),
			60
		);
		if ( $status < 200 || $status >= 300 ) {
			/* translators: %d: HTTP status */
			throw new AiException( esc_html( sprintf( __( 'OpenHands: sending to the section failed (HTTP %d).', 'autonewshost' ), $status ) ) );
		}
	}

	/**
	 * Record and events of a job conversation.
	 *
	 * The events are read from the end of the log back to the marker of the job, because a
	 * conversation that is used again and again holds many pages and the marker may lie
	 * behind the first one.
	 *
	 * @param string $conversation_id Conversation.
	 * @param string $marker          Marker of the job; empty reads the last page only.
	 * @return array{record:array<mixed>|null,events:mixed}
	 * @throws AiException On network errors.
	 */
	public function job_state( string $conversation_id, string $marker = '' ): array {
		$record = $this->conversation( $conversation_id );
		$events = array();
		if ( null !== $record ) {
			$events = $this->events_back_to( $conversation_id, $marker );
		}
		return array(
			'record' => $record,
			'events' => array_values( $events ),
		);
	}

	/**
	 * Ids of the scenes a conversation leads, as its record names them (#557, Umsetzung 3).
	 *
	 * @param array<mixed> $record Conversation record.
	 * @return array<int,string>
	 */
	public static function sub_conversation_ids( array $record ): array {
		$ids = array();
		foreach ( (array) ( $record['sub_conversation_ids'] ?? array() ) as $id ) {
			if ( is_string( $id ) && '' !== $id ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Whether the account can pay for the model: yes if the model costs no credit (see
	 * costs_credit()) or the balance is unknown. The check of the connection asks the same.
	 */
	public function has_credit(): bool {
		if ( ! self::costs_credit( $this->connection ) ) {
			return true;
		}
		$credits = $this->credits();
		return null === $credits || $credits['usd'] > 0;
	}

	/**
	 * What is missing and what helps when the account cannot pay for the model.
	 */
	public function no_credit_text(): string {
		/* translators: %s: model, or "the account default" */
		return sprintf( __( 'The model needs credit the OpenHands account does not have (%s). Choose a free model under Connections, or top up at OpenHands.', 'autonewshost' ), self::model_label( trim( $this->setting( 'llm_model' ) ) ) );
	}

	/**
	 * Whether the run of a job ended because the account has no credit.
	 *
	 * @param mixed  $events Events of job_state().
	 * @param string $marker Marker of the job.
	 */
	public static function ended_without_credit( $events, string $marker ): bool {
		$event = self::error_after_marker( $events, $marker );
		return null !== $event && self::is_about_credit( self::error_words( $event ) );
	}

	/**
	 * Writes a file into the sandbox.
	 *
	 * @param array{base:string,key:string} $runtime Runtime.
	 * @param string                        $path    Absolute path in the sandbox.
	 * @param string                        $bytes   Content.
	 * @throws AiException On failure.
	 */
	public static function sandbox_put( array $runtime, string $path, string $bytes ): void {
		$boundary = 'fc' . md5( $path . strlen( $bytes ) . microtime() );
		$body     = "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"upload\"\r\nContent-Type: application/octet-stream\r\n\r\n{$bytes}\r\n--{$boundary}--\r\n";
		$response = wp_remote_post(
			$runtime['base'] . '/api/file/upload?path=' . rawurlencode( $path ),
			array(
				'timeout' => 120,
				'headers' => array(
					'X-Session-API-Key' => $runtime['key'],
					'Content-Type'      => 'multipart/form-data; boundary=' . $boundary,
				),
				'body'    => $body,
			)
		);
		self::sandbox_answer( $response );
	}

	/**
	 * Copies a file of the sandbox into a local file, at most $max + 1 bytes.
	 *
	 * @param array{base:string,key:string} $runtime Runtime.
	 * @param string                        $path    Absolute path in the sandbox.
	 * @param string                        $target  Local file.
	 * @param int                           $max     Size limit in bytes.
	 * @throws AiException On failure.
	 */
	public static function sandbox_get( array $runtime, string $path, string $target, int $max ): void {
		$response = wp_remote_get(
			$runtime['base'] . '/api/file/download?path=' . rawurlencode( $path ),
			array(
				'timeout'             => 600,
				'headers'             => array( 'X-Session-API-Key' => $runtime['key'] ),
				'stream'              => true,
				'filename'            => $target,
				'limit_response_size' => $max + 1,
			)
		);
		self::sandbox_answer( $response );
	}

	/**
	 * Runs a shell command in the sandbox, without the agent.
	 *
	 * @param array{base:string,key:string} $runtime Runtime.
	 * @param string                        $command Command.
	 * @param int                           $timeout Seconds.
	 * @return array{exit_code:int,output:string}
	 * @throws AiException On failure.
	 */
	public static function sandbox_run( array $runtime, string $command, int $timeout = 60 ): array {
		$data = Http::ok(
			'POST',
			$runtime['base'] . '/api/bash/execute_bash_command',
			array( 'X-Session-API-Key' => $runtime['key'] ),
			array(
				'command' => $command,
				'timeout' => $timeout,
			),
			$timeout + 15
		);
		return array(
			'exit_code' => (int) ( is_array( $data ) ? ( $data['exit_code'] ?? -1 ) : -1 ),
			'output'    => mb_substr( (string) ( $data['stdout'] ?? '' ) . (string) ( $data['stderr'] ?? '' ), 0, 2000 ),
		);
	}

	/**
	 * Stops a running job conversation at once.
	 *
	 * @param array{base:string,key:string} $runtime         Runtime.
	 * @param string                        $conversation_id Conversation.
	 * @throws AiException On failure.
	 */
	public static function sandbox_interrupt( array $runtime, string $conversation_id ): void {
		Http::ok( 'POST', $runtime['base'] . '/api/conversations/' . rawurlencode( $conversation_id ) . '/interrupt', array( 'X-Session-API-Key' => $runtime['key'] ), array(), 30 );
	}

	/**
	 * Fails on a transport error or a status other than 2xx.
	 *
	 * @param array<mixed>|\WP_Error $response Response.
	 * @throws AiException On failure.
	 */
	private static function sandbox_answer( $response ): void {
		if ( is_wp_error( $response ) ) {
			throw new AiException( esc_html( $response->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			throw new AiException( esc_html( 'HTTP ' . $status ) );
		}
	}
}
