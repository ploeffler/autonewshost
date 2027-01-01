<?php
/**
 * Backend section "Connectors" of the Connections page: create connectors from the catalog, check them,
 * see today's use, set the total limit, and assign connectors to AI connections.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Connectors;

use Autonewshost\Newsdesk\AI\Checks;
use Autonewshost\Newsdesk\AI\Connectors as Inspect;
use Autonewshost\Newsdesk\AI\ToolCapable;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\Connections\Currency;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Connections\Secrets;
use Autonewshost\Newsdesk\Fetch\Failures;

defined( 'ABSPATH' ) || exit;

/**
 * Tokens are never printed: an empty field keeps the saved one.
 */
final class Admin {

	private const NOTICE = 'anh_nd_connections_notice';

	/**
	 * Registers the form actions.
	 */
	public static function register(): void {
		foreach ( array( 'add', 'save', 'delete', 'fetch', 'total', 'adopt', 'unblock' ) as $action ) {
			add_action( 'admin_post_anh_nd_connector_' . $action, array( self::class, 'action_' . $action ) );
		}
		add_action( 'anh_nd_oauth_signed_in', array( self::class, 'signed_in' ) );
		\Autonewshost\Newsdesk\OAuth\Admin::register();
	}

	/**
	 * After a sign-in: fetch the tools once.
	 *
	 * @param string $id Connector id.
	 */
	public static function signed_in( string $id ): void {
		$k = Repository::get( $id );
		if ( $k ) {
			ToolList::fetch( $k );
		}
	}

	// ---------------------------------------------------------------- pure parts.

	/**
	 * Applies a submitted form to a connector. An empty token field keeps the saved token.
	 * The address of a catalog service is not changed, so the token only goes where the catalog says.
	 *
	 * @param Connector           $k    Connector.
	 * @param array<string,mixed> $post Unslashed form data.
	 */
	public static function apply_post( Connector $k, array $post ): Connector {
		$f       = (array) ( $post['f'] ?? array() );
		$changes = array(
			'label'      => sanitize_text_field( (string) ( $post['label'] ?? $k->label ) ),
			'enabled'    => ! empty( $post['enabled'] ),
			'name'       => (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $f['name'] ?? $k->name ) ),
			'tools'      => self::posted_tools( $k, $post ),
			'per_day'    => max( 0, (int) ( $f['per_day'] ?? 0 ) ),
			'max_calls'  => max( 0, (int) ( $f['max_calls'] ?? 0 ) ),
			'cost_limit' => self::number( (string) ( $f['cost_limit'] ?? '' ) ),
			'run_cap'    => self::number( (string) ( $f['run_cap'] ?? '' ) ),
			'extended'   => ! empty( $post['extended'] ),
		);
		foreach ( array( 'search_tool', 'fetch_tool', 'map_tool' ) as $field ) {
			if ( isset( $f[ $field ] ) ) {
				$changes[ $field ] = ToolList::clean( (string) $f[ $field ] );
			}
		}
		if ( null === Catalog::get( $k->service ) || '' === (string) ( Catalog::get( $k->service )['url'] ?? '' ) ) {
			$changes['url'] = esc_url_raw( trim( (string) ( $f['url'] ?? $k->url ) ) );
		}
		if ( ! empty( $post['clear_token'] ) ) {
			$changes['token'] = '';
		} elseif ( '' !== trim( (string) ( $f['token'] ?? '' ) ) ) {
			$changes['token'] = sanitize_text_field( trim( (string) $f['token'] ) );
		}
		return $k->with( $changes );
	}

	/**
	 * The allowed tools of a submitted form: the ticked boxes (field "boxes" says the form had them),
	 * one of the buttons "All", "Only reading", "None", or the text field. Names stay unchanged.
	 *
	 * @param Connector           $k    Connector.
	 * @param array<string,mixed> $post Unslashed form data.
	 */
	private static function posted_tools( Connector $k, array $post ): string {
		if ( isset( $post['select'] ) && in_array( $post['select'], array( 'all', 'read', 'none' ), true ) ) {
			return implode( ',', ToolList::selection( $k->with( array( 'extended' => ! empty( $post['extended'] ) ) ), (string) $post['select'] ) );
		}
		$text = empty( $post['boxes'] ) ? (string) ( ( (array) ( $post['f'] ?? array() ) )['tools'] ?? '' ) : implode( ',', array_map( 'strval', (array) ( $post['tools'] ?? array() ) ) );
		return implode( ',', ToolList::names( $text ) );
	}

	/**
	 * A decimal number as text (empty when none).
	 *
	 * @param string $text Input.
	 */
	private static function number( string $text ): string {
		$text = str_replace( ',', '.', trim( $text ) );
		return is_numeric( $text ) && (float) $text > 0 ? (string) (float) $text : '';
	}

	/**
	 * New connector with the defaults of a catalog service ("custom" = empty).
	 *
	 * @param string $service Catalog key or "custom".
	 * @param string $label   Name, empty = name of the service.
	 */
	public static function new_connector( string $service, string $label = '' ): Connector {
		$def  = Catalog::get( $service );
		$name = $def ? (string) $def['name'] : __( 'Own connector', 'autonewshost' );
		return new Connector(
			'',
			$def ? $service : 'custom',
			'' !== trim( $label ) ? trim( $label ) : $name,
			false,
			$def ? (string) $def['url'] : '',
			$def ? sanitize_key( $service ) : 'tools',
			'',
			$def ? implode( ',', (array) $def['tools'] ) : '',
			0,
			5,
			'',
			$def ? (string) (float) ( $def['run_cap'] ?? 0.5 ) : '0.5'
		);
	}

	/**
	 * Warnings for the list (codes of AI\Connectors::lines()), without a network call.
	 *
	 * @param Connector $k Connector.
	 * @return string[] Lines of text.
	 */
	public static function warning_lines( Connector $k ): array {
		$key   = null !== FalConnector::connection( $k );
		$k     = $key ? $k : \Autonewshost\Newsdesk\OAuth\Link::placeholder( $k );
		$entry = Inspect::inspect_connector_offline( $k );
		$lines = array();
		foreach ( Inspect::lines(
			array(
				'mode'    => 'settings',
				'servers' => array( $entry ),
			)
		) as $line ) {
			if ( 'warn' === $line[0] ) {
				$lines[] = $line[1];
			}
		}
		$def = Catalog::get( $k->service );
		if ( ! $key && $def && 'oauth' === ( $def['auth'] ?? '' ) && ! ( \Autonewshost\Newsdesk\OAuth\Link::linked( $k->id ) && \Autonewshost\Newsdesk\OAuth\Store::get( $k->id )['token'] ) ) {
			$lines[] = __( 'This service needs a sign-in (OAuth). Sign in below; until then the connector stays off here (OpenHands can use it if it is set up there).', 'autonewshost' );
		}
		if ( $def && ! empty( $def['require_run_cap'] ) && (float) str_replace( ',', '.', $k->run_cap ) <= 0 ) {
			$lines[] = __( 'This service costs money per run: a highest price per run is required.', 'autonewshost' );
		}
		$failure = Failures::of( $k->id );
		if ( $failure ) {
			/* translators: 1: date and time, 2: reason. */
			$lines[] = sprintf( __( 'Last failure on %1$s: %2$s', 'autonewshost' ), wp_date( 'Y-m-d H:i', (int) ( $failure['at'] ?? 0 ) ), (string) ( $failure['reason'] ?? '' ) );
		}
		$listed_failure = ToolList::of( $k )['failed'] ?? null;
		if ( $listed_failure ) {
			/* translators: 1: date and time, 2: reason. */
			$lines[] = sprintf( __( 'Fetching the tools failed on %1$s: %2$s. The selection and the last list stay.', 'autonewshost' ), wp_date( 'Y-m-d H:i', (int) $listed_failure['at'] ), self::fetch_text( (string) $listed_failure['status'], (string) ( $listed_failure['reason'] ?? '' ) ) );
		}
		if ( 'tavily' === $k->service && $k->listed() && ! preg_grep( '/(^|[_.-])map$/i', $k->listed() ) ) {
			$lines[] = __( 'Without the tool tavily_map on the list, this connector finds no article addresses of a front page.', 'autonewshost' );
		}
		$dropped = array_diff( $k->listed(), $k->allowed(), $k->paid() );
		if ( $dropped ) {
			/* translators: %s: names of tools */
			$lines[] = sprintf( __( 'These tools are on the list but are not sent: %s. At fal, tools that cost money or change the library need the switch, and tools that delete are never sent.', 'autonewshost' ), Inspect::short_list( $dropped ) );
		}
		if ( null === $k->config() && $k->enabled ) {
			$lines[] = __( 'Not complete: it needs an https address, a token, allowed tools and all limits (checks per day, calls per check, cost per day). Until then it does not run.', 'autonewshost' );
		}
		return $lines;
	}

	/**
	 * Ids chosen in the form of an AI connection (at most three).
	 *
	 * @param array<string,mixed> $post Unslashed form data.
	 * @return string[]
	 */
	public static function posted_assignment( array $post ): array {
		$ids = array();
		foreach ( (array) ( $post['connectors'] ?? array() ) as $id ) {
			$id = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $id );
			if ( '' !== $id && null !== Repository::get( $id ) ) {
				$ids[] = $id;
			}
		}
		return array_slice( array_values( array_unique( $ids ) ), 0, Repository::MAX_PER_CONNECTION );
	}

	/**
	 * A connector from what an OpenHands agent reported about itself (no token, no address of its own: OpenHands
	 * keeps those). Limits stay empty, so the connector never runs through an API provider until the operator completes it.
	 *
	 * @param array<string,mixed> $server Entry of AI\Connectors::from_agent_report().
	 */
	public static function from_report( array $server ): Connector {
		$key = '';
		foreach ( Catalog::services() as $catalog_key => $def ) {
			if ( 0 === strcasecmp( (string) $def['name'], (string) ( $server['service'] ?? '' ) ) ) {
				$key = (string) $catalog_key;
			}
		}
		$def  = Catalog::get( $key );
		$name = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $server['name'] ?? '' ) );
		return new Connector(
			'',
			'' !== $key ? $key : 'custom',
			sprintf( /* translators: %s: name of the server */ __( '%s (from OpenHands)', 'autonewshost' ), (string) ( $server['name'] ?? '' ) ),
			true,
			$def ? (string) $def['url'] : '',
			'' !== $name ? $name : 'tools',
			'',
			implode( ',', ToolList::names( implode( ',', array_map( 'strval', (array) ( $server['names'] ?? array() ) ) ) ) ),
			0,
			5,
			'',
			$def ? (string) (float) ( $def['run_cap'] ?? 0.5 ) : '0.5'
		);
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
	 * Address of the section, with one connector open.
	 *
	 * @param string $id Connector.
	 */
	public static function url( string $id = '' ): string {
		return Backend::url( Backend::CONNECTIONS, 'connectors', '' === $id ? array() : array( 'connection' => $id ) );
	}

	/**
	 * Stores a notice and returns to the section.
	 *
	 * @param bool   $ok   Success.
	 * @param string $text Message.
	 * @param string $tab  Connector whose tab opens again.
	 */
	private static function back( bool $ok, string $text, string $tab = '' ): void {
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
	 * Posted connector.
	 */
	private static function posted(): ?Connector {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- called after guard().
		return Repository::get( isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '' );
	}

	/**
	 * Adds a connector from the catalog.
	 */
	public static function action_add(): void {
		self::guard( 'anh_nd_connector_add' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() ran.
		$service = isset( $_POST['service'] ) ? sanitize_key( wp_unslash( $_POST['service'] ) ) : '';
		$label   = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		// phpcs:enable
		if ( 'custom' !== $service && null === Catalog::get( $service ) ) {
			self::back( false, __( 'Unknown service.', 'autonewshost' ) );
		}
		$k = Repository::save( self::new_connector( $service, $label ) );
		self::back( true, __( 'Connector added. It stays off until you enter the token and set all limits.', 'autonewshost' ), $k->id );
	}

	/**
	 * Saves a connector.
	 */
	public static function action_save(): void {
		self::guard( 'anh_nd_connector_save' );
		$k = self::posted();
		if ( ! $k ) {
			self::back( false, __( 'Connector not found.', 'autonewshost' ) );
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- guard() ran; apply_post() sanitizes every field.
		$saved = Repository::save( self::apply_post( $k, wp_unslash( $_POST ) ) );
		Checks::forget( 'connector:' . $k->id );
		self::changed( $k->id );
		if ( self::new_token( $k, $saved ) ) {
			$status = ToolList::fetch( $saved );
			self::back( 'ok' === $status, __( 'Saved.', 'autonewshost' ) . ' ' . self::fetch_text( $status, self::failed_reason( $k ) ), $k->id );
		}
		self::back( true, __( 'Saved.', 'autonewshost' ), $k->id );
	}

	/**
	 * Removes a connector.
	 */
	public static function action_delete(): void {
		self::guard( 'anh_nd_connector_delete' );
		$k = self::posted();
		if ( $k ) {
			Repository::delete( $k->id );
			Checks::forget( 'connector:' . $k->id );
		}
		self::back( true, __( 'Connector removed.', 'autonewshost' ) );
	}

	/**
	 * "Fetch tools": lists the tools of a connector and keeps them (free of charge, no model call).
	 */
	public static function action_fetch(): void {
		self::guard( 'anh_nd_connector_fetch' );
		$k = self::posted();
		if ( ! $k ) {
			self::back( false, __( 'Connector not found.', 'autonewshost' ) );
			return;
		}
		$status = ToolList::fetch( $k );
		self::changed( $k->id );
		self::back( 'ok' === $status, self::fetch_text( $status, self::failed_reason( $k ) ), $k->id );
	}

	/**
	 * Whether a save brought a new token, so that the tools are fetched.
	 *
	 * @param Connector $before Connector before.
	 * @param Connector $after  Connector saved.
	 */
	public static function new_token( Connector $before, Connector $after ): bool {
		return '' !== $after->token && $after->token !== $before->token && 'https' === strtolower( (string) wp_parse_url( $after->url, PHP_URL_SCHEME ) );
	}

	/**
	 * Outcome of a fetch in words. What the server said stands in place of the general text, so that the
	 * status number and its own words are never lost.
	 *
	 * @param string $status Status of ToolList::fetch().
	 * @param string $reason What the server said, may be empty.
	 */
	public static function fetch_text( string $status, string $reason = '' ): string {
		$reason = trim( $reason );
		if ( '' !== $reason && ! in_array( $status, array( 'ok', 'empty', 'not_https', 'no_token' ), true ) ) {
			return $reason;
		}
		switch ( $status ) {
			case 'ok':
				return __( 'Tools fetched.', 'autonewshost' );
			case 'empty':
				return __( 'The server offers no tools.', 'autonewshost' );
			case 'rejected':
				return __( 'The server rejected the token.', 'autonewshost' );
			case 'busy':
				return __( 'The service is slowing down. Try again later.', 'autonewshost' );
			case 'down':
				return __( 'The service is disturbed.', 'autonewshost' );
			case 'unknown_session':
				return __( 'The server does not know the session or the address any more.', 'autonewshost' );
			case 'unreachable':
				return __( 'The server is not reachable.', 'autonewshost' );
			case 'not_https':
				return __( 'The address is not https.', 'autonewshost' );
			case 'no_token':
				return __( 'No token or sign-in yet.', 'autonewshost' );
		}
		return __( 'The server sent no usable tool list.', 'autonewshost' );
	}

	/**
	 * What the server said at the last failed fetch of a connector.
	 *
	 * @param Connector $k Connector.
	 */
	private static function failed_reason( Connector $k ): string {
		return (string) ( ToolList::of( $k )['failed']['reason'] ?? '' );
	}

	/**
	 * Takes a server the OpenHands agent reported over as a connector and assigns it to that connection.
	 */
	public static function action_adopt(): void {
		self::guard( 'anh_nd_connector_adopt' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() ran.
		$conn  = Connections::get( isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '' );
		$index = isset( $_POST['server'] ) ? (int) $_POST['server'] : -1;
		// phpcs:enable
		$result = $conn ? Checks::get( $conn->id, Inspect::KIND ) : null;
		$server = $result['servers'][ $index ] ?? null;
		if ( ! $conn || 'agent' !== ( $result['mode'] ?? '' ) || ! is_array( $server ) ) {
			self::back( false, __( 'Nothing to take over. Check the connectors first.', 'autonewshost' ) );
			return;
		}
		$ids = Repository::assigned_ids( $conn );
		if ( count( $ids ) >= Repository::MAX_PER_CONNECTION ) {
			self::back( false, __( 'This connection has three connectors already.', 'autonewshost' ) );
			return;
		}
		$k = Repository::save( self::from_report( $server ) );
		ToolList::store(
			$k,
			array_map(
				static fn( string $name ): array => array(
					'name'        => $name,
					'description' => '',
					'read'        => null,
					'destructive' => null,
				),
				$k->listed()
			)
		);
		Connections::save( Repository::assign( $conn, array_merge( $ids, array( $k->id ) ) ) );
		self::back( true, __( 'Taken over as a connector and assigned to this connection. Enter token and limits only if an API provider should use it too.', 'autonewshost' ) );
	}

	/**
	 * A connector was saved: its old failure no longer says anything, and a search that was switched
	 * off after failures may try again.
	 *
	 * @param string $id Connector id.
	 */
	public static function changed( string $id ): void {
		Failures::forget( $id );
		Budget::record_evidence_success();
	}

	/**
	 * "Switch on again": lifts the block of the counter research after failures.
	 */
	public static function action_unblock(): void {
		self::guard( 'anh_nd_connector_unblock' );
		Budget::record_evidence_success();
		self::back( true, __( 'The search of the counter research is switched on again.', 'autonewshost' ) );
	}

	/**
	 * Saves the total limit over all connectors.
	 */
	public static function action_total(): void {
		self::guard( 'anh_nd_connector_total' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() ran.
		$checks = isset( $_POST['total_checks'] ) ? (int) $_POST['total_checks'] : 0;
		$cost   = isset( $_POST['total_cost'] ) ? self::number( sanitize_text_field( wp_unslash( $_POST['total_cost'] ) ) ) : '';
		// phpcs:enable
		Budget::set_total_limit( $checks, $cost );
		self::back( true, __( 'Total limit saved.', 'autonewshost' ) );
	}

	// ---------------------------------------------------------------- output.

	/**
	 * Today's use of a connector as one line.
	 *
	 * @param Connector $k Connector.
	 */
	public static function usage_line( Connector $k ): string {
		$config = $k->config();
		if ( null === $config ) {
			return __( 'Off or not complete.', 'autonewshost' );
		}
		/* translators: 1: checks today, 2: checks allowed, 3: cost so far (approx.), 4: cost limit (approx.) */
		return sprintf( __( 'Today: %1$d of %2$d checks, %3$s of %4$s (approximate, converted from US dollars).', 'autonewshost' ), Budget::used_today( $k ), $config['per_day'], Currency::format_usd( Budget::cost_today( $k ) ), Currency::format_usd( $config['cost_limit_usd'] ) );
	}

	/**
	 * Renders the section.
	 */
	public static function render(): void {
		$all = Repository::all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects a tab only.
		$tab = isset( $_GET['connection'] ) ? sanitize_key( wp_unslash( $_GET['connection'] ) ) : '';
		$sel = self::selected_id( $all, $tab );
		?>
		<p class="description"><?php esc_html_e( 'A connector is a tool server (MCP) an AI provider may use while it checks an event, for example to search the web. Each connector has its own token, a list of allowed tools and limits, and is assigned to the AI connections that may use it (in the tab of the connection, at most three). Findings of connectors are only hints: evidence counts only from texts the plugin has stored. The token is sent to the AI provider the connector is assigned to. Without all limits a connector does not run.', 'autonewshost' ); ?></p>
		<?php self::render_block(); ?>
		<?php if ( ! $all ) : ?>
			<p><?php esc_html_e( 'No connector yet.', 'autonewshost' ); ?></p>
		<?php else : ?>
			<div class="fc-tabs-group fc-tabs-server" data-selected="<?php echo esc_attr( $sel ); ?>">
				<ul class="fc-tablist" role="tablist" aria-label="<?php esc_attr_e( 'Connectors', 'autonewshost' ); ?>">
					<?php foreach ( $all as $k ) : ?>
						<li role="presentation">
							<a role="tab" href="<?php echo esc_url( self::url( $k->id ) ); ?>" id="fc-conn-tab-<?php echo esc_attr( $k->id ); ?>" aria-controls="fc-conn-<?php echo esc_attr( $k->id ); ?>" data-id="<?php echo esc_attr( $k->id ); ?>" aria-selected="<?php echo esc_attr( $k->id === $sel ? 'true' : 'false' ); ?>"<?php echo $k->id === $sel ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $k->label ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php foreach ( $all as $k ) : ?>
					<?php self::render_connector( $k, $k->id === $sel ); ?>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php self::render_add(); ?>
		<?php self::render_total(); ?>
		<?php
	}

	/**
	 * Notice with the button while the counter research is switched off after failures.
	 */
	private static function render_block(): void {
		if ( ! Budget::evidence_off() ) {
			return;
		}
		$reason = Budget::evidence_reason();
		?>
		<div class="notice notice-warning inline">
			<p>
				<?php
				/* translators: %s: date and time. */
				echo esc_html( sprintf( __( 'The search of the counter research is switched off after several failures in a row, for all newsrooms, until %s. Limits and costs of today stay counted.', 'autonewshost' ), wp_date( 'Y-m-d H:i', Budget::evidence_off_until() ) ) );
				echo '' === $reason ? '' : '<br>' . esc_html( $reason );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="anh_nd_connector_unblock">
				<?php wp_nonce_field( 'anh_nd_connector_unblock' ); ?>
				<p><?php submit_button( __( 'Switch on again', 'autonewshost' ), 'secondary', 'submit', false ); ?></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Connector whose tab is open: the one asked for, else the first.
	 *
	 * @param Connector[] $all Connectors.
	 * @param string      $tab Connector id from the address.
	 */
	public static function selected_id( array $all, string $tab ): string {
		foreach ( $all as $k ) {
			if ( $k->id === $tab ) {
				return $k->id;
			}
		}
		return $all ? $all[0]->id : '';
	}

	/**
	 * One connector with its form, check result and buttons.
	 *
	 * @param Connector $k        Connector.
	 * @param bool      $selected Whether its tab is open (the others are hidden, also without JavaScript).
	 */
	private static function render_connector( Connector $k, bool $selected = true ): void {
		$def   = Catalog::get( $k->service );
		$fixed = $def && '' !== (string) ( $def['url'] ?? '' );
		$list  = ToolList::of( $k );
		$users = array();
		foreach ( Connections::all() as $conn ) {
			if ( in_array( $k->id, Repository::assigned_ids( $conn ), true ) ) {
				$users[] = $conn->label;
			}
		}
		$id  = 'fc-conn-' . $k->id;
		$fal = FalConnector::connection( $k );
		?>
		<section class="fc-panel" role="tabpanel" id="<?php echo esc_attr( $id ); ?>" aria-labelledby="fc-conn-tab-<?php echo esc_attr( $k->id ); ?>"<?php echo $selected ? '' : ' hidden'; ?>>
			<h3><?php echo esc_html( $k->label ); ?> <small>(<?php echo esc_html( $def ? (string) $def['name'] : __( 'own connector', 'autonewshost' ) ); ?>)</small></h3>
			<p>
				<?php echo esc_html( self::usage_line( $k ) ); ?><br>
				<?php echo $users ? esc_html( sprintf( /* translators: %s: names of AI connections */ __( 'Assigned to: %s', 'autonewshost' ), implode( ', ', $users ) ) ) : esc_html__( 'Not assigned to any AI connection.', 'autonewshost' ); ?>
			</p>
			<?php foreach ( self::warning_lines( $k ) as $line ) : ?>
				<div class="notice notice-warning inline"><p>⚠ <?php echo esc_html( $line ); ?></p></div>
			<?php endforeach; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="anh_nd_connector_save">
				<input type="hidden" name="id" value="<?php echo esc_attr( $k->id ); ?>">
				<?php wp_nonce_field( 'anh_nd_connector_save' ); ?>
				<button type="submit" class="screen-reader-text" tabindex="-1" aria-hidden="true"><?php esc_html_e( 'Save', 'autonewshost' ); ?></button><?php // Enter saves; without it the button "All" would be the first one. ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-label"><?php esc_html_e( 'Name', 'autonewshost' ); ?></label></th>
						<td><input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>-label" name="label" value="<?php echo esc_attr( $k->label ); ?>"></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Switched on', 'autonewshost' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $k->enabled ); ?>> <?php esc_html_e( 'Allow this connector (switching off keeps the token)', 'autonewshost' ); ?></label></td></tr>
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-url"><?php esc_html_e( 'Server address (https)', 'autonewshost' ); ?></label></th>
						<td><?php if ( $fixed ) : ?>
							<code><?php echo esc_html( $k->url ); ?></code>
						<?php else : ?>
							<input type="url" class="regular-text" id="<?php echo esc_attr( $id ); ?>-url" name="f[url]" value="<?php echo esc_attr( $k->url ); ?>">
						<?php endif; ?></td></tr>
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-name"><?php esc_html_e( 'Name of the server', 'autonewshost' ); ?></label></th>
						<td><input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>-name" name="f[name]" value="<?php echo esc_attr( $k->name ); ?>"></td></tr>
					<?php if ( $fal ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Sign-in', 'autonewshost' ); ?></th>
						<td>
							<?php
							/* translators: %s: name of the fal connection */
							echo esc_html( sprintf( __( 'Uses the key of the fal connection "%s". No token or sign-in of its own is needed. The key is sent to every AI provider this connector is assigned to.', 'autonewshost' ), $fal->label ) );
							?>
						</td></tr>
					<?php else : ?>
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-token"><?php esc_html_e( 'Token (bearer)', 'autonewshost' ); ?></label></th>
						<td><input type="password" class="regular-text" id="<?php echo esc_attr( $id ); ?>-token" name="f[token]" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' === $k->token ? '' : __( 'saved – leave empty to keep it', 'autonewshost' ) ); ?>">
						<?php if ( '' !== $k->token ) : ?>
							<label><input type="checkbox" name="clear_token" value="1"> <?php esc_html_e( 'Delete the saved token', 'autonewshost' ); ?></label>
						<?php endif; ?></td></tr>
					<?php endif; ?>
					<?php self::render_tools( $k, $list, $id ); ?>
					<?php if ( FalConnector::applies( $k ) ) : ?>
					<tr><th scope="row"><?php esc_html_e( 'Paid and changing tools', 'autonewshost' ); ?></th>
						<td><label><input type="checkbox" name="extended" value="1" <?php checked( $k->extended ); ?>> <?php esc_html_e( 'Allow tools on the list that cost money or change the library', 'autonewshost' ); ?></label>
							<p class="description">
								<?php
								/* translators: 1: tools that change something, 2: tools that cost money */
								echo esc_html( sprintf( __( 'Changing: %1$s. Paid: %2$s. Paid tools only run with Ollama and OpenAI-compatible connections, within the limits for fal pictures; each run counts with the highest price per run, the real price at fal can differ. Tools that delete are never sent.', 'autonewshost' ), implode( ', ', FalConnector::CHANGE ), implode( ', ', FalConnector::PAID ) ) );
								?>
							</p></td></tr>
					<?php endif; ?>
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-day"><?php esc_html_e( 'Checks with this connector per day (0 = off)', 'autonewshost' ); ?></label></th>
						<td><input type="number" min="0" step="1" class="small-text" id="<?php echo esc_attr( $id ); ?>-day" name="f[per_day]" value="<?php echo esc_attr( (string) $k->per_day ); ?>"></td></tr>
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-calls"><?php esc_html_e( 'Most tool calls in one check (0 = off)', 'autonewshost' ); ?></label></th>
						<td><input type="number" min="0" step="1" class="small-text" id="<?php echo esc_attr( $id ); ?>-calls" name="f[max_calls]" value="<?php echo esc_attr( (string) $k->max_calls ); ?>"></td></tr>
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-cost"><?php echo esc_html( sprintf( /* translators: %s: currency code */ __( 'Cost limit per day in %s (empty = connector stays off)', 'autonewshost' ), Currency::code() ) ); ?></label></th>
						<td><input type="text" inputmode="decimal" class="small-text" id="<?php echo esc_attr( $id ); ?>-cost" name="f[cost_limit]" value="<?php echo esc_attr( $k->cost_limit ); ?>"></td></tr>
					<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-cap"><?php esc_html_e( 'Highest price of one service run in US dollars (told to the model; Apify: maxTotalChargeUsd)', 'autonewshost' ); ?></label></th>
						<td><input type="text" inputmode="decimal" class="small-text" id="<?php echo esc_attr( $id ); ?>-cap" name="f[run_cap]" value="<?php echo esc_attr( $k->run_cap ); ?>"></td></tr>
				</table>
				<?php submit_button( __( 'Save', 'autonewshost' ), 'primary', 'submit', false ); ?>
			</form>
			<?php
			// A sign-in stored earlier stays, so it can still be revoked here.
			if ( ! $fal || \Autonewshost\Newsdesk\OAuth\Link::linked( $k->id ) ) {
				\Autonewshost\Newsdesk\OAuth\Admin::render_box( $k );
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
				<input type="hidden" name="action" value="anh_nd_connector_fetch">
				<input type="hidden" name="id" value="<?php echo esc_attr( $k->id ); ?>">
				<?php wp_nonce_field( 'anh_nd_connector_fetch' ); ?>
				<?php submit_button( __( 'Fetch tools (free of charge)', 'autonewshost' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
				<input type="hidden" name="action" value="anh_nd_connector_delete">
				<input type="hidden" name="id" value="<?php echo esc_attr( $k->id ); ?>">
				<?php wp_nonce_field( 'anh_nd_connector_delete' ); ?>
				<?php submit_button( __( 'Remove this connector', 'autonewshost' ), 'delete', 'submit', false ); ?>
			</form>
		</section>
		<?php
	}

	/**
	 * Rows of the settings table: the allowed tools. Without a fetched list a text field, else one
	 * check box per tool.
	 *
	 * @param Connector           $k    Connector.
	 * @param array<string,mixed> $fetched Entry of ToolList::of().
	 * @param string              $id   Prefix of the element ids.
	 */
	public static function render_tools( Connector $k, array $fetched, string $id ): void {
		if ( ! isset( $fetched['at'] ) ) {
			?>
			<tr><th scope="row"><label for="<?php echo esc_attr( $id ); ?>-tools"><?php esc_html_e( 'Allowed tools, comma separated (only these can run)', 'autonewshost' ); ?></label></th>
				<td><input type="text" class="large-text" id="<?php echo esc_attr( $id ); ?>-tools" name="f[tools]" value="<?php echo esc_attr( $k->tools ); ?>">
					<p class="description"><?php esc_html_e( '"Fetch tools" reads the names from the server, to tick them.', 'autonewshost' ); ?></p></td></tr>
			<?php
			return;
		}
		$fetcheded = $k->listed();
		$offered   = (array) ToolList::offered( $k );
		$allowed   = array_intersect( array_merge( $k->allowed(), $k->paid() ), $offered );
		$risky     = ToolList::risky( $k, $allowed );
		$tools     = (array) $fetched['tools'];
		// Ticked names the server no longer offers stay visible, so saving does not drop them unseen.
		foreach ( array_diff( $fetcheded, $offered ) as $name ) {
			$tools[] = array(
				'name' => $name,
				'gone' => true,
			);
		}
		$kinds = array(
			'read'    => __( 'reading', 'autonewshost' ),
			'change'  => __( 'changing', 'autonewshost' ),
			'paid'    => __( 'costs money', 'autonewshost' ),
			'unknown' => __( 'unknown', 'autonewshost' ),
		);
		?>
		<tr><th scope="row"><?php esc_html_e( 'Allowed tools (only these can run)', 'autonewshost' ); ?></th>
			<td>
				<p>
					<?php
					/* translators: 1: number of allowed tools, 2: number of tools the server offers, 3: date and time. */
					echo esc_html( sprintf( __( '%1$d of %2$d tools allowed. List fetched %3$s.', 'autonewshost' ), count( $allowed ), count( $offered ), wp_date( 'Y-m-d H:i', (int) $fetched['at'] ) ) );
					?>
				</p>
				<?php if ( $risky ) : ?>
					<p>⚠ <?php echo esc_html( sprintf( /* translators: %s: names of tools */ __( 'Allowed tools that can change or delete data or cost money: %s', 'autonewshost' ), Inspect::short_list( $risky ) ) ); ?></p>
					<?php if ( 'elevenlabs' === $k->service ) : ?>
						<p><?php esc_html_e( 'Tools of ElevenLabs can use up credits of your plan. The cost limits count dollars, not credits; only the number of calls is limited.', 'autonewshost' ); ?></p>
					<?php endif; ?>
					<?php if ( count( $risky ) > 5 ) : ?>
						<details><summary><?php esc_html_e( 'Show all of them', 'autonewshost' ); ?></summary><p><?php echo esc_html( implode( ', ', $risky ) ); ?></p></details>
					<?php endif; ?>
				<?php endif; ?>
				<p>
					<button type="submit" class="button" name="select" value="all"><?php esc_html_e( 'All', 'autonewshost' ); ?></button>
					<button type="submit" class="button" name="select" value="read"><?php esc_html_e( 'Only reading ones', 'autonewshost' ); ?></button>
					<button type="submit" class="button" name="select" value="none"><?php esc_html_e( 'None', 'autonewshost' ); ?></button>
				</p>
				<input type="hidden" name="boxes" value="1">
				<div style="max-height:24em;overflow:auto">
					<?php foreach ( $tools as $tool ) : ?>
						<?php
						$name = (string) $tool['name'];
						$lock = ToolList::lock( $k, $name );
						$on   = in_array( $name, $fetcheded, true );
						$mark = array( ! empty( $tool['gone'] ) ? __( 'no longer offered', 'autonewshost' ) : $kinds[ ToolList::kind( $k, $tool ) ] );
						if ( in_array( $name, (array) ( $fetched['new'] ?? array() ), true ) ) {
							$mark[] = __( 'new', 'autonewshost' );
						}
						if ( 'never' === $lock ) {
							$mark[] = __( 'never sent', 'autonewshost' );
						} elseif ( 'switch' === $lock ) {
							$mark[] = __( 'needs the switch below', 'autonewshost' );
						}
						?>
						<label style="display:block">
							<input type="checkbox" name="tools[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( $on && 'never' !== $lock ); ?> <?php disabled( 'never' === $lock ); ?>>
							<code><?php echo esc_html( $name ); ?></code>
							<em>(<?php echo esc_html( implode( ', ', $mark ) ); ?>)</em>
							<?php if ( '' !== (string) ( $tool['description'] ?? '' ) ) : ?>
								<span class="description"><?php echo esc_html( (string) $tool['description'] ); ?></span>
							<?php endif; ?>
						</label>
					<?php endforeach; ?>
				</div>
			</td></tr>
		<?php
		if ( isset( Catalog::get( $k->service )['uses'] ) ) {
			return;
		}
		foreach ( array(
			'search_tool' => __( 'Tool for the web search', 'autonewshost' ),
			'fetch_tool'  => __( 'Tool for the page text', 'autonewshost' ),
			'map_tool'    => __( 'Tool for the addresses of a site', 'autonewshost' ),
		) as $field => $label ) :
			?>
			<tr><th scope="row"><label for="<?php echo esc_attr( $id . '-' . $field ); ?>"><?php echo esc_html( $label ); ?></label></th>
				<td><select id="<?php echo esc_attr( $id . '-' . $field ); ?>" name="f[<?php echo esc_attr( $field ); ?>]">
					<option value=""><?php esc_html_e( 'none', 'autonewshost' ); ?></option>
					<?php foreach ( $offered as $name ) : ?>
						<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $k->{$field}, $name ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
			<?php
		endforeach;
	}

	/**
	 * Form "Add a connector".
	 */
	private static function render_add(): void {
		?>
		<h3><?php esc_html_e( 'Add a connector', 'autonewshost' ); ?></h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="anh_nd_connector_add">
			<?php wp_nonce_field( 'anh_nd_connector_add' ); ?>
			<label for="fc-conn-service" class="screen-reader-text"><?php esc_html_e( 'Service', 'autonewshost' ); ?></label>
			<select id="fc-conn-service" name="service">
				<?php foreach ( Catalog::offered() as $key => $def ) : ?>
					<option value="<?php echo esc_attr( (string) $key ); ?>"><?php echo esc_html( (string) $def['name'] ); ?></option>
				<?php endforeach; ?>
				<option value="custom"><?php esc_html_e( 'Own connector (any https address)', 'autonewshost' ); ?></option>
			</select>
			<label for="fc-conn-label" class="screen-reader-text"><?php esc_html_e( 'Name', 'autonewshost' ); ?></label>
			<input type="text" id="fc-conn-label" name="label" class="regular-text" placeholder="<?php esc_attr_e( 'Name (optional)', 'autonewshost' ); ?>">
			<?php submit_button( __( 'Add', 'autonewshost' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Total limit over all connectors, with today's use.
	 */
	private static function render_total(): void {
		$total = Budget::total_limit();
		?>
		<h3><?php esc_html_e( 'Total limit of all connectors', 'autonewshost' ); ?></h3>
		<p class="description">
			<?php
			/* translators: 1: checks today, 2: cost today (approx.) */
			echo esc_html( sprintf( __( 'Today: %1$d checks, %2$s (approximate, converted from US dollars). The total limit applies on top of the limits of each connector. 0 or empty = no extra cap.', 'autonewshost' ), Budget::total_used_today(), Currency::format_usd( Budget::total_cost_today() ) ) );
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="anh_nd_connector_total">
			<?php wp_nonce_field( 'anh_nd_connector_total' ); ?>
			<label><?php esc_html_e( 'Checks per day', 'autonewshost' ); ?> <input type="number" min="0" step="1" class="small-text" name="total_checks" value="<?php echo esc_attr( (string) $total['checks'] ); ?>"></label>
			<label><?php echo esc_html( sprintf( /* translators: %s: currency code */ __( 'Cost per day in %s', 'autonewshost' ), Currency::code() ) ); ?> <input type="text" inputmode="decimal" class="small-text" name="total_cost" value="<?php echo esc_attr( $total['cost'] ); ?>"></label>
			<?php submit_button( __( 'Save', 'autonewshost' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Table row "Connectors of this connection" for the tab of an AI connection.
	 *
	 * @param Connection        $c            AI connection.
	 * @param class-string|null $driver_class Driver class of the connection.
	 */
	public static function render_assignment_row( Connection $c, ?string $driver_class ): void {
		$all      = Repository::all();
		$assigned = Repository::assigned_ids( $c );
		$capable  = null !== $driver_class && is_subclass_of( $driver_class, ToolCapable::class );
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Connectors of this connection', 'autonewshost' ); ?></th>
			<td>
				<?php if ( ! $all ) : ?>
					<p class="description"><?php esc_html_e( 'No connector yet. Add one in the section "Connectors".', 'autonewshost' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $all as $k ) : ?>
					<label style="display:block"><input type="checkbox" name="connectors[]" value="<?php echo esc_attr( $k->id ); ?>" <?php checked( in_array( $k->id, $assigned, true ) ); ?>> <?php echo esc_html( $k->label ); ?><?php echo $k->enabled ? '' : ' (' . esc_html__( 'off', 'autonewshost' ) . ')'; ?></label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'At most three. Default: none. The token of each connector is sent to this provider.', 'autonewshost' ); ?></p>
				<?php if ( \Autonewshost\Newsdesk\AI\OpenHands::class === $driver_class ) : ?>
					<p class="description"><?php esc_html_e( 'For OpenHands the choice is a permission: the agent is told to use only these connectors. The servers and tokens stay in OpenHands.', 'autonewshost' ); ?></p>
				<?php elseif ( ! $capable ) : ?>
					<p class="description"><?php esc_html_e( 'Not effective yet for this provider: the choice is saved but no connector runs.', 'autonewshost' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * OpenHands: what the agent may use (permission, not a setting OpenHands can be given), and the take-over of reported servers.
	 *
	 * @param Connection               $c      OpenHands connection.
	 * @param array<string,mixed>|null $result Stored result of "Check connectors".
	 */
	public static function render_openhands( Connection $c, ?array $result ): void {
		$agent   = new \Autonewshost\Newsdesk\AI\OpenHands( $c );
		$allowed = $agent->allowed_connectors();
		?>
		<h4><?php esc_html_e( 'Permission for the agent', 'autonewshost' ); ?></h4>
		<p class="description">
			<?php
			if ( '1' !== $c->get( 'tools' ) ) {
				esc_html_e( 'Tools are off for this connection: the agent is told to use none. The assigned connectors are only shown.', 'autonewshost' );
			} elseif ( null === $allowed ) {
				esc_html_e( 'No connector is assigned: the agent may use every connector set up in OpenHands.', 'autonewshost' );
			} elseif ( ! $allowed ) {
				esc_html_e( 'The assigned connectors allow no tool or are switched off: the agent is told to use none.', 'autonewshost' );
			} else {
				$names = array();
				foreach ( $allowed as $entry ) {
					$names[] = $entry['name'] . ' (' . implode( ', ', $entry['tools'] ) . ')';
				}
				/* translators: %s: connectors and their tools */
				echo esc_html( sprintf( __( 'The agent is told to use only: %s. OpenHands keeps the servers and tokens itself; the plugin cannot enforce this there and the limits of the connectors do not apply to it.', 'autonewshost' ), implode( '; ', $names ) ) );
			}
			?>
		</p>
		<?php if ( $agent->permission_changed() ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'The permission changed after the last "Initialize". The agent only learns it with the next initialization.', 'autonewshost' ); ?></p></div>
		<?php endif; ?>
		<?php
		if ( 'agent' !== ( $result['mode'] ?? '' ) ) {
			return;
		}
		$have = array_map( static fn( Connector $k ): string => $k->name, Repository::assigned( $c ) );
		foreach ( (array) $result['servers'] as $index => $server ) {
			$name = (string) ( $server['name'] ?? '' );
			if ( '' === $name || in_array( preg_replace( '/[^A-Za-z0-9_-]/', '', $name ), $have, true ) ) {
				continue;
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
				<input type="hidden" name="action" value="anh_nd_connector_adopt">
				<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
				<input type="hidden" name="server" value="<?php echo esc_attr( (string) $index ); ?>">
				<?php wp_nonce_field( 'anh_nd_connector_adopt' ); ?>
				<?php submit_button( sprintf( /* translators: %s: name of the server */ __( 'Take over "%s" as a connector (no token)', 'autonewshost' ), $name ), 'secondary', 'submit', false ); ?>
			</form>
			<?php
		}
	}
}
