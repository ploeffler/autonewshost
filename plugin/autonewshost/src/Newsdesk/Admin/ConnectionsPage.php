<?php
/**
 * Backend page "Autonewshost › Connections": all connections to AI providers,
 * image services, search and page-text services with status, limits and currency.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Admin;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\AI\AiException;
use Autonewshost\Newsdesk\AI\Anthropic;
use Autonewshost\Newsdesk\AI\Checks;
use Autonewshost\Newsdesk\AI\Connectors;
use Autonewshost\Newsdesk\AI\Gemini;
use Autonewshost\Newsdesk\AI\OpenAI;
use Autonewshost\Newsdesk\AI\OpenAICompatible;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\AI\OpenHandsStart;
use Autonewshost\Newsdesk\AI\OpenRouter;
use Autonewshost\Newsdesk\AI\Registry;
use Autonewshost\Newsdesk\AI\TokenLog;
use Autonewshost\Newsdesk\AI\Verdict;
use Autonewshost\Newsdesk\AI\Warmup;
use Autonewshost\Newsdesk\Api\Ai as AiTasks;
use Autonewshost\Newsdesk\Api\Jobs;
use Autonewshost\Newsdesk\Connections\CallerUsage;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Currency;
use Autonewshost\Newsdesk\Connections\Editor;
use Autonewshost\Newsdesk\Connections\Gate;
use Autonewshost\Newsdesk\Connections\Quota;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Connections\Services;
use Autonewshost\Newsdesk\Connections\StandIn;
use Autonewshost\Newsdesk\Connections\Status;
use Autonewshost\Newsdesk\Connections\StatusStore;
use Autonewshost\Newsdesk\Connections\Usage;
use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Check\ResearchLimits;
use Autonewshost\Newsdesk\Connectors\Repository as ConnectorRepository;
use Autonewshost\Newsdesk\Fetch\Drivers\Yep;
use Autonewshost\Newsdesk\Fetch\Providers;
use Autonewshost\Newsdesk\Mirror\Display;
use Autonewshost\Newsdesk\Mirror\Pickup;
use Autonewshost\Newsdesk\Mirror\Puller;
use Autonewshost\Newsdesk\Mirror\Queue;
use Autonewshost\Newsdesk\Mirror\Reconcile;
use Autonewshost\Newsdesk\Mirror\Vault;
use Autonewshost\Newsdesk\Mirror\WpStore;
use Autonewshost\Newsdesk\OAuth\OpenRouter as OpenRouterSignIn;
use Autonewshost\Newsdesk\Publish\Image\Fal;
use Autonewshost\Newsdesk\Publish\ImageService;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Sandbox\Limits as SandboxLimits;
use Autonewshost\Render\Sandbox\PrepForm;
use Autonewshost\Render\Sandbox\Prepare;

defined( 'ABSPATH' ) || exit;

/**
 * Overview, tabs per connection, limits and currency. Keys are never printed.
 */
final class ConnectionsPage {

	private const NOTICE = 'anh_nd_connections_notice';

	/**
	 * Registers menu, actions, the status request and the assets.
	 */
	public static function register(): void {
		foreach ( array( 'save', 'add', 'delete', 'activate', 'currency', 'evidence_limits', 'openhands_init', 'openhands_resume', 'openhands_drop', 'check_rights', 'check_connectors', 'check_mcp_openai', 'test_search', 'mirror', 'image' ) as $action ) {
			add_action( 'admin_post_anh_nd_connection_' . $action, array( self::class, 'action_' . $action ) );
		}
		add_action( 'admin_post_anh_nd_video_order', array( self::class, 'action_video_order' ) );
		add_action( 'wp_ajax_anh_nd_connection_status', array( self::class, 'ajax_status' ) );
		add_action( 'wp_ajax_anh_nd_openhands_start', array( self::class, 'ajax_openhands_start' ) );
		OpenRouterSignIn::register();
		\Autonewshost\Newsdesk\Connectors\Admin::register();
	}

	/**
	 * Script and style of the sections.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( 'anh-nd-connections', plugins_url( 'assets/newsdesk/admin-connections.css', ANH_ND_FILE ), array( 'anh-nd-admin' ), ANH_ND_VERSION );
		wp_enqueue_script( 'anh-nd-connections', plugins_url( 'assets/newsdesk/admin-connections.js', ANH_ND_FILE ), array(), ANH_ND_VERSION, true );
		wp_localize_script(
			'anh-nd-connections',
			'anhNdConnections',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'anh_nd_connection_status' ),
				'startNonce' => wp_create_nonce( 'anh_nd_openhands_start' ),
				'checking'   => __( 'Checking …', 'autonewshost' ),
				'failed'     => __( 'The check did not answer.', 'autonewshost' ),
			)
		);
	}

	// ---------------------------------------------------------------- display data (no WordPress output).

	/**
	 * Titles of the groups of connections.
	 *
	 * @return array<string,string> Type => title.
	 */
	public static function type_labels(): array {
		return array(
			'ai'           => __( 'AI providers', 'autonewshost' ),
			'image'        => __( 'Image services', 'autonewshost' ),
			'image-search' => __( 'Image search', 'autonewshost' ),
			'search'       => __( 'News search', 'autonewshost' ),
			'fetch'        => __( 'Page text', 'autonewshost' ),
			'mirror'       => __( 'Display instances', 'autonewshost' ),
			'channel'      => __( 'Telegram and social media', 'autonewshost' ),
			'avatar'       => __( 'Avatar service', 'autonewshost' ),
		);
	}

	/**
	 * Label of a connection state.
	 *
	 * @param string $state ok|error|unchecked|not_configured|off.
	 */
	public static function state_text( string $state ): string {
		switch ( $state ) {
			case Status::OK:
				return __( 'OK', 'autonewshost' );
			case Status::ERROR:
				return __( 'Error', 'autonewshost' );
			case Status::NOT_CONFIGURED:
				return __( 'Not set up', 'autonewshost' );
			case 'off':
				return __( 'Off', 'autonewshost' );
		}
		return __( 'Not checked', 'autonewshost' );
	}

	/**
	 * Symbol of a connection state (the text next to it carries the meaning, not the colour).
	 *
	 * @param string $state State.
	 */
	public static function state_symbol( string $state ): string {
		return array(
			Status::OK    => '✓',
			Status::ERROR => '✕',
			'off'         => '–',
		)[ $state ] ?? '○';
	}

	/**
	 * Number in the site's style.
	 *
	 * @param float $n        Number.
	 * @param int   $decimals Decimals.
	 */
	private static function num( float $n, int $decimals = 0 ): string {
		return function_exists( 'number_format_i18n' ) ? number_format_i18n( $n, $decimals ) : number_format( $n, $decimals );
	}

	/**
	 * Text and bar for a quota: percent of the limit, unlimited, free or not queryable.
	 *
	 * @param Quota           $q Quota.
	 * @param Connection|null $c Connection, to show an own amount limit in the currency it was entered in.
	 * @return array{kind:string,text:string,percent:float|null}
	 */
	public static function quota_view( Quota $q, ?Connection $c = null ): array {
		if ( Quota::UNLIMITED === $q->kind ) {
			return array(
				'kind'    => 'unlimited',
				'text'    => __( 'unlimited', 'autonewshost' ),
				'percent' => null,
			);
		}
		if ( Quota::FREE === $q->kind ) {
			return array(
				'kind'    => 'free',
				'text'    => __( 'free', 'autonewshost' ),
				'percent' => null,
			);
		}
		$percent = $q->percent();
		if ( null === $percent ) {
			$text = __( 'not queryable', 'autonewshost' );
			if ( 'own' === $q->source && null !== $q->used ) {
				if ( Quota::TOKENS === $q->unit ) {
					/* translators: %s: number of tokens */
					$text .= ' · ' . sprintf( __( '%s tokens today (own counter)', 'autonewshost' ), self::num( $q->used ) );
				} elseif ( Quota::CREDITS === $q->unit ) {
					/* translators: %s: number of credits */
					$text .= ' · ' . sprintf( __( '%s credits today (own counter)', 'autonewshost' ), self::num( $q->used ) );
				} else {
					/* translators: %s: number of calls */
					$text .= ' · ' . sprintf( __( '%s calls today (own counter)', 'autonewshost' ), self::num( $q->used ) );
				}
			}
			return array(
				'kind'    => 'unknown',
				'text'    => $text,
				'percent' => null,
			);
		}
		$shown = self::num( $percent );
		if ( 'usd' === $q->unit ) {
			$amount = $c && is_array( $c->limit_amount ) && 'own' === $q->source
				? Currency::format( (float) $c->limit_amount['amount'], (string) $c->limit_amount['currency'] )
				: Currency::format_usd( (float) $q->limit );
			/* translators: 1: percent, 2: limit amount */
			$text = sprintf( __( '%1$s %% of %2$s used', 'autonewshost' ), $shown, $amount );
		} elseif ( 'credits' === $q->unit ) {
			/* translators: 1: credits used, 2: credits allowed, 3: percent */
			$text = sprintf( __( '%1$s of %2$s credits used (%3$s %%)', 'autonewshost' ), self::num( (float) $q->used ), self::num( (float) $q->limit ), $shown );
		} elseif ( 'tokens' === $q->unit ) {
			/* translators: 1: tokens used, 2: tokens allowed, 3: percent */
			$text = sprintf( __( '%1$s of %2$s tokens used (%3$s %%)', 'autonewshost' ), self::num( (float) $q->used ), self::num( (float) $q->limit ), $shown );
		} else {
			/* translators: 1: calls used, 2: calls allowed, 3: percent */
			$text = sprintf( __( '%1$s of %2$s calls today (%3$s %%)', 'autonewshost' ), self::num( (float) $q->used ), self::num( (float) $q->limit ), $shown );
		}
		if ( 'own' === $q->source ) {
			$text .= ' · ' . __( 'own counter', 'autonewshost' );
		}
		return array(
			'kind'    => $percent >= 100 ? 'full' : ( $percent >= 80 ? 'high' : 'percent' ),
			'text'    => $text,
			'percent' => min( 100.0, $percent ),
		);
	}

	/**
	 * What to show as "state of balance or limit": the provider's figure when there is one,
	 * else the own counter against the set limit, else unlimited (free services) or "limit missing".
	 *
	 * @param Connection  $c Connection.
	 * @param Status|null $s Last status.
	 * @return array{kind:string,text:string,percent:float|null}
	 */
	public static function standing( Connection $c, ?Status $s ): array {
		if ( Services::is_service( $c->driver ) ) { // Limits, if any, belong to the service's own settings.
			return array(
				'kind'    => 'none',
				'text'    => '',
				'percent' => null,
			);
		}
		$class = Repository::drivers()[ $c->driver ] ?? null;
		$paid  = ( $class ? $class::paid() : true ) && '1' !== $c->get( 'free' );
		if ( $s && $s->quota && 'provider' === $s->quota->source && Quota::UNKNOWN !== $s->quota->kind ) {
			return self::quota_view( $s->quota, $c );
		}
		if ( $c->has_limit() ) {
			return self::quota_view( Usage::quota( $c ), $c );
		}
		if ( ! $paid ) {
			return self::quota_view( new Quota( Quota::UNLIMITED ), $c );
		}
		return array(
			'kind'    => 'missing',
			'text'    => __( 'Limit missing', 'autonewshost' ),
			'percent' => null,
		);
	}

	/**
	 * "Balance or limit" of the OpenHands row from the figures of the API: sandbox starts
	 * left today and, when read, the credit balance. The plugin's own call counter would
	 * show zero forever because OpenHands does not run through Gate.
	 *
	 * @param array<string,mixed>|null $starts  Last known answer of /api/quota/status.
	 * @param array<string,mixed>|null $credits Last known answer of /api/billing/credits.
	 * @return array{kind:string,text:string,percent:float|null}
	 */
	public static function openhands_standing( ?array $starts, ?array $credits = null ): array {
		$balance = null !== $credits && isset( $credits['usd'] )
			/* translators: %s: credit balance in the site currency */
			? ' · ' . sprintf( __( 'credit %s', 'autonewshost' ), Currency::format_usd( (float) $credits['usd'] ) )
			: '';
		if ( null === $starts ) {
			return array(
				'kind'    => 'unknown',
				'text'    => __( 'Sandbox starts and credit: not read yet. Press "Check".', 'autonewshost' ) . $balance,
				'percent' => null,
			);
		}
		$remaining = (int) ( $starts['remaining'] ?? 0 );
		$limit     = (int) ( $starts['daily_limit'] ?? 0 );
		return array(
			'kind'    => $remaining <= 0 ? 'full' : ( $remaining <= 3 ? 'high' : 'percent' ),
			'text'    => sprintf(
				/* translators: 1: starts left, 2: daily limit */
				_n( '%1$s of %2$s sandbox start left today', '%1$s of %2$s sandbox starts left today', $limit, 'autonewshost' ),
				self::num( (float) $remaining ),
				self::num( (float) $limit )
			) . $balance,
			'percent' => $limit > 0 ? min( 100.0, max( 0.0, ( $limit - $remaining ) / $limit * 100 ) ) : null,
		);
	}

	/**
	 * Everything one row needs; also the answer of the status request.
	 *
	 * @param Connection  $c Connection.
	 * @param Status|null $s Last status.
	 * @return array<string,mixed>
	 */
	public static function row_data( Connection $c, ?Status $s ): array {
		$state = ! $c->enabled ? 'off' : ( $s ? $s->state : Status::UNCHECKED );
		$bits  = array();
		if ( $s && $c->enabled ) {
			foreach ( array( $s->account, $s->model ) as $bit ) {
				if ( null !== $bit && '' !== $bit ) {
					$bits[] = $bit;
				}
			}
			if ( null !== $s->latency_ms ) {
				/* translators: %d: milliseconds */
				$bits[] = sprintf( __( '%d ms', 'autonewshost' ), $s->latency_ms );
			}
			$library = Fal::id() === $c->driver ? ( StatusStore::meta( $c->id )['library'] ?? null ) : null;
			if ( null !== $library ) {
				$bits[] = $library ? __( 'characters and collections can be read', 'autonewshost' ) : __( 'characters and collections cannot be read: the key lacks the right "Assets"', 'autonewshost' );
			}
		}
		$is_openhands = OpenHands::id() === $c->driver;
		$starts       = $is_openhands ? OpenHands::starts_stored() : null;
		$credits      = $is_openhands ? OpenHands::credits_stored() : null;
		$blocked      = '';
		$code         = $c->enabled && ! Services::is_service( $c->driver ) ? Gate::check( $c, 0.0 ) : null;
		if ( null !== $code ) {
			$blocked = Gate::reason_text( $code, $c );
		}
		if ( $c->enabled && 'no_key' !== $code && ! Editor::has_check( $c->driver ) ) {
			if ( $s && null !== $s->called_at ) {
				/* translators: %s: date and time */
				$bits[] = sprintf( __( 'last search on %s', 'autonewshost' ), self::time( $s->called_at ) );
			} elseif ( Status::UNCHECKED === $state ) {
				/* translators: %s: name of a provider */
				$bits[] = sprintf( __( '%s offers no free check. The state appears after the first search.', 'autonewshost' ), Repository::drivers()[ $c->driver ]::label() );
			}
		}
		if ( '' === $blocked && null !== $starts && (int) $starts['remaining'] <= 0 ) {
			$blocked = __( 'No sandbox start left today. Running sessions stay usable.', 'autonewshost' );
		}
		$error = '';
		if ( $s && null !== $s->error && '' !== $s->error ) {
			$error = Secrets::mask( $s->error, $c ); // Defence in depth: stored text is already masked.
			if ( $s->error_at ) {
				$error .= ' (' . self::time( $s->error_at ) . ')';
			}
		}
		return array(
			'id'             => $c->id,
			'state'          => $state,
			'symbol'         => self::state_symbol( $state ),
			'label'          => self::state_text( $state ),
			'detail'         => implode( ' · ', $bits ),
			'standing'       => $is_openhands ? self::openhands_standing( $starts, $credits ) : self::standing( $c, $s ),
			'blocked'        => $blocked,
			'error'          => $error,
			'adopted'        => $c->limit_adopted ? __( 'Limit taken over from the update, please review.', 'autonewshost' ) : '',
			'starts'         => $is_openhands ? array_merge( self::openhands_starts_lines( $starts ), array( self::openhands_credits_line( $credits ) ) ) : array(),
			'starts_blocked' => null !== $starts && (int) $starts['remaining'] <= 0,
		);
	}

	/**
	 * Date and time for display.
	 *
	 * @param int $t Timestamp.
	 */
	private static function time( int $t ): string {
		return function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', $t ) : gmdate( 'Y-m-d H:i', $t ) . ' UTC';
	}

	// ---------------------------------------------------------------- saving (pure part).

	/**
	 * Applies a submitted form to a connection, see Editor::apply().
	 *
	 * @param Connection          $c    Connection.
	 * @param array<string,mixed> $post Unslashed form data.
	 */
	public static function apply_post( Connection $c, array $post ): Connection {
		return Editor::apply( $c, $post );
	}

	/**
	 * A new connection of a driver, see Editor::create().
	 *
	 * @param string $driver Driver id.
	 * @param string $label  Name; empty = the driver's name.
	 */
	public static function new_connection( string $driver, string $label = '' ): ?Connection {
		return Editor::create( $driver, $label );
	}

	// ---------------------------------------------------------------- actions.

	/**
	 * Stops without the right or a valid nonce.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html_x( 'You are not allowed to do this.', 'newsdesk', 'autonewshost' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Stores a one-time notice and returns to the page.
	 *
	 * @param bool   $ok   Success.
	 * @param string $text Message.
	 * @param string $tab  Connection to show.
	 */
	public static function back( bool $ok, string $text, string $tab = '' ): void {
		set_transient(
			self::NOTICE,
			array(
				'ok'   => $ok,
				'text' => Secrets::mask( $text ),
			),
			60
		);
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}

	/**
	 * Returns to a connection after its key has changed, with what the free check says about it.
	 *
	 * @param string $text What was done.
	 * @param string $id   Connection.
	 */
	public static function back_checked( string $text, string $id ): void {
		$c       = Repository::get( $id );
		$verdict = $c ? Verdict::run( $c ) : null;
		self::back( ! $verdict || $verdict['ok'], $verdict ? $text . ' ' . $verdict['text'] : $text, $id );
	}

	/**
	 * Posted connection id.
	 */
	private static function posted_id(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- called after guard().
		return isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
	}

	/**
	 * Saves one connection.
	 */
	public static function action_save(): void {
		self::guard( 'anh_nd_connection_save' );
		$c = Repository::get( self::posted_id() );
		if ( ! $c ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- guard() ran; apply_post() sanitizes every field.
		$post     = wp_unslash( $_POST );
		$saved    = self::apply_post( $c, $post );
		$problems = Editor::problems( $c, $saved, $post );
		$conflict = Services::conflict( $saved );
		if ( null !== $conflict ) { // Everything else is saved, so that no key has to be entered again.
			$saved      = $saved->with_newsrooms( $c->newsrooms );
			$problems[] = $conflict;
		}
		Repository::save( $saved );
		StatusStore::forget( $saved->id );
		if ( $problems ) {
			self::back( false, implode( ' ', $problems ), $saved->id );
		}
		self::back_checked( __( 'Saved.', 'autonewshost' ), $saved->id );
	}

	/**
	 * Adds a connection.
	 */
	public static function action_add(): void {
		self::guard( 'anh_nd_connection_add' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() ran.
		$driver = isset( $_POST['driver'] ) ? sanitize_key( wp_unslash( $_POST['driver'] ) ) : '';
		$label  = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		// phpcs:enable
		$c = self::new_connection( $driver, $label );
		if ( ! $c ) {
			self::back( false, __( 'Unknown kind of connection.', 'autonewshost' ) );
		}
		if ( Services::taken( $driver ) ) {
			self::back( false, __( 'There is already a connection of this kind.', 'autonewshost' ) );
		}
		if ( null !== Services::conflict( $c ) ) { // There is already one for all newsrooms.
			$same  = array_filter( Repository::all(), static fn( Connection $other ): bool => $other->driver === $driver );
			$saved = Repository::save( $c->with( array( 'label' => '' !== $label ? $label : $c->label . ' ' . ( count( $same ) + 1 ) ) )->with_newsrooms( array() ) );
			self::back( true, __( 'Connection added. Enter the key and choose the newsrooms it applies to.', 'autonewshost' ), $saved->id );
		}
		$saved = Repository::save( $c );
		self::back( true, __( 'Connection added. Enter the key and set a limit.', 'autonewshost' ), $saved->id );
	}

	/**
	 * Removes a connection.
	 */
	public static function action_delete(): void {
		self::guard( 'anh_nd_connection_delete' );
		Checks::forget( self::posted_id() );
		OpenHandsStart::forget( self::posted_id() );
		Repository::delete( self::posted_id() );
		self::back( true, __( 'Connection removed.', 'autonewshost' ) );
	}

	/**
	 * The box "stand in for texts", with a note where a provider stopped doing so by an update.
	 *
	 * @param Connection $c      AI connection.
	 * @param bool       $active Whether it is the one in use, which is asked anyway.
	 */
	private static function render_stand_in( Connection $c, bool $active ): void {
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Stand-in for texts', 'autonewshost' ); ?></th>
			<td>
				<input type="hidden" name="fallback_shown" value="1">
				<label><input type="checkbox" name="fallback" value="1" <?php checked( StandIn::allows( $c ) ); ?>> <?php esc_html_e( 'Use as a stand-in for texts when the connection in use cannot answer', 'autonewshost' ); ?></label>
				<?php if ( ! $active && $c->enabled && OpenHands::id() === $c->driver && StandIn::undecided( $c ) ) : ?>
					<div class="notice notice-info inline"><p><?php esc_html_e( 'OpenHands no longer steps in for texts on its own: it could keep them waiting for a long time without anybody seeing why. If the connection in use fails, its error is shown instead. Tick the box and save to let OpenHands step in again.', 'autonewshost' ); ?></p></div>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Who writes the texts and who makes the videos, as things are set now.
	 */
	public static function who_does_what(): string {
		$ways = array();
		foreach ( Renderers::all() as $id => $renderer ) {
			if ( $renderer->available()->ok ) {
				$ways[] = self::way_name( (string) $id );
			}
		}
		$texts = array_map( static fn( Connection $c ): string => $c->label, AiTasks::connections() );
		return sprintf(
			/* translators: 1: names of AI connections, 2: names of ways to make a video. */
			__( 'Texts: %1$s. Videos: %2$s.', 'autonewshost' ),
			$texts ? implode( ', ', $texts ) : __( 'nobody', 'autonewshost' ),
			$ways ? implode( ', ', $ways ) : __( 'nobody', 'autonewshost' )
		);
	}

	/**
	 * Name of a way to make a video.
	 *
	 * @param string $id Renderer.
	 */
	private static function way_name( string $id ): string {
		$names = array(
			AvatarRenderer::ID  => __( 'Avatar service', 'autonewshost' ),
			'openhands'         => 'OpenHands',
			'local'             => __( 'This server', 'autonewshost' ),
			'sandbox-anthropic' => __( 'Anthropic sandbox (untested)', 'autonewshost' ),
			'sandbox-openai'    => __( 'OpenAI sandbox (untested)', 'autonewshost' ),
		);
		return (string) ( $names[ $id ] ?? $id );
	}

	/**
	 * The order of the ways to a video. A set up avatar service stays in front of them.
	 */
	private static function render_video_order(): void {
		$ways = array_diff( array_keys( Renderers::all() ), array( AvatarRenderer::ID ) );
		if ( count( $ways ) < 2 ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Order of the ways to a video', 'autonewshost' ); ?></h2>
		<p><?php echo esc_html( self::who_does_what() ); ?></p>
		<p class="description"><?php esc_html_e( 'The first way that is set up makes the video, the next one takes over if it fails. A set up avatar service always comes first. Putting a paid way first makes it cost money for every video.', 'autonewshost' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="anh_nd_video_order">
			<?php wp_nonce_field( 'anh_nd_video_order' ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( array_values( $ways ) as $at => $id ) : ?>
					<tr>
						<th scope="row"><label for="anh-way-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( self::way_name( $id ) ); ?></label></th>
						<td><input type="number" min="1" step="1" class="small-text" id="anh-way-<?php echo esc_attr( $id ); ?>" name="order[<?php echo esc_attr( $id ); ?>]" value="<?php echo esc_attr( (string) ( $at + 1 ) ); ?>">
					<?php $sandbox_state = self::way_state( $id ); ?>
					<?php if ( '' !== $sandbox_state ) : ?>
						<p class="description"><?php echo esc_html( $sandbox_state ); ?></p>
					<?php endif; ?>
				</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button( __( 'Save the order', 'autonewshost' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * What a way says about itself: the prepared sandboxes show their state here as well.
	 *
	 * @param string $id Id of the way.
	 */
	private static function way_state( string $id ): string {
		$prefix = SandboxLimits::CALL . '-';
		if ( ! str_starts_with( $id, $prefix ) ) {
			return '';
		}
		$driver = PrepForm::drivers()[ substr( $id, strlen( $prefix ) ) ] ?? null;
		return $driver ? Prepare::view( $driver )['text'] : '';
	}

	/**
	 * Saves the order of the ways to a video.
	 */
	public static function action_video_order(): void {
		self::guard( 'anh_nd_video_order' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() ran.
		$posted = isset( $_POST['order'] ) && is_array( $_POST['order'] ) ? array_map( 'absint', wp_unslash( $_POST['order'] ) ) : array();
		asort( $posted );
		$order = array_values( array_intersect( array_map( 'strval', array_keys( $posted ) ), array_keys( Renderers::all() ) ) );
		if ( $order ) {
			update_option( Renderers::ORDER_OPTION, $order, false );
		}
		self::back( true, __( 'Order saved.', 'autonewshost' ) );
	}

	/**
	 * Makes an AI connection the one in use.
	 */
	public static function action_activate(): void {
		self::guard( 'anh_nd_connection_activate' );
		$id = self::posted_id();
		$c  = Repository::get( $id );
		if ( ! $c || ! isset( Registry::providers()[ $c->driver ] ) ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
		}
		if ( Services::only_writes( $c ) ) {
			self::back( false, __( 'This connection only writes for single newsrooms. Let it apply to all newsrooms first.', 'autonewshost' ), $id );
		}
		Registry::set_active( $id );
		self::back( true, __( 'This connection is now in use.', 'autonewshost' ) . ' ' . self::who_does_what(), $id );
	}

	/**
	 * Saves the currency and its rate.
	 */
	public static function action_currency(): void {
		self::guard( 'anh_nd_connection_currency' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() ran.
		$code = isset( $_POST['currency'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['currency'] ) ) ) : '';
		$rate = isset( $_POST['rate'] ) ? (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['rate'] ) ) ) : 0.0;
		// phpcs:enable
		if ( ! in_array( $code, Currency::supported(), true ) ) {
			self::back( false, __( 'Unknown currency.', 'autonewshost' ) );
		}
		update_option( Currency::CODE_OPTION, $code, false );
		Currency::set_rate( $code, $rate );
		self::back( true, __( 'Currency saved.', 'autonewshost' ) );
	}

	/**
	 * Reads the posted limits of the counter research: per story and day the number of searches and
	 * the amount, and the amount of the whole website per day. Empty or 0 means no limit, as before.
	 *
	 * @param array<string,mixed> $post Posted and cleaned fields.
	 * @return array{ok:bool,error:string,searches:int,cost:string,daily:string}
	 */
	public static function evidence_limits_input( array $post ): array {
		$searches = isset( $post['evidence_searches'] ) ? (int) $post['evidence_searches'] : 0;
		$amounts  = array();
		foreach ( array(
			'cost'  => 'evidence_cost',
			'daily' => 'evidence_daily_cost',
		) as $key => $name ) {
			$amount = str_replace( ',', '.', trim( (string) ( $post[ $name ] ?? '' ) ) );
			if ( '' !== $amount && ( ! is_numeric( $amount ) || (float) $amount < 0 || (float) $amount > 1000 ) ) {
				return array(
					'ok'       => false,
					'error'    => __( 'Each amount must be a number from 0 to 1000. Nothing was saved.', 'autonewshost' ),
					'searches' => 0,
					'cost'     => '',
					'daily'    => '',
				);
			}
			// One way of saying "no limit", so the fields read the same after saving.
			$amounts[ $key ] = '' === $amount || 0.0 === (float) $amount ? '' : $amount;
		}
		return array(
			'ok'       => true,
			'error'    => '',
			'searches' => max( 0, min( 500, $searches ) ),
			'cost'     => $amounts['cost'],
			'daily'    => $amounts['daily'],
		);
	}

	/**
	 * Saves the limits of the counter research.
	 */
	public static function action_evidence_limits(): void {
		self::guard( 'anh_nd_connection_evidence_limits' );
		$posted = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() ran.
		foreach ( array( 'evidence_searches', 'evidence_cost', 'evidence_daily_cost' ) as $name ) {
			if ( isset( $_POST[ $name ] ) ) {
				$posted[ $name ] = sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
			}
		}
		// phpcs:enable
		$input = self::evidence_limits_input( $posted );
		if ( ! $input['ok'] ) {
			self::back( false, $input['error'] );
		}
		Budget::set_evidence_limit( $input['searches'], $input['cost'] );
		Budget::set_evidence_daily_limit( $input['daily'] );
		self::back( true, __( 'Limits of the counter research saved.', 'autonewshost' ) );
	}

	/**
	 * Address of the field of one limit of the counter research, empty for a limit of the newsroom.
	 *
	 * @param string $reason Reason of a counter research (a Budget::BLOCK_* code).
	 */
	public static function limit_url( string $reason ): string {
		$field = ResearchLimits::field( $reason );
		return '' === $field ? '' : Backend::url( Backend::CONNECTIONS, 'connectors', array(), $field );
	}

	/**
	 * "Check key and rights" for Anthropic: read-only calls, result stored with its time.
	 */
	public static function action_check_rights(): void {
		self::guard( 'anh_nd_connection_check_rights' );
		$c = Repository::get( self::posted_id() );
		if ( ! $c || ! self::has_rights_check( $c->driver ) ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
		}
		$class    = Verdict::PROVIDERS[ $c->driver ] ?? OpenAICompatible::class;
		$provider = new $class( $c );
		$result   = $provider->inspect();
		if ( OpenAICompatible::id() !== $c->driver ) { // An own server has neither credit nor kinds of keys.
			$result['verdict'] = $provider->verify();
			Verdict::keep( $c, $result['verdict'] );
		}
		Checks::put( $c->id, 'rights', $result );
		self::back( true, __( 'Key and rights checked.', 'autonewshost' ), $c->id );
	}

	/**
	 * "Test with OpenAI" (costs a few tokens): one small call that imports the allowed tools.
	 */
	public static function action_check_mcp_openai(): void {
		self::guard( 'anh_nd_connection_check_mcp_openai' );
		$c = Repository::get( self::posted_id() );
		if ( ! $c || OpenAI::id() !== $c->driver ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
			return;
		}
		$result = ( new OpenAI( $c ) )->probe();
		Checks::put( $c->id, OpenAI::MCP_KIND, $result );
		self::back( 'ok' === $result['status'], __( 'Connector tested with OpenAI.', 'autonewshost' ), $c->id );
	}

	/**
	 * "Test search" (costs one search): the only way to see whether a key of Yep works.
	 */
	public static function action_test_search(): void {
		self::guard( 'anh_nd_connection_test_search' );
		$c = Repository::get( self::posted_id() );
		if ( ! $c || Yep::id() !== $c->driver ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
			return;
		}
		try {
			Providers::test_search( $c );
		} catch ( \Throwable $e ) {
			/* translators: %s: reason */
			self::back( false, sprintf( __( 'Test search: %s', 'autonewshost' ), Secrets::mask( $e->getMessage(), $c ) ), $c->id );
			return;
		}
		Editor::check( $c, true ); // Free: takes over the balance from the answer.
		self::back( true, __( 'Test search: OK. Yep accepts the key.', 'autonewshost' ), $c->id );
	}

	/**
	 * Result of the last search and the button "Test search".
	 *
	 * @param Connection          $c   Connection of Yep.
	 * @param array<string,mixed> $row Result of row_data().
	 */
	private static function render_test_search( Connection $c, array $row ): void {
		?>
		<h4><?php esc_html_e( 'Test search', 'autonewshost' ); ?></h4>
		<p data-fc-conn="<?php echo esc_attr( $c->id ); ?>">
			<span class="fc-state fc-state-<?php echo esc_attr( $row['state'] ); ?>" data-fc="state"><span aria-hidden="true"><?php echo esc_html( $row['symbol'] ); ?></span> <?php echo esc_html( $row['label'] ); ?></span>
			<span data-fc="detail"><?php echo esc_html( $row['detail'] ); ?></span>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline" data-fc-once>
			<input type="hidden" name="action" value="anh_nd_connection_test_search">
			<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
			<?php wp_nonce_field( 'anh_nd_connection_test_search' ); ?>
			<?php
			/* translators: %s: price, e.g. 0.004 USD */
			submit_button( sprintf( __( 'Test search (%s)', 'autonewshost' ), self::num( Yep::PRICE, 3 ) . "\u{a0}USD" ), 'secondary', 'submit', false );
			?>
		</form>
		<p class="description"><?php esc_html_e( 'Makes one paid search with the saved key. It counts against the limit of this connection. "Check" never starts a search.', 'autonewshost' ); ?></p>
		<?php
	}

	/**
	 * "Check connectors" for a provider tab: reads which services hang on it as MCP connectors.
	 */
	public static function action_check_connectors(): void {
		self::guard( 'anh_nd_connection_check_connectors' );
		$c = Repository::get( self::posted_id() );
		if ( ! $c ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
		}
		try {
			if ( OpenHands::id() !== $c->driver && is_subclass_of( (string) ( Repository::drivers()[ $c->driver ] ?? '' ), \Autonewshost\Newsdesk\AI\ToolCapable::class ) ) {
				$result = Connectors::inspect_tools( $c );
			} elseif ( OpenHands::id() === $c->driver ) {
				$result = ( new OpenHands( $c ) )->connectors();
			} else {
				$result = array(
					'checked' => time(),
					'mode'    => 'unsupported',
					'servers' => array(),
				);
			}
		} catch ( \Throwable $e ) {
			self::back( false, $e->getMessage(), $c->id );
			return;
		}
		Checks::put( $c->id, Connectors::KIND, $result );
		self::back( true, __( 'Connectors checked.', 'autonewshost' ), $c->id );
	}

	/**
	 * Buttons of a display instance: send now, retry failed entries, queue all posts.
	 */
	public static function action_mirror(): void {
		self::guard( 'anh_nd_connection_mirror' );
		$c = Repository::get( self::posted_id() );
		if ( ! $c || ! in_array( $c->driver, array( Display::id(), Puller::id() ), true ) ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() ran.
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( Puller::id() === $c->driver ) {
			try {
				$result = Puller::pull( $c, new WpStore() );
				/* translators: %d: number of posts */
				self::back( true, sprintf( __( 'Fetched: %d posts.', 'autonewshost' ), $result['posts'] ), $c->id );
			} catch ( \Throwable $e ) {
				self::back( false, $e->getMessage(), $c->id );
			}
		}
		if ( 'newkey' === $do ) {
			set_transient( 'anh_nd_pickup_key_' . get_current_user_id(), Vault::protect( Pickup::create_key( $c ) ), 300 );
			self::back( true, __( 'A new pickup key was created. It is shown once below; the old key no longer works.', 'autonewshost' ), $c->id );
		}
		if ( 'reconcile' === $do ) {
			try {
				$r = Reconcile::run( $c );
				/* translators: 1: missing, 2: changed, 3: to trash, 4: cleaned up */
				self::back( true, sprintf( __( 'Compared. Missing there: %1$d, different: %2$d, to trash: %3$d, cleaned up: %4$d. Repairs are queued.', 'autonewshost' ), $r['missing'], $r['changed'], $r['trash'], $r['pruned'] ), $c->id );
			} catch ( \Throwable $e ) {
				self::back( false, ( new \Autonewshost\Newsdesk\Mirror\Client( $c ) )->mask( $e->getMessage() ), $c->id );
			}
		}
		if ( 'retry' === $do ) {
			/* translators: %d: number of entries */
			self::back( true, sprintf( __( '%d entries are tried again.', 'autonewshost' ), Queue::retry( $c->id ) ), $c->id );
		}
		if ( 'all' === $do ) {
			/* translators: %d: number of posts */
			self::back( true, sprintf( __( '%d posts are queued for transfer.', 'autonewshost' ), Queue::enqueue_all( $c->id ) ), $c->id );
		}
		$result = Queue::run();
		/* translators: 1: sent, 2: failed */
		self::back( 0 === $result['failed'], sprintf( __( 'Sent: %1$d, failed: %2$d.', 'autonewshost' ), $result['done'], $result['failed'] ), $c->id );
	}

	/**
	 * Text lines for the state of a display instance.
	 *
	 * @param array<string,mixed> $s Result of Queue::summary().
	 * @return array<int,array{0:string,1:string}> [kind ok|warn|bad|info, text].
	 */
	public static function mirror_lines( array $s ): array {
		$lines = array();
		if ( $s['degraded'] ) {
			/* translators: %d: failures in a row */
			$lines[] = array( 'bad', sprintf( __( 'Error: the last %d transfers in a row failed.', 'autonewshost' ), (int) $s['fails'] ) );
		} elseif ( $s['warning'] ) {
			$lines[] = array( 'warn', __( 'Warning: a transfer failed; it is tried again automatically.', 'autonewshost' ) );
		}
		if ( '' !== (string) $s['last_error'] && $s['warning'] ) {
			$lines[] = array( 'info', (string) $s['last_error'] );
		}
		/* translators: 1: queued, 2: waiting for retry */
		$lines[] = array( 'info', sprintf( __( 'In the queue: %1$d. Stopped after too many tries: %2$d.', 'autonewshost' ), (int) $s['queued'], (int) $s['failed'] ) );
		if ( $s['last_ok'] > 0 ) {
			/* translators: %s: date and time */
			$lines[] = array( 'ok', sprintf( __( 'Last successful transfer: %s.', 'autonewshost' ), self::time( (int) $s['last_ok'] ) ) );
		}
		return $lines;
	}

	/**
	 * Queue state and buttons of a display instance.
	 *
	 * @param Connection $c Connection.
	 */
	private static function render_mirror( Connection $c ): void {
		if ( Puller::id() === $c->driver ) {
			self::render_pull( $c );
			return;
		}
		$pull = 'pull' === $c->get( 'transfer', 'push' );
		$last = Reconcile::last( $c->id );
		$key  = Vault::reveal( (string) get_transient( 'anh_nd_pickup_key_' . get_current_user_id() ) );
		if ( '' !== $key ) {
			delete_transient( 'anh_nd_pickup_key_' . get_current_user_id() );
		}
		?>
		<h4><?php esc_html_e( 'Transfer', 'autonewshost' ); ?></h4>
		<ul class="fc-rights">
			<?php foreach ( self::mirror_lines( Queue::summary( $c->id ) ) as $line ) : ?>
				<li class="fc-rights-<?php echo esc_attr( $line[0] ); ?>"><?php echo esc_html( ( 'ok' === $line[0] ? '✓ ' : ( 'bad' === $line[0] ? '✗ ' : ( 'warn' === $line[0] ? '⚠ ' : '' ) ) ) . $line[1] ); ?></li>
			<?php endforeach; ?>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
			<input type="hidden" name="action" value="anh_nd_connection_mirror">
			<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
			<?php wp_nonce_field( 'anh_nd_connection_mirror' ); ?>
			<?php if ( $pull ) : ?>
				<button type="submit" name="do" value="newkey" class="button"><?php echo esc_html( '' === $c->get( 'pickup_hash' ) ? __( 'Create pickup key', 'autonewshost' ) : __( 'Create a new pickup key', 'autonewshost' ) ); ?></button>
			<?php else : ?>
				<button type="submit" name="do" value="run" class="button"><?php esc_html_e( 'Send now', 'autonewshost' ); ?></button>
				<button type="submit" name="do" value="retry" class="button"><?php esc_html_e( 'Retry', 'autonewshost' ); ?></button>
				<button type="submit" name="do" value="all" class="button"><?php esc_html_e( 'Queue all posts', 'autonewshost' ); ?></button>
				<button type="submit" name="do" value="reconcile" class="button"><?php esc_html_e( 'Compare now', 'autonewshost' ); ?></button>
			<?php endif; ?>
		</form>
		<?php if ( '' !== $key ) : ?>
			<p><strong><?php esc_html_e( 'Pickup key (shown once, enter it on the display instance):', 'autonewshost' ); ?></strong> <code><?php echo esc_html( $key ); ?></code></p>
		<?php endif; ?>
		<?php if ( ! $pull && ! empty( $last['at'] ) ) : ?>
			<p class="description">
				<?php
				$r = (array) ( $last['result'] ?? array() );
				/* translators: 1: date and time, 2: missing, 3: different, 4: cleaned up */
				printf( esc_html__( 'Last comparison: %1$s. Missing there: %2$d, different: %3$d, cleaned up: %4$d.', 'autonewshost' ), esc_html( self::time( (int) $last['at'] ) ), (int) ( $r['missing'] ?? 0 ), (int) ( $r['changed'] ?? 0 ), (int) ( $r['pruned'] ?? 0 ) );
				?>
			</p>
		<?php endif; ?>
		<?php if ( ! $pull && ! empty( $last['error'] ) ) : ?>
			<p class="fc-rights-bad">✗ <?php echo esc_html( (string) $last['error'] ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Changes are sent about a minute after they are made. Deleting a post here moves it to the trash on the display instance. What is changed on the display instance is overwritten.', 'autonewshost' ); ?></p>
		<?php
	}

	/**
	 * State and button of a connection that pulls from the executor.
	 *
	 * @param Connection $c Connection.
	 */
	private static function render_pull( Connection $c ): void {
		$all   = (array) get_option( Puller::STATE, array() );
		$state = (array) ( $all[ $c->id ] ?? array() );
		?>
		<h4><?php esc_html_e( 'Transfer', 'autonewshost' ); ?></h4>
		<ul class="fc-rights">
			<?php if ( ! empty( $state['last_ok'] ) ) : ?>
				<?php /* translators: %s: date and time */ ?>
				<li class="fc-rights-ok">✓ <?php echo esc_html( sprintf( __( 'Last successful pull: %s.', 'autonewshost' ), self::time( (int) $state['last_ok'] ) ) ); ?></li>
			<?php endif; ?>
			<?php if ( ! empty( $state['error'] ) ) : ?>
				<li class="fc-rights-bad">✗ <?php echo esc_html( (string) $state['error'] ); ?></li>
			<?php endif; ?>
			<li><?php esc_html_e( 'Posts are fetched every 15 minutes. What is changed here is overwritten by the executor.', 'autonewshost' ); ?></li>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
			<input type="hidden" name="action" value="anh_nd_connection_mirror">
			<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
			<?php wp_nonce_field( 'anh_nd_connection_mirror' ); ?>
			<button type="submit" name="do" value="pull" class="button"><?php esc_html_e( 'Fetch now', 'autonewshost' ); ?></button>
		</form>
		<?php
	}

	/**
	 * "Initialize" for OpenHands: sandbox plus the conversation "Check". An existing set is only
	 * replaced after the confirmation checkbox of "Rebuild" was ticked.
	 */
	public static function action_openhands_init(): void {
		self::guard( 'anh_nd_connection_openhands_init' );
		$id      = self::posted_id();
		$rebuild = '' !== (string) get_option( OpenHands::OPT_CONVERSATION, '' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() ran.
		if ( $rebuild && empty( $_POST['confirm'] ) ) {
			self::back( false, __( 'Nothing rebuilt: please confirm the new sandbox and base session first.', 'autonewshost' ), $id );
		}
		$c = Repository::get( $id );
		if ( ! $c || OpenHands::id() !== $c->driver ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
		}
		if ( ! $rebuild ) {
			OpenHandsStart::begin( $c );
			$view = OpenHandsStart::run();
			self::back( '' === $view['text'], '' === $view['text'] ? __( 'OpenHands is ready.', 'autonewshost' ) : $view['text'], $id );
		}
		try {
			$result = OpenHandsStart::rebuild( $c );
			/* translators: 1: sandbox id, 2: conversation id */
			self::back( true, sprintf( __( 'Created sandbox %1$s and anchor conversation %2$s.', 'autonewshost' ), $result['sandbox_id'], $result['conversation_id'] ), $id );
		} catch ( AiException $e ) {
			self::back( false, $e->getMessage(), $id );
		}
	}

	/**
	 * Deletes the conversation and the working folder of one finished job, on click only.
	 * The three fixed conversations are never touched here.
	 */
	public static function action_openhands_drop(): void {
		self::guard( 'anh_nd_connection_openhands_drop' );
		$id = self::posted_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() ran.
		$job = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( (string) $_POST['job'] ) ) : '';
		$c   = Repository::get( $id );
		if ( ! $c || OpenHands::id() !== $c->driver ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
		}
		if ( '' === $job || ! Jobs::drop( $job ) ) {
			self::back( false, __( 'Nothing deleted: the job is unknown or its conversation and folder are not reachable right now.', 'autonewshost' ), $id );
		}
		self::back( true, __( 'Conversation and working folder of the job are gone.', 'autonewshost' ), $id );
	}

	/**
	 * Next step of the first start of OpenHands, asked for by the page until it is done. With
	 * `begin` a click on "Initialize" or "Try again" plans it first.
	 */
	public static function ajax_openhands_start(): void {
		check_ajax_referer( 'anh_nd_openhands_start', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( ! empty( $_POST['begin'] ) ) {
			$c = Repository::get( self::posted_id() );
			if ( ! $c || OpenHands::id() !== $c->driver ) {
				wp_send_json_error( null, 404 );
			}
			OpenHandsStart::begin( $c );
		}
		$view         = OpenHandsStart::advance();
		$view['text'] = Secrets::mask( $view['text'] );
		wp_send_json_success( $view );
	}

	/**
	 * "Resume": wakes a paused sandbox. Only this click resumes; the page itself never does.
	 */
	public static function action_openhands_resume(): void {
		self::guard( 'anh_nd_connection_openhands_resume' );
		$id = self::posted_id();
		$c  = Repository::get( $id );
		if ( ! $c || OpenHands::id() !== $c->driver ) {
			self::back( false, __( 'Connection not found.', 'autonewshost' ) );
		}
		try {
			$result = ( new OpenHands( $c ) )->resume();
			/* translators: %s: sandbox id */
			self::back( true, sprintf( __( 'Sandbox %s is waking up. "Check key and rights" shows the new state.', 'autonewshost' ), $result['sandbox_id'] ), $c->id );
		} catch ( AiException $e ) {
			self::back( false, $e->getMessage(), $c->id );
		}
	}

	/**
	 * Answers the status request of the page: one connection per request, free check, 8 s at most.
	 */
	public static function ajax_status(): void {
		check_ajax_referer( 'anh_nd_connection_status', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$c  = Repository::get( $id );
		if ( ! $c ) {
			wp_send_json_error( null, 404 );
		}
		$force = ! empty( $_POST['force'] );
		// While OpenHands is being prepared, the check would only say that there is no session yet.
		$waits   = OpenHands::id() === $c->driver && OpenHandsStart::view()['running'];
		$status  = $waits ? StatusStore::get( $c->id ) : Editor::check( $c, $force );
		$verdict = Verdict::of( $c );
		if ( $force && $verdict && ! $verdict['ok'] ) {
			$verdict = Verdict::run( $c );
		}
		wp_send_json_success( self::row_data( $c, $status ) + array( 'verdict' => $verdict ) );
	}

	// ---------------------------------------------------------------- output.

	/**
	 * Renders the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$notice = get_transient( self::NOTICE );
		delete_transient( self::NOTICE );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects a connection only.
		$id      = isset( $_GET['connection'] ) ? sanitize_key( wp_unslash( $_GET['connection'] ) ) : '';
		$types   = self::type_labels();
		$all     = Repository::all();
		$section = Backend::current()[1];
		?>
		<div class="fc-connections">
			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['ok'] ? 'success' : 'error' ); ?>"><p><?php echo esc_html( $notice['text'] ); ?></p></div>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Services that cost money only run once a limit is set. Checks here are free of charge. Keys are never shown again after saving.', 'autonewshost' ); ?></p>

			<?php if ( 'overview' === $section ) : ?>
				<?php self::render_overview( $all, $types ); ?>
				<?php self::render_services(); ?>
				<?php self::render_video_order(); ?>
			<?php elseif ( 'connectors' === $section ) : ?>
				<?php \Autonewshost\Newsdesk\Connectors\Admin::render(); ?>
				<?php self::render_evidence_limits(); ?>
			<?php elseif ( 'currency' === $section ) : ?>
				<?php self::render_currency(); ?>
			<?php else : ?>
				<?php self::render_group( $section, $types[ $section ], $all, $id ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	// ---------------------------------------------------------------- costs.

	/**
	 * Section "Usage and costs": own counters per connection in the unit of the
	 * provider, with the sums of 1, 7 and 30 days and the cost in USD.
	 */
	public static function render_costs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$groups = self::cost_rows(
			Repository::all(),
			array(
				1  => Usage::totals( 1 ),
				7  => Usage::totals( 7 ),
				30 => Usage::totals( 30 ),
			),
			Repository::drivers()
		);
		?>
		<div class="fc-connections">
			<p class="description"><?php esc_html_e( 'Own counter of the plugin per connection, in the unit of the provider, with the sum for the last 1, 7 and 30 days. Usage is shown in the unit of the provider; costs are shown in USD, with the site currency as an approximate extra.', 'autonewshost' ); ?></p>
			<?php if ( ! $groups['ai'] && ! $groups['other'] ) : ?>
				<p><?php esc_html_e( 'No connections yet.', 'autonewshost' ); ?></p>
			<?php else : ?>
				<?php
				self::render_cost_table( __( 'AI providers', 'autonewshost' ), $groups['ai'] );
				self::render_cost_table( __( 'Connectors', 'autonewshost' ), $groups['other'] );
				?>
			<?php endif; ?>
			<?php
			self::render_callers();
			self::render_jobs();
			?>
		</div>
		<?php
	}

	/**
	 * Calls of other plugins over the AI connections and jobs, per plugin.
	 */
	private static function render_callers(): void {
		$month = CallerUsage::totals( 30 );
		if ( ! $month ) {
			return;
		}
		$today = CallerUsage::totals( 1 );
		$week  = CallerUsage::totals( 7 );
		?>
		<h2><?php esc_html_e( 'Use by other plugins', 'autonewshost' ); ?></h2>
		<table class="widefat striped fc-costs">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Plugin', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Used today', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last 7 days', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last 30 days', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Cost 30 days (USD)', 'autonewshost' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $month as $caller => $row ) : ?>
					<tr>
						<td><?php echo esc_html( $caller ); ?></td>
						<td><?php echo esc_html( self::num( (float) ( $today[ $caller ]['calls'] ?? 0 ) ) ); ?></td>
						<td><?php echo esc_html( self::num( (float) ( $week[ $caller ]['calls'] ?? 0 ) ) ); ?></td>
						<td><?php echo esc_html( self::num( (float) $row['calls'] ) ); ?></td>
						<td><?php echo self::cost_money( (float) $row['usd'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * The newest jobs of other plugins.
	 */
	private static function render_jobs(): void {
		$jobs = Jobs::recent( 20 );
		if ( ! $jobs ) {
			return;
		}
		$states = array(
			Jobs::QUEUED    => __( 'queued', 'autonewshost' ),
			Jobs::RUNNING   => __( 'running', 'autonewshost' ),
			Jobs::DONE      => __( 'done', 'autonewshost' ),
			Jobs::FAILED    => _x( 'failed', 'newsdesk', 'autonewshost' ),
			Jobs::CANCELLED => __( 'cancelled', 'autonewshost' ),
		);
		?>
		<h2><?php esc_html_e( 'Jobs of other plugins', 'autonewshost' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Job', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Plugin', 'autonewshost' ); ?></th>
					<th scope="col"><?php echo esc_html_x( 'State', 'newsdesk', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Progress', 'autonewshost' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $jobs as $job ) : ?>
					<tr>
						<td><?php echo esc_html( $job['id'] . ' · ' . wp_date( 'j.n.Y H:i', (int) $job['created'] ) ); ?></td>
						<td><?php echo esc_html( (string) $job['caller'] ); ?></td>
						<td><?php echo esc_html( trim( ( $states[ $job['status'] ] ?? $job['status'] ) . ' ' . $job['error'] . $job['note'] ) ); ?></td>
						<td><?php echo esc_html( (int) ( $job['progress']['percent'] ?? 0 ) . ' %' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Groups the rows of the cost table by kind of service.
	 *
	 * @param Connection[]                      $connections Connections.
	 * @param array<int,array<string,array<string,mixed>>> $totals Sums per days, then per connection.
	 * @param array<string,class-string>        $drivers     Driver classes by id.
	 * @return array{ai:array<int,array<string,mixed>>,other:array<int,array<string,mixed>>}
	 */
	public static function cost_rows( array $connections, array $totals, array $drivers ): array {
		$groups = array(
			'ai'    => array(),
			'other' => array(),
		);
		foreach ( $connections as $c ) {
			$class = $drivers[ $c->driver ] ?? null;
			if ( ! $class || in_array( $class::type(), Services::TYPES, true ) ) {
				continue;
			}
			$row = self::cost_row(
				$c,
				(array) ( $totals[1][ $c->id ] ?? array() ),
				(array) ( $totals[7][ $c->id ] ?? array() ),
				(array) ( $totals[30][ $c->id ] ?? array() ),
				$class::type(),
				$class::label()
			);
			$groups[ 'ai' === $class::type() ? 'ai' : 'other' ][] = $row;
		}
		return $groups;
	}

	/**
	 * One row of the cost table.
	 *
	 * @param Connection          $c      Connection.
	 * @param array<string,mixed> $today  Counters of today.
	 * @param array<string,mixed> $week   Counters of the last 7 days.
	 * @param array<string,mixed> $month  Counters of the last 30 days.
	 * @param string              $type   Kind of service.
	 * @param string              $driver Driver label.
	 * @return array<string,mixed>
	 */
	public static function cost_row( Connection $c, array $today, array $week, array $month, string $type, string $driver ): array {
		$unit = $c->limit_unit();
		$get  = static fn( array $row ): float => (float) ( $row[ $unit ] ?? 0 );
		return array(
			'id'        => $c->id,
			'label'     => $c->label,
			'driver'    => $driver,
			'type'      => $type,
			'unit'      => $unit,
			'today'     => $get( $today ),
			'week'      => $get( $week ),
			'month'     => $get( $month ),
			'limit'     => $c->limit_value(),
			'usd_today' => (float) ( $today['usd'] ?? 0 ),
			'usd_week'  => (float) ( $week['usd'] ?? 0 ),
			'usd_month' => (float) ( $month['usd'] ?? 0 ),
			'enabled'   => $c->enabled,
		);
	}

	/**
	 * Table of one group; empty groups are left out.
	 *
	 * @param string                                $title Group title.
	 * @param array<int,array<string,mixed>>        $rows  Rows.
	 */
	private static function render_cost_table( string $title, array $rows ): void {
		if ( ! $rows ) {
			return;
		}
		?>
		<h2><?php echo esc_html( $title ); ?></h2>
		<table class="widefat striped fc-costs">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Connection', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Provider', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Unit', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Used today', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last 7 days', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last 30 days', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Limit', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Cost today (USD)', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Cost 7 days (USD)', 'autonewshost' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Cost 30 days (USD)', 'autonewshost' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $row['label'] ); ?><?php echo $row['enabled'] ? '' : ' <em>(' . esc_html__( 'inactive', 'autonewshost' ) . ')</em>'; ?></td>
						<td><?php echo esc_html( (string) $row['driver'] ); ?></td>
						<td><?php echo esc_html( self::unit_name( (string) $row['unit'] ) ); ?></td>
						<td><?php echo esc_html( self::cost_amount( (float) $row['today'], (string) $row['unit'] ) ); ?></td>
						<td><?php echo esc_html( self::cost_amount( (float) $row['week'], (string) $row['unit'] ) ); ?></td>
						<td><?php echo esc_html( self::cost_amount( (float) $row['month'], (string) $row['unit'] ) ); ?></td>
						<td class="<?php echo esc_attr( null === $row['limit'] ? 'fc-cost-none' : '' ); ?>"><?php echo null === $row['limit'] ? '—' : esc_html( self::cost_amount( (float) $row['limit'], (string) $row['unit'] ) ); ?></td>
						<td><?php echo self::cost_money( (float) $row['usd_today'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td>
						<td><?php echo self::cost_money( (float) $row['usd_week'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td>
						<td><?php echo self::cost_money( (float) $row['usd_month'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( in_array( null, array_column( $rows, 'limit' ), true ) ) : ?>
			<p class="description fc-costs-note"><?php esc_html_e( '— = no limit set. This row is an exception, e.g. a test connection.', 'autonewshost' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Amount in the unit of the provider: USD with its ISO code, everything else
	 * as a plain number.
	 *
	 * @param float  $value Amount.
	 * @param string $unit  calls|usd|credits|tokens.
	 */
	private static function cost_amount( float $value, string $unit ): string {
		return Quota::USD === $unit ? Currency::format_code( $value, 'USD' ) : self::num( $value );
	}

	/**
	 * Money column: USD first, the site currency only as an approximate extra.
	 *
	 * @param float $usd Amount in USD.
	 */
	private static function cost_money( float $usd ): string {
		$primary = esc_html( Currency::format_code( $usd, 'USD' ) );
		if ( 'USD' === Currency::code() ) {
			return $primary;
		}
		return $primary . ' <span class="fc-cost-converted">' . esc_html( Currency::format_usd( $usd ) ) . '</span>';
	}

	/**
	 * Name of a unit for the table.
	 *
	 * @param string $unit calls|usd|credits|tokens.
	 */
	private static function unit_name( string $unit ): string {
		return match ( $unit ) {
			Quota::CALLS   => __( 'Calls', 'autonewshost' ),
			Quota::CREDITS => __( 'Credits', 'autonewshost' ),
			Quota::TOKENS  => __( 'Tokens', 'autonewshost' ),
			default        => 'USD',
		};
	}

	/**
	 * Sections: overview, one per kind of service, connectors, currency.
	 *
	 * @return array<string,string> Key => title.
	 */
	public static function sections(): array {
		return array( 'overview' => __( 'Overview', 'autonewshost' ) ) + self::type_labels() + array(
			'connectors' => __( 'Connectors', 'autonewshost' ),
			'currency'   => __( 'Currency', 'autonewshost' ),
		);
	}

	/**
	 * Address of a connection, or of the overview.
	 *
	 * @param string $id Connection id.
	 */
	public static function url( string $id = '' ): string {
		$section = self::section_of_tab( $id, Repository::all() );
		return 'overview' === $section
			? Backend::url( Backend::CONNECTIONS )
			: Backend::url( Backend::CONNECTIONS, $section, array( 'connection' => $id ), 'fc-panel-' . $id );
	}

	/**
	 * Section a connection belongs to; the overview when the id names none.
	 *
	 * @param string       $tab Connection id from the address.
	 * @param Connection[] $all Connections.
	 */
	public static function section_of_tab( string $tab, array $all ): string {
		foreach ( $all as $c ) {
			if ( $c->id === $tab ) {
				$class = Repository::drivers()[ $c->driver ] ?? null;
				return $class ? $class::type() : 'overview';
			}
		}
		return 'overview';
	}

	/**
	 * Overview table, one row per connection.
	 *
	 * @param Connection[]        $all   Connections.
	 * @param array<string,string> $types Type labels.
	 */
	private static function render_overview( array $all, array $types ): void {
		$active = Registry::active_connection_id();
		if ( ! $all ) :
			?>
			<p><?php esc_html_e( 'No connection yet. Add one below.', 'autonewshost' ); ?></p>
			<?php
			return;
		endif;
		?>
		<table class="widefat striped fc-conn-table">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Connection', 'autonewshost' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'autonewshost' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Account, model, response time', 'autonewshost' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Balance or limit', 'autonewshost' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last error', 'autonewshost' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'autonewshost' ); ?></span></th>
			</tr></thead>
			<tbody>
			<?php
			foreach ( $all as $c ) :
				$class = Repository::drivers()[ $c->driver ] ?? null;
				$row   = self::row_data( $c, StatusStore::get( $c->id ) );
				?>
				<tr data-fc-conn="<?php echo esc_attr( $c->id ); ?>" data-fc-checked="<?php echo esc_attr( (string) ( StatusStore::get( $c->id )->checked_at ?? 0 ) ); ?>">
					<th scope="row">
						<a href="<?php echo esc_url( self::url( $c->id ) ); ?>"><?php echo esc_html( $c->label ); ?></a>
						<br><span class="description"><?php echo esc_html( ( $class ? $types[ $class::type() ] ?? $class::type() : $c->driver ) . ( $c->id === $active ? ' · ' . __( 'in use', 'autonewshost' ) : '' ) ); ?></span>
						<?php if ( Services::per_newsroom( $c->driver ) ) : ?>
							<br><span class="description"><?php echo esc_html( self::scope_text( $c ) ); ?></span>
						<?php endif; ?>
						<?php $linked = Connectors::summary( Checks::get( $c->id, Connectors::KIND ) ); ?>
						<?php if ( '' !== $linked ) : ?>
							<br><span class="description"><?php echo esc_html( sprintf( /* translators: %s: names of services */ __( 'Linked: %s', 'autonewshost' ), $linked ) ); ?></span>
						<?php endif; ?>
					</th>
					<td><span class="fc-state fc-state-<?php echo esc_attr( $row['state'] ); ?>" data-fc="state"><span aria-hidden="true"><?php echo esc_html( $row['symbol'] ); ?></span> <?php echo esc_html( $row['label'] ); ?></span></td>
					<td data-fc="detail"><?php echo esc_html( $row['detail'] ); ?></td>
					<td><?php self::standing_html( $row ); ?></td>
					<td data-fc="error"><?php echo esc_html( $row['error'] ); ?></td>
					<td><button type="button" class="button button-small fc-check" data-id="<?php echo esc_attr( $c->id ); ?>"><?php esc_html_e( 'Check', 'autonewshost' ); ?></button></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p><button type="button" class="button" id="fc-check-all"><?php esc_html_e( 'Check all', 'autonewshost' ); ?></button> <span id="fc-check-note" class="description" aria-live="polite"></span></p>
		<?php
	}

	/**
	 * Balance/limit cell: bar and text, plus why a connection is blocked.
	 *
	 * @param array<string,mixed> $row          Row data.
	 * @param bool                $with_adopted Show the "limit taken over" hint.
	 */
	private static function standing_html( array $row, bool $with_adopted = true ): void {
		$st = $row['standing'];
		?>
		<span data-fc="standing">
			<?php if ( null !== $st['percent'] ) : ?>
				<span class="fc-bar" role="img" aria-label="<?php echo esc_attr( $st['text'] ); ?>"><span class="fc-bar-fill fc-bar-<?php echo esc_attr( $st['kind'] ); ?>" style="width:<?php echo esc_attr( (string) $st['percent'] ); ?>%"></span></span><br>
			<?php endif; ?>
			<span class="fc-standing fc-standing-<?php echo esc_attr( $st['kind'] ); ?>"><?php echo esc_html( $st['text'] ); ?></span>
		</span>
		<span class="fc-blocked" data-fc="blocked"><?php echo '' !== $row['blocked'] ? '<br>' . esc_html( $row['blocked'] ) : ''; ?></span>
		<span class="fc-adopted" data-fc="adopted"><?php echo $with_adopted && '' !== $row['adopted'] ? '<br>' . esc_html( $row['adopted'] ) : ''; ?></span>
		<?php
	}

	/**
	 * One group (AI, images, search, page text): tabs plus the form to add a connection.
	 *
	 * @param string       $type  Type.
	 * @param string       $title Group title.
	 * @param Connection[] $all   All connections.
	 * @param string       $tab   Selected connection id.
	 */
	private static function render_group( string $type, string $title, array $all, string $tab ): void {
		$drivers = array_filter( Repository::drivers(), static fn( $driver_class ): bool => $driver_class::type() === $type );
		if ( ! $drivers ) {
			return;
		}
		$conns = array_values( array_filter( $all, static fn( Connection $c ): bool => isset( $drivers[ $c->driver ] ) ) );
		$ids   = array_map( static fn( Connection $c ): string => $c->id, $conns );
		$sel   = in_array( $tab, $ids, true ) ? $tab : ( $ids[0] ?? '' );
		if ( 'ai' === $type ) {
			$active = Registry::active_connection_id();
			$sel    = in_array( $tab, $ids, true ) || ! in_array( $active, $ids, true ) ? $sel : $active;
		}
		?>
		<?php if ( in_array( $type, array( 'search', 'fetch' ), true ) ) : ?>
			<div class="notice notice-info inline"><p><?php esc_html_e( 'With a connector set up in the section Connectors, nothing has to be entered here. These direct connections are only the replacement for when no connector can answer, and will be removed in a later release.', 'autonewshost' ); ?></p></div>
		<?php endif; ?>
		<?php
		if ( 'image' === $type ) {
			self::render_image_service();
		}
		?>
		<div class="fc-tabs-group" data-selected="<?php echo esc_attr( $sel ); ?>">
			<?php if ( $conns ) : ?>
				<ul class="fc-tablist" role="tablist" aria-label="<?php echo esc_attr( $title ); ?>">
					<?php
					foreach ( $conns as $c ) :
						$row = self::row_data( $c, StatusStore::get( $c->id ) );
						?>
						<li role="presentation">
							<a role="tab" href="<?php echo esc_url( self::url( $c->id ) ); ?>" id="fc-tab-<?php echo esc_attr( $c->id ); ?>" aria-controls="fc-panel-<?php echo esc_attr( $c->id ); ?>" data-id="<?php echo esc_attr( $c->id ); ?>" aria-selected="<?php echo esc_attr( $c->id === $sel ? 'true' : 'false' ); ?>">
								<?php if ( 'ai' === $type && Registry::active_connection_id() === $c->id ) : ?>
									<span class="fc-tab-active">✓ <?php esc_html_e( 'in use', 'autonewshost' ); ?></span>
								<?php endif; ?>
								<?php echo esc_html( $c->label ); ?>
								<span class="fc-state fc-state-<?php echo esc_attr( $row['state'] ); ?>" data-fc-tabstate="<?php echo esc_attr( $c->id ); ?>" title="<?php echo esc_attr( $row['error'] ); ?>"><span aria-hidden="true"><?php echo esc_html( $row['symbol'] ); ?></span> <?php echo esc_html( $row['label'] ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php foreach ( $conns as $c ) : ?>
					<?php self::render_panel( $c, $drivers[ $c->driver ], $c->id === $sel ); ?>
				<?php endforeach; ?>
			<?php else : ?>
				<p><?php esc_html_e( 'No connection of this kind yet.', 'autonewshost' ); ?></p>
			<?php endif; ?>

			<?php $addable = array_filter( $drivers, static fn( string $id ): bool => ! Services::taken( $id ), ARRAY_FILTER_USE_KEY ); ?>
			<?php if ( $addable ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-add">
				<input type="hidden" name="action" value="anh_nd_connection_add">
				<?php wp_nonce_field( 'anh_nd_connection_add' ); ?>
				<label for="fc-add-driver-<?php echo esc_attr( $type ); ?>"><?php esc_html_e( 'Add a connection', 'autonewshost' ); ?></label>
				<select id="fc-add-driver-<?php echo esc_attr( $type ); ?>" name="driver">
					<?php foreach ( $addable as $id => $class ) : ?>
						<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $class::label() ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="text" name="label" placeholder="<?php esc_attr_e( 'Name (optional)', 'autonewshost' ); ?>" aria-label="<?php esc_attr_e( 'Name (optional)', 'autonewshost' ); ?>">
				<?php submit_button( __( 'Add', 'autonewshost' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Which of the image services makes the images; exactly one.
	 */
	private static function render_image_service(): void {
		$choices = ImageService::choices();
		if ( ! $choices ) {
			return;
		}
		$chosen  = ImageService::chosen();
		$blocker = ImageService::blocker();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-add">
			<input type="hidden" name="action" value="anh_nd_connection_image">
			<?php wp_nonce_field( 'anh_nd_connection_image' ); ?>
			<label for="fc-image-service"><?php esc_html_e( 'Image service', 'autonewshost' ); ?></label>
			<select id="fc-image-service" name="id">
				<?php if ( ! $chosen ) : ?>
					<option value=""><?php esc_html_e( 'Please choose', 'autonewshost' ); ?></option>
				<?php endif; ?>
				<?php foreach ( $choices as $c ) : ?>
					<option value="<?php echo esc_attr( $c->id ); ?>" <?php selected( $chosen && $chosen->id === $c->id ); ?>><?php echo esc_html( $c->label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Use', 'autonewshost' ), 'secondary', 'submit', false ); ?>
			<p class="description"><?php esc_html_e( 'Only this service gets orders for AI images. If it cannot deliver, the post appears without an AI image; the plugin does not switch to another service.', 'autonewshost' ); ?></p>
			<?php if ( null !== $blocker ) : ?>
				<p class="description"><?php echo esc_html( $blocker ); ?></p>
			<?php endif; ?>
		</form>
		<?php
	}

	/**
	 * Stores the chosen image service.
	 */
	public static function action_image(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'autonewshost' ) );
		}
		check_admin_referer( 'anh_nd_connection_image' );
		$ok = ImageService::choose( isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '' );
		wp_safe_redirect( add_query_arg( 'anh_nd_image_service', (int) $ok, wp_get_referer() ?: admin_url() ) );
		exit;
	}

	/**
	 * Which newsrooms a connection applies to, as text.
	 *
	 * @param Connection $c Connection.
	 */
	private static function scope_text( Connection $c ): string {
		$names = array_column( array_intersect_key( NewsroomGuard::newsrooms(), array_flip( $c->newsrooms ?? array() ) ), 'name' );
		if ( Services::can_write( $c->driver ) ) {
			if ( null !== $c->newsrooms ) {
				/* translators: %s: names of newsrooms. */
				return $names ? sprintf( __( 'Only writes, for: %s', 'autonewshost' ), implode( ', ', $names ) ) : __( 'Applies to no newsroom, not in use', 'autonewshost' );
			}
			$own = array_filter( NewsroomGuard::newsrooms(), static fn( int $id ): bool => null !== Registry::writer( $id ), ARRAY_FILTER_USE_KEY );
			/* translators: %s: names of newsrooms. */
			return $own ? sprintf( __( 'Checks for all newsrooms, writes for all except %s', 'autonewshost' ), implode( ', ', array_column( $own, 'name' ) ) ) : __( 'Checks and writes for all newsrooms', 'autonewshost' );
		}
		if ( null === $c->newsrooms ) {
			$own = array_filter( NewsroomGuard::newsrooms(), static fn( int $id ): bool => Services::for_newsroom( $c->driver, $id )?->id !== $c->id, ARRAY_FILTER_USE_KEY );
			/* translators: %s: names of newsrooms. */
			$text = $own ? sprintf( __( 'all newsrooms except %s', 'autonewshost' ), implode( ', ', array_column( $own, 'name' ) ) ) : __( 'all newsrooms', 'autonewshost' );
		} else {
			$text = $names ? implode( ', ', $names ) : __( 'no newsroom, not in use', 'autonewshost' );
		}
		/* translators: %s: names of newsrooms, or "all newsrooms". */
		return sprintf( __( 'Applies to: %s', 'autonewshost' ), $text );
	}

	/**
	 * Row "Applies to" of the form. A newsroom that has another connection cannot be chosen.
	 *
	 * @param Connection $c Connection.
	 */
	private static function render_scope( Connection $c ): void {
		$ai     = Services::can_write( $c->driver );
		$in_use = $ai && Registry::active_connection_id() === $c->id;
		$shared = $ai ? null : Services::find( $c->driver ); // There can be several AI connections for all.
		$shared = $shared && $shared->id !== $c->id ? $shared->label : '';
		$others = array();
		foreach ( Repository::all() as $other ) {
			if ( $other->id !== $c->id && ( $ai ? Services::only_writes( $other ) : $other->driver === $c->driver ) ) {
				$others += array_fill_keys( $other->newsrooms ?? array(), $other->label );
			}
		}
		/* translators: %s: name of a connection. */
		$taken = __( 'has "%s"', 'autonewshost' );
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Applies to', 'autonewshost' ); ?></th>
			<td>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Applies to', 'autonewshost' ); ?></legend>
					<label><input type="radio" name="scope" value="all" <?php checked( null === $c->newsrooms ); ?> <?php disabled( '' !== $shared ); ?>> <?php echo $ai ? esc_html__( 'All newsrooms: checking, and writing for those without a connection of their own', 'autonewshost' ) : esc_html__( 'All newsrooms without a connection of their own', 'autonewshost' ); ?>
						<?php echo '' !== $shared ? '<span class="description">(' . esc_html( sprintf( $taken, $shared ) ) . ')</span>' : ''; ?></label><br>
					<label><input type="radio" name="scope" value="some" <?php checked( null !== $c->newsrooms ); ?> <?php disabled( $in_use ); ?>> <?php echo $ai ? esc_html__( 'Only for writing, for these newsrooms:', 'autonewshost' ) : esc_html__( 'Only these newsrooms:', 'autonewshost' ); ?></label>
					<ul style="margin:.5em 0 0 1.8em">
						<?php foreach ( NewsroomGuard::newsrooms() as $id => $room ) : ?>
							<li><label><input type="checkbox" name="newsrooms[]" value="<?php echo esc_attr( (string) $id ); ?>" <?php checked( in_array( $id, $c->newsrooms ?? array(), true ) ); ?> <?php disabled( $in_use || isset( $others[ $id ] ) ); ?>> <?php echo esc_html( $room['name'] ); ?>
								<?php echo isset( $others[ $id ] ) ? '<span class="description">(' . esc_html( sprintf( $taken, $others[ $id ] ) ) . ')</span>' : ''; ?></label></li>
						<?php endforeach; ?>
					</ul>
				</fieldset>
				<?php if ( $in_use ) : ?>
					<p class="description"><?php esc_html_e( 'This connection is in use for checking, so it cannot be for single newsrooms. Put another connection in use first.', 'autonewshost' ); ?></p>
				<?php endif; ?>
				<p class="description">
					<?php
					echo $ai
						? esc_html__( 'A connection for single newsrooms writes the spoken texts and the drafts of the writing help. It is never used to check, group, translate or sort stories; that always happens for all newsrooms together. If it is switched off, fails or reaches its limit, the episodes of these newsrooms wait. Nothing is written through another connection.', 'autonewshost' )
						: esc_html__( 'If the connection of a newsroom is switched off or fails, nothing is sent through another one.', 'autonewshost' );
					?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Token use of a connection per model, with the average per call (measured, not estimated).
	 *
	 * @param Connection $c Connection.
	 */
	private static function tokens_html( Connection $c ): void {
		$rows = TokenLog::for_connection( $c->id );
		if ( ! $rows ) {
			return;
		}
		?>
		<table class="widefat striped fc-tokens" style="max-width:48em">
			<caption class="screen-reader-text"><?php esc_html_e( 'Token use per model', 'autonewshost' ); ?></caption>
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Model', 'autonewshost' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Calls', 'autonewshost' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Input tokens', 'autonewshost' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Output tokens', 'autonewshost' ); ?></th>
				<th scope="col"><?php esc_html_e( 'of which thinking', 'autonewshost' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Average cost per call', 'autonewshost' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $model => $r ) : ?>
				<tr>
					<td><?php echo esc_html( (string) $model ); ?></td>
					<td><?php echo esc_html( self::num( (float) $r['calls'] ) ); ?></td>
					<td><?php echo esc_html( self::num( (float) $r['input'] ) ); ?></td>
					<td><?php echo esc_html( self::num( (float) $r['output'] ) ); ?></td>
					<td><?php echo esc_html( self::num( (float) $r['thinking'] ) ); ?></td>
					<td><?php echo null === $r['usd'] || $r['calls'] < 1 ? '–' : esc_html( '$' . self::num( $r['usd'] / $r['calls'], 4 ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * One tab panel: the form of a connection.
	 *
	 * @param Connection $c        Connection.
	 * @param string     $driver_class Driver class.
	 * @param bool       $selected Initially visible with JavaScript.
	 */
	private static function render_panel( Connection $c, string $driver_class, bool $selected ): void {
		$row         = self::row_data( $c, StatusStore::get( $c->id ) );
		$is_ai       = 'ai' === $driver_class::type();
		$active      = $is_ai && Registry::active_connection_id() === $c->id;
		$limit       = is_array( $c->limit_amount ) ? $c->limit_amount : array();
		$code        = (string) ( $limit['currency'] ?? Currency::code() );
		$amount_unit = (string) ( $limit['unit'] ?? Quota::USD );
		$amount_unit = in_array( $amount_unit, array( Quota::CREDITS, Quota::TOKENS ), true ) ? $amount_unit : Quota::USD;
		?>
		<section class="fc-panel" role="tabpanel" id="fc-panel-<?php echo esc_attr( $c->id ); ?>" aria-labelledby="fc-tab-<?php echo esc_attr( $c->id ); ?>" data-id="<?php echo esc_attr( $c->id ); ?>" <?php echo $selected ? '' : 'data-fc-unselected="1"'; ?>>
			<h3><?php echo esc_html( $c->label ); ?><?php echo $c->label !== $driver_class::label() ? ' <small>(' . esc_html( $driver_class::label() ) . ')</small>' : ''; ?></h3>
			<?php if ( '' !== $row['adopted'] ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( $row['adopted'] ); ?> <?php esc_html_e( 'Saving this form confirms it.', 'autonewshost' ); ?></p></div>
			<?php endif; ?>
			<?php if ( '' !== $row['blocked'] ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $row['blocked'] ); ?></p></div>
			<?php endif; ?>
			<p>
				<?php self::standing_html( $row, false ); ?>
				<?php if ( '' !== $row['error'] ) : ?>
					<br><?php esc_html_e( 'Last error:', 'autonewshost' ); ?> <?php echo esc_html( $row['error'] ); ?>
				<?php endif; ?>
			</p>
			<?php
			self::render_verdict( $c );
			if ( OpenRouter::id() === $c->driver && '' === $c->get( 'api_key' ) ) {
				OpenRouterSignIn::render_box( $c ); // The easier way comes first.
			}
			if ( $is_ai ) {
				self::tokens_html( $c );
			}
			if ( $is_ai && is_subclass_of( $driver_class, \Autonewshost\Newsdesk\AI\ToolCapable::class ) && ConnectorRepository::assigned( $c ) ) {
				echo '<p class="description">' . esc_html( \Autonewshost\Newsdesk\AI\Tools::usage_line( $c ) ) . '</p>';
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="anh_nd_connection_save">
				<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
				<?php wp_nonce_field( 'anh_nd_connection_save' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="fc-label-<?php echo esc_attr( $c->id ); ?>"><?php esc_html_e( 'Name', 'autonewshost' ); ?></label></th>
						<td><input type="text" class="regular-text" id="fc-label-<?php echo esc_attr( $c->id ); ?>" name="label" value="<?php echo esc_attr( $c->label ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Switched on', 'autonewshost' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $c->enabled ); ?>> <?php esc_html_e( 'Use this connection (switching off keeps the key)', 'autonewshost' ); ?></label></td>
					</tr>
					<?php
					$advanced = method_exists( $driver_class, 'advanced_fields' ) ? $driver_class::advanced_fields() : array();
					foreach ( $driver_class::fields() as $key => $spec ) {
						if ( ! in_array( $key, $advanced, true ) ) {
							self::render_field( $c, $key, $spec );
						}
					}
					?>
					<?php
					if ( $is_ai && ! Services::only_writes( $c ) && in_array( 'check', $c->purposes, true ) ) {
						self::render_stand_in( $c, $active );
					}
					if ( Services::per_newsroom( $c->driver ) ) {
						self::render_scope( $c );
					}
					?>
					<?php if ( ! Services::is_service( $c->driver ) ) : ?>
					<tr>
						<th scope="row"><label for="fc-calls-<?php echo esc_attr( $c->id ); ?>"><?php esc_html_e( 'Limit: calls per day', 'autonewshost' ); ?></label></th>
						<td>
							<input type="number" min="0" step="1" class="small-text" id="fc-calls-<?php echo esc_attr( $c->id ); ?>" name="limit_calls" value="<?php echo esc_attr( null === $c->limit_calls ? '' : (string) $c->limit_calls ); ?>">
							<p class="description">
								<?php echo $driver_class::paid() ? esc_html__( 'This service costs money and only runs once a limit (calls or amount) is set.', 'autonewshost' ) : esc_html__( 'Optional. This service runs without a limit.', 'autonewshost' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fc-amount-<?php echo esc_attr( $c->id ); ?>"><?php esc_html_e( 'Limit: amount per day', 'autonewshost' ); ?></label></th>
						<td>
							<input type="text" inputmode="decimal" class="small-text" id="fc-amount-<?php echo esc_attr( $c->id ); ?>" name="limit_amount" value="<?php echo esc_attr( isset( $limit['amount'] ) ? (string) $limit['amount'] : '' ); ?>">
							<label class="screen-reader-text" for="fc-unit-<?php echo esc_attr( $c->id ); ?>"><?php esc_html_e( 'Limit unit', 'autonewshost' ); ?></label>
							<select id="fc-unit-<?php echo esc_attr( $c->id ); ?>" name="limit_unit">
								<option value="<?php echo esc_attr( Quota::USD ); ?>" <?php selected( $amount_unit, Quota::USD ); ?>>USD</option>
								<option value="<?php echo esc_attr( Quota::CREDITS ); ?>" <?php selected( $amount_unit, Quota::CREDITS ); ?>><?php esc_html_e( 'Credits', 'autonewshost' ); ?></option>
								<option value="<?php echo esc_attr( Quota::TOKENS ); ?>" <?php selected( $amount_unit, Quota::TOKENS ); ?>><?php esc_html_e( 'Tokens', 'autonewshost' ); ?></option>
							</select>
							<label class="screen-reader-text" for="fc-cur-<?php echo esc_attr( $c->id ); ?>"><?php esc_html_e( 'Currency', 'autonewshost' ); ?></label>
							<select id="fc-cur-<?php echo esc_attr( $c->id ); ?>" name="limit_currency">
								<?php foreach ( Currency::supported() as $cur ) : ?>
									<option value="<?php echo esc_attr( $cur ); ?>" <?php selected( $code, $cur ); ?>><?php echo esc_html( $cur ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php
								if ( Quota::USD !== $amount_unit ) {
									esc_html_e( 'Credits and tokens are counted in the unit of the provider; the currency is only used for USD limits.', 'autonewshost' );
								} elseif ( $limit ) {
									/* translators: 1: rate, 2: currency, 3: date */
									printf( esc_html__( 'Approximation: 1 USD = %1$s %2$s as of %3$s (rate when saved).', 'autonewshost' ), esc_html( self::num( (float) $limit['rate'], 4 ) ), esc_html( (string) $limit['currency'] ), esc_html( (string) ( $limit['date'] ?? '' ) ) );
								} else {
									/* translators: 1: rate, 2: currency, 3: date */
									printf( esc_html__( 'Providers bill in US dollars. Approximation: 1 USD = %1$s %2$s as of %3$s (see Currency below).', 'autonewshost' ), esc_html( self::num( Currency::rate( $code ), 4 ) ), esc_html( $code ), esc_html( Currency::rate_date( $code ) ) );
								}
								?>
							</p>
						</td>
					</tr>
					<?php endif; ?>
					<?php
					if ( $is_ai ) {
						\Autonewshost\Newsdesk\Connectors\Admin::render_assignment_row( $c, $driver_class );
					}
					?>
					<?php if ( ! $is_ai && ! Services::is_service( $c->driver ) ) : ?>
						<tr>
							<th scope="row"><label for="fc-order-<?php echo esc_attr( $c->id ); ?>"><?php esc_html_e( 'Position', 'autonewshost' ); ?></label></th>
							<td><input type="number" step="1" class="small-text" id="fc-order-<?php echo esc_attr( $c->id ); ?>" name="order" value="<?php echo esc_attr( (string) $c->order ); ?>">
								<p class="description"><?php esc_html_e( 'Lowest number is tried first, the others serve as fallback.', 'autonewshost' ); ?></p></td>
						</tr>
					<?php endif; ?>
				</table>
				<?php if ( $advanced ) : ?>
					<details class="fc-advanced" <?php echo array_filter( $advanced, static fn( string $key ): bool => ! in_array( $c->get( $key ), array( '', $driver_class::fields()[ $key ][2] ), true ) ) ? 'open' : ''; ?>>
						<summary><?php esc_html_e( 'Advanced', 'autonewshost' ); ?></summary>
						<table class="form-table" role="presentation">
							<?php
							foreach ( $advanced as $key ) {
								self::render_field( $c, $key, $driver_class::fields()[ $key ] );
							}
							?>
						</table>
					</details>
				<?php endif; ?>
				<?php submit_button( __( 'Save', 'autonewshost' ), OpenRouter::id() === $c->driver && '' === $c->get( 'api_key' ) && null === OpenRouterSignIn::obstacle() ? 'secondary' : 'primary', 'submit', false ); ?>
				<button type="button" class="button fc-check" data-id="<?php echo esc_attr( $c->id ); ?>"><?php esc_html_e( 'Check', 'autonewshost' ); ?></button>
			</form>

			<?php if ( $is_ai && ! Services::only_writes( $c ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
					<input type="hidden" name="action" value="anh_nd_connection_activate">
					<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
					<?php wp_nonce_field( 'anh_nd_connection_activate' ); ?>
					<?php if ( $active ) : ?>
						<span class="fc-tab-active">✓ <?php esc_html_e( 'This connection is in use.', 'autonewshost' ); ?></span>
					<?php else : ?>
						<?php submit_button( __( 'Use as the connection in use', 'autonewshost' ), 'secondary', 'submit', false ); ?>
					<?php endif; ?>
				</form>
			<?php endif; ?>

			<?php
			if ( OpenHands::id() === $c->driver ) {
				self::render_health( $c );
				self::render_openhands( $c );
			}
			if ( OpenRouter::id() === $c->driver && '' !== $c->get( 'api_key' ) ) {
				OpenRouterSignIn::render_box( $c );
			}
			if ( self::has_rights_check( $c->driver ) ) {
				self::render_rights( $c );
			}
			if ( Yep::id() === $c->driver ) {
				self::render_test_search( $c, $row );
			}
			if ( in_array( $c->driver, array( Display::id(), Puller::id() ), true ) ) {
				self::render_mirror( $c );
			}
			if ( OpenHands::id() === $c->driver || ( $is_ai && is_subclass_of( $driver_class, \Autonewshost\Newsdesk\AI\ToolCapable::class ) ) ) {
				self::render_connectors( $c );
			}
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
				<input type="hidden" name="action" value="anh_nd_connection_delete">
				<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
				<?php wp_nonce_field( 'anh_nd_connection_delete' ); ?>
				<?php $posts = Services::deletable_posts( $c ); ?>
				<?php if ( $posts ) : ?>
					<p class="description">
						<?php
						/* translators: %d: number of posts. */
						echo esc_html( sprintf( _n( 'After removing this connection, %d post it has sent can no longer be deleted.', 'After removing this connection, %d posts it has sent can no longer be deleted.', $posts, 'autonewshost' ), $posts ) );
						?>
					</p>
				<?php endif; ?>
				<?php submit_button( __( 'Remove this connection', 'autonewshost' ), 'delete', 'submit', false ); ?>
			</form>
		</section>
		<?php
	}

	/**
	 * Row of a setting in the form of a connection.
	 *
	 * @param Connection       $c    Connection.
	 * @param string           $key  Field.
	 * @param array<int,mixed> $spec Label, type, default, choices, hint.
	 */
	private static function render_field( Connection $c, string $key, array $spec ): void {
		$fid = 'fc-' . $c->id . '-' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $fid ); ?>"><?php echo esc_html( $spec[0] ); ?></label></th>
			<td>
				<?php if ( 'password' === $spec[1] ) : ?>
					<input type="password" class="regular-text" id="<?php echo esc_attr( $fid ); ?>" name="f[<?php echo esc_attr( $key ); ?>]" value="" autocomplete="new-password"
						placeholder="<?php echo esc_attr( '' === $c->get( $key ) ? '' : __( 'saved – leave empty to keep it', 'autonewshost' ) ); ?>">
					<?php if ( '' !== $c->get( $key ) ) : ?>
						<label><input type="checkbox" name="clear[<?php echo esc_attr( $key ); ?>]" value="1"> <?php esc_html_e( 'Delete the saved key', 'autonewshost' ); ?></label>
					<?php endif; ?>
				<?php elseif ( 'select' === $spec[1] ) : ?>
					<select id="<?php echo esc_attr( $fid ); ?>" name="f[<?php echo esc_attr( $key ); ?>]">
						<?php foreach ( (array) ( $spec[3] ?? array() ) as $value => $text ) : ?>
							<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $c->get( $key, (string) $spec[2] ), (string) $value ); ?>><?php echo esc_html( $text ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php else : ?>
					<input type="<?php echo esc_attr( 'url' === $spec[1] ? 'url' : 'text' ); ?>" class="regular-text" id="<?php echo esc_attr( $fid ); ?>" name="f[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $c->get( $key ) ); ?>" placeholder="<?php echo esc_attr( $spec[2] ); ?>">
				<?php endif; ?>
				<?php if ( OpenHands::id() === $c->driver && 'llm_model' === $key && OpenHands::is_cloud( $c ) && in_array( $c->get( $key ), OpenHands::FREE_MODELS, true ) ) : ?>
					<span class="fc-free"><?php esc_html_e( 'Free of charge at the moment. The provider can change that at any time.', 'autonewshost' ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $spec[4] ) ) : ?>
					<p class="description"><?php echo esc_html( $spec[4] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * What the free check says about the key, and how far the first start of OpenHands is.
	 *
	 * @param Connection $c Connection.
	 */
	private static function render_verdict( Connection $c ): void {
		$verdict = Verdict::of( $c );
		if ( $verdict ) {
			printf( '<p class="fc-starts-%1$s" data-fc="verdict">%2$s</p>', $verdict['ok'] ? 'ok' : 'bad', esc_html( ( $verdict['ok'] ? '✓ ' : '✗ ' ) . $verdict['text'] ) );
		}
		if ( OpenHands::id() !== $c->driver ) {
			return;
		}
		$start = OpenHandsStart::view();
		?>
		<?php if ( '' !== $start['text'] && '' !== $c->get( 'api_key' ) ) : ?>
			<div class="fc-start" data-fc-start="<?php echo $start['running'] ? 'running' : ( $start['failed'] ? 'failed' : '' ); ?>">
				<progress max="4" value="<?php echo esc_attr( (string) $start['step'] ); ?>"<?php echo $start['running'] ? '' : ' hidden'; ?>></progress>
				<p role="status"<?php echo $start['failed'] ? ' class="fc-starts-bad"' : ''; ?>><?php echo esc_html( $start['text'] ); ?></p>
			</div>
		<?php endif; ?>
		<?php if ( '' !== OpenHands::trouble() ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( OpenHands::trouble() ); ?></p></div>
		<?php endif; ?>
		<?php
	}

	/**
	 * OpenHands: sandbox and anchor conversation.
	 *
	 * @param Connection $c Connection.
	 */
	private static function render_openhands( Connection $c ): void {
		$driver       = new OpenHands( $c );
		$rows         = $driver->slot_rows();
		$conversation = $driver->conversation_id_of( OpenHands::SLOT_CHECK );
		$ui_url       = (string) get_option( OpenHands::OPT_UI_URL, '' );
		$starts       = OpenHands::starts_stored();
		$blocked      = null !== $starts && (int) $starts['remaining'] <= 0;
		$start        = OpenHandsStart::view();
		$created      = 0;
		foreach ( $rows as $row ) {
			$created += '' !== $row['id'] ? 1 : 0;
		}
		?>
		<h4><?php esc_html_e( 'OpenHands: sandbox and its three conversations', 'autonewshost' ); ?></h4>
		<p>
			<?php if ( 0 === $created && '' === $c->get( 'api_key' ) ) : ?>
				<?php esc_html_e( 'Enter the key and save. Once OpenHands accepts it, the session is prepared by itself.', 'autonewshost' ); ?>
			<?php elseif ( 0 === $created ) : ?>
				<?php esc_html_e( 'Not initialized yet. Initializing creates a sandbox and starts the conversation "Check" on it. "Write" and "Video" start with their first task on the same sandbox.', 'autonewshost' ); ?>
			<?php else : ?>
				<?php
				/* translators: %s: sandbox id */
				echo esc_html( sprintf( __( 'Sandbox %s.', 'autonewshost' ), (string) get_option( OpenHands::OPT_SANDBOX, '' ) ) );
				?>
				<?php if ( '' !== $ui_url ) : ?>
					<a href="<?php echo esc_url( $ui_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open in OpenHands', 'autonewshost' ); ?></a>
				<?php endif; ?>
			<?php endif; ?>
		</p>
		<?php if ( $created > 0 ) : ?>
			<ul class="fc-rights">
				<?php foreach ( $rows as $row ) : ?>
					<li>
						<?php
						echo esc_html(
							'' === $row['id']
								/* translators: %s: name of the conversation */
								? sprintf( __( '%s: not started yet', 'autonewshost' ), $row['title'] )
								/* translators: 1: name of the conversation, 2: conversation id, 3: number of tasks */
								: sprintf( __( '%1$s: %2$s, %3$d task(s) so far', 'autonewshost' ), $row['title'], $row['id'], (int) $row['tasks'] )
						);
						?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<div data-fc="starts">
			<?php foreach ( self::openhands_starts_lines( $starts ) as $line ) : ?>
				<p class="fc-starts fc-starts-<?php echo esc_attr( $line[0] ); ?>"><?php echo esc_html( $line[1] ); ?></p>
			<?php endforeach; ?>
			<?php $credit = self::openhands_credits_line( OpenHands::credits_stored() ); ?>
			<p class="fc-starts fc-starts-<?php echo esc_attr( $credit[0] ); ?>"><?php echo esc_html( $credit[1] ); ?></p>
		</div>
		<?php $warm = Warmup::state(); ?>
		<?php if ( $warm ) : ?>
			<p class="fc-note">
				<strong><?php esc_html_e( 'Warm-up at run start:', 'autonewshost' ); ?></strong>
				<?php echo esc_html( Warmup::text( $warm ) ); ?>
				<?php
				/* translators: %s: time of day (UTC) */
				echo esc_html( sprintf( __( 'Last attempt at %s UTC.', 'autonewshost' ), gmdate( 'H:i', (int) ( $warm['at'] ?? 0 ) ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php foreach ( $rows as $row ) : ?>
			<?php $pending = OpenHands::pending( $row['slot'] ); ?>
			<?php if ( null !== $pending ) : ?>
				<p class="fc-note">
					<?php
					/* translators: 1: name of the conversation, 2: time of day (UTC) */
					echo esc_html( sprintf( __( '%1$s waits for an answer since %2$s UTC. No second task is sent to it while it waits; a late answer is picked up by the next run.', 'autonewshost' ), $row['title'], gmdate( 'H:i', (int) ( $pending['started'] ?? 0 ) ) ) );
					?>
				</p>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php
		if ( '' === $conversation && '' === $c->get( 'api_key' ) ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline"<?php echo '' === $conversation ? ' data-fc-begin="' . esc_attr( $c->id ) . '"' : ''; ?>>
			<input type="hidden" name="action" value="anh_nd_connection_openhands_init">
			<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
			<?php wp_nonce_field( 'anh_nd_connection_openhands_init' ); ?>
			<?php if ( '' === $conversation ) : ?>
				<?php submit_button( $start['failed'] ? __( 'Try again', 'autonewshost' ) : __( 'Initialize', 'autonewshost' ), 'secondary', 'submit', false, $blocked ? array( 'disabled' => 'disabled' ) : null ); ?>
			<?php else : ?>
				<label class="fc-confirm">
					<input type="checkbox" name="confirm" value="1" required>
					<?php esc_html_e( 'Yes, create a new sandbox and a new base session. The old sandbox stays in OpenHands.', 'autonewshost' ); ?>
				</label>
				<?php submit_button( __( 'Rebuild', 'autonewshost' ), 'secondary', 'submit', false, $blocked ? array( 'disabled' => 'disabled' ) : null ); ?>
			<?php endif; ?>
		</form>
		<?php $leftovers = Jobs::open_conversations(); ?>
		<?php if ( $leftovers ) : ?>
			<h5><?php esc_html_e( 'Conversations of earlier jobs', 'autonewshost' ); ?></h5>
			<p class="description"><?php esc_html_e( 'The last jobs this plugin started, each with its conversation. Nothing is deleted on its own: the button removes the conversation and the working folder of that one job. Older conversations are removed at OpenHands.', 'autonewshost' ); ?></p>
			<ul class="fc-rights">
				<?php foreach ( $leftovers as $entry ) : ?>
					<li>
						<?php
						/* translators: 1: caller, 2: job id, 3: status, 4: conversation id, 5: date and time */
						echo esc_html( sprintf( __( '%1$s, job %2$s (%3$s, %5$s): conversation %4$s', 'autonewshost' ), $entry['caller'], $entry['job'], $entry['status'], $entry['conversation'], gmdate( 'd.m.Y H:i', (int) $entry['created'] ) ) );
						?>
						<?php if ( $entry['fixed'] ) : ?>
							<span class="description"><?php esc_html_e( 'One of the three fixed conversations: kept.', 'autonewshost' ); ?></span>
						<?php elseif ( in_array( $entry['status'], array( Jobs::DONE, Jobs::FAILED, Jobs::CANCELLED ), true ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
								<input type="hidden" name="action" value="anh_nd_connection_openhands_drop">
								<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
								<input type="hidden" name="job" value="<?php echo esc_attr( $entry['job'] ); ?>">
								<?php wp_nonce_field( 'anh_nd_connection_openhands_drop' ); ?>
								<?php submit_button( __( 'Delete', 'autonewshost' ), 'secondary', 'submit', false ); ?>
							</form>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	/**
	 * Health block of the OpenHands tab: state with reason and the two actions.
	 *
	 * The state comes from the stored result of the last read-only check, so opening the
	 * page sends no request. "Resume" only appears when the last check saw a sandbox that
	 * can be woken; "Rebuild" sits with the sandbox block and asks for confirmation.
	 *
	 * @param Connection $c Connection.
	 */
	private static function render_health( Connection $c ): void {
		$result = Checks::get( $c->id, 'rights' );
		if ( null !== $result ) {
			// The model is a local setting: show the current value even when the last check is older.
			$result['model']         = trim( (string) $c->get( 'llm_model' ) );
			$result['model_started'] = OpenHands::model_started();
		}
		$pending = null !== OpenHands::pending();
		$health  = OpenHands::health( $result, $pending );
		?>
		<h4><?php esc_html_e( 'Health', 'autonewshost' ); ?></h4>
		<ul class="fc-rights">
			<?php foreach ( self::health_lines( $health ) as $line ) : ?>
				<li class="fc-rights-<?php echo esc_attr( $line[0] ); ?>"><?php echo esc_html( ( 'ok' === $line[0] ? '✓ ' : ( 'bad' === $line[0] ? '✗ ' : ( 'warn' === $line[0] ? '⚠ ' : '' ) ) ) . $line[1] ); ?></li>
			<?php endforeach; ?>
		</ul>
		<?php if ( self::health_can_resume( $result ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
				<input type="hidden" name="action" value="anh_nd_connection_openhands_resume">
				<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
				<?php wp_nonce_field( 'anh_nd_connection_openhands_resume' ); ?>
				<?php submit_button( __( 'Resume', 'autonewshost' ), 'secondary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Read from the last "Check key and rights", including the running sessions. The model line follows the current setting. Nothing is repaired or deleted automatically: every action runs only on click.', 'autonewshost' ); ?></p>
		<?php
	}

	/**
	 * State, reason and notes of the health block as lines.
	 *
	 * @param array<string,mixed> $health Result of OpenHands::health().
	 * @return array<int,array{0:string,1:string}> Pairs of [kind ok|warn|bad|info, text].
	 */
	public static function health_lines( array $health ): array {
		$state  = (string) ( $health['state'] ?? 'limited' );
		$labels = array(
			'ready'   => __( 'Ready', 'autonewshost' ),
			'limited' => __( 'Limited', 'autonewshost' ),
			'broken'  => __( 'Out of order', 'autonewshost' ),
		);
		$kinds  = array(
			'ready'   => 'ok',
			'limited' => 'warn',
			'broken'  => 'bad',
		);
		$lines  = array(
			array(
				$kinds[ $state ] ?? 'warn',
				( $labels[ $state ] ?? $labels['limited'] ) . ': ' . (string) ( $health['reason'] ?? '' ),
			),
		);
		foreach ( (array) ( $health['notes'] ?? array() ) as $note ) {
			if ( is_array( $note ) && isset( $note[0], $note[1] ) ) {
				$lines[] = array( (string) $note[0], (string) $note[1] );
			}
		}
		return $lines;
	}

	/**
	 * Whether the last check saw a sandbox that "Resume" can wake.
	 *
	 * @param array<string,mixed>|null $result Stored result of OpenHands::inspect().
	 */
	public static function health_can_resume( ?array $result ): bool {
		if ( null === $result || 'present' !== (string) ( $result['anchor'] ?? '' ) ) {
			return false;
		}
		return ! in_array( strtoupper( (string) ( $result['sandbox'] ?? '' ) ), array( 'RUNNING', 'MISSING', 'ERROR' ), true );
	}

	/**
	 * Start counter and cost hint for the OpenHands tab.
	 *
	 * @param array<string,mixed>|null $starts Last known answer of /api/quota/status.
	 * @return array<int,array{0:string,1:string}> Pairs of [kind ok|bad|info, text].
	 */
	public static function openhands_starts_lines( ?array $starts ): array {
		if ( null === $starts ) {
			return array( array( 'info', __( 'Sandbox starts today: not read yet. Press "Check" to read the daily quota.', 'autonewshost' ) ) );
		}
		$remaining = (int) ( $starts['remaining'] ?? 0 );
		$limit     = (int) ( $starts['daily_limit'] ?? 0 );
		$lines     = array(
			array(
				$remaining <= 3 ? 'bad' : 'ok',
				sprintf(
					/* translators: 1: starts left, 2: daily limit */
					_n( '%1$s of %2$s sandbox start left today', '%1$s of %2$s sandbox starts left today', $limit, 'autonewshost' ),
					self::num( (float) $remaining ),
					self::num( (float) $limit )
				),
			),
		);
		if ( $remaining <= 0 ) {
			$text  = __( 'No sandbox start left today. Running sessions stay usable.', 'autonewshost' );
			$reset = strtotime( (string) ( $starts['reset_at'] ?? '' ) );
			if ( false !== $reset ) {
				/* translators: %s: date and time of the reset */
				$text .= ' ' . sprintf( __( 'A new start is possible after the reset at %s.', 'autonewshost' ), self::time( $reset ) );
			}
			$lines[] = array( 'bad', $text );
		} else {
			/* translators: %d: daily limit */
			$lines[] = array( 'info', sprintf( __( 'A new sandbox start counts as 1 of %d starts today.', 'autonewshost' ), $limit ) );
		}
		return $lines;
	}

	/**
	 * Credit balance from /api/billing/credits, last known. Shown next to the start counter
	 * because a start costs one place and credits.
	 *
	 * @param array<string,mixed>|null $credits Last known answer of /api/billing/credits.
	 * @return array{0:string,1:string} [kind ok|info, text].
	 */
	public static function openhands_credits_line( ?array $credits ): array {
		if ( null === $credits || ! isset( $credits['usd'] ) ) {
			return array( 'info', __( 'Credit balance: not read yet. Press "Check" to read it.', 'autonewshost' ) );
		}
		$text = sprintf(
			/* translators: %s: credit balance in the site currency */
			__( 'Credit balance: %s.', 'autonewshost' ),
			Currency::format_usd( (float) $credits['usd'] )
		);
		if ( ! empty( $credits['fetched_at'] ) ) {
			/* translators: %s: date and time of the last read */
			$text .= ' ' . sprintf( __( 'Read at %s.', 'autonewshost' ), self::time( (int) $credits['fetched_at'] ) );
		}
		return array( 'info', $text );
	}

	/**
	 * Whether a driver offers the read-only "Check key and rights".
	 *
	 * @param string $driver Driver id.
	 */
	private static function has_rights_check( string $driver ): bool {
		return in_array( $driver, array( Anthropic::id(), OpenAI::id(), Gemini::id(), OpenRouter::id(), OpenAICompatible::id(), OpenHands::id() ), true );
	}

	/**
	 * Result of the OpenAI (and compatible) check as plain lines.
	 *
	 * @param array<string,mixed> $r Stored result of OpenAICompatible::inspect().
	 * @return array<int,array{0:string,1:string}> Pairs of [kind ok|warn|bad|info, text].
	 */
	public static function openai_rights_lines( array $r ): array {
		$kind  = (string) ( $r['kind'] ?? '' );
		$own   = 'openai' !== (string) ( $r['provider'] ?? '' );
		$lines = array();
		if ( 'empty' === $kind ) {
			return array( array( 'bad', __( 'No key entered.', 'autonewshost' ) ) );
		}
		if ( isset( $r['error'] ) ) {
			return array( array( 'bad', (string) $r['error'] ) );
		}
		if ( empty( $r['valid'] ) ) {
			/* translators: %d: HTTP status */
			$lines[] = array( 'bad', sprintf( __( 'Key rejected (HTTP %d).', 'autonewshost' ), (int) ( $r['http'] ?? 0 ) ) );
			if ( 'admin' === $kind ) {
				$lines[] = array( 'warn', __( 'The key looks like an Admin key. Admin keys are meant for managing the organization; if OpenAI refuses it here, create a normal project key.', 'autonewshost' ) );
			}
			return $lines;
		}
		$lines[] = array( 'ok', $own ? __( 'Server reachable, the key (if needed) was accepted.', 'autonewshost' ) : __( 'API key accepted: it can list models.', 'autonewshost' ) );
		$names   = array(
			'project'         => __( 'Key type: project key.', 'autonewshost' ),
			'service_account' => __( 'Key type: service account key.', 'autonewshost' ),
			'legacy'          => __( 'Key type: older key (usable).', 'autonewshost' ),
		);
		if ( isset( $names[ $kind ] ) ) {
			$lines[] = array( 'info', $names[ $kind ] );
		} elseif ( 'admin' === $kind ) {
			$lines[] = array( 'warn', __( 'The key looks like an Admin key. OpenAI accepted it for the model list, but it is meant for managing the organization; use a normal project key for checks.', 'autonewshost' ) );
		}
		$count = (int) ( $r['models'] ?? 0 );
		if ( 0 === $count ) {
			$lines[] = array( 'warn', __( 'The model list is empty.', 'autonewshost' ) );
		} else {
			/* translators: %d: number of models */
			$lines[] = array( 'info', sprintf( _n( '%d model available.', '%d models available.', $count, 'autonewshost' ), $count ) );
		}
		if ( false === ( $r['model_found'] ?? null ) && 0 < $count ) {
			/* translators: %s: model */
			$lines[] = array( 'bad', sprintf( __( 'The set model %s is not in the list of this key.', 'autonewshost' ), (string) $r['model'] ) );
		} elseif ( true === ( $r['model_found'] ?? null ) ) {
			/* translators: %s: model */
			$lines[] = array( 'ok', sprintf( __( 'The set model %s is in the list.', 'autonewshost' ), (string) $r['model'] ) );
		}
		$lines[] = array( 'info', __( 'Capabilities and context size: not queryable (the model list of this API does not provide them).', 'autonewshost' ) );
		if ( '' !== (string) ( $r['shutdown'] ?? '' ) && Anthropic::retires_soon( (string) $r['shutdown'], 90, (int) ( $r['checked'] ?? 0 ) ) ) {
			/* translators: %s: date */
			$lines[] = array( 'warn', sprintf( __( 'The set model is shut down on %s. Switch to a newer one in time.', 'autonewshost' ), (string) $r['shutdown'] ) );
		}
		$rate = (array) ( $r['rate'] ?? array() );
		if ( ! $rate ) {
			$lines[] = array( 'info', __( 'Rate limits: not queryable (they arrive with model answers, not with the model list).', 'autonewshost' ) );
		}
		foreach ( $rate as $name => $value ) {
			$lines[] = array( 'info', str_replace( 'x-ratelimit-', '', (string) $name ) . ': ' . (string) $value );
		}
		return $lines;
	}

	/**
	 * Result of the OpenHands check as plain lines.
	 *
	 * @param array<string,mixed> $r Stored result of OpenHands::inspect().
	 * @return array<int,array{0:string,1:string}> Pairs of [kind ok|warn|bad|info, text].
	 */
	public static function openhands_rights_lines( array $r ): array {
		if ( 'empty' === (string) ( $r['kind'] ?? '' ) ) {
			return array( array( 'bad', __( 'No key entered.', 'autonewshost' ) ) );
		}
		if ( isset( $r['error'] ) ) {
			return array( array( 'bad', (string) $r['error'] ) );
		}
		$http = (int) ( $r['http'] ?? 0 );
		if ( empty( $r['valid'] ) ) {
			if ( in_array( $http, array( 401, 403 ), true ) ) {
				/* translators: %d: HTTP status */
				return array( array( 'bad', sprintf( __( 'Key rejected (HTTP %d).', 'autonewshost' ), $http ) ) );
			}
			/* translators: %d: HTTP status */
			return array( array( 'bad', sprintf( __( 'The server answered with HTTP %d.', 'autonewshost' ), $http ) ) );
		}
		$lines   = array();
		$lines[] = array( 'ok', ! empty( $r['cloud'] ) ? __( 'Key accepted by OpenHands Cloud.', 'autonewshost' ) : __( 'Key accepted by your own OpenHands server.', 'autonewshost' ) );
		if ( '' !== (string) ( $r['account'] ?? '' ) ) {
			/* translators: %s: account */
			$lines[] = array( 'info', sprintf( __( 'Account: %s', 'autonewshost' ), (string) $r['account'] ) );
		}
		if ( isset( $r['starts'] ) && is_array( $r['starts'] ) ) {
			$remaining = (int) ( $r['starts']['remaining'] ?? 0 );
			$limit     = (int) ( $r['starts']['daily_limit'] ?? 0 );
			$lines[]   = array(
				$remaining <= 3 ? 'warn' : 'ok',
				sprintf(
					/* translators: 1: starts left, 2: daily limit */
					_n( '%1$s of %2$s sandbox start left today.', '%1$s of %2$s sandbox starts left today.', $limit, 'autonewshost' ),
					self::num( (float) $remaining ),
					self::num( (float) $limit )
				),
			);
		}
		if ( isset( $r['credits'] ) && is_numeric( $r['credits'] ) ) {
			$credit = sprintf(
				/* translators: %s: credit balance in the site currency */
				__( 'Credit balance: %s.', 'autonewshost' ),
				Currency::format_usd( (float) $r['credits'] )
			);
			if ( ! empty( $r['credits_at'] ) ) {
				/* translators: %s: date and time of the last read */
				$credit .= ' ' . sprintf( __( 'Last read at %s.', 'autonewshost' ), self::time( (int) $r['credits_at'] ) );
			}
			$lines[] = array( 'info', $credit );
		}
		if ( array_key_exists( 'running', $r ) ) {
			$session = OpenHands::session_note( $r['running'] );
			if ( null !== $session ) {
				$lines[] = $session;
			}
		}
		$lines[] = array( 'info', __( 'Key type: not queryable (OpenHands keys have no prefix that can be read; the answer of the server decides).', 'autonewshost' ) );
		$anchor  = (string) ( $r['anchor'] ?? 'unknown' );
		if ( 'missing' === $anchor ) {
			$lines[] = array( 'warn', __( 'Sandbox and anchor conversation are missing: click "Initialize".', 'autonewshost' ) );
		} elseif ( 'gone' === $anchor ) {
			$lines[] = array( 'bad', __( 'The anchor conversation no longer exists: click "Initialize again".', 'autonewshost' ) );
		} elseif ( 'present' === $anchor ) {
			$state = (string) ( $r['sandbox'] ?? '' );
			if ( 'RUNNING' === $state ) {
				$lines[] = array( 'ok', __( 'Anchor conversation exists, sandbox is running.', 'autonewshost' ) );
			} elseif ( 'PAUSED' === $state ) {
				$lines[] = array( 'info', __( 'Anchor conversation exists, sandbox is paused. It is woken up by the next check; this check does not wake it.', 'autonewshost' ) );
			} elseif ( in_array( $state, array( 'MISSING', 'ERROR' ), true ) ) {
				/* translators: %s: sandbox state */
				$lines[] = array( 'bad', sprintf( __( 'Anchor conversation exists, but the sandbox is in state %s: click "Initialize again".', 'autonewshost' ), strtolower( $state ) ) );
			} else {
				/* translators: %s: sandbox state */
				$lines[] = array( 'info', sprintf( __( 'Anchor conversation exists, sandbox state: %s.', 'autonewshost' ), '' !== $state ? strtolower( $state ) : __( 'unknown', 'autonewshost' ) ) );
			}
		} else {
			$lines[] = array( 'info', __( 'Anchor conversation: could not be determined.', 'autonewshost' ) );
		}
		$model   = trim( (string) ( $r['model'] ?? '' ) );
		$started = $r['model_started'] ?? null;
		if ( is_string( $started ) ) {
			$note = OpenHands::model_note( $started, $model );
			if ( null !== $note ) {
				$lines[] = $note;
			}
		} else {
			/* translators: %s: model */
			$lines[] = array( 'info', '' !== $model ? sprintf( __( 'Model: %s', 'autonewshost' ), $model ) : __( 'Model: account default (set in OpenHands).', 'autonewshost' ) );
		}
		$lines[] = array( 'info', __( 'Model list and capabilities: not queryable (the OpenHands app API does not provide them).', 'autonewshost' ) );
		$lines[] = array( 'info', ! empty( $r['tools'] ) ? __( 'Tools (connectors) are switched on in the settings of this connection.', 'autonewshost' ) : __( 'Tools (connectors) are switched off in the settings of this connection.', 'autonewshost' ) );
		$rate    = (array) ( $r['rate'] ?? array() );
		if ( ! $rate ) {
			$lines[] = isset( $r['credits'] )
				? array( 'info', __( 'Rate limits: not queryable (the server sends none).', 'autonewshost' ) )
				: array( 'info', __( 'Rate limits and account balance: not queryable (the server sends none).', 'autonewshost' ) );
		}
		foreach ( $rate as $name => $value ) {
			$lines[] = array( 'info', (string) $name . ': ' . (string) $value );
		}
		if ( empty( $r['cloud'] ) ) {
			$lines[] = array( 'info', __( 'Own server: runs without a limit of this plugin.', 'autonewshost' ) );
		} elseif ( ! empty( $r['calls_limit'] ) ) {
			/* translators: %d: calls per day */
			$lines[] = array( 'info', sprintf( __( 'Limit of this plugin: %d calls per day.', 'autonewshost' ), (int) $r['calls_limit'] ) );
		}
		return $lines;
	}

	/**
	 * Result of the keys-and-rights check as plain lines.
	 *
	 * @param array<string,mixed> $r Stored result of the provider's inspect().
	 * @return array<int,array{0:string,1:string}> Pairs of [kind ok|warn|bad|info, text].
	 */
	public static function rights_lines( array $r ): array {
		$provider = (string) ( $r['provider'] ?? '' );
		$verdict  = is_array( $r['verdict'] ?? null ) ? $r['verdict'] : null;
		if ( $verdict && ( empty( $verdict['ok'] ) || in_array( $provider, array( Gemini::id(), OpenRouter::id() ), true ) ) ) {
			return array( array( empty( $verdict['ok'] ) ? 'bad' : 'ok', (string) ( $verdict['text'] ?? '' ) ) ); // One sentence says it.
		}
		if ( 'openhands' === $provider ) {
			return self::openhands_rights_lines( $r );
		}
		if ( 'openai' === $provider || 'openai_compatible' === $provider ) {
			return self::openai_rights_lines( $r );
		}
		$lines = array();
		$kind  = (string) ( $r['kind'] ?? '' );
		if ( 'empty' === $kind ) {
			return array( array( 'bad', __( 'No key entered.', 'autonewshost' ) ) );
		}
		if ( 'admin' === $kind ) {
			return array( array( 'bad', __( 'Admin key: it manages the organization but cannot call Claude. Enter a normal API key from the Console.', 'autonewshost' ) ) );
		}
		if ( 'subscription' === $kind ) {
			return array( array( 'bad', __( 'This looks like a subscription sign-in token, not an API key. Enter an API key from the Console.', 'autonewshost' ) ) );
		}
		if ( isset( $r['error'] ) ) {
			return array( array( 'bad', (string) $r['error'] ) );
		}
		if ( empty( $r['valid'] ) ) {
			/* translators: %d: HTTP status */
			return array( array( 'bad', sprintf( __( 'Key rejected (HTTP %d).', 'autonewshost' ), (int) ( $r['http'] ?? 0 ) ) ) );
		}
		$lines[] = array( 'ok', __( 'API key accepted: it can call Claude.', 'autonewshost' ) );
		/* translators: %d: number of models */
		$lines[] = array( 'info', sprintf( _n( '%d model available.', '%d models available.', (int) ( $r['models'] ?? 0 ), 'autonewshost' ), (int) ( $r['models'] ?? 0 ) ) );
		if ( false === ( $r['model_found'] ?? null ) ) {
			/* translators: %s: model */
			$lines[] = array( 'bad', sprintf( __( 'The set model %s is not in the list of this key.', 'autonewshost' ), (string) $r['model'] ) );
		} elseif ( ! empty( $r['capabilities'] ) ) {
			/* translators: 1: model, 2: list of capabilities */
			$lines[] = array( 'info', sprintf( __( '%1$s can: %2$s.', 'autonewshost' ), (string) $r['model'], implode( ', ', array_map( static fn( $n ): string => str_replace( '_', ' ', (string) $n ), (array) $r['capabilities'] ) ) ) );
		}
		if ( Anthropic::retires_soon( (string) ( $r['retires_at'] ?? '' ), 90, (int) ( $r['checked'] ?? 0 ) ) ) {
			/* translators: %s: date */
			$lines[] = array( 'warn', sprintf( __( 'The set model is retired on %s. Switch to a newer one in time.', 'autonewshost' ), (string) $r['retires_at'] ) );
		}
		$agents = (string) ( $r['agents'] ?? 'unknown' );
		$env    = (string) ( $r['environments'] ?? 'unknown' );
		if ( 'yes' === $agents && 'yes' === $env ) {
			$lines[] = array( 'ok', __( 'Managed Agents (beta): access available (read only checked; nothing is created).', 'autonewshost' ) );
		} elseif ( 'no' === $agents || 'no' === $env ) {
			$lines[] = array( 'info', __( 'Managed Agents (beta): not enabled for this key.', 'autonewshost' ) );
		} else {
			$lines[] = array( 'info', __( 'Managed Agents (beta): could not be determined.', 'autonewshost' ) );
		}
		foreach ( (array) ( $r['rate'] ?? array() ) as $name => $value ) {
			$lines[] = array( 'info', str_replace( 'anthropic-ratelimit-', '', (string) $name ) . ': ' . (string) $value );
		}
		return $lines;
	}

	/**
	 * Keys and rights, read only.
	 *
	 * @param Connection $c Connection.
	 */
	private static function render_rights( Connection $c ): void {
		$result = Checks::get( $c->id, 'rights' );
		?>
		<h4><?php esc_html_e( 'Key and rights', 'autonewshost' ); ?></h4>
		<?php if ( null === $result ) : ?>
			<p class="description"><?php esc_html_e( 'Not checked yet. The check only reads (key, models, state of the connection) and costs nothing.', 'autonewshost' ); ?></p>
		<?php else : ?>
			<ul class="fc-rights">
				<?php foreach ( self::rights_lines( $result ) as $line ) : ?>
					<li class="fc-rights-<?php echo esc_attr( $line[0] ); ?>"><?php echo esc_html( ( 'ok' === $line[0] ? '✓ ' : ( 'bad' === $line[0] ? '✗ ' : ( 'warn' === $line[0] ? '⚠ ' : '' ) ) ) . $line[1] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p class="description">
				<?php
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Checked %s.', 'autonewshost' ), self::time( (int) ( $result['checked'] ?? 0 ) ) ) );
				?>
			</p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
			<input type="hidden" name="action" value="anh_nd_connection_check_rights">
			<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
			<?php wp_nonce_field( 'anh_nd_connection_check_rights' ); ?>
			<?php submit_button( __( 'Check key and rights', 'autonewshost' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * "Linked connectors (MCP)" of a provider tab, from the last stored check.
	 *
	 * @param Connection $c Connection.
	 */
	private static function render_connectors( Connection $c ): void {
		$result = Checks::get( $c->id, Connectors::KIND );
		?>
		<h4><?php esc_html_e( 'Linked connectors (MCP)', 'autonewshost' ); ?></h4>
		<?php if ( null === $result ) : ?>
			<p class="description"><?php esc_html_e( 'Not checked yet. The check only lists tools; it makes no model call and costs nothing.', 'autonewshost' ); ?></p>
		<?php else : ?>
			<ul class="fc-rights">
				<?php foreach ( Connectors::lines( $result ) as $line ) : ?>
					<li class="fc-rights-<?php echo esc_attr( $line[0] ); ?>"><?php echo esc_html( ( 'ok' === $line[0] ? '✓ ' : ( 'bad' === $line[0] ? '✗ ' : ( 'warn' === $line[0] ? '⚠ ' : '' ) ) ) . $line[1] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p class="description">
				<?php
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Checked %s.', 'autonewshost' ), self::time( (int) ( $result['checked'] ?? 0 ) ) ) );
				?>
			</p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
			<input type="hidden" name="action" value="anh_nd_connection_check_connectors">
			<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
			<?php wp_nonce_field( 'anh_nd_connection_check_connectors' ); ?>
			<?php submit_button( __( 'Check connectors', 'autonewshost' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
		if ( OpenHands::id() === $c->driver ) {
			\Autonewshost\Newsdesk\Connectors\Admin::render_openhands( $c, $result );
		}
		if ( OpenAI::id() === $c->driver ) {
			self::render_mcp_openai( $c );
		}
	}

	/**
	 * Paid test of the connector through OpenAI, only on a button.
	 *
	 * @param Connection $c Connection.
	 */
	private static function render_mcp_openai( Connection $c ): void {
		$result = Checks::get( $c->id, OpenAI::MCP_KIND );
		?>
		<h4><?php esc_html_e( 'Connector through OpenAI (costs a few tokens)', 'autonewshost' ); ?></h4>
		<?php if ( null !== $result ) : ?>
			<ul class="fc-rights">
				<?php foreach ( OpenAI::probe_lines( $result ) as $line ) : ?>
					<li class="fc-rights-<?php echo esc_attr( $line[0] ); ?>"><?php echo esc_html( ( 'ok' === $line[0] ? '✓ ' : ( 'bad' === $line[0] ? '✗ ' : ( 'warn' === $line[0] ? '⚠ ' : '' ) ) ) . $line[1] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p class="description">
				<?php
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Tested %s.', 'autonewshost' ), self::time( (int) ( $result['checked'] ?? 0 ) ) ) );
				?>
			</p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Not tested yet. This test makes one small call to OpenAI that imports the allowed tools; it uses tokens, counts as one check with tools today and respects the limits of this connection. It only runs when you press the button.', 'autonewshost' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
			<input type="hidden" name="action" value="anh_nd_connection_check_mcp_openai">
			<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
			<?php wp_nonce_field( 'anh_nd_connection_check_mcp_openai' ); ?>
			<?php submit_button( __( 'Test with OpenAI', 'autonewshost' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Currency and rate.
	 */
	private static function render_currency(): void {
		$code = Currency::code();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="anh_nd_connection_currency">
			<?php wp_nonce_field( 'anh_nd_connection_currency' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="fc-currency-code"><?php esc_html_e( 'Currency of limits', 'autonewshost' ); ?></label></th>
					<td>
						<select id="fc-currency-code" name="currency">
							<?php foreach ( Currency::supported() as $cur ) : ?>
								<option value="<?php echo esc_attr( $cur ); ?>" <?php selected( $code, $cur ); ?>><?php echo esc_html( $cur ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Preset from the language of the site. Providers bill in US dollars.', 'autonewshost' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="fc-currency-rate"><?php esc_html_e( 'Rate (units per 1 USD)', 'autonewshost' ); ?></label></th>
					<td>
						<input type="text" inputmode="decimal" class="small-text" id="fc-currency-rate" name="rate" value="<?php echo esc_attr( (string) Currency::rate( $code ) ); ?>">
						<p class="description">
							<?php
							/* translators: 1: currency, 2: rate, 3: date */
							printf( esc_html__( 'Now: 1 USD = %2$s %1$s, as of %3$s. Built-in approximate values are not updated automatically; there is no live lookup. Enter the current rate yourself. Amounts in the overview are approximations (≈).', 'autonewshost' ), esc_html( $code ), esc_html( self::num( Currency::rate( $code ), 4 ) ), esc_html( Currency::rate_date( $code ) ) );
							?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save currency', 'autonewshost' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Limits of the counter research that used to have no field: per story and day the number of
	 * searches and the amount, and the amount of the whole website per day.
	 */
	private static function render_evidence_limits(): void {
		$limit = Budget::evidence_limit();
		$daily = Budget::evidence_daily_limit();
		$code  = Currency::code();
		?>
		<h3 id="anh-evidence-limits"><?php esc_html_e( 'Limits of the counter research', 'autonewshost' ); ?></h3>
		<p class="description">
			<?php
			/* translators: 1: searches today, 2: amount today (approx.) */
			echo esc_html( sprintf( __( 'Today: %1$d searches, %2$s for search and article texts in total (approximate, converted from US dollars). Empty or 0 = no limit; each newsroom has a limit of its own, and so has each story.', 'autonewshost' ), Budget::evidence_searches_total_today(), Currency::format_usd( Budget::evidence_cost_total_today() ) ) );
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="anh_nd_connection_evidence_limits">
			<?php wp_nonce_field( 'anh_nd_connection_evidence_limits' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="anh-evidence-searches"><?php esc_html_e( 'Searches per story and day', 'autonewshost' ); ?></label></th>
					<td>
						<input type="number" min="0" max="500" step="1" class="small-text" id="anh-evidence-searches" name="evidence_searches" value="<?php echo esc_attr( (string) $limit['searches'] ); ?>">
						<p class="description"><?php esc_html_e( '0 = no limit. Only administrators reach this field.', 'autonewshost' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="anh-evidence-cost"><?php echo esc_html( sprintf( /* translators: %s: currency code */ __( 'Amount per story and day in %s', 'autonewshost' ), $code ) ); ?></label></th>
					<td>
						<input type="text" inputmode="decimal" class="small-text" id="anh-evidence-cost" name="evidence_cost" value="<?php echo esc_attr( $limit['cost'] ); ?>">
						<p class="description"><?php esc_html_e( 'Empty or 0 = no limit.', 'autonewshost' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="anh-evidence-daily-cost"><?php echo esc_html( sprintf( /* translators: %s: currency code */ __( 'Amount of the whole website per day in %s', 'autonewshost' ), $code ) ); ?></label></th>
					<td>
						<input type="text" inputmode="decimal" class="small-text" id="anh-evidence-daily-cost" name="evidence_daily_cost" value="<?php echo esc_attr( $daily['cost'] ); ?>">
						<p class="description"><?php esc_html_e( 'Empty or 0 = no limit. It applies on top of the amount of each story and of each newsroom.', 'autonewshost' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save limits', 'autonewshost' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * What each kind of connection sends where (mirrors "External services" in readme.txt).
	 */
	private static function render_services(): void {
		?>
		<h2 id="fc-services"><?php esc_html_e( 'External services', 'autonewshost' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Nothing is sent before you enter a key and switch a connection on.', 'autonewshost' ); ?></p>
		<?php foreach ( Repository::drivers() as $class ) : ?>
			<?php $info = $class::external_service(); ?>
			<details class="fc-service">
				<summary><?php echo esc_html( $info['name'] ); ?></summary>
				<p><?php echo esc_html( $info['purpose'] ); ?> <?php echo esc_html( $info['data'] ); ?>
					<?php if ( '' !== $info['terms_url'] ) : ?>
						<a href="<?php echo esc_url( $info['terms_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Terms', 'autonewshost' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $info['privacy_url'] ) : ?>
						<a href="<?php echo esc_url( $info['privacy_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy', 'autonewshost' ); ?></a>
					<?php endif; ?>
				</p>
			</details>
		<?php endforeach; ?>
		<?php
	}
}
