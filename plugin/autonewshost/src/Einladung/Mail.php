<?php
/**
 * The mails to an invited person.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Einladung;

use Autonewshost\Newsdesk\Lang\LocaleFallback;
use Autonewshost\Newsdesk\Lang\Profile;
use Autonewshost\Newsdesk\Plugin;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Roles\Definitions;

defined( 'ABSPATH' ) || exit;

/**
 * Plain text in the language of the invitation. They do not depend on whether the address has an
 * account.
 */
final class Mail {

	/**
	 * Query argument of the links. Page answers it.
	 */
	public const QUERY = 'anh_einladung';

	/**
	 * Language of the running in(), empty outside of it.
	 *
	 * @var string
	 */
	private static string $language = '';

	/**
	 * Address of a link.
	 *
	 * @param string $secret Secret of the link.
	 */
	public static function link( string $secret ): string {
		return add_query_arg( self::QUERY, $secret, home_url( '/' ) );
	}

	/**
	 * Languages a mail can be written in: those the plugin has a translation for.
	 *
	 * @return string[] Codes such as "de", the one of the site first.
	 */
	public static function languages(): array {
		$all  = array_values( array_unique( array_merge( array( 'en' ), array_map( array( Profile::class, 'code' ), self::translations() ) ) ) );
		$site = Profile::code( (string) get_locale() );
		return in_array( $site, $all, true ) ? array_values( array_unique( array_merge( array( $site ), $all ) ) ) : $all;
	}

	/**
	 * Sends the invitation with its link.
	 *
	 * @param Invitation $invitation Invitation.
	 * @param string     $secret     Secret of the link for the mail.
	 * @return bool Whether WordPress has handed the mail over.
	 */
	public static function invite( Invitation $invitation, string $secret ): bool {
		return self::in(
			$invitation->language,
			static function () use ( $invitation, $secret ): bool {
				$inviter = get_userdata( $invitation->inviter );
				$lines   = array(
					/* translators: 1: name of a person, 2: newsroom, 3: website. */
					sprintf( __( '%1$s invites you to the newsroom "%2$s" of %3$s.', 'autonewshost' ), self::line( $inviter ? $inviter->display_name : self::site() ), self::newsroom( $invitation ), self::site() ),
					/* translators: %s: role, such as "Editor". */
					sprintf( __( 'Your role: %s', 'autonewshost' ), self::role( $invitation->role ) ),
				);
				if ( '' !== $invitation->message ) {
					$lines[] = $invitation->message;
				}
				$lines[] = __( 'Open this link to accept the invitation:', 'autonewshost' ) . "\n" . self::link( $secret );
				/* translators: %d: number of days. */
				$lines[] = sprintf( _n( 'The link works once and for %d day. Do not pass it on.', 'The link works once and for %d days. Do not pass it on.', Store::DAYS, 'autonewshost' ), Store::DAYS )
					. ' ' . __( 'If you do not know what this is about, ignore this mail.', 'autonewshost' );
				/* translators: %s: name of a newsroom. */
				return self::send( $invitation->email, sprintf( __( 'Invitation to the newsroom "%s"', 'autonewshost' ), self::newsroom( $invitation ) ), $lines );
			}
		);
	}

	/**
	 * Sends the code that proves the address to somebody who has the copied link.
	 *
	 * @param Invitation $invitation Invitation.
	 * @param string     $code       Code.
	 * @param int        $minutes    How long it is valid.
	 * @return bool Whether WordPress has handed the mail over.
	 */
	public static function code( Invitation $invitation, string $code, int $minutes ): bool {
		return self::in(
			$invitation->language,
			static fn(): bool => self::send(
				$invitation->email,
				/* translators: %s: name of a newsroom. */
				sprintf( __( 'Your code for the newsroom "%s"', 'autonewshost' ), self::newsroom( $invitation ) ),
				array(
					/* translators: %s: code of six digits. */
					sprintf( __( 'Your code: %s', 'autonewshost' ), $code ),
					/* translators: %d: number of minutes. */
					sprintf( _n( 'It is valid for %d minute. Enter it on the page of the invitation and tell it to nobody.', 'It is valid for %d minutes. Enter it on the page of the invitation and tell it to nobody.', $minutes, 'autonewshost' ), $minutes )
						. ' ' . __( 'If you do not know what this is about, ignore this mail.', 'autonewshost' ),
				)
			)
		);
	}

	/**
	 * Name of a role for people.
	 *
	 * @param string $key Role key.
	 */
	public static function role( string $key ): string {
		$name = Roles::all()[ $key ] ?? Definitions::all()[ $key ]['name'] ?? $key;
		return self::line( $name );
	}

	/**
	 * Name of the newsroom.
	 *
	 * @param Invitation $invitation Invitation.
	 */
	public static function newsroom( Invitation $invitation ): string {
		return self::line( (string) get_post_field( 'post_title', $invitation->newsroom, 'raw' ) );
	}

	/**
	 * Name of the website.
	 */
	public static function site(): string {
		$name = self::line( (string) get_bloginfo( 'name' ) );
		return '' === $name ? (string) wp_parse_url( home_url(), PHP_URL_HOST ) : $name;
	}

	/**
	 * Text of one line without HTML.
	 *
	 * @param string $text Text.
	 */
	private static function line( string $text ): string {
		return sanitize_text_field( wp_specialchars_decode( $text, ENT_QUOTES ) );
	}

	/**
	 * Hands a mail to WordPress.
	 *
	 * @param string   $to         Address.
	 * @param string   $subject    Subject.
	 * @param string[] $paragraphs Text.
	 */
	private static function send( string $to, string $subject, array $paragraphs ): bool {
		return (bool) wp_mail( $to, '[' . self::site() . '] ' . $subject, implode( "\n\n", $paragraphs ) . "\n", array( 'Content-Type: text/plain; charset=UTF-8' ) );
	}

	/**
	 * Runs a callback with the texts of the plugin in another language. The language need not be
	 * installed in WordPress. Calls can be nested.
	 *
	 * @param string   $language Language code.
	 * @param callable $callback Callback.
	 * @return mixed Its result.
	 */
	public static function in( string $language, callable $callback ) {
		$before = self::$language;
		self::load( $language );
		try {
			return $callback();
		} finally {
			self::load( $before );
		}
	}

	/**
	 * Locale whose translation a language uses, empty for English.
	 *
	 * @param string $language Language code.
	 */
	public static function locale( string $language ): string {
		$site = (string) get_locale();
		return LocaleFallback::resolve( Profile::code( $site ) === $language ? $site : $language, self::translations() );
	}

	/**
	 * Loads the texts of the plugin in a language.
	 *
	 * @param string $language Language code, empty for the language of the request.
	 */
	private static function load( string $language ): void {
		self::$language = $language;
		unload_textdomain( 'autonewshost' );
		if ( '' === $language ) {
			Plugin::load_textdomain();
			return;
		}
		$locale = self::locale( $language );
		if ( '' !== $locale ) {
			load_textdomain( 'autonewshost', self::folder() . "autonewshost-$locale.mo" );
		}
	}

	/**
	 * Locales the plugin has a translation for.
	 *
	 * @return string[]
	 */
	private static function translations(): array {
		return array_map(
			static fn( string $file ): string => substr( basename( $file, '.mo' ), strlen( 'autonewshost-' ) ),
			(array) glob( self::folder() . 'autonewshost-*.mo' )
		);
	}

	/**
	 * Folder of the translations.
	 */
	private static function folder(): string {
		return ANH_DIR . 'languages/';
	}
}
