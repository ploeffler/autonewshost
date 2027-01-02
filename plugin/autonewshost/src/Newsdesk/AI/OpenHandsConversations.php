<?php
/**
 * The three fixed conversations of OpenHands: checking, writing and video.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

defined( 'ABSPATH' ) || exit;

/**
 * One set of three conversations per sender, all on the one sandbox of the connection.
 *
 * A conversation is recognised by its stored id, never by its name: the name only helps a
 * person in OpenHands and follows the sender. A fixed conversation is replaced before the old
 * one is deleted, because deleting the last conversation of a sandbox takes the sandbox with
 * it. Nothing is deleted that this plugin did not create and store itself.
 */
trait OpenHandsConversations {

	/**
	 * Names of the three conversations, as Peter named them in #557.
	 *
	 * @return array<string,string>
	 */
	public static function slot_labels(): array {
		return array(
			OpenHands::SLOT_CHECK => 'Prüfen',
			OpenHands::SLOT_WRITE => 'Schreiben',
			OpenHands::SLOT_VIDEO => 'Video',
		);
	}

	/**
	 * Name of the sender: the station name of the active style, else the title of the website.
	 * A show's own station name (Studio\Station) is not at hand when a task arrives without one.
	 */
	public static function sender_name(): string {
		$name = (string) ( \Autonewshost\Style\Store::active()['name'] ?? '' );
		if ( '' === trim( $name ) ) {
			$name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : (string) get_option( 'blogname', '' );
		}
		$name = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ) ) );
		return '' !== $name ? $name : 'autonewshost';
	}

	/**
	 * Title of a conversation of this sender, for example "Sender:Prüfen".
	 *
	 * @param string $slot Slot.
	 */
	public static function slot_title( string $slot ): string {
		$labels = self::slot_labels();
		return mb_substr( self::sender_name() . ':' . ( $labels[ $slot ] ?? $labels[ OpenHands::SLOT_CHECK ] ), 0, 120 );
	}

	/**
	 * Stored records of all senders: sender => slot => record.
	 *
	 * @return array<string,array<string,array<string,mixed>>>
	 */
	public static function conversations(): array {
		$stored = get_option( OpenHands::OPT_SLOTS, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$out = array();
		foreach ( $stored as $sender => $slots ) {
			if ( is_array( $slots ) ) {
				$out[ (string) $sender ] = $slots;
			}
		}
		return $out;
	}

	/**
	 * Stored records of the current sender: slot => record.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function own_conversations(): array {
		return self::conversations()[ self::sender_name() ] ?? array();
	}

	/**
	 * Record of one conversation of the current sender, null when it was never created.
	 *
	 * @param string $slot Slot.
	 * @return array<string,mixed>|null
	 */
	public function conversation_record( string $slot ): ?array {
		$record = $this->own_conversations()[ $slot ] ?? null;
		return is_array( $record ) && '' !== (string) ( $record['id'] ?? '' ) ? $record : null;
	}

	/**
	 * Id of one conversation of the current sender. Without a record the old single
	 * conversation counts for checking, so an installation of 1.6 keeps working.
	 *
	 * @param string $slot Slot.
	 */
	public function conversation_id_of( string $slot ): string {
		$record = $this->conversation_record( $slot );
		if ( null !== $record ) {
			return (string) $record['id'];
		}
		return OpenHands::SLOT_CHECK === $slot ? (string) get_option( OpenHands::OPT_CONVERSATION, '' ) : '';
	}

	/**
	 * Stores a conversation of the current sender.
	 *
	 * @param string              $slot   Slot.
	 * @param array<string,mixed> $record Record with id, name, model, created and tasks.
	 */
	public static function store_record( string $slot, array $record ): void {
		$all                     = self::conversations();
		$sender                  = self::sender_name();
		$all[ $sender ][ $slot ] = $record;
		update_option( OpenHands::OPT_SLOTS, $all, false );
		if ( OpenHands::SLOT_CHECK === $slot ) {
			update_option( OpenHands::OPT_CONVERSATION, (string) $record['id'], false );
		}
	}

	/**
	 * Forgets the record of one conversation of the current sender, without deleting it at OpenHands.
	 *
	 * @param string $slot Slot.
	 */
	public static function forget_slot( string $slot ): void {
		$all    = self::conversations();
		$sender = self::sender_name();
		if ( isset( $all[ $sender ][ $slot ] ) ) {
			unset( $all[ $sender ][ $slot ] );
			update_option( OpenHands::OPT_SLOTS, $all, false );
		}
		if ( OpenHands::SLOT_CHECK === $slot ) {
			delete_option( OpenHands::OPT_CONVERSATION );
		}
	}

	/**
	 * Forgets the records of the current sender, without deleting anything at OpenHands.
	 */
	public static function forget_records(): void {
		$all    = self::conversations();
		$sender = self::sender_name();
		if ( isset( $all[ $sender ] ) ) {
			unset( $all[ $sender ] );
			update_option( OpenHands::OPT_SLOTS, $all, false );
		}
	}

	/**
	 * Counts one task in a conversation, so that it is renewed when it gets long.
	 *
	 * @param string $slot Slot.
	 */
	public function count_task( string $slot ): void {
		$record = $this->conversation_record( $slot );
		if ( null === $record ) {
			return;
		}
		$record['tasks'] = (int) ( $record['tasks'] ?? 0 ) + 1;
		self::store_record( $slot, $record );
	}

	/**
	 * Makes the id of a conversation the record of its slot.
	 *
	 * @param string $slot      Slot.
	 * @param string $id        Conversation id.
	 * @param int    $tasks     Tasks already taken by it.
	 * @param int    $created   When it was started.
	 * @throws AiException On network errors, after the record is stored.
	 */
	public function adopt_slot( string $slot, string $id, int $tasks = 0, int $created = 0 ): void {
		self::store_record(
			$slot,
			array(
				'id'      => $id,
				'name'    => self::slot_title( $slot ),
				'model'   => $this->slot_model( $slot ),
				'created' => 0 !== $created ? $created : self::now(),
				'tasks'   => $tasks,
			)
		);
		if ( OpenHands::SLOT_CHECK === $slot ) {
			$conversation = $this->conversation( $id );
			update_option( OpenHands::OPT_UI_URL, (string) ( $conversation['conversation_ui_url'] ?? '' ), false );
		}
	}

	/**
	 * Id of a conversation of a slot, created on the given sandbox when it is still missing.
	 *
	 * @param string $sandbox Sandbox.
	 * @param string $slot    Slot.
	 * @return string Conversation id.
	 * @throws AiException On failure.
	 */
	public function ensure_conversation( string $sandbox, string $slot ): string {
		$id = $this->conversation_id_of( $slot );
		if ( '' !== $id && null !== $this->conversation_record( $slot ) ) {
			return $id;
		}
		return $this->create_conversation( $sandbox, $slot );
	}

	/**
	 * Starts one conversation of a slot on a sandbox and stores its id.
	 *
	 * @param string $sandbox Sandbox.
	 * @param string $slot    Slot.
	 * @return string Conversation id.
	 * @throws AiException On failure.
	 */
	public function create_conversation( string $sandbox, string $slot ): string {
		$body  = array(
			'sandbox_id'      => $sandbox,
			'title'           => self::slot_title( $slot ),
			'initial_message' => array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => self::service_prompt( $slot ),
					),
				),
				'run'     => true,
			),
		);
		$model = $this->slot_model( $slot );
		if ( '' !== $model ) {
			$body['llm_model'] = $model;
		}
		try {
			$start = Http::ok( 'POST', $this->base() . '/api/v1/app-conversations', $this->headers(), $body, 60 );
		} catch ( AiException $e ) {
			/* translators: %s: model */
			$model_text = sprintf( __( 'OpenHands did not start the conversation with the model %s.', 'autonewshost' ), self::model_label( $model ) );
			// The reason stays the start of the message: Api\Jobs knows a refused payment by its "HTTP 402 ".
			throw new AiException( esc_html( html_entity_decode( $e->getMessage(), ENT_QUOTES ) . ' ' . $model_text ) );
		}
		$id = $this->await_start( is_array( $start ) ? $start : array() );
		$this->adopt_slot( $slot, $id );
		return $id;
	}

	/**
	 * Model a conversation of this slot is started with: the one the task asks for, else the one of
	 * the connection. Only writing takes a model of its own; checking and video keep the model of
	 * the connection (#590, Umsetzung 2).
	 *
	 * @param string $slot Slot.
	 */
	public function slot_model( string $slot ): string {
		if ( OpenHands::SLOT_WRITE === $slot ) {
			return trim( $this->model() );
		}
		// A video job may name the model of the conversation "Video" (#589, point 3).
		$requested = trim( $this->requested_model() );
		return '' !== $requested ? $requested : trim( (string) $this->setting( 'llm_model' ) );
	}

	/**
	 * Title of the conversation of one section of an episode, for example "Sender:Video:123:1/2".
	 *
	 * @param array{episode:int,part:int,of:int} $scene Scene, see Api\Jobs.
	 */
	public static function scene_title( array $scene ): string {
		$labels = self::slot_labels();
		$title  = self::sender_name() . ':' . ( $labels[ OpenHands::SLOT_VIDEO ] ?? 'Video' ) . ':' . (int) $scene['episode'] . ':' . (int) $scene['part'] . '/' . (int) $scene['of'];
		return mb_substr( $title, 0, 120 );
	}

	/**
	 * Starts a conversation of its own below "Video", for one section of an episode (#557).
	 *
	 * It is not one of the three fixed conversations: the job that runs in it holds its id and
	 * deletes it when the job is over (Api\Jobs::cleanup()).
	 *
	 * @param string $sandbox   Sandbox of the connection.
	 * @param string $parent_id Conversation "Video".
	 * @param string $title     Title, see scene_title().
	 * @return string Conversation id.
	 * @throws AiException On failure.
	 */
	public function create_scene( string $sandbox, string $parent_id, string $title ): string {
		$body  = array(
			'sandbox_id'             => $sandbox,
			'parent_conversation_id' => $parent_id,
			'title'                  => mb_substr( $title, 0, 120 ),
			'initial_message'        => array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => self::service_prompt( OpenHands::SLOT_VIDEO ),
					),
				),
				'run'     => true,
			),
		);
		$model = $this->slot_model( OpenHands::SLOT_VIDEO );
		if ( '' !== $model ) {
			$body['llm_model'] = $model;
		}
		$start = Http::ok( 'POST', $this->base() . '/api/v1/app-conversations', $this->headers(), $body, 60 );
		return $this->await_start( is_array( $start ) ? $start : array() );
	}

	/**
	 * Renames the conversations of the current sender when the sender or the wording changed.
	 * Best effort: a failed rename only shows in OpenHands, tasks do not depend on it.
	 */
	public function rename_conversations(): void {
		foreach ( self::slot_labels() as $slot => $label ) {
			unset( $label );
			$record = $this->conversation_record( $slot );
			if ( null === $record ) {
				continue;
			}
			$title = self::slot_title( $slot );
			if ( (string) ( $record['name'] ?? '' ) === $title ) {
				continue;
			}
			try {
				Http::ok(
					'PATCH',
					$this->base() . '/api/v1/app-conversations/' . rawurlencode( (string) $record['id'] ),
					$this->headers(),
					array( 'title' => $title ),
					30
				);
			} catch ( AiException $e ) {
				continue;
			}
			$record['name'] = $title;
			self::store_record( $slot, $record );
		}
	}

	/**
	 * Whether a conversation should be replaced before the next task: it took enough tasks,
	 * it is older than a working day, or it was started with another model than this task asks for.
	 * A task with a model of its own therefore gets a conversation of that model, and the one that
	 * is there keeps running until no task waits in it (see ask()).
	 *
	 * @param string $slot Slot.
	 */
	public function renew_due( string $slot ): bool {
		$record = $this->conversation_record( $slot );
		if ( null === $record ) {
			return false;
		}
		$limit = (int) ( OpenHands::RENEW_TASKS[ $slot ] ?? OpenHands::RENEW_TASKS[ OpenHands::SLOT_CHECK ] );
		$age   = (int) ( $record['created'] ?? 0 );
		return (int) ( $record['tasks'] ?? 0 ) >= $limit
			|| ( $age > 0 && self::now() - $age >= OpenHands::RENEW_AGE )
			|| (string) ( $record['model'] ?? '' ) !== $this->slot_model( $slot );
	}

	/**
	 * Replaces a conversation: the new one is started first, the old one is deleted afterwards.
	 *
	 * @param string $slot    Slot.
	 * @param string $sandbox Sandbox to start it on, empty for the one of the anchor.
	 * @return string Id of the new conversation.
	 * @throws AiException When the new one does not start; the old one stays untouched then.
	 */
	public function renew( string $slot, string $sandbox = '' ): string {
		$sandbox = '' !== $sandbox ? $sandbox : (string) get_option( OpenHands::OPT_SANDBOX, '' );
		if ( '' === $sandbox ) {
			throw new AiException( esc_html__( 'OpenHands: there is no sandbox yet. Press "Rebuild" to create one.', 'autonewshost' ) );
		}
		$old = $this->conversation_id_of( $slot );
		$new = $this->create_conversation( $sandbox, $slot );
		if ( '' !== $old && $old !== $new ) {
			$this->delete_conversation( $old );
		}
		if ( OpenHands::SLOT_CHECK === $slot ) {
			self::save_pending( null, OpenHands::SLOT_CHECK );
		}
		return $new;
	}

	/**
	 * Deletes a conversation this plugin created. A failure is remembered and tried again later.
	 *
	 * @param string $id Conversation id.
	 * @return bool Whether it is gone.
	 */
	public function delete_conversation( string $id ): bool {
		if ( '' === $id ) {
			return true;
		}
		$status = 0;
		try {
			list( $status ) = Http::request( 'DELETE', $this->base() . '/api/v1/app-conversations/' . rawurlencode( $id ), $this->headers(), null, 30 );
		} catch ( AiException $e ) {
			$status = 0;
		}
		if ( ( $status >= 200 && $status < 300 ) || 404 === $status || 410 === $status ) {
			self::forget_delete( $id );
			return true;
		}
		self::remember_delete( $id );
		return false;
	}

	/**
	 * Stops a conversation that may still run and deletes it.
	 *
	 * @param string      $id      Conversation id.
	 * @param string|null $runtime Runtime of its sandbox, null when unknown.
	 * @return bool Whether it is gone.
	 */
	public function stop_and_delete( string $id, ?array $runtime = null ): bool {
		if ( '' === $id ) {
			return true;
		}
		if ( null !== $runtime && '' !== (string) $runtime['base'] ) {
			try {
				OpenHands::sandbox_interrupt( $runtime, $id );
			} catch ( AiException $e ) {
				unset( $e ); // It may be over already; deleting works either way.
			}
		}
		return $this->delete_conversation( $id );
	}

	/**
	 * Remembers a conversation for a later delete.
	 *
	 * @param string $id Conversation id.
	 */
	public static function remember_delete( string $id ): void {
		$trash = self::trash();
		if ( isset( $trash[ $id ] ) || count( $trash ) >= 50 ) {
			return;
		}
		$trash[ $id ] = array(
			'id'  => $id,
			'at'  => self::now(),
			'try' => 0,
		);
		update_option( OpenHands::OPT_TRASH, $trash, false );
	}

	/**
	 * Forgets a remembered conversation.
	 *
	 * @param string $id Conversation id.
	 */
	public static function forget_delete( string $id ): void {
		$trash = self::trash();
		if ( isset( $trash[ $id ] ) ) {
			unset( $trash[ $id ] );
			update_option( OpenHands::OPT_TRASH, $trash, false );
		}
	}

	/**
	 * Conversations that could not be deleted yet.
	 *
	 * @return array<string,array{id:string,at:int,try:int}>
	 */
	public static function trash(): array {
		$stored = get_option( OpenHands::OPT_TRASH, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Tries the remembered deletes again. Runs with the next task and on the connections page.
	 *
	 * @return int Number of conversations that are gone now.
	 */
	public function retry_deletes(): int {
		$done = 0;
		foreach ( self::trash() as $id => $entry ) {
			unset( $entry );
			if ( $this->delete_conversation( (string) $id ) ) {
				++$done;
			}
		}
		return $done;
	}

	/**
	 * Rows for the connections page: name, id and how much a conversation has taken.
	 *
	 * @return array<int,array{slot:string,label:string,title:string,id:string,tasks:int,model:string}>
	 */
	public function slot_rows(): array {
		$rows = array();
		foreach ( self::slot_labels() as $slot => $label ) {
			$record = $this->conversation_record( $slot );
			$rows[] = array(
				'slot'  => $slot,
				'label' => $label,
				'title' => self::slot_title( $slot ),
				'id'    => null === $record ? '' : (string) $record['id'],
				'tasks' => null === $record ? 0 : (int) ( $record['tasks'] ?? 0 ),
				'model' => null === $record ? '' : (string) ( $record['model'] ?? '' ),
			);
		}
		return $rows;
	}
}
