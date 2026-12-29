<?php
/**
 * What the AI does for the focus topics of a newsroom: propose new ones, suggest posts, check
 * existing posts and write descriptions. For the REST routes of the workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Focus;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Keywords\Tags;
use Autonewshost\Newsdesk\Publish\Desk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Every method checks the right in the newsroom. The focus topics belong to the whole site, the
 * proposals and posts to the newsroom. No answer names a connection, a model or a limit.
 */
final class Assistant {

	private const MAX_PENDING     = 500;
	private const MAX_SUGGESTIONS = 100;

	/**
	 * Null when the actor may change focus topics for a newsroom, else the error.
	 *
	 * @param Actor $actor    Who acts.
	 * @param int   $newsroom Newsroom id.
	 */
	private static function deny( Actor $actor, int $newsroom ): ?\WP_Error {
		if ( ! isset( NewsroomGuard::newsrooms()[ $newsroom ] ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a newsroom.', 'autonewshost' ) ) );
		}
		return NewsroomGuard::deny( $actor, Capabilities::MANAGE_NEWSROOMS, $newsroom );
	}

	/**
	 * Whether the AI can be asked now.
	 */
	private static function ready(): bool {
		return null === Gate::check( Registry::active_connection() );
	}

	/**
	 * Error while the AI cannot be asked.
	 */
	private static function unavailable(): \WP_Error {
		return new \WP_Error( Desk::FAILED, __( 'The AI is not available at the moment. Please try again later.', 'autonewshost' ) );
	}

	/**
	 * Error for something that does not fit the state (any more).
	 *
	 * @param string $message Message.
	 */
	private static function conflict( string $message ): \WP_Error {
		return new \WP_Error( Desk::CONFLICT, $message );
	}

	/**
	 * Focus topic by id.
	 *
	 * @param int $id Term id.
	 * @return \WP_Term|\WP_Error
	 */
	private static function topic( int $id ) {
		$term = $id ? get_term( $id, Focus::TAXONOMY ) : null;
		return $term instanceof \WP_Term ? $term : new \WP_Error( Desk::MISSING, __( 'This focus topic does not exist.', 'autonewshost' ) );
	}

	/**
	 * State of everything but the suggested posts.
	 *
	 * @param Actor $actor    Who asks.
	 * @param int   $newsroom Newsroom id.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function overview( Actor $actor, int $newsroom ) {
		$denied = self::deny( $actor, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => Focus::TAXONOMY,
				'hide_empty' => false,
			)
		);
		return array(
			'ready'        => self::ready(),
			'proposals'    => self::proposals( $actor, $newsroom ),
			'topics'       => array_map(
				static fn( \WP_Term $term ): array => array(
					'id'   => $term->term_id,
					'name' => self::name( $term ),
					'from' => (string) get_term_meta( $term->term_id, 'anh_nd_from', true ),
					'to'   => (string) get_term_meta( $term->term_id, 'anh_nd_to', true ),
				),
				is_array( $terms ) ? $terms : array()
			),
			'run'          => self::run( $newsroom ),
			'descriptions' => self::descriptions( $newsroom ),
		);
	}

	/**
	 * Name of a focus topic; WordPress stores it with HTML entities.
	 *
	 * @param \WP_Term $term Focus topic.
	 */
	private static function name( \WP_Term $term ): string {
		return wp_specialchars_decode( $term->name, ENT_QUOTES );
	}

	/**
	 * Key of a proposal, which stays the same while others are decided.
	 *
	 * @param array<string,mixed> $proposal Proposal.
	 */
	private static function key( array $proposal ): string {
		return md5( Tags::key( (string) ( $proposal['name'] ?? '' ) ) );
	}

	/**
	 * Open proposals of a newsroom. One that exists by now, perhaps through another newsroom,
	 * is left out.
	 *
	 * @param Actor $actor    Who asks.
	 * @param int   $newsroom Newsroom id.
	 * @return array<string,mixed>
	 */
	private static function proposals( Actor $actor, int $newsroom ): array {
		$state = Proposals::state( $newsroom );
		$known = array_map( static fn( string $name ): string => Tags::key( wp_specialchars_decode( $name, ENT_QUOTES ) ), Proposals::existing_names() );
		$items = array();
		foreach ( (array) ( $state['proposals'] ?? array() ) as $proposal ) {
			if ( in_array( Tags::key( (string) $proposal['name'] ), $known, true ) ) {
				continue;
			}
			$examples = array();
			foreach ( (array) $proposal['examples'] as $example ) {
				$event = NewsroomPosts::event_of( (int) $example['id'] );
				if ( $event && ! is_wp_error( Desk::event( $actor, Capabilities::VIEW, $event ) ) ) {
					$examples[] = array(
						'story' => $event,
						'title' => wp_specialchars_decode( (string) $example['title'], ENT_QUOTES ),
					);
				}
			}
			$items[] = array(
				'key'      => self::key( $proposal ),
				'name'     => (string) $proposal['name'],
				'country'  => (string) $proposal['country'],
				'reason'   => (string) $proposal['reason'],
				'rules'    => array_values( (array) $proposal['rules'] ),
				'examples' => $examples,
			);
		}
		return array(
			'enabled' => Proposals::enabled( $newsroom ),
			'at'      => (int) ( $state['at'] ?? 0 ),
			'note'    => (string) ( $state['error'] ?? '' ),
			'items'   => $items,
		);
	}

	/**
	 * The check of existing posts. Another newsroom only learns that one is running.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array<string,mixed>
	 */
	private static function run( int $newsroom ): array {
		$state  = Reassign::state();
		$status = (string) ( $state['status'] ?? '' );
		if ( '' === $status || (int) ( $state['newsroom'] ?? 0 ) !== $newsroom ) {
			return array( 'status' => 'running' === $status ? 'elsewhere' : '' );
		}
		$term = get_term_by( 'slug', (string) $state['slug'], Focus::TAXONOMY );
		$note = '';
		if ( 'paused' === $status ) {
			// The stored message can name the connection and its limit.
			$note = $term instanceof \WP_Term ? self::unavailable()->get_error_message() : self::topic( 0 )->get_error_message();
		}
		return array(
			'status' => $status,
			'topic'  => $term instanceof \WP_Term ? self::name( $term ) : (string) $state['slug'],
			'done'   => (int) $state['done'],
			'total'  => (int) $state['total'],
			'hits'   => (int) $state['hits'],
			'note'   => $note,
		);
	}

	/**
	 * The writing of descriptions. Another newsroom only learns that it is running.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array<string,mixed>
	 */
	private static function descriptions( int $newsroom ): array {
		$now     = time();
		$state   = DescribeNow::state();
		$running = DescribeNow::running( $state, $now );
		$own     = $state && (int) ( $state['newsroom'] ?? 0 ) === $newsroom;
		$status  = $running ? 'running' : (string) ( $state['status'] ?? '' );
		$data    = array(
			'enabled' => Description::enabled(),
			'waiting' => Description::enabled() && ! $running ? count( DescribeNow::eligible( $now, $newsroom ) ) : 0,
			'status'  => $running ? 'elsewhere' : '',
		);
		if ( ! $own ) {
			return $data;
		}
		return array(
			// A run without a sign of life counts as ended.
			'status'  => 'running' === $status && ! $running ? 'stopped' : $status,
			'written' => (int) ( $state['written'] ?? 0 ),
			'total'   => (int) ( $state['total'] ?? 0 ),
		) + $data;
	}

	/**
	 * Switches `proposals` (for this newsroom) and `descriptions` (for the whole website, like the
	 * focus topics themselves) on or off. A missing field stays as it is.
	 *
	 * @param Actor               $actor    Who acts.
	 * @param int                 $newsroom Newsroom id.
	 * @param array<string,mixed> $input    Fields.
	 * @return true|\WP_Error
	 */
	public static function save_switches( Actor $actor, int $newsroom, array $input ) {
		$denied = self::deny( $actor, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$input = array_intersect_key( $input, array_flip( array( 'proposals', 'descriptions' ) ) );
		if ( ! $input || array_filter( $input, static fn( $on ): bool => ! is_bool( $on ) ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose on or off.', 'autonewshost' ) ) );
		}
		if ( isset( $input['proposals'] ) ) {
			Proposals::switch_on( $newsroom, $input['proposals'] );
		}
		if ( isset( $input['descriptions'] ) ) {
			update_option( Description::OPTION, $input['descriptions'] ? '1' : '0' );
		}
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'focus_switched', $input );
		return true;
	}

	/**
	 * Asks the AI once for new focus topics from the stories of the newsroom.
	 *
	 * @param Actor $actor    Who acts.
	 * @param int   $newsroom Newsroom id.
	 * @return true|\WP_Error
	 */
	public static function propose( Actor $actor, int $newsroom ) {
		$denied = self::deny( $actor, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( ! Proposals::enabled( $newsroom ) ) {
			return self::conflict( __( 'Proposals for new focus topics are switched off for this newsroom.', 'autonewshost' ) );
		}
		ignore_user_abort( true ); // An answer that was paid for is stored, even if the browser gave up waiting.
		if ( ! self::ready() || ! Proposals::run( $newsroom ) ) {
			return self::unavailable();
		}
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'focus_proposed' );
		return true;
	}

	/**
	 * Accepts or rejects a proposal.
	 *
	 * @param Actor  $actor    Who acts.
	 * @param int    $newsroom Newsroom id.
	 * @param string $key      Key of the proposal.
	 * @param string $action   accept or reject.
	 * @return true|\WP_Error
	 */
	public static function decide_proposal( Actor $actor, int $newsroom, string $key, string $action ) {
		$denied = self::deny( $actor, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( ! in_array( $action, array( 'accept', 'reject' ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Unknown action.', 'autonewshost' ) ) );
		}
		foreach ( (array) ( Proposals::state( $newsroom )['proposals'] ?? array() ) as $index => $proposal ) {
			if ( self::key( $proposal ) !== $key ) {
				continue;
			}
			if ( 'reject' === $action ) {
				Proposals::reject( (int) $index, $newsroom );
				NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'focus_rejected', array( 'name' => (string) $proposal['name'] ) );
				return true;
			}
			$term_id = Proposals::accept( (int) $index, $newsroom );
			if ( ! $term_id ) {
				return NewsroomGuard::invalid( array( __( 'The focus topic could not be created.', 'autonewshost' ) ) );
			}
			NewsroomGuard::log( $actor, 'focus', $term_id, 'created', array( 'newsroom_id' => $newsroom ) );
			return true;
		}
		return self::conflict( __( 'This proposal has been decided already.', 'autonewshost' ) );
	}

	/**
	 * Suggested posts of the newsroom that wait for a decision, one row per post and focus topic.
	 *
	 * @param Actor $actor    Who asks.
	 * @param int   $newsroom Newsroom id.
	 * @return array<int,array<string,mixed>>|\WP_Error
	 */
	public static function suggestions( Actor $actor, int $newsroom ) {
		$denied = self::deny( $actor, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		$posts = NewsroomPosts::find(
			$newsroom,
			self::MAX_PENDING,
			array(
				'meta'        => Suggest::META,
				'unpublished' => true,
			)
		);
		_prime_post_caches( $posts, false );
		$rows = array();
		foreach ( $posts as $post ) {
			$terms = array();
			foreach ( array_filter( array_map( 'strval', (array) get_post_meta( $post, Suggest::META, true ) ) ) as $slug ) {
				$terms[] = get_term_by( 'slug', $slug, Focus::TAXONOMY );
			}
			$terms = array_filter( $terms ); // Without deleted focus topics.
			$event = NewsroomPosts::event_of( $post );
			if ( ! $terms || is_wp_error( Desk::event( $actor, Capabilities::VIEW, $event ) ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$rows[] = array(
					'id'     => $post . '-' . $term->term_id,
					'post'   => $post,
					'story'  => $event,
					'title'  => wp_specialchars_decode( get_post( $post )->post_title, ENT_QUOTES ),
					'topic'  => $term->term_id,
					'name'   => self::name( $term ),
					'status' => (string) get_post_status( $post ),
				);
			}
			if ( count( $rows ) >= self::MAX_SUGGESTIONS ) {
				break;
			}
		}
		return $rows;
	}

	/**
	 * Confirms or rejects a suggested post.
	 *
	 * @param Actor  $actor    Who acts.
	 * @param int    $newsroom Newsroom id.
	 * @param int    $post     Post id.
	 * @param int    $topic    Focus topic, term id.
	 * @param string $action   confirm or reject.
	 * @return true|\WP_Error
	 */
	public static function decide_post( Actor $actor, int $newsroom, int $post, int $topic, string $action ) {
		$denied = self::deny( $actor, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( ! in_array( $action, array( 'confirm', 'reject' ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Unknown action.', 'autonewshost' ) ) );
		}
		if ( ! NewsroomPosts::owns( $post, $newsroom ) ) {
			return new \WP_Error( NewsroomGuard::FORBIDDEN, __( 'This post does not belong to the newsroom.', 'autonewshost' ) );
		}
		$event = Desk::event( $actor, Capabilities::MANAGE_NEWSROOMS, NewsroomPosts::event_of( $post ) );
		$term  = is_wp_error( $event ) ? $event : self::topic( $topic );
		if ( is_wp_error( $term ) ) {
			return $term;
		}
		if ( ! in_array( $term->slug, (array) get_post_meta( $post, Suggest::META, true ), true ) ) {
			return self::conflict( __( 'This suggestion has been decided already.', 'autonewshost' ) );
		}
		Suggest::decide( $post, $term->slug, 'confirm' === $action );
		NewsroomGuard::log( $actor, 'focus', $topic, 'confirm' === $action ? 'post_added' : 'post_rejected', array( 'post_id' => $post ) );
		return true;
	}

	/**
	 * Period and upper limit of a check, or the error in them.
	 *
	 * @param array<string,mixed> $input `from`, `to` (YYYY-MM-DD or empty) and `limit`; unslashed.
	 * @return array{0:int,1:int,2:int}|\WP_Error Start, end, limit.
	 */
	private static function range( array $input ) {
		$errors = array();
		$times  = array();
		foreach ( array( 'from', 'to' ) as $name ) {
			$date = NewsroomGuard::text( $input[ $name ] ?? '' );
			if ( '' !== $date && ! ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ) {
				$errors = array( __( 'Dates must be given as YYYY-MM-DD.', 'autonewshost' ) );
				$date   = '';
			}
			$times[] = Focus::time_of( $date, 'to' === $name );
		}
		if ( ! $errors && $times[1] && $times[0] > $times[1] ) {
			$errors[] = __( 'The period ends before it begins.', 'autonewshost' );
		}
		$limit = (int) NewsroomGuard::text( $input['limit'] ?? Reassign::DEFAULT_LIMIT );
		if ( $limit < 1 || $limit > Reassign::MAX_LIMIT ) {
			/* translators: %d: highest number of posts. */
			$errors[] = sprintf( __( 'The upper limit must be between 1 and %d posts.', 'autonewshost' ), Reassign::MAX_LIMIT );
		}
		return $errors ? NewsroomGuard::invalid( $errors ) : array( $times[0], $times[1], $limit );
	}

	/**
	 * What a check of existing posts would cover and cost. Nothing is asked.
	 *
	 * @param Actor               $actor    Who asks.
	 * @param int                 $newsroom Newsroom id.
	 * @param int                 $topic    Focus topic, term id.
	 * @param array<string,mixed> $input    See range().
	 * @return array{posts:int,total:int,cost_usd:float|null}|\WP_Error
	 */
	public static function preview( Actor $actor, int $newsroom, int $topic, array $input ) {
		$denied = self::deny( $actor, $newsroom );
		$term   = $denied ? $denied : self::topic( $topic );
		$range  = is_wp_error( $term ) ? $term : self::range( $input );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$preview = Reassign::preview( $term, $range[0], $range[1], $range[2], $newsroom );
		return array(
			'posts'    => $preview['estimate']['posts'],
			'total'    => $preview['total'],
			// Null if the price is not known.
			'cost_usd' => $preview['estimate']['usd'],
		);
	}

	/**
	 * Starts a check of existing posts of the newsroom in the background.
	 *
	 * @param Actor               $actor    Who acts.
	 * @param int                 $newsroom Newsroom id.
	 * @param int                 $topic    Focus topic, term id.
	 * @param array<string,mixed> $input    See range().
	 * @return true|\WP_Error
	 */
	public static function start( Actor $actor, int $newsroom, int $topic, array $input ) {
		$denied = self::deny( $actor, $newsroom );
		$term   = $denied ? $denied : self::topic( $topic );
		$range  = is_wp_error( $term ) ? $term : self::range( $input );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		if ( ! self::ready() ) {
			return self::unavailable();
		}
		if ( ! Reassign::start( $term, $range[0], $range[1], $range[2], $newsroom ) ) {
			return self::conflict(
				Reassign::busy( Reassign::state(), $newsroom )
					? __( 'A check is under way already. There is only one at a time for the whole website.', 'autonewshost' )
					: __( 'There is nothing to check: every post of the period is assigned, waiting, rejected or checked already.', 'autonewshost' )
			);
		}
		NewsroomGuard::log(
			$actor,
			'focus',
			$topic,
			'check_started',
			array(
				'newsroom_id' => $newsroom,
				'posts'       => (int) ( Reassign::state()['total'] ?? 0 ),
			)
		);
		return true;
	}

	/**
	 * Cancels or resumes the check of the newsroom.
	 *
	 * @param Actor  $actor    Who acts.
	 * @param int    $newsroom Newsroom id.
	 * @param string $action   cancel or resume.
	 * @return true|\WP_Error
	 */
	public static function control( Actor $actor, int $newsroom, string $action ) {
		$denied = self::deny( $actor, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( ! in_array( $action, array( 'cancel', 'resume' ), true ) ) {
			return NewsroomGuard::invalid( array( __( 'Unknown action.', 'autonewshost' ) ) );
		}
		if ( 'resume' === $action && ! self::ready() ) {
			return self::unavailable();
		}
		if ( ! ( 'cancel' === $action ? Reassign::cancel( $newsroom ) : Reassign::resume( $newsroom ) ) ) {
			return self::conflict( __( 'This newsroom has no such check any more.', 'autonewshost' ) );
		}
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'cancel' === $action ? 'focus_check_cancelled' : 'focus_check_resumed' );
		return true;
	}

	/**
	 * Writes the descriptions of the focus topics with posts of the newsroom in the background.
	 *
	 * @param Actor $actor    Who acts.
	 * @param int   $newsroom Newsroom id.
	 * @return true|\WP_Error
	 */
	public static function describe( Actor $actor, int $newsroom ) {
		$denied = self::deny( $actor, $newsroom );
		if ( $denied ) {
			return $denied;
		}
		if ( ! Description::enabled() ) {
			return self::conflict( __( 'Automatic descriptions are switched off on this website.', 'autonewshost' ) );
		}
		if ( ! self::ready() ) {
			return self::unavailable();
		}
		if ( ! DescribeNow::start( time(), $newsroom ) ) {
			return self::conflict(
				DescribeNow::running( DescribeNow::state(), time() )
					? __( 'Descriptions are being written already. There is only one run at a time for the whole website.', 'autonewshost' )
					: __( 'No focus topic is waiting for a description.', 'autonewshost' )
			);
		}
		NewsroomGuard::log( $actor, 'newsroom', $newsroom, 'focus_described' );
		return true;
	}
}
