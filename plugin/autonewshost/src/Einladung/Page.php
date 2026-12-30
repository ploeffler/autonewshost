<?php
/**
 * The page behind the link of an invitation.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Einladung;

use Autonewshost\Redaktion\Address;
use Autonewshost\Redaktion\Page as Workspace;

defined( 'ABSPATH' ) || exit;

/**
 * Looks like the login page of the workspace. Opening it changes nothing, and it prints nothing
 * about the invitation: assets/redaktion/annahme.js asks the routes in Rest\Einladungen.
 *
 * The secret must not stay in the address, in links or in the log a second time. The script takes
 * it from the address, keeps it for this tab only and puts the language in its place. That short
 * address is also where the login and the logout lead back to.
 */
final class Page {

	public const HANDLE = 'anh-annahme';

	/**
	 * Filter `do_parse_request`: answers a request with a link.
	 *
	 * @param mixed $parse Whether WordPress goes on with the request.
	 * @return mixed
	 */
	public static function serve( $parse ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only opens a page.
		if ( ! isset( $_GET[ Mail::QUERY ] ) ) {
			return $parse;
		}
		// Known to the usual cache plugins.
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- name given by them.
		nocache_headers();
		foreach ( self::headers() as $name => $value ) {
			header( "$name: $value" );
		}
		send_frame_options_header();
		status_header( 200 );
		self::render( self::language() );
		exit;
	}

	/**
	 * Headers that keep the secret in this tab.
	 *
	 * @return array<string,string>
	 */
	public static function headers(): array {
		return array(
			'Cache-Control'   => 'no-store, no-cache, must-revalidate, max-age=0, private',
			'Referrer-Policy' => 'no-referrer',
			'X-Robots-Tag'    => 'noindex, nofollow',
			'Content-Type'    => 'text/html; charset=' . get_option( 'blog_charset' ),
		);
	}

	/**
	 * Language of the page: that of the invitation, or the one the short address names.
	 */
	public static function language(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses a language.
		$value     = isset( $_GET[ Mail::QUERY ] ) && is_string( $_GET[ Mail::QUERY ] ) ? sanitize_text_field( wp_unslash( $_GET[ Mail::QUERY ] ) ) : '';
		$found     = Store::find( $value );
		$language  = $found ? $found[0]->language : $value;
		$languages = Mail::languages();
		return in_array( $language, $languages, true ) ? $language : $languages[0];
	}

	/**
	 * Prints the page.
	 *
	 * @param string $language Language code.
	 */
	public static function render( string $language ): void {
		Mail::in(
			$language,
			static function () use ( $language ): void {
				$title = __( 'Your invitation', 'autonewshost' );
				Workspace::document(
					$title . ' – ' . Mail::site(),
					'lang="' . esc_attr( $language ) . '"',
					static function () use ( $language, $title ): void {
						self::body( $language, $title );
					}
				);
			}
		);
	}

	/**
	 * Prints the frame that the script fills, and the login form for people who have an account.
	 *
	 * @param string $language Language code.
	 * @param string $title    Heading.
	 */
	private static function body( string $language, string $title ): void {
		$here = add_query_arg( Mail::QUERY, $language, home_url( '/' ) );
		wp_register_style( self::HANDLE, plugins_url( 'assets/redaktion/annahme.css', ANH_FILE ), array(), ANH_VERSION );
		wp_styles()->do_items( array( self::HANDLE ) );
		Workspace::box_start( $title );
		?>
		<div id="anh-annahme" class="anh-a"><p class="anh-r-loading" role="status"><?php esc_html_e( 'Loading …', 'autonewshost' ); ?></p></div>
		<noscript><p class="anh-r-note is-error"><?php esc_html_e( 'This page needs JavaScript.', 'autonewshost' ); ?></p></noscript>
		<?php if ( ! is_user_logged_in() ) : ?>
		<div id="anh-annahme-login" hidden>
			<?php
			// Sent to WordPress, so protection added by other plugins applies.
			wp_login_form(
				array(
					'redirect'       => $here,
					'label_username' => __( 'User name or e-mail address', 'autonewshost' ),
					'label_password' => __( 'Password', 'autonewshost' ),
					'label_remember' => __( 'Stay logged in', 'autonewshost' ),
					'label_log_in'   => __( 'Log in', 'autonewshost' ),
				)
			);
			?>
			<p><a href="<?php echo esc_url( wp_lostpassword_url( $here ) ); ?>"><?php esc_html_e( 'Lost your password?', 'autonewshost' ); ?></a></p>
		</div>
		<?php endif; ?>
		<?php
		Workspace::box_end();
		self::script( $language, $here );
	}

	/**
	 * Prints the script of the page.
	 *
	 * @param string $language Language code.
	 * @param string $here     Address of the page without the secret.
	 */
	private static function script( string $language, string $here ): void {
		wp_register_script( self::HANDLE, plugins_url( 'assets/redaktion/annahme.js', ANH_FILE ), array( 'wp-i18n' ), ANH_VERSION, true );
		wp_set_script_translations( self::HANDLE, 'autonewshost', ANH_DIR . 'languages' );
		wp_add_inline_script( self::HANDLE, 'window.anhAnnahme = ' . wp_json_encode( self::settings( $language, $here ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		// WordPress looks for the texts of a script in the language of the request.
		$locale = Mail::locale( $language );
		$chosen = static fn(): string => '' === $locale ? 'en_US' : $locale;
		add_filter( 'pre_determine_locale', $chosen );
		wp_scripts()->do_items( array( self::HANDLE ) );
		remove_filter( 'pre_determine_locale', $chosen );
	}

	/**
	 * What the script needs to know. Nothing about the invitation.
	 *
	 * @param string $language Language code.
	 * @param string $here     Address of the page without the secret.
	 * @return array<string,mixed>
	 */
	private static function settings( string $language, string $here ): array {
		$user = wp_get_current_user();
		return array(
			'rest'      => rest_url( 'autonewshost/v1/einladung/' ),
			'query'     => Mail::QUERY,
			'language'  => $language,
			'password'  => Acceptance::PASSWORD_LENGTH,
			'workspace' => Address::url(),
			// Without the nonce WordPress takes a request for one of a visitor.
			'nonce'     => $user->exists() ? wp_create_nonce( 'wp_rest' ) : '',
			'user'      => (string) $user->display_name,
			'logout'    => $user->exists() ? html_entity_decode( wp_logout_url( $here ), ENT_QUOTES ) : '',
		);
	}
}
