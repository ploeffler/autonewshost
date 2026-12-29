<?php
/**
 * AI assignment of existing posts to one focus topic, started by a button per
 * focus topic: period and upper limit, preview with candidates and estimated
 * cost, then a background run in small batches that can be cancelled and
 * resumed. Hits go into the confirmation queue of Suggest (or are assigned
 * where the focus topic is set to automatic). Nothing is removed and nothing
 * runs without a click: the run costs real money.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Focus;

use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\Base;
use Autonewshost\Newsdesk\AI\Provider;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * Preview, batch run and screen of the AI assignment of existing posts.
 */
final class Reassign {

	public const HOOK          = 'anh_nd_focus_ai_batch';
	public const STATE         = 'anh_nd_focus_ai_run';
	public const REJECTED_META = '_anh_nd_focus_rejected';
	public const CHECKED_META  = '_anh_nd_focus_checked';
	public const BATCH         = 10;
	public const TIME_BUDGET_S = 40;
	public const STALE_S       = 900;
	public const DEFAULT_LIMIT = 100;
	public const MAX_LIMIT     = 1000;
	public const POOL          = 3000;
	public const OUTPUT_TOKENS = 30;

	/**
	 * Empty forms of the controls on the settings page: id => action URL, printed by forms().
	 *
	 * @var array<string,string>
	 */
	private static array $forms = array();

	public const SYSTEM = 'You are a news editor. Decide whether a news report belongs to one large subject (a focus topic such as a conflict or an election). '
		. 'Answer yes only if the event is clearly part of that subject, not if it merely mentions it. When in doubt, no. '
		. 'Answer as a JSON object with the field "belongs": true for yes, false for no.';

	public const SCHEMA = array(
		'type'                 => 'object',
		'properties'           => array( 'belongs' => array( 'type' => 'boolean' ) ),
		'required'             => array( 'belongs' ),
		'additionalProperties' => false,
	);

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'step' ) );
	}

	/**
	 * Candidates: posts in the period that are not yet in the focus topic, not queued, not rejected and not checked before. Newest first, at most $limit.
	 *
	 * @param array<int,array{id:int,time:int,terms:string[],queued:string[],rejected:string[],checked:string[]}> $rows  Event posts.
	 * @param string                                                                                               $slug  Focus topic.
	 * @param int                                                                                                  $from  Start (Unix time, 0 = open).
	 * @param int                                                                                                  $to    End (Unix time, 0 = open).
	 * @param int                                                                                                  $limit Upper limit.
	 * @return array{ids:int[],total:int}
	 */
	public static function pick( array $rows, string $slug, int $from, int $to, int $limit ): array {
		$found = array();
		foreach ( $rows as $row ) {
			if ( ( $from > 0 && $row['time'] < $from ) || ( $to > 0 && $row['time'] > $to ) ) {
				continue;
			}
			if ( in_array( $slug, $row['terms'], true ) || in_array( $slug, $row['queued'], true ) || in_array( $slug, $row['rejected'], true ) || in_array( $slug, $row['checked'], true ) ) {
				continue;
			}
			$found[] = $row;
		}
		usort( $found, static fn( array $a, array $b ): int => $b['time'] <=> $a['time'] ?: $b['id'] <=> $a['id'] );
		return array(
			'ids'   => array_map( static fn( array $r ): int => $r['id'], array_slice( $found, 0, max( 0, $limit ) ) ),
			'total' => count( $found ),
		);
	}

	/**
	 * The question for one post.
	 *
	 * @param string              $name        Name of the focus topic.
	 * @param string              $description Description of the focus topic.
	 * @param array<string,mixed> $post        Keys title, summary, keywords (string[]).
	 */
	public static function prompt( string $name, string $description, array $post ): string {
		$text = 'Focus topic: ' . $name . ( '' !== trim( $description ) ? "\nAbout the focus topic: " . mb_substr( trim( $description ), 0, 300 ) : '' )
			. "\n\nReport: " . trim( (string) ( $post['title'] ?? '' ) );
		if ( '' !== trim( (string) ( $post['summary'] ?? '' ) ) ) {
			$text .= "\nSummary: " . mb_substr( trim( (string) $post['summary'] ), 0, 500 );
		}
		$keywords = array_filter( array_map( 'strval', (array) ( $post['keywords'] ?? array() ) ) );
		if ( $keywords ) {
			$text .= "\nKeywords: " . implode( ', ', array_slice( $keywords, 0, 12 ) );
		}
		return $text . "\n\nDoes this report belong to the focus topic?";
	}

	/**
	 * Verdict of an answer; null without a usable yes/no.
	 *
	 * @param array<mixed> $answer Decoded JSON.
	 */
	public static function parse( array $answer ): ?bool {
		$value = $answer['belongs'] ?? $answer['gehoert_dazu'] ?? null;
		if ( is_string( $value ) ) {
			$value = array(
				'ja'    => true,
				'yes'   => true,
				'true'  => true,
				'nein'  => false,
				'no'    => false,
				'false' => false,
			)[ strtolower( trim( $value ) ) ] ?? null;
		}
		return is_bool( $value ) ? $value : null;
	}

	/**
	 * Estimated use and cost of a run.
	 *
	 * @param string $model   Model name ('' = unknown).
	 * @param int[]  $lengths Characters of the prompt of each post (without the fixed instruction).
	 * @return array{posts:int,input:int,output:int,usd:float|null}
	 */
	public static function estimate( string $model, array $lengths ): array {
		$fixed  = (int) ceil( strlen( self::SYSTEM ) / 3 );
		$input  = 0;
		$output = 0;
		foreach ( $lengths as $chars ) {
			$input  += $fixed + (int) ceil( max( 0, (int) $chars ) / 3 );
			$output += self::OUTPUT_TOKENS;
		}
		return array(
			'posts'  => count( $lengths ),
			'input'  => $input,
			'output' => $output,
			'usd'    => '' !== $model ? Pricing::cost( $model, $input, $output ) : null,
		);
	}

	/**
	 * One question to the model; null without a usable verdict.
	 *
	 * @param Provider            $provider    Language model.
	 * @param string              $name        Focus topic name.
	 * @param string              $description Focus topic description.
	 * @param array<string,mixed> $post        Post data for prompt().
	 * @throws AiException When the model cannot be reached.
	 */
	public static function ask( Provider $provider, string $name, string $description, array $post ): ?bool {
		return self::parse( $provider->complete( self::SYSTEM, self::prompt( $name, $description, $post ), self::SCHEMA ) );
	}

	/**
	 * Adds a slug to a list meta of a post.
	 *
	 * @param int    $post_id Post.
	 * @param string $meta    Meta key.
	 * @param string $slug    Focus topic slug.
	 */
	public static function remember( int $post_id, string $meta, string $slug ): void {
		$list   = array_values( array_filter( array_map( 'strval', (array) get_post_meta( $post_id, $meta, true ) ) ) );
		$list[] = $slug;
		update_post_meta( $post_id, $meta, array_values( array_unique( $list ) ) );
	}

	/**
	 * Data of the event posts in the period as input of pick().
	 *
	 * @param int $from     Start.
	 * @param int $to       End.
	 * @param int $newsroom Only posts of this newsroom, 0 for the whole site.
	 * @return array<int,array{id:int,time:int,terms:string[],queued:string[],rejected:string[],checked:string[]}>
	 */
	private static function rows( int $from, int $to, int $newsroom ): array {
		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => self::POOL,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_key'       => '_anh_nd_event_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- run on request.
		);
		if ( $from > 0 || $to > 0 ) {
			$range = array( 'column' => 'post_date_gmt' );
			if ( $from > 0 ) {
				$range['after'] = gmdate( 'Y-m-d H:i:s', $from - 1 );
			}
			if ( $to > 0 ) {
				$range['before'] = gmdate( 'Y-m-d H:i:s', $to + 1 );
			}
			$args['date_query'] = array( $range );
		}
		$rows = array();
		$ids  = $newsroom ? NewsroomPosts::find( $newsroom, self::POOL, compact( 'from', 'to' ) ) : array_map( 'intval', get_posts( $args ) );
		_prime_post_caches( $ids );
		foreach ( $ids as $id ) {
			$terms  = get_the_terms( $id, Focus::TAXONOMY );
			$rows[] = array(
				'id'       => $id,
				'time'     => (int) get_post_time( 'U', true, $id ),
				'terms'    => is_array( $terms ) ? wp_list_pluck( $terms, 'slug' ) : array(),
				'queued'   => array_map( 'strval', (array) get_post_meta( $id, Suggest::META, true ) ),
				'rejected' => array_map( 'strval', (array) get_post_meta( $id, self::REJECTED_META, true ) ),
				'checked'  => array_map( 'strval', (array) get_post_meta( $id, self::CHECKED_META, true ) ),
			);
		}
		return $rows;
	}

	/**
	 * What the model is shown of a post.
	 *
	 * @param int $post_id Post.
	 * @return array{title:string,summary:string,keywords:string[]}
	 */
	private static function post_data( int $post_id ): array {
		$post    = get_post( $post_id );
		$summary = $post ? trim( (string) $post->post_excerpt ) : '';
		if ( '' === $summary && $post ) {
			$summary = mb_substr( trim( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) ), 0, 500 );
		}
		$tags = wp_get_post_tags( $post_id, array( 'fields' => 'names' ) );
		return array(
			'title'    => get_the_title( $post_id ),
			'summary'  => $summary,
			'keywords' => is_array( $tags ) ? array_map( 'strval', $tags ) : array(),
		);
	}

	/**
	 * The language model for the routine tier.
	 *
	 * @throws AiException When no connection is usable.
	 */
	private static function provider(): Provider {
		return Base::tiered( Registry::make(), 'routine' );
	}

	/**
	 * Preview: candidates and estimated cost. Nothing is asked.
	 *
	 * @param \WP_Term $term     Focus topic.
	 * @param int      $from     Start.
	 * @param int      $to       End.
	 * @param int      $limit    Upper limit.
	 * @param int      $newsroom Only posts of this newsroom, 0 for the whole site.
	 * @return array<string,mixed>
	 */
	public static function preview( \WP_Term $term, int $from, int $to, int $limit, int $newsroom = 0 ): array {
		$picked  = self::pick( self::rows( $from, $to, $newsroom ), $term->slug, $from, $to, $limit );
		$lengths = array();
		foreach ( $picked['ids'] as $id ) {
			$lengths[] = strlen( self::prompt( $term->name, $term->description, self::post_data( $id ) ) );
		}
		$model = '';
		try {
			$provider = self::provider();
			$model    = $provider instanceof Base ? $provider->model() : '';
		} catch ( \Throwable $e ) {
			$model = '';
		}
		return array(
			'slug'     => $term->slug,
			'from'     => $from,
			'to'       => $to,
			'limit'    => $limit,
			'total'    => $picked['total'],
			'model'    => $model,
			'estimate' => self::estimate( $model, $lengths ),
		);
	}

	/**
	 * Current run state.
	 *
	 * @return array<string,mixed>
	 */
	public static function state(): array {
		return (array) get_option( self::STATE, array() );
	}

	/**
	 * Whether a run keeps a newsroom from starting one: there is one run for the whole site,
	 * and a newsroom first ends its own paused one.
	 *
	 * @param array<string,mixed> $state    From state().
	 * @param int                 $newsroom Newsroom id, 0 for the whole site.
	 */
	public static function busy( array $state, int $newsroom ): bool {
		$status = $state['status'] ?? '';
		return 'running' === $status || ( 'paused' === $status && (int) ( $state['newsroom'] ?? 0 ) === $newsroom );
	}

	/**
	 * Starts a run with the candidates found now.
	 *
	 * @param \WP_Term $term     Focus topic.
	 * @param int      $from     Start.
	 * @param int      $to       End.
	 * @param int      $limit    Upper limit.
	 * @param int      $newsroom Only posts of this newsroom, 0 for the whole site.
	 * @return bool False when a run is active or nothing is left to check.
	 */
	public static function start( \WP_Term $term, int $from, int $to, int $limit, int $newsroom = 0 ): bool {
		if ( self::busy( self::state(), $newsroom ) ) {
			return false;
		}
		$picked = self::pick( self::rows( $from, $to, $newsroom ), $term->slug, $from, $to, $limit );
		if ( ! $picked['ids'] ) {
			return false;
		}
		$run     = array(
			'run'      => wp_generate_uuid4(),
			'newsroom' => $newsroom,
			'status'   => 'running',
			'slug'     => $term->slug,
			'queue'    => $picked['ids'],
			'total'    => count( $picked['ids'] ),
			'done'     => 0,
			'hits'     => 0,
			'error'    => '',
			'started'  => time(),
		);
		$started = RunState::change( self::STATE, static fn( array $state ): ?array => self::busy( $state, $newsroom ) ? null : $run );
		if ( $started ) {
			self::schedule( 5 );
		}
		return $started;
	}

	/**
	 * Plans the next batch in place of the one planned before.
	 *
	 * @param int $delay Seconds.
	 */
	private static function schedule( int $delay ): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time() + $delay, self::HOOK );
	}

	/**
	 * Changes the status of the run if it has one of the given ones.
	 *
	 * @param string[] $from     Status now.
	 * @param string   $to       New status.
	 * @param int|null $newsroom Only a run of this newsroom; null for any.
	 */
	private static function turn( array $from, string $to, ?int $newsroom ): bool {
		return RunState::change(
			self::STATE,
			static function ( array $state ) use ( $from, $to, $newsroom ): ?array {
				if ( ! in_array( $state['status'] ?? '', $from, true ) || empty( $state['queue'] ) || ( null !== $newsroom && (int) ( $state['newsroom'] ?? 0 ) !== $newsroom ) ) {
					return null;
				}
				return array_merge(
					$state,
					array(
						'status' => $to,
						'error'  => '',
					)
				);
			}
		);
	}

	/**
	 * Cancels a run; the rest of the queue stays and can be resumed.
	 *
	 * @param int|null $newsroom Only a run of this newsroom; null for any.
	 * @return bool False without such a run.
	 */
	public static function cancel( ?int $newsroom = null ): bool {
		return self::turn( array( 'running', 'paused' ), 'cancelled', $newsroom );
	}

	/**
	 * Resumes a cancelled or paused run.
	 *
	 * @param int|null $newsroom Only a run of this newsroom; null for any.
	 * @return bool False without such a run.
	 */
	public static function resume( ?int $newsroom = null ): bool {
		$resumed = self::turn( array( 'cancelled', 'paused' ), 'running', $newsroom );
		if ( $resumed ) {
			self::schedule( 5 );
		}
		return $resumed;
	}

	/**
	 * Changes the state if it still is that of the given run.
	 *
	 * @param string   $run    Key of the run.
	 * @param callable $change Takes and returns the state.
	 */
	private static function update( string $run, callable $change ): void {
		RunState::change( self::STATE, static fn( array $state ): ?array => ( $state['run'] ?? '' ) === $run ? $change( $state ) : null );
	}

	/**
	 * Pauses a run that cannot go on. One cancelled in the meantime stays cancelled.
	 *
	 * @param string $run   Key of the run.
	 * @param string $error Why.
	 */
	private static function pause( string $run, string $error ): void {
		self::update(
			$run,
			static fn( array $state ): ?array => 'running' !== $state['status'] ? null : array_merge(
				$state,
				array(
					'status' => 'paused',
					'error'  => $error,
				)
			)
		);
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Takes a treated post out of the queue. Also right for a run cancelled meanwhile: the
	 * answer was paid for.
	 *
	 * @param string $run Key of the run.
	 * @param int    $id  Post id.
	 * @param bool   $hit Whether it belongs to the focus topic.
	 */
	private static function finish( string $run, int $id, bool $hit ): void {
		self::update(
			$run,
			static function ( array $state ) use ( $id, $hit ): array {
				$state['queue'] = array_values( array_diff( array_map( 'intval', (array) $state['queue'] ), array( $id ) ) );
				$state['done']  = (int) $state['total'] - count( $state['queue'] );
				$state['hits']  = (int) $state['hits'] + ( $hit ? 1 : 0 );
				if ( ! $state['queue'] ) {
					$state['status'] = 'done';
				}
				return $state;
			}
		);
	}

	/**
	 * Treats one batch of the queue. Pauses at the first unreachable model.
	 *
	 * @param Provider|null $provider Model (tests); null uses the connection.
	 * @param callable|null $clock    Returns seconds (tests).
	 * @return int Posts checked.
	 */
	public static function step( ?Provider $provider = null, ?callable $clock = null ): int {
		$state = RunState::read( self::STATE );
		if ( 'running' !== ( $state['status'] ?? '' ) ) {
			return 0;
		}
		$run  = (string) ( $state['run'] ?? '' );
		$room = (int) ( $state['newsroom'] ?? 0 );
		// Picks the run up again should this request die on the way.
		self::schedule( self::STALE_S );
		$term = get_term_by( 'slug', (string) $state['slug'], Focus::TAXONOMY );
		if ( ! $term instanceof \WP_Term ) {
			self::pause( $run, __( 'The focus topic no longer exists.', 'autonewshost' ) );
			return 0;
		}
		$clock   = $clock ?? static fn(): float => microtime( true );
		$start   = $clock();
		$checked = 0;
		while ( $checked < self::BATCH && $clock() - $start <= self::TIME_BUDGET_S ) {
			$state = RunState::read( self::STATE );
			if ( 'running' !== ( $state['status'] ?? '' ) || ( $state['run'] ?? '' ) !== $run ) {
				return $checked; // Cancelled or finished; the next run plans its own batches.
			}
			$id = (int) ( array_values( (array) $state['queue'] )[0] ?? 0 );
			// Assigned by hand, or its source moved to another newsroom in the meantime.
			if ( ! $id || has_term( $term->term_id, Focus::TAXONOMY, $id ) || ( $room && ! NewsroomPosts::owns( $id, $room ) ) ) {
				self::finish( $run, $id, false );
				continue;
			}
			try {
				$provider = $provider ?? self::provider();
				$verdict  = self::ask( $provider, $term->name, (string) $term->description, self::post_data( $id ) );
			} catch ( AiException $e ) {
				self::pause( $run, $e->getMessage() );
				return $checked;
			}
			++$checked;
			if ( null !== $verdict ) { // Without a usable answer a later run asks again.
				self::remember( $id, self::CHECKED_META, $term->slug );
			}
			if ( $verdict ) {
				Suggest::handle( $id, array( $term->slug ) );
			}
			self::finish( $run, $id, (bool) $verdict );
		}
		$state = RunState::read( self::STATE );
		if ( 'running' === ( $state['status'] ?? '' ) && ( $state['run'] ?? '' ) === $run ) {
			self::schedule( 20 );
		}
		return $checked;
	}
}
