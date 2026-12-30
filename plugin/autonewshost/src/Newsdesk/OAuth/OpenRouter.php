<?php
/**
 * Sign-in at OpenRouter with PKCE: instead of a token it hands out an API key, which is stored
 * like an entered one, encrypted in the connection. OpenRouter needs no registration of the site.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\OAuth;

use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\AI\Checks;
use Autonewshost\Newsdesk\AI\OpenRouter as Driver;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository;
use Autonewshost\Newsdesk\Connections\StatusStore;

defined( 'ABSPATH' ) || exit;

/**
 * Begin, return and the box on the connection. Same rules as Link: the state belongs to one
 * user, ends after ten minutes and works once.
 */
final class OpenRouter {

	private const AUTHORIZE = 'https://openrouter.ai/auth';
	private const EXCHANGE  = Driver::BASE . '/auth/keys';
	private const START     = 'anh_nd_openrouter_start';
	private const RETURNS   = 'anh_nd_openrouter_return';

	/**
	 * Exchange POST: fn( string $url, array $body ): array{status:int,data:?array}.
	 *
	 * @var callable
	 */
	private $json;

	/**
	 * Constructor.
	 *
	 * @param callable|null $json Exchange POST.
	 */
	public function __construct( ?callable $json = null ) {
		$this->json = $json ?? array( Session::class, 'wp_json' );
	}

	/**
	 * Registers the form actions.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::START, array( self::class, 'action_start' ) );
		add_action( 'admin_post_' . self::RETURNS, array( self::class, 'action_return' ) );
	}

	/**
	 * Return address in the admin.
	 */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=' . self::RETURNS );
	}

	/**
	 * Why nobody can sign in on this site, null if it works.
	 *
	 * @return string|null Error code.
	 */
	public static function obstacle(): ?string {
		if ( 'https' !== strtolower( (string) wp_parse_url( self::redirect_uri(), PHP_URL_SCHEME ) ) ) {
			return 'https';
		}
		return function_exists( 'openssl_encrypt' ) ? null : 'encrypt';
	}

	/**
	 * Begins a sign-in and returns the address for the browser.
	 *
	 * @param Connection $c       Connection that gets the key.
	 * @param int        $user_id Admin who signs in.
	 * @return array{url:string}|array{error:string}
	 */
	public function begin( Connection $c, int $user_id ): array {
		if ( Driver::id() !== $c->driver || '' === $c->id ) {
			return array( 'error' => 'connection' );
		}
		$obstacle = self::obstacle();
		if ( null !== $obstacle ) {
			return array( 'error' => $obstacle );
		}
		$verifier = Pkce::verifier();
		$state    = Pkce::state();
		set_transient(
			self::pending_key( $state ),
			array(
				'id'       => $c->id,
				'verifier' => $verifier,
				'user'     => $user_id,
				'until'    => time() + Link::PENDING_SECONDS,
			),
			Link::PENDING_SECONDS
		);
		$args = array(
			'callback_url'          => self::redirect_uri(),
			'code_challenge'        => Pkce::challenge( $verifier ),
			'code_challenge_method' => 'S256',
			'state'                 => $state,
			'key_label'             => 'AutoNewsHost',
		);
		return array( 'url' => self::AUTHORIZE . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) );
	}

	/**
	 * Finishes a sign-in: exchanges the code for a key and stores it in the connection.
	 *
	 * @param array<string,mixed> $query   Query values (unslashed).
	 * @param int                 $user_id Current admin.
	 * @param int                 $now     Time.
	 * @return array{id:string}|array{error:string,id?:string}
	 */
	public function finish( array $query, int $user_id, int $now ): array {
		$query   = array_filter( $query, 'is_string' );
		$state   = $query['state'] ?? '';
		$pending = '' !== $state ? get_transient( self::pending_key( $state ) ) : false;
		if ( ! is_array( $pending ) || (int) $pending['user'] !== $user_id || (int) $pending['until'] < $now ) {
			// When the sign-in is refused, OpenRouter does not send the state back.
			return array( 'error' => '' === $state && empty( $query['code'] ) ? 'access_denied' : 'state' );
		}
		if ( ! delete_transient( self::pending_key( $state ) ) ) { // One use only, also for two requests at once.
			return array( 'error' => 'state' );
		}
		$id   = (string) $pending['id'];
		$read = Flow::callback( $query, $state );
		if ( isset( $read['error'] ) ) {
			return array(
				'error' => $read['error'],
				'id'    => $id,
			);
		}
		$answer = ( $this->json )(
			self::EXCHANGE,
			array(
				'code'                  => $read['code'],
				'code_verifier'         => (string) $pending['verifier'],
				'code_challenge_method' => 'S256',
			)
		);
		$key    = 200 === (int) $answer['status'] && is_string( $answer['data']['key'] ?? null ) ? $answer['data']['key'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9._-]{16,512}$/', $key ) ) {
			return array(
				'error' => 'key',
				'id'    => $id,
			);
		}
		$c = Repository::get( $id ); // Read only now: it may have changed or gone during the sign-in.
		if ( ! $c || Driver::id() !== $c->driver ) {
			return array( 'error' => 'connection' );
		}
		Repository::save( $c->with_settings( array_merge( $c->settings, array( 'api_key' => $key ) ) ) );
		StatusStore::forget( $id );
		Checks::forget( $id );
		$saved = Repository::get( $id );
		return $saved && $saved->get( 'api_key' ) === $key ? array( 'id' => $id ) : array(
			'error' => 'encrypt',
			'id'    => $id,
		);
	}

	/**
	 * Name of the transient that holds a pending sign-in.
	 *
	 * @param string $state State value.
	 */
	public static function pending_key( string $state ): string {
		return 'anh_nd_openrouter_pending_' . md5( $state );
	}

	/**
	 * Sentence for an error code (no text of the provider, nothing secret).
	 *
	 * @param string $code Code from begin(), finish() or obstacle().
	 */
	public static function error_text( string $code ): string {
		$texts = array(
			'https'         => __( 'Signing in at OpenRouter needs a website with https, because the key comes back to this address. You can still enter a key by hand.', 'autonewshost' ),
			'encrypt'       => __( 'The key cannot be stored: this server cannot encrypt it (the PHP extension OpenSSL is missing).', 'autonewshost' ),
			'connection'    => __( 'Connection not found.', 'autonewshost' ),
			'state'         => __( 'The sign-in expired or does not belong to this session. Please start again.', 'autonewshost' ),
			'access_denied' => __( 'The sign-in was cancelled at the provider.', 'autonewshost' ),
			'key'           => __( 'OpenRouter did not hand out a key. Please start again.', 'autonewshost' ),
		);
		return $texts[ $code ] ?? __( 'The sign-in failed.', 'autonewshost' );
	}

	/**
	 * Stops without the right.
	 */
	private static function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html_x( 'You are not allowed to do this.', 'newsdesk', 'autonewshost' ), 403 );
		}
	}

	/**
	 * "Sign in at OpenRouter": sends the admin there.
	 */
	public static function action_start(): void {
		self::guard();
		check_admin_referer( self::START );
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$c  = Repository::get( $id );
		$r  = $c ? ( new self() )->begin( $c, get_current_user_id() ) : array( 'error' => 'connection' );
		if ( isset( $r['error'] ) ) {
			ConnectionsPage::back( false, self::error_text( $r['error'] ), $id );
			return;
		}
		wp_redirect( $r['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- fixed address of OpenRouter.
		exit;
	}

	/**
	 * Return address: OpenRouter sends the admin back with a code.
	 */
	public static function action_return(): void {
		self::guard(); // The stored state, bound to this user, takes the place of the nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- state check in finish(); values are only compared or sent to OpenRouter.
		$r = ( new self() )->finish( (array) wp_unslash( $_GET ), get_current_user_id(), time() );
		if ( isset( $r['error'] ) ) {
			ConnectionsPage::back( false, self::error_text( $r['error'] ), $r['id'] ?? '' );
			return;
		}
		ConnectionsPage::back_checked( __( 'Signed in at OpenRouter. The key is stored encrypted.', 'autonewshost' ), $r['id'] );
	}

	/**
	 * Box on the connection. The key is never shown.
	 *
	 * @param Connection $c Connection.
	 */
	public static function render_box( Connection $c ): void {
		$obstacle = self::obstacle();
		?>
		<h4><?php esc_html_e( 'Sign in instead of entering a key', 'autonewshost' ); ?></h4>
		<?php if ( null !== $obstacle ) : ?>
			<p class="fc-note"><?php echo esc_html( self::error_text( $obstacle ) ); ?></p>
			<?php
			return;
		endif;
		?>
		<p class="description"><?php esc_html_e( 'You sign in at OpenRouter and agree there. OpenRouter then creates a key for this site, paid from the credit of your account. A key that is already stored here is replaced; at OpenRouter it stays until you delete it there.', 'autonewshost' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fc-inline">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::START ); ?>">
			<input type="hidden" name="id" value="<?php echo esc_attr( $c->id ); ?>">
			<?php wp_nonce_field( self::START ); ?>
			<?php submit_button( '' === $c->get( 'api_key' ) ? __( 'Sign in at OpenRouter', 'autonewshost' ) : __( 'Sign in at OpenRouter again', 'autonewshost' ), '' === $c->get( 'api_key' ) ? 'primary' : 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}
}
