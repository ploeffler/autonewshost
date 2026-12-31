<?php
/**
 * Building block "make a picture": price first, own limits, work in the background.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Data\Schema;
use Autonewshost\Data\Usage;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\LimitException;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\Usage as ConnectionUsage;
use Autonewshost\Newsdesk\Publish\Image\Fal;
use Autonewshost\Render\Avatar\Flagged;
use Autonewshost\Render\Avatar\Refused;
use Autonewshost\Render\Avatar\FalDriver;
use Autonewshost\Style\Store;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * Callers check rights, then: estimate(), submit() with an id of their own, poll() until the
 * state is done, failed or unclear.
 *
 * Price, order and result go over MCP first, see McpJobs. A job that fal reports as free counts
 * with nothing against the limits, but only once it has said so.
 *
 * A job is one option. Its state only changes with a compare-and-set, and it is set to
 * "sending" before the paid request leaves. A job that is found in this state later was
 * interrupted: nobody knows whether fal took it, so it becomes "unclear", counts as paid and is
 * never sent again. Everything after the request can be repeated for free.
 *
 * A request with a LoRA names no model, because the LoRA belongs to one, and may ask for several
 * pictures in one job. stored_all() and `images` of poll() have all of them.
 */
final class ImageMaker {

	public const HOOK    = 'anh_fal_image';
	public const LIMITS  = 'anh_fal_limits';
	public const PURPOSE = 'fal_image';

	/**
	 * Meta entry of a picture: the prompt it was made with, as from Style\Prompt::snapshot().
	 */
	public const STYLE = '_anh_style_prompt';

	public const QUEUED  = 'queued';  // Waits for the background run.
	public const SENDING = 'sending'; // The paid request is on its way.
	public const RUNNING = 'running'; // Fal works on it.
	public const READY   = 'ready';   // The address of the picture is known.
	public const STORING = 'storing'; // The picture is being stored.
	public const DONE    = 'done';
	public const FAILED  = 'failed';
	public const UNCLEAR = 'unclear';

	/**
	 * Models that can be chosen. `edit` is the endpoint for template pictures; models whose price
	 * with templates fal does not tell in advance have none. `size` is the field for the format.
	 */
	public const MODELS = array(
		'fal-ai/nano-banana'  => array(
			'label' => 'Nano Banana',
			'edit'  => 'fal-ai/nano-banana/edit',
			'size'  => 'aspect_ratio',
		),
		'fal-ai/flux-2'       => array(
			'label' => 'FLUX.2',
			'edit'  => '',
			'size'  => 'image_size',
		),
		'fal-ai/flux/schnell' => array(
			'label' => 'FLUX schnell',
			'edit'  => '',
			'size'  => 'image_size',
		),
	);

	/**
	 * Formats with their value for each `size` field.
	 */
	public const FORMATS = array(
		'landscape' => array(
			'aspect_ratio' => '16:9',
			'image_size'   => 'landscape_16_9',
		),
		'portrait'  => array(
			'aspect_ratio' => '9:16',
			'image_size'   => 'portrait_16_9',
		),
		'upright'   => array(
			'aspect_ratio' => '3:4',
			'image_size'   => 'portrait_4_3',
		),
		'square'    => array(
			'aspect_ratio' => '1:1',
			'image_size'   => 'square_hd',
		),
	);

	public const MAX_PROMPT    = 4000;
	public const MAX_TEMPLATES = 4;

	/**
	 * Fewest and most pictures of one job with a LoRA.
	 */
	public const MIN_COUNT = 2;
	public const MAX_COUNT = 4;

	private const PREFIX      = 'anh_fal_job_';
	private const LOCK        = 'anh_fal_image';
	private const STALE       = 120;     // Seconds after which a step counts as interrupted.
	private const PATIENCE    = 1800;    // Seconds fal may take.
	private const TRIES       = 4;       // Attempts to read or store a result.
	private const KEEP        = 1209600; // Seconds a finished job is kept (14 days).
	private const TEMPLATE_PX = 1536;    // Longest side of a template sent to fal.

	/** Stands for a template when asking for the price; fal does not open it. */
	private const EXAMPLE = 'https://v3.fal.media/files/example/template.png';

	/** Stands for a LoRA when asking for the price; fal does not open it. */
	private const EXAMPLE_LORA = 'https://v3.fal.media/files/example/lora.safetensors';

	// Limits.

	/**
	 * Own limits in US dollars, null where none is set.
	 *
	 * @return array{day:float|null,month:float|null}
	 */
	public static function limits(): array {
		$stored = get_option( self::LIMITS, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$limit  = static fn( string $key ): ?float => is_numeric( $stored[ $key ] ?? null ) && $stored[ $key ] > 0 ? (float) $stored[ $key ] : null;
		return array(
			'day'   => $limit( 'day' ),
			'month' => $limit( 'month' ),
		);
	}

	/**
	 * Stores both limits. Empty or 0 means that nothing is made.
	 *
	 * @param string $day   Amount in US dollars.
	 * @param string $month Amount in US dollars.
	 * @return bool False, and nothing is stored, if an amount is not a number of 0 or more.
	 */
	public static function save_limits( string $day, string $month ): bool {
		$limits = array();
		foreach ( array(
			'day'   => $day,
			'month' => $month,
		) as $key => $text ) {
			$text = str_replace( ',', '.', trim( $text ) );
			if ( '' !== $text && ( ! is_numeric( $text ) || $text < 0 || ! is_finite( (float) $text ) ) ) {
				return false;
			}
			$limits[ $key ] = (float) $text;
		}
		update_option( self::LIMITS, $limits, false );
		return true;
	}

	/**
	 * Spent today and this month in US dollars, open jobs included.
	 *
	 * @return array{day:float,month:float}
	 */
	public static function spent(): array {
		global $wpdb;
		$table = Schema::table( 'usage' );
		$open  = 0.0;
		foreach ( self::jobs() as $job ) {
			// Once fal has taken the request, the cost is in the usage table.
			$open += in_array( $job['state'], array( self::QUEUED, self::SENDING ), true ) ? $job['usd'] : 0.0;
		}
		$since = static fn( int $time ): float => (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(cost_micro) FROM {$table} WHERE purpose = %s AND created_at >= %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Name of an own table.
				self::PURPOSE,
				$time
			)
		) / 1000000;
		return array(
			'day'   => $since( Budget::day_start() ) + $open,
			'month' => $since( Budget::month_start() ) + $open,
		);
	}

	/**
	 * Why nothing may be made at this price, or an empty string.
	 *
	 * @param Connection|null $c   Connection.
	 * @param float|null      $usd Price; null if it is unknown.
	 */
	private static function refusal( ?Connection $c, ?float $usd ): string {
		if ( ! $c ) {
			return __( 'There is no fal connection with a key that is switched on.', 'autonewshost' );
		}
		if ( null === $usd ) {
			return __( 'fal does not tell the price of this picture in advance, so it is not made.', 'autonewshost' );
		}
		$limits = self::limits();
		if ( null === $limits['day'] || null === $limits['month'] ) {
			return __( 'Set a daily and a monthly limit first. Without them no picture is made.', 'autonewshost' );
		}
		$spent = self::spent();
		if ( $spent['day'] + $usd > $limits['day'] + 1e-9 ) {
			return __( 'The daily limit for pictures would be exceeded.', 'autonewshost' );
		}
		if ( $spent['month'] + $usd > $limits['month'] + 1e-9 ) {
			return __( 'The monthly limit for pictures would be exceeded.', 'autonewshost' );
		}
		$code = Gate::check( $c, $usd );
		return null === $code ? '' : Gate::reason_text( $code, $c );
	}

	// Price and order.

	/**
	 * Price of a picture, asked from fal for free. The prompt is not sent.
	 *
	 * @param array<string,mixed> $request model, format, templates (attachments), and for submit() prompt;
	 *                                     instead of model and templates also lora (id) and count.
	 * @return array{usd:float|null,refusal:string,free?:true}|\WP_Error `refusal` says why it cannot
	 *         be made. `free` is there if fal will probably not charge it.
	 */
	public static function estimate( array $request ) {
		$request = self::request( $request );
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		$c    = Library::connection();
		$free = false;
		$usd  = $c ? self::price( $c, $request, $free ) : null;
		return array(
			'usd'     => $usd,
			'refusal' => self::refusal( $c, $usd ),
		) + ( $free ? array( 'free' => true ) : array() );
	}

	/**
	 * Orders a picture. Asking again with the same id returns the job that is there, so a
	 * repeated click or an interrupted request never pays twice.
	 *
	 * @param string              $id      UUID chosen by the caller.
	 * @param array<string,mixed> $request prompt, model, format, templates (attachments), lora, count; see estimate().
	 * @param float               $price   Price the person has seen; a higher one is refused.
	 * @param int                 $user    Who orders.
	 * @param array<string,mixed> $context What the picture is for, such as a studio and a scene. The caller finds the
	 *                                     job by it with of_context(); current() leaves it out. `title` names the picture.
	 * @param array<string,mixed> $style   Snapshot of the prompt, kept with the picture.
	 * @return array<string,mixed>|\WP_Error Job as from poll().
	 */
	public static function submit( string $id, array $request, float $price, int $user, array $context = array(), array $style = array() ) {
		$id = strtolower( $id );
		if ( ! wp_is_uuid( $id ) ) {
			return self::error( __( 'This order has no valid number.', 'autonewshost' ) );
		}
		$known = self::job( $id );
		if ( $known ) {
			return ( $known['context'] ?? array() ) === $context ? self::poll( $id ) : self::error( __( 'This order has no valid number.', 'autonewshost' ) );
		}
		$request = self::request( $request );
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		if ( '' === $request['prompt'] ) {
			return self::error( __( 'Describe the picture.', 'autonewshost' ) );
		}
		$c   = Library::connection();
		$usd = $c ? self::price( $c, $request ) : null;
		if ( null !== $usd && $usd > $price + 1e-9 ) {
			return self::error( __( 'The price has changed. Look at it again before you order.', 'autonewshost' ) );
		}

		// Two orders at once must not both fit into the same rest of the limit.
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ! \WP_Upgrader::create_lock( self::LOCK, 30 ) ) {
			return self::error( __( 'Another picture is being ordered right now. Try again.', 'autonewshost' ) );
		}
		try {
			$refusal = self::refusal( $c, $usd );
			if ( '' !== $refusal ) {
				return self::error( $refusal );
			}
			$job = array(
				'id'           => $id,
				'state'        => self::QUEUED,
				'round'        => 0,
				'user'         => $user,
				'request'      => $request,
				'context'      => $context,
				'style'        => $style,
				'connection'   => $c->id,
				'usd'          => $usd,
				'created'      => time(),
				'since'        => time(),
				'changed'      => time(),
				'tries'        => 0,
				'status_url'   => '',
				'response_url' => '',
				'image_url'    => '',
				'image_urls'   => array(),
				'attachment'   => 0,
				'attachments'  => array(),
				'error'        => '',
			);
			add_option( self::PREFIX . $id, $job, '', false );
		} finally {
			\WP_Upgrader::release_lock( self::LOCK );
		}
		self::clean_up();
		self::schedule( $id, 0 );
		return self::poll( $id );
	}

	/**
	 * State of a job for the workspace; starts the background work again if it got lost.
	 *
	 * @param string $id Job id.
	 * @return array{id:string,state:string,open:bool,context:array<string,mixed>,prompt:string,model:string,usd:float,via:string,error:string,again:bool,image:array{id:int,name:string,url:string}|null,images:array<int,array{id:int,name:string,url:string}>}|null
	 */
	public static function poll( string $id ): ?array {
		$job = self::job( $id );
		if ( ! $job ) {
			return null;
		}
		$open = self::is_open( $job );
		if ( $open && $job['changed'] < time() - self::STALE ) {
			self::schedule( $id, 0 );
		}
		return array(
			'id'      => $job['id'],
			'state'   => $job['state'],
			'open'    => $open,
			'context' => $job['context'] ?? array(),
			'prompt'  => $job['request']['prompt'],
			'model'   => self::model( $job['request'] )['label'] ?? $job['request']['model'],
			'usd'     => $job['usd'],
			// How it was ordered, empty before fal has it: mcp or queue.
			'via'     => $job['via'] ?? '',
			'error'   => $job['error'],
			'again'   => self::FAILED === $job['state'] && '' !== $job['response_url'],
			'image'   => $job['attachment'] ? Importer::describe( $job['attachment'] ) : null,
			'images'  => array_map( array( Importer::class, 'describe' ), ( $job['attachments'] ?? array() ) ?: array_filter( array( $job['attachment'] ) ) ),
		);
	}

	/**
	 * Jobs that are not finished, and those that failed today, newest first. Jobs with a
	 * context belong to the area that ordered them.
	 *
	 * @return array<int,array<string,mixed>> As from poll().
	 */
	public static function current(): array {
		return self::listed( static fn( array $job ): bool => empty( $job['context'] ) && ( self::is_open( $job ) || ( self::DONE !== $job['state'] && $job['created'] > time() - DAY_IN_SECONDS ) ) );
	}

	/**
	 * Jobs with a certain entry in their context, finished ones included, newest first.
	 *
	 * @param string $key   Key of the context.
	 * @param mixed  $value Its value.
	 * @return array<int,array<string,mixed>> As from poll().
	 */
	public static function of_context( string $key, $value ): array {
		return self::listed( static fn( array $job ): bool => isset( $job['context'][ $key ] ) && $job['context'][ $key ] === $value );
	}

	/**
	 * Chosen jobs, newest first.
	 *
	 * @param callable $wanted Gets a job.
	 * @return array<int,array<string,mixed>> As from poll().
	 */
	private static function listed( callable $wanted ): array {
		$jobs = array_filter( self::jobs(), $wanted );
		usort( $jobs, static fn( array $a, array $b ): int => $b['created'] <=> $a['created'] );
		return array_values( array_filter( array_map( static fn( array $job ): ?array => self::poll( $job['id'] ), $jobs ) ) );
	}

	/**
	 * Fetches the result of a failed job again. Nothing is ordered and nothing is paid.
	 *
	 * @param string $id Job id.
	 * @return array<string,mixed>|\WP_Error|null Job as from poll(), null if there is none.
	 */
	public static function store( string $id ) {
		$job = self::job( $id );
		if ( ! $job ) {
			return null;
		}
		if ( self::FAILED !== $job['state'] || '' === $job['response_url'] ) {
			return self::error( __( 'There is no picture to fetch for this order.', 'autonewshost' ) );
		}
		$again = self::change(
			$job,
			array(
				'state' => '' === $job['image_url'] ? self::RUNNING : self::READY,
				'since' => time(),
				'tries' => 0,
				'error' => '',
			)
		);
		if ( $again ) {
			self::schedule( $id, 0 );
		}
		return self::poll( $id );
	}

	// Background work.

	/**
	 * Cron callback: takes one job as far as it gets now.
	 *
	 * @param mixed $id Job id.
	 */
	public static function run( $id ): void {
		$job = is_string( $id ) ? self::job( $id ) : null;
		if ( ! $job || ! self::is_open( $job ) ) {
			return;
		}
		$interrupted = $job['changed'] < time() - self::STALE;
		if ( self::QUEUED === $job['state'] ) {
			$job = self::send( $job );
		} elseif ( self::SENDING === $job['state'] && $interrupted ) {
			$job = self::unclear( $job, __( 'The request was interrupted.', 'autonewshost' ) );
			$c   = $job ? Repository::get( $job['connection'] ) : null;
			if ( $c ) {
				ConnectionUsage::record( $c, $job['usd'] ); // The interrupted run could not count it.
			}
		} elseif ( self::STORING === $job['state'] && $interrupted ) {
			$job = self::change( $job, array( 'state' => self::READY ) );
		}
		if ( $job && self::RUNNING === $job['state'] ) {
			$job = self::look( $job );
		}
		do {
			$tries = $job['tries'] ?? 0;
			$job   = $job && self::READY === $job['state'] ? self::take( $job ) : $job;
		} while ( $job && self::READY === $job['state'] && $job['tries'] <= $tries && ! empty( $job['attachments'] ) );
		if ( $job && self::is_open( $job ) ) {
			self::schedule( $job['id'], 10 );
		}
	}

	/**
	 * Sends the paid request, once.
	 *
	 * @param array<string,mixed> $job Job in the state queued.
	 * @return array<string,mixed>|null Changed job, null if another run has it.
	 */
	private static function send( array $job ): ?array {
		$c        = Repository::get( $job['connection'] );
		$limits   = self::limits();
		$spent    = self::spent(); // Has this job in it.
		$request  = $job['request'];
		$model    = self::model( $request );
		$pictures = array_map( array( self::class, 'template' ), $request['templates'] );
		$reason   = '';
		if ( ! $c || ! $model ) {
			$reason = __( 'There is no fal connection with a key that is switched on.', 'autonewshost' );
		} elseif ( null === $limits['day'] || null === $limits['month'] || $spent['day'] > $limits['day'] + 1e-9 || $spent['month'] > $limits['month'] + 1e-9 ) {
			$reason = __( 'The limits for pictures were lowered in the meantime.', 'autonewshost' );
		} elseif ( in_array( '', $pictures, true ) ) {
			$reason = __( 'A template picture could not be read.', 'autonewshost' );
		} elseif ( isset( $request['lora'] ) ) {
			// Free, and can take several runs for a large file.
			$path = Loras::address( $request['lora']['id'], $request['model'], $c );
			if ( null === $path ) {
				return self::change( $job, array() );
			}
			$reason = is_wp_error( $path ) ? $path->get_error_message() : '';
			$path   = is_wp_error( $path ) ? '' : $path;
		}
		$job = self::change(
			$job,
			array(
				'state' => '' === $reason ? self::SENDING : self::FAILED,
				'error' => $reason,
			)
		);
		if ( ! $job || '' !== $reason ) {
			return $job;
		}
		$body = array( 'prompt' => $request['prompt'] ) + self::options( $request, $pictures, $path ?? '' );
		$id   = $job['id'];
		$usd  = $job['usd'];
		try {
			$answer = Gate::call(
				$c,
				static function ( Connection $c ) use ( $request, $body, $id, $usd ): array {
					try {
						$order = self::send_mcp( $c, self::endpoint( $request ), $body, $id, $usd );
						if ( $order ) {
							return $order + array( 'via' => 'mcp' );
						}
					} catch ( RelayError $e ) {
						return array( 'unclear' => $e->getMessage() );
					}
					try {
						return Fal::call( 'POST', Fal::QUEUE . self::endpoint( $request ), $c, $body ) + array( 'via' => 'queue' );
					} catch ( \RuntimeException $e ) {
						// A refused request costs nothing. After any other error fal may have taken it.
						if ( preg_match( '/^HTTP 4(?!08)\d\d\b/', $e->getMessage() ) ) {
							throw $e;
						}
						return array( 'unclear' => Secrets::mask( $e->getMessage(), $c ) );
					}
				},
				$job['usd']
			);
		} catch ( LimitException $e ) {
			return self::fail( $job, $e->getMessage() );
		} catch ( \Throwable $e ) {
			return self::fail( $job, Secrets::mask( $e->getMessage(), $c ) );
		}
		if ( isset( $answer['unclear'] ) ) {
			return self::unclear( $job, $answer['unclear'] );
		}
		try {
			$status_url   = Fal::own_url( (string) ( $answer['status_url'] ?? '' ) );
			$response_url = Fal::own_url( (string) ( $answer['response_url'] ?? '' ) );
		} catch ( \RuntimeException $e ) {
			return self::unclear( $job, $e->getMessage() );
		}
		$row = self::count( $job );
		return self::change(
			$job,
			array(
				'state'        => self::RUNNING,
				'since'        => time(),
				'status_url'   => $status_url,
				'response_url' => $response_url,
				'request_id'   => (string) ( $answer['request_id'] ?? '' ),
				'counted'      => $row,
				'via'          => $answer['via'],
			)
		);
	}

	/**
	 * Orders over MCP, if it can be done there.
	 *
	 * @param Connection          $c        Connection.
	 * @param string              $endpoint Endpoint.
	 * @param array<string,mixed> $body     Input.
	 * @param string              $id       Job.
	 * @param float               $usd      Price.
	 * @return array<string,string>|null Null if fal has certainly not taken it, so the queue may.
	 * @throws RelayError If nobody knows.
	 */
	private static function send_mcp( Connection $c, string $endpoint, array $body, string $id, float $usd ): ?array {
		$mcp = new McpJobs( $c );
		if ( ! $mcp->ready() ) {
			return null;
		}
		if ( isset( $body['image_urls'] ) ) {
			// Pictures inside the request are too large for MCP: they wait in the storage of fal for a day.
			try {
				$body['image_urls'] = array_map( static fn( string $data ): string => self::hold( $data, $c->get( 'key' ) ), $body['image_urls'] );
			} catch ( \Throwable $e ) {
				return null;
			}
		}
		try {
			return $mcp->submit( $endpoint, $body, $id, $usd );
		} catch ( RelayError $e ) {
			if ( $e->unclear ) {
				throw $e;
			}
			return null;
		}
	}

	/**
	 * Puts a data address into the storage of fal.
	 *
	 * @param string $data Data address of a picture.
	 * @param string $key  Key.
	 * @throws \Autonewshost\Render\Core\RenderException If it fails.
	 */
	private static function hold( string $data, string $key ): string {
		list( $type, $bytes ) = explode( ';base64,', substr( $data, 5 ), 2 ) + array( '', '' );
		return FalDriver::store( (string) base64_decode( $bytes ), $type, 'template.' . substr( (string) strrchr( $type, '/' ), 1 ), $key ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- A data address made here.
	}

	/**
	 * Asks how far fal is, and for the address of the picture.
	 *
	 * @param array<string,mixed> $job Job in the state running.
	 * @return array<string,mixed>|null
	 */
	private static function look( array $job ): ?array {
		$c = Repository::get( $job['connection'] );
		if ( ! $c ) {
			return self::fail( $job, __( 'There is no fal connection with a key that is switched on.', 'autonewshost' ) );
		}
		$tries = $job['tries'];
		$read  = ( new McpJobs( $c ) )->read( self::order_of( $job ) );
		try {
			if ( $read ? null !== $read['result'] : 'COMPLETED' === ( Fal::call( 'GET', $job['status_url'], $c )['status'] ?? '' ) ) {
				++$tries; // From here on an error is one of the result.
				$data = $read['result'] ?? Fal::call( 'GET', $job['response_url'], $c );
				$urls = isset( $job['request']['lora'] ) ? self::addresses( $data ) : array( Fal::parse_image_url( $data ) );
				if ( ! $urls || array_filter( $urls, static fn( string $url ): bool => ! Importer::allowed( $url ) ) ) {
					return self::fail( $job, __( 'fal finished without a picture.', 'autonewshost' ) );
				}
				if ( ! empty( $read['free'] ) ) {
					$job = self::release( $job, $c );
					if ( ! $job ) {
						return null;
					}
				}
				return self::change(
					$job,
					array(
						'state'      => self::READY,
						'image_url'  => $urls[0],
						'image_urls' => $urls,
						'tries'      => 0,
					)
				);
			}
		} catch ( Flagged $flagged ) {
			// Final, so no "Fetch again": without the address of the result there is none.
			$refused = Refused::from( $flagged, self::endpoint( $job['request'] ), (string) ( $job['request_id'] ?? '' ) );
			return self::change(
				$job,
				array(
					'state'        => self::FAILED,
					'response_url' => '',
					'error'        => self::speechless( $job, $refused->getMessage() . ' ' . Refused::cost() ),
				)
			);
		} catch ( \RuntimeException $e ) {
			$error = Secrets::mask( $e->getMessage(), $c );
			if ( $tries >= self::TRIES || preg_match( '/^HTTP 4(?!08|29)\d\d\b/', $error ) ) {
				return self::fail( $job, $error );
			}
		}
		if ( $job['since'] < time() - self::PATIENCE ) {
			return self::fail( $job, __( 'fal has not finished in time. The picture can be fetched later.', 'autonewshost' ) );
		}
		return self::change( $job, array( 'tries' => $tries ) );
	}

	/**
	 * The order of a job as McpJobs knows it.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return array<string,string>
	 */
	private static function order_of( array $job ): array {
		return array(
			'endpoint_id'  => self::endpoint( $job['request'] ),
			'request_id'   => (string) ( $job['request_id'] ?? '' ),
			'status_url'   => $job['status_url'],
			'response_url' => $job['response_url'],
		);
	}

	/**
	 * Takes the cost of a job that fal did not charge out of the limits.
	 *
	 * @param array<string,mixed> $job Job.
	 * @param Connection          $c   Connection.
	 * @return array<string,mixed>|null
	 */
	private static function release( array $job, Connection $c ): ?array {
		$changed = self::change( $job, array( 'usd' => 0.0 ) );
		if ( $changed ) {
			global $wpdb;
			$wpdb->update( Schema::table( 'usage' ), array( 'cost_micro' => 0 ), array( 'id' => (int) ( $job['counted'] ?? 0 ) ) );
			ConnectionUsage::release( $c, $job['usd'] );
		}
		return $changed;
	}

	/**
	 * Addresses of several pictures. fal blackens what its filter holds back; those are left out.
	 *
	 * @param array<string,mixed> $data Answer.
	 * @return string[]
	 */
	private static function addresses( array $data ): array {
		$images = array_slice( is_array( $data['images'] ?? null ) ? $data['images'] : array(), 0, self::MAX_COUNT, true );
		$images = array_filter( $images, static fn( $key ): bool => empty( $data['has_nsfw_concepts'][ $key ] ), ARRAY_FILTER_USE_KEY );
		return array_values( array_map( static fn( $image ): string => is_string( $image['url'] ?? null ) ? $image['url'] : '', $images ) );
	}

	/**
	 * Puts the picture into the media library, of several the next one.
	 *
	 * @param array<string,mixed> $job Job in the state ready.
	 * @return array<string,mixed>|null
	 */
	private static function take( array $job ): ?array {
		$job = self::change( $job, array( 'state' => self::STORING ) );
		if ( ! $job ) {
			return null;
		}
		$request    = $job['request'];
		$urls       = ( $job['image_urls'] ?? array() ) ?: array( $job['image_url'] );
		$known      = self::stored_all( $job['id'] );
		$held       = $job['attachment'] ? $job['attachments'] ?? array() : array();
		$number     = count( $held );
		$attachment = $known[ $number ] ?? 0;
		$attachment = $attachment ? $attachment : Importer::add(
			$urls[ $number ],
			array(
				'kind'   => 'generated',
				'id'     => $job['id'],
				'prompt' => $request['prompt'],
				'model'  => self::endpoint( $request ),
				'usd'    => $job['usd'],
			),
			'' === ( $job['context']['title'] ?? '' ) ? wp_html_excerpt( $request['prompt'], 80, '…' ) : $job['context']['title'],
			$job['user']
		);
		if ( is_wp_error( $attachment ) ) {
			return $job['tries'] + 1 >= self::TRIES
				? self::fail( $job, $attachment->get_error_message() )
				: self::change(
					$job,
					array(
						'state' => self::READY,
						'tries' => $job['tries'] + 1,
					)
				);
		}
		update_post_meta( $attachment, self::PREFIX . 'id', $job['id'] );
		if ( ! empty( $job['style'] ) ) {
			update_post_meta( $attachment, self::STYLE, wp_slash( $job['style'] ) );
			Store::keep( $attachment, (int) ( $job['style']['style_version'] ?? 0 ) );
		}
		$attachments = array_merge( $held, array( $attachment ) );
		return self::change(
			$job,
			array(
				'state'       => count( $attachments ) < count( $urls ) ? self::READY : self::DONE,
				'attachment'  => $attachments[0],
				'attachments' => $attachments,
				'tries'       => 0,
			)
		);
	}

	/**
	 * The stored picture of an order, else 0. Works also after the job itself is forgotten, and
	 * for one that was interrupted right after storing it.
	 *
	 * @param string $id Job id.
	 */
	public static function stored( string $id ): int {
		return self::stored_all( $id )[0] ?? 0;
	}

	/**
	 * All stored pictures of an order, in the order in which fal delivered them.
	 *
	 * @param string $id Job id.
	 * @return int[]
	 */
	public static function stored_all( string $id ): array {
		$found = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => self::MAX_COUNT,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'fields'      => 'ids',
				'meta_key'    => self::PREFIX . 'id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Rare: once per picture, and for drafts whose job is forgotten.
				'meta_value'  => $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return array_map( 'intval', $found );
	}

	/**
	 * Ends a job with an error.
	 *
	 * @param array<string,mixed> $job   Job.
	 * @param string              $error Masked text.
	 * @return array<string,mixed>|null
	 */
	private static function fail( array $job, string $error ): ?array {
		return self::change(
			$job,
			array(
				'state' => self::FAILED,
				'error' => self::speechless( $job, $error ),
			)
		);
	}

	/**
	 * Ends a job of which nobody knows whether fal took it. It counts as paid.
	 *
	 * @param array<string,mixed> $job   Job in the state sending.
	 * @param string              $error Masked text.
	 * @return array<string,mixed>|null
	 */
	private static function unclear( array $job, string $error ): ?array {
		$job = self::change(
			$job,
			array(
				'state' => self::UNCLEAR,
				'error' => self::speechless( $job, $error ),
			)
		);
		if ( $job ) {
			self::count( $job );
		}
		return $job;
	}

	/**
	 * An error without addresses: whoever knows that of a LoRA can load it.
	 *
	 * @param array<string,mixed> $job   Job.
	 * @param string              $error Text.
	 */
	private static function speechless( array $job, string $error ): string {
		return isset( $job['request']['lora'] ) ? (string) preg_replace( '#https?:[^\s"\'<>]+#i', '…', $error ) : $error;
	}

	/**
	 * Records the cost of a job.
	 *
	 * @param array<string,mixed> $job Job.
	 * @return int Record.
	 */
	private static function count( array $job ): int {
		return Usage::add(
			'image',
			array(
				'purpose'    => self::PURPOSE,
				'connection' => $job['connection'],
				'cost_micro' => (int) ceil( $job['usd'] * 1000000 - 1e-6 ),
				'currency'   => 'USD',
			)
		);
	}

	// Talking to fal.

	/**
	 * Checked request.
	 *
	 * @param array<string,mixed> $input Input.
	 * @return array{prompt:string,model:string,format:string,templates:int[],lora?:array{id:string,scale:float},count?:int}|\WP_Error
	 */
	private static function request( array $input ) {
		$text      = static fn( string $key ): string => is_scalar( $input[ $key ] ?? null ) ? (string) $input[ $key ] : '';
		$prompt    = trim( sanitize_textarea_field( $text( 'prompt' ) ) );
		$model     = $text( 'model' );
		$format    = $text( 'format' );
		$templates = array_values( array_unique( array_filter( array_map( 'absint', array_filter( (array) ( $input['templates'] ?? array() ), 'is_scalar' ) ) ) ) );
		$lora      = $text( 'lora' );
		if ( '' !== $lora ) {
			$lora = Loras::usable( $lora );
			if ( is_wp_error( $lora ) ) {
				return $lora;
			}
			$model     = Loras::BASES[ $lora['base'] ]['endpoint'];
			$templates = array();
		}
		if ( ( ! $lora && ! isset( self::MODELS[ $model ] ) ) || ! isset( self::FORMATS[ $format ] ) ) {
			return self::error( __( 'Choose a model and a format.', 'autonewshost' ) );
		}
		if ( mb_strlen( $prompt ) > self::MAX_PROMPT ) {
			/* translators: %d: number of characters. */
			return self::error( sprintf( __( 'The description must not be longer than %d characters.', 'autonewshost' ), self::MAX_PROMPT ) );
		}
		if ( $lora ) {
			$count = (int) $text( 'count' );
			if ( $count < self::MIN_COUNT || $count > self::MAX_COUNT ) {
				/* translators: 1: fewest, 2: most pictures. */
				return self::error( sprintf( __( 'Choose %1$d to %2$d proposals.', 'autonewshost' ), self::MIN_COUNT, self::MAX_COUNT ) );
			}
			return compact( 'prompt', 'model', 'format', 'templates', 'count' ) + array(
				'lora' => array(
					'id'    => $lora['id'],
					'scale' => $lora['scale'],
				),
			);
		}
		if ( $templates && '' === self::MODELS[ $model ]['edit'] ) {
			return self::error( __( 'This model does not take template pictures.', 'autonewshost' ) );
		}
		if ( count( $templates ) > self::MAX_TEMPLATES || array_filter( $templates, static fn( int $id ): bool => ! wp_attachment_is_image( $id ) ) ) {
			/* translators: %d: highest number of pictures. */
			return self::error( sprintf( __( 'Choose at most %d template pictures from the media library.', 'autonewshost' ), self::MAX_TEMPLATES ) );
		}
		$templates = self::with_station( $templates, $model );
		return compact( 'prompt', 'model', 'format', 'templates' );
	}

	/**
	 * The reference pictures of the station style after those of the caller. They take only what
	 * the model still takes, so that a picture of a person or a studio comes first.
	 *
	 * @param int[]  $templates Attachments of the caller.
	 * @param string $model     Model of the request.
	 * @return int[]
	 */
	private static function with_station( array $templates, string $model ): array {
		$room = self::MAX_TEMPLATES - count( $templates );
		if ( $room < 1 || '' === self::MODELS[ $model ]['edit'] ) {
			return $templates;
		}
		$station = array_values( array_diff( Store::pictures( $room ), $templates ) );
		return array_merge( $templates, array_slice( $station, 0, $room ) );
	}

	/**
	 * What is known about the model of a request.
	 *
	 * @param array<string,mixed> $request Checked request.
	 * @return array{label:string,edit:string,size:string}|null
	 */
	private static function model( array $request ): ?array {
		if ( ! isset( $request['lora'] ) ) {
			return self::MODELS[ $request['model'] ] ?? null;
		}
		$labels = array_column( Loras::BASES, 'label', 'endpoint' );
		return isset( $labels[ $request['model'] ] ) ? array(
			'label' => $labels[ $request['model'] ] . ' + LoRA',
			'edit'  => '',
			'size'  => 'image_size',
		) : null;
	}

	/**
	 * Endpoint of a request.
	 *
	 * @param array<string,mixed> $request Checked request.
	 */
	private static function endpoint( array $request ): string {
		return $request['templates'] ? self::MODELS[ $request['model'] ]['edit'] : $request['model'];
	}

	/**
	 * Number, format, templates and LoRA in the words of the model.
	 *
	 * @param array<string,mixed> $request  Checked request.
	 * @param string[]            $pictures Addresses of the templates.
	 * @param string              $lora     Address of the LoRA.
	 * @return array<string,mixed>
	 */
	private static function options( array $request, array $pictures, string $lora ): array {
		$size    = self::model( $request )['size'];
		$options = array(
			'num_images' => $request['count'] ?? 1,
			$size        => self::FORMATS[ $request['format'] ][ $size ],
		);
		if ( isset( $request['lora'] ) ) {
			$options['loras'] = array(
				array(
					'path'  => $lora,
					'scale' => $request['lora']['scale'],
				),
			);
		}
		return $options + ( $pictures ? array( 'image_urls' => $pictures ) : array() );
	}

	/**
	 * Price in US dollars as fal works it out for this account. Free.
	 *
	 * @param Connection          $c       Connection.
	 * @param array<string,mixed> $request Checked request.
	 * @param bool                $free    Set if fal will probably not charge it.
	 * @return float|null Null if fal does not tell it exactly.
	 */
	private static function price( Connection $c, array $request, bool &$free = false ): ?float {
		$input = array( 'prompt' => 'picture' ) + self::options( $request, array_fill( 0, count( $request['templates'] ), self::EXAMPLE ), self::EXAMPLE_LORA );
		$told  = ( new McpJobs( $c ) )->price( self::endpoint( $request ), $input );
		if ( $told ) {
			$free = $told['free'];
			return $told['usd'];
		}
		try {
			$data = Fal::call(
				'POST',
				Fal::API . 'models/pricing/estimate?expand=account_pricing',
				$c,
				array(
					'items' => array(
						array(
							'endpoint_id' => self::endpoint( $request ),
							'input'       => $input,
						),
					),
				)
			);
		} catch ( \RuntimeException $e ) {
			return null;
		}
		$total = $data['cost_total'] ?? null;
		return 'complete' === ( $data['status'] ?? '' ) && 'USD' === ( $data['currency'] ?? '' ) && is_numeric( $total ) && $total >= 0 ? (float) $total : null;
	}

	/**
	 * A template as data address, so that fal needs no access to this site.
	 *
	 * @param int $id Attachment.
	 * @return string Empty if the picture cannot be read.
	 */
	private static function template( int $id ): string {
		$file = (string) get_attached_file( $id );
		$type = (string) get_post_mime_type( $id );
		if ( ! is_file( $file ) || ! in_array( $type, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return '';
		}
		$size  = wp_getimagesize( $file );
		$small = '';
		if ( ! $size || max( $size[0], $size[1] ) > self::TEMPLATE_PX ) {
			$editor = wp_get_image_editor( $file );
			$scaled = is_wp_error( $editor ) ? $editor : $editor->resize( self::TEMPLATE_PX, self::TEMPLATE_PX );
			$scaled = is_wp_error( $scaled ) ? $scaled : $editor->save( get_temp_dir() . wp_unique_id( 'anh-fal-' ) . '-' . wp_generate_password( 8, false ) . '.jpg', 'image/jpeg' );
			if ( is_wp_error( $scaled ) ) {
				return '';
			}
			$file  = $scaled['path'];
			$small = $file;
			$type  = 'image/jpeg';
		}
		$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		if ( '' !== $small ) {
			wp_delete_file( $small );
		}
		return $bytes ? 'data:' . $type . ';base64,' . base64_encode( $bytes ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Data address of a picture.
	}

	// Jobs.

	/**
	 * Whether work is left.
	 *
	 * @param array<string,mixed> $job Job.
	 */
	private static function is_open( array $job ): bool {
		return ! in_array( $job['state'], array( self::DONE, self::FAILED, self::UNCLEAR ), true );
	}

	/**
	 * A stored job.
	 *
	 * @param string $id Job id.
	 * @return array<string,mixed>|null
	 */
	private static function job( string $id ): ?array {
		$job = wp_is_uuid( $id ) ? get_option( self::PREFIX . $id ) : null;
		return is_array( $job ) ? $job : null;
	}

	/**
	 * All stored jobs, read from the database, because other requests change them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function jobs(): array {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
		return array_values( array_filter( array_map( 'maybe_unserialize', $rows ), 'is_array' ) );
	}

	/**
	 * Changes a job, unless another request has changed it since it was read.
	 *
	 * @param array<string,mixed> $job     Job as read.
	 * @param array<string,mixed> $changes New values.
	 * @return array<string,mixed>|null Changed job, null if another request was first.
	 */
	private static function change( array $job, array $changes ): ?array {
		global $wpdb;
		$name = self::PREFIX . $job['id'];
		$next = array_merge(
			$job,
			$changes,
			array(
				'round'   => $job['round'] + 1,
				'changed' => time(),
			)
		);
		$done = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => maybe_serialize( $next ) ),
			array(
				'option_name'  => $name,
				'option_value' => maybe_serialize( $job ),
			)
		);
		wp_cache_delete( $name, 'options' );
		return $done ? $next : null;
	}

	/**
	 * Plans the next background step.
	 *
	 * @param string $id    Job id.
	 * @param int    $delay Seconds.
	 */
	private static function schedule( string $id, int $delay ): void {
		if ( ! wp_next_scheduled( self::HOOK, array( $id ) ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK, array( $id ) );
		}
	}

	/**
	 * Forgets jobs that ended long ago; their pictures and costs stay.
	 */
	private static function clean_up(): void {
		foreach ( self::jobs() as $job ) {
			if ( ! self::is_open( $job ) && $job['changed'] < time() - self::KEEP ) {
				delete_option( self::PREFIX . $job['id'] );
			}
		}
	}

	/**
	 * Error for people.
	 *
	 * @param string $text Message.
	 */
	private static function error( string $text ): \WP_Error {
		return new \WP_Error( 'anh_fal_image', $text );
	}
}
