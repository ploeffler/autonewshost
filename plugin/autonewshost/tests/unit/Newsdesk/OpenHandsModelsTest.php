<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\Connections\Connection;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AiWpStubs.php';

/**
 * #590, Vorschlag B: the models of OpenHands in the choice of the script editing room. The list
 * comes from the search of the account, and a text that a show writes with a model of its own
 * gets a conversation "Writing" with that model. Every answer is faked; nothing real runs.
 */
final class OpenHandsModelsTest extends TestCase {

        private int $time = 1000000;

        /** @var array<int,array{method:string,url:string,args:array<string,mixed>}> */
        private array $calls = array();

        /** @var array<string,array<string,mixed>> */
        private array $records = array();

        /** @var array<int,array<string,mixed>> Bodies of the conversations that were started. */
        private array $bodies = array();

        /** @var array<int,string> */
        private array $deleted = array();

        /** @var array<string,array<int,string>> */
        private array $answers = array();

        /** @var array<string,array<int,array<int,array{0:string,1:string}>>> */
        private array $log = array();

        /** @var array<string,array<string,mixed>> Answers of the model search by URL. */
        private array $search = array();

        /** Status of every answer of the model search; 200 unless a test asks for a server without it. */
        private int $search_code = 200;

        /** Whether OpenHands turns the start of a conversation down, as with a model it does not offer. */
        private bool $refuse_start = false;

        private int $counter = 0;

        private float $credits = 5.0;

        protected function setUp(): void {
                anh_nd_test_reset();
                update_option( 'blogname', 'Sender' );
                OpenHands::$clock   = fn(): int => $this->time;
                OpenHands::$sleeper = function ( int $seconds ): void {
                        $this->time += $seconds;
                };
                $this->records['conv-1'] = $this->record( 'conv-1' );
                update_option( OpenHands::OPT_SANDBOX, 'sb-1' );
                update_option( OpenHands::OPT_CONVERSATION, 'conv-1' );
                OpenHands::store_record(
                        OpenHands::SLOT_CHECK,
                        array(
                                'id'      => 'conv-1',
                                'name'    => 'Sender:Prüfen',
                                'model'   => 'openhands/free-a',
                                'created' => $this->time,
                                'tasks'   => 0,
                        )
                );
                $this->mock();
        }

        protected function tearDown(): void {
                OpenHands::$clock   = null;
                OpenHands::$sleeper = null;
        }

        /**
         * Answers every request through the pre_http_request filter, as WordPress does.
         */
        private function mock(): void {
                add_filter(
                        'pre_http_request',
                        function ( $pre, $args, $url ) {
                                $method        = strtoupper( (string) ( $args['method'] ?? 'GET' ) );
                                $this->calls[] = array(
                                        'method' => $method,
                                        'url'    => $url,
                                        'args'   => $args,
                                );
                                return $this->answer( $method, (string) $url, $args );
                        },
                        10,
                        3
                );
        }

        /**
         * @param mixed $data Body.
         */
        private function body( $data, int $code = 200 ): array {
                return array(
                        'headers'  => array(),
                        'body'     => is_string( $data ) ? $data : (string) wp_json_encode( $data ),
                        'response' => array( 'code' => $code ),
                );
        }

        private function answer( string $method, string $url, array $args ): array {
                if ( str_contains( $url, '/api/v1/config/models/search' ) ) {
                        return $this->body( $this->search[ $url ] ?? array( 'items' => array() ), $this->search_code );
                }
                if ( str_contains( $url, '/api/v1/users/me' ) ) {
                        return $this->body( array( 'id' => 'user' ) );
                }
                if ( str_contains( $url, '/api/billing/credits' ) ) {
                        return $this->body( array( 'credits' => (string) $this->credits ) );
                }
                if ( str_contains( $url, '/api/quota/status' ) ) {
                        return $this->body(
                                array(
                                        'daily_limit' => 100,
                                        'used_today'  => 0,
                                )
                        );
                }
                if ( str_contains( $url, '/api/v1/app-conversations/search' ) ) {
                        return $this->body( array( 'items' => array() ) );
                }
                if ( str_contains( $url, '/api/v1/app-conversations/start-tasks' ) ) {
                        return $this->body( array( array( 'status' => 'READY' ) ) );
                }
                if ( str_contains( $url, '/send-message' ) ) {
                        return $this->send_message( $url, $args );
                }
                if ( str_contains( $url, '/events/search' ) ) {
                        return $this->events_page( $url );
                }
                if ( 'POST' === $method && str_ends_with( $url, '/api/v1/app-conversations' ) ) {
                        return $this->create( $args );
                }
                if ( str_contains( $url, '/api/v1/app-conversations?ids=' ) ) {
                        $id = rawurldecode( (string) substr( $url, (int) strpos( $url, 'ids=' ) + 4 ) );
                        return $this->body( isset( $this->records[ $id ] ) ? array( $this->records[ $id ] ) : array() );
                }
                if ( preg_match( '#/api/v1/app-conversations/([A-Za-z0-9._-]+)$#', $url, $m ) ) {
                        if ( 'DELETE' === $method ) {
                                $this->deleted[] = $m[1];
                                unset( $this->records[ $m[1] ] );
                                return $this->body( array( 'ok' => true ) );
                        }
                        return isset( $this->records[ $m[1] ] ) ? $this->body( array( $this->records[ $m[1] ] ) ) : $this->body( array( 'detail' => 'gone' ), 404 );
                }
                return $this->body( array() );
        }

        private function create( array $args ): array {
                if ( $this->refuse_start ) {
                        $this->bodies[] = (array) json_decode( (string) ( $args['body'] ?? '' ), true );
                        return $this->body( array( 'detail' => 'Insufficient credit' ), 402 );
                }
                $body            = json_decode( (string) ( $args['body'] ?? '' ), true );
                $this->bodies[]  = (array) $body;
                $id              = 'conv-' . ( 1 + count( $this->bodies ) );
                $this->records[ $id ] = $this->record( $id );
                return $this->body( array( 'app_conversation_id' => $id ) );
        }

        private function send_message( string $url, array $args ): array {
                preg_match( '#/app-conversations/([A-Za-z0-9._-]+)/send-message#', $url, $m );
                $id = $m[1] ?? '';
                $body         = json_decode( (string) ( $args['body'] ?? '' ), true );
                $text         = (string) ( $body['content'][0]['text'] ?? '' );
                $log          = $this->log[ $id ] ?? array();
                $log[]        = array( 'user', $text, 2000000 + ++$this->counter );
                $answer       = $this->answers[ $id ] ?? array();
                if ( $answer ) {
                        $log[] = array( 'agent', (string) array_shift( $this->answers[ $id ] ), 2000000 + ++$this->counter );
                }
                $this->log[ $id ] = $log;
                return $this->body( array( 'success' => true ) );
        }

        private function events_page( string $url ): array {
                preg_match( '#/conversation/([A-Za-z0-9._-]+)/events/search#', $url, $m );
                $id    = $m[1] ?? '';
                $items = array();
                foreach ( array_reverse( $this->log[ $id ] ?? array() ) as $n => $event ) {
                        ++$this->counter;
                        $items[] = array(
                                'id'          => 'e' . $this->counter,
                                'timestamp'   => gmdate( 'Y-m-d\TH:i:s', (int) $event[2] ) . '.000000',
                                'source'      => $event[0],
                                'kind'        => 'MessageEvent',
                                'llm_message' => array(
                                        'content' => array(
                                                array(
                                                        'type' => 'text',
                                                        'text' => $event[1],
                                                ),
                                        ),
                                ),
                        );
                }
                return $this->body(
                        array(
                                'items'        => $items,
                                'next_page_id' => null,
                        )
                );
        }

        /**
         * @return array<string,mixed>
         */
        private function record( string $id ): array {
                return array(
                        'id'                  => $id,
                        'sandbox_id'          => 'sb-1',
                        'sandbox_status'      => 'RUNNING',
                        'conversation_url'    => 'https://sb.example/api/conversations/' . $id,
                        'session_api_key'     => 'key',
                        'conversation_ui_url' => 'https://app.example/' . $id,
                );
        }

        /**
         * Connection to OpenHands Cloud with the free model; a paid model is only named per task.
         *
         * @param array<string,string> $settings Changed settings.
         */
        private function provider( array $settings = array() ): OpenHands {
                return new OpenHands(
                        Connection::from_array(
                                array(
                                        'id'          => 'openhands-1',
                                        'driver'      => 'openhands',
                                        'label'       => 'OH',
                                        'purposes'    => array( 'check' ),
                                        'limit_calls' => 100,
                                        'settings'    => $settings + array(
                                                'base_url'  => 'https://app.all-hands.dev',
                                                'api_key'   => 'oh-key-0123456789',
                                                'llm_model' => 'openhands/free-a',
                                        ),
                                )
                        )
                );
        }

        /**
         * Bodies of the conversations that were started, by title.
         *
         * @return array<string,array<string,mixed>>
         */
        private function started(): array {
                $out = array();
                foreach ( $this->bodies as $body ) {
                        $out[ (string) ( $body['title'] ?? '' ) ][] = $body;
                }
                return array_map( static fn( array $list ): array => end( $list ), $out );
        }

        public function test_the_list_comes_from_the_search_of_the_account_over_all_pages(): void {
                $first  = 'https://app.all-hands.dev/api/v1/config/models/search?limit=100&provider__eq=openhands';
                $second = $first . '&page_id=p2';
                $this->search[ $first ]  = array(
                        'items'        => array(
                                array(
                                        'provider' => 'openhands',
                                        'name'     => 'zeta-model',
                                        'verified' => false,
                                        'free'     => false,
                                        'hidden'   => false,
                                ),
                                array(
                                        'provider' => 'openhands',
                                        'name'     => 'free-model',
                                        'verified' => true,
                                        'free'     => true,
                                        'hidden'   => false,
                                ),
                                array(
                                        'provider' => 'openhands',
                                        'name'     => 'hidden-model',
                                        'verified' => true,
                                        'free'     => false,
                                        'hidden'   => true,
                                ),
                        ),
                        'next_page_id' => 'p2',
                );
                $this->search[ $second ] = array(
                        'items'        => array(
                                array(
                                        'provider' => 'openhands',
                                        'name'     => 'alpha-model',
                                        'verified' => true,
                                        'free'     => false,
                                        'hidden'   => false,
                                ),
                                array(
                                        'provider' => 'openhands',
                                        'name'     => 'free-model',
                                        'verified' => true,
                                        'free'     => true,
                                        'hidden'   => false,
                                ),
                        ),
                        'next_page_id' => null,
                );

                $answer = $this->provider()->catalog();

                $this->assertSame( '', $answer['error'] );
                $this->assertSame(
                        array( 'openhands/alpha-model', 'openhands/free-model', 'openhands/zeta-model' ),
                        array_column( $answer['models'], 'id' ),
                        'verified first, then by name, without hidden ones and without a double'
                );
                $this->assertSame( array( 0.0, 0.0 ), $answer['models'][1]['price'], 'a free model is priced 0' );
                $this->assertTrue( $answer['models'][1]['free'] );
                $this->assertArrayNotHasKey( 'price', $answer['models'][0], 'a model without a price keeps none' );
                $this->assertSame( 2, count( $this->calls ), 'both pages are read' );
        }

        public function test_a_server_without_the_search_names_the_reason(): void {
                $this->search_code = 404;

                $answer = $this->provider( array( 'base_url' => 'https://oh.example' ) )->catalog();

                $this->assertSame( array(), $answer['models'] );
                $this->assertStringContainsString( 'does not show its models', $answer['error'] );
                $this->assertStringContainsString( '404', $answer['error'] );
        }

        public function test_an_answer_without_models_says_so(): void {
                $url                     = 'https://app.all-hands.dev/api/v1/config/models/search?limit=100&provider__eq=openhands';
                $this->search[ $url ]    = array(
                        'items'        => array(),
                        'next_page_id' => null,
                );

                $answer = $this->provider()->catalog();

                $this->assertSame( array(), $answer['models'] );
                $this->assertStringContainsString( 'named no models', $answer['error'] );
        }

        public function test_the_conversation_writing_starts_with_the_model_of_the_task(): void {
                $this->answers['conv-2'] = array( '{"ok":true}' );

                $this->provider()->for_slot( OpenHands::SLOT_WRITE )->with_model( 'openhands/paid-b' )->complete( 'system', 'Schreibe', array( 'type' => 'object' ) );

                $started = $this->started();
                $this->assertArrayHasKey( 'Sender:Schreiben', $started );
                $this->assertSame( 'openhands/paid-b', $started['Sender:Schreiben']['llm_model'] );
                $this->assertArrayNotHasKey( 'Sender:Prüfen', $started, 'the checking conversation keeps the model of the connection' );
                $this->assertSame( 'openhands/paid-b', OpenHands::conversations()['Sender']['write']['model'] );
        }

        public function test_changing_the_model_replaces_only_the_writing_conversation(): void {
                $this->answers['conv-2'] = array( '{"ok":true}' );
                $this->answers['conv-3'] = array( '{"ok":true}', '{"ok":true}' );
                $driver                  = $this->provider();

                $driver->for_slot( OpenHands::SLOT_WRITE )->with_model( 'openhands/paid-b' )->complete( 'system', 'Erste', array( 'type' => 'object' ) );
                $driver->for_slot( OpenHands::SLOT_WRITE )->with_model( 'openhands/paid-c' )->complete( 'system', 'Zweite', array( 'type' => 'object' ) );

                $this->assertSame( 'conv-3', $driver->conversation_id_of( OpenHands::SLOT_WRITE ) );
                $this->assertContains( 'conv-2', $this->deleted, 'the old conversation goes after the new one started' );
                $this->assertSame( 'openhands/paid-c', OpenHands::conversations()['Sender']['write']['model'] );
                $this->assertSame( 'conv-1', $driver->conversation_id_of( OpenHands::SLOT_CHECK ), 'checking is untouched' );

                // The same model again needs no new conversation.
                $driver->for_slot( OpenHands::SLOT_WRITE )->with_model( 'openhands/paid-c' )->complete( 'system', 'Dritte', array( 'type' => 'object' ) );
                $this->assertSame( 'conv-3', $driver->conversation_id_of( OpenHands::SLOT_WRITE ) );
                $this->assertCount( 2, $this->bodies, 'only the two starts of the model change' );
        }

        public function test_video_takes_the_model_of_its_task(): void {
                $this->answers['conv-2'] = array( '{"ok":true}' );

                $this->provider()->for_slot( OpenHands::SLOT_VIDEO )->with_model( 'openhands/paid-b' )->complete( 'system', 'Video', array( 'type' => 'object' ) );

                $started = $this->started();
                $this->assertArrayHasKey( 'Sender:Video', $started );
                $this->assertSame( 'openhands/paid-b', $started['Sender:Video']['llm_model'], 'The way hands its model to the conversation "Video" (#589, point 3).' );
                $this->assertSame( 'openhands/paid-b', OpenHands::conversations()['Sender']['video']['model'] );
        }

        public function test_video_without_a_model_of_its_own_keeps_the_model_of_the_connection(): void {
                $this->answers['conv-2'] = array( '{"ok":true}' );

                $this->provider()->for_slot( OpenHands::SLOT_VIDEO )->complete( 'system', 'Video', array( 'type' => 'object' ) );

                $started = $this->started();
                $this->assertSame( 'openhands/free-a', $started['Sender:Video']['llm_model'], 'Empty means: the model of the connection, as before.' );
        }

        public function test_a_waiting_task_is_not_interrupted_by_another_model(): void {
                $this->answers['conv-2'] = array(); // The writing conversation stays silent.
                $driver                  = $this->provider();

                try {
                        $driver->for_slot( OpenHands::SLOT_WRITE )->with_model( 'openhands/paid-b' )->complete( 'system', 'Erste', array( 'type' => 'object' ) );
                        $this->fail( 'A silent conversation must end in an exception.' );
                } catch ( AiException $e ) {
                        $this->assertStringContainsString( 'stays pending', $e->getMessage() );
                }

                // The old task is still fresh: only then does it hold its conversation.
                $pending = (array) get_option( OpenHands::OPT_PENDING . '_write', array() );
                $pending['activity'] = $this->time;
                $pending['started']  = $this->time;
                update_option( OpenHands::OPT_PENDING . '_write', $pending, false );

                try {
                        $driver->for_slot( OpenHands::SLOT_WRITE )->with_model( 'openhands/paid-c' )->complete( 'system', 'Zweite', array( 'type' => 'object' ) );
                        $this->fail( 'The waiting task must hold its conversation.' );
                } catch ( AiException $e ) {
                        $this->assertStringContainsString( 'still pending', $e->getMessage() );
                }

                $this->assertCount( 1, $this->bodies, 'no second conversation while a task waits' );
                $this->assertSame( array(), $this->deleted );
                $this->assertSame( 'conv-2', $driver->conversation_id_of( OpenHands::SLOT_WRITE ) );
        }

        public function test_a_refused_model_leaves_the_old_conversation_and_needs_no_new_sandbox(): void {
                $this->answers['conv-2'] = array( '{"ok":true}' );
                $driver                  = $this->provider();
                $driver->for_slot( OpenHands::SLOT_WRITE )->with_model( 'openhands/paid-b' )->complete( 'system', 'Erste', array( 'type' => 'object' ) );
                $this->refuse_start = true;

                try {
                        $driver->for_slot( OpenHands::SLOT_WRITE )->with_model( 'openhands/paid-c' )->complete( 'system', 'Zweite', array( 'type' => 'object' ) );
                        $this->fail( 'A model that OpenHands turns down must end in an exception.' );
                } catch ( AiException $e ) {
                        $this->assertStringStartsWith( 'HTTP 402 ', $e->getMessage(), 'Api\\Jobs knows a refused payment by this start of the message' );
                        $this->assertStringContainsString( 'Insufficient credit', $e->getMessage() );
                        $this->assertStringContainsString( 'did not start the conversation with the model openhands/paid-c', $e->getMessage() );
                }

                $this->assertSame( array(), $this->deleted, 'the old conversation stays' );
                $this->assertSame( 'conv-2', $driver->conversation_id_of( OpenHands::SLOT_WRITE ) );
                $sandboxes = array_filter( $this->calls, static fn( array $call ): bool => str_contains( $call['url'], '/api/v1/sandboxes' ) && 'POST' === $call['method'] );
                $this->assertSame( array(), array_values( $sandboxes ), 'a model of the task does not cost a new sandbox' );
        }

        public function test_a_paid_model_without_credit_is_refused_before_a_conversation_starts(): void {
                $this->credits = 0.0;

                try {
                        $this->provider()->for_slot( OpenHands::SLOT_WRITE )->with_model( 'openhands/paid-b' )->complete( 'system', 'Schreibe', array( 'type' => 'object' ) );
                        $this->fail( 'A model without credit must not start a conversation.' );
                } catch ( AiException $e ) {
                        $this->assertStringContainsString( 'needs credit', $e->getMessage() );
                        $this->assertStringContainsString( 'openhands/paid-b', $e->getMessage() );
                }

                $this->assertSame( array(), $this->bodies );
        }

        public function test_a_free_model_needs_no_credit(): void {
                $this->credits           = 0.0;
                $this->answers['conv-2'] = array( '{"ok":true}' );
                $free                    = OpenHands::FREE_MODELS[0];

                $this->provider( array( 'llm_model' => $free ) )
                        ->for_slot( OpenHands::SLOT_WRITE )
                        ->with_model( $free )
                        ->complete( 'system', 'Schreibe', array( 'type' => 'object' ) );

                $started = $this->started();
                $this->assertSame( $free, $started['Sender:Schreiben']['llm_model'] );
        }

        public function test_credit_is_asked_for_the_model_of_the_task(): void {
                $cloud = $this->provider()->connection();
                $own   = $this->provider( array( 'base_url' => 'https://oh.example' ) )->connection();

                $this->assertTrue( OpenHands::model_costs_credit( $cloud, 'openhands/paid-b' ) );
                $this->assertFalse( OpenHands::model_costs_credit( $cloud, OpenHands::FREE_MODELS[0] ) );
		$this->assertTrue( OpenHands::model_costs_credit( $cloud, 'openhands/free-a' ), 'a model outside the list of the free ones costs credit' );
                $this->assertFalse( OpenHands::model_costs_credit( $cloud, 'anthropic/claude-sonnet-5' ), 'a model with an own key costs no credit' );
                $this->assertFalse( OpenHands::model_costs_credit( $own, 'openhands/paid-b' ), 'an own server has no credit of OpenHands' );
                $this->assertFalse( OpenHands::model_costs_credit( $cloud, '' ), 'of the account default nobody knows' );
        }
}
