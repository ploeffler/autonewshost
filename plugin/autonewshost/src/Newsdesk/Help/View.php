<?php
/**
 * Output of "How does Autonewshost work?": shortcode, block and the text for the backend preview.
 * Short text first, details fold open without JavaScript. The shipped text is never overwritten;
 * the newsroom can add its own section before or after.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Help;

defined( 'ABSPATH' ) || exit;

/**
 * Settings and rendering.
 */
final class View {

	public const HIDDEN  = 'anh_nd_how_hidden';
	public const EXTRA   = 'anh_nd_how_extra';
	public const POS     = 'anh_nd_how_pos';
	public const CONTACT = 'anh_nd_how_contact';
	public const PAGE    = 'anh_nd_how_page';

	/**
	 * Hooks shortcode and block.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
	}

	/**
	 * Registers shortcode, block and style.
	 */
	public static function init(): void {
		add_shortcode( 'factchecker_how', array( self::class, 'shortcode' ) );
		wp_register_style( 'anh-nd-how', plugins_url( 'assets/newsdesk/how.css', ANH_ND_FILE ), array(), ANH_ND_VERSION );
		wp_register_script( 'anh-nd-how-block', plugins_url( 'assets/newsdesk/how-block.js', ANH_ND_FILE ), array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-server-side-render' ), ANH_ND_VERSION, true );
		wp_set_script_translations( 'anh-nd-how-block', 'autonewshost', ANH_ND_DIR . 'languages' );
		register_block_type(
			'factchecker/how',
			array(
				'editor_script'   => 'anh-nd-how-block',
				'render_callback' => array( self::class, 'shortcode' ),
			)
		);
	}

	/**
	 * Shortcode and block callback.
	 */
	public static function shortcode(): string {
		wp_enqueue_style( 'anh-nd-how' );
		return self::html( false );
	}

	/**
	 * Ids of the sections that are switched off.
	 *
	 * @return string[]
	 */
	public static function hidden(): array {
		return array_values( array_filter( array_map( 'strval', (array) get_option( self::HIDDEN, array() ) ) ) );
	}

	/**
	 * The page as HTML (escaped).
	 *
	 * @param bool $backend Backend preview (may name the provider type).
	 * @param array<string>|null $hidden Sections to leave out; null = the setting.
	 */
	public static function html( bool $backend, ?array $hidden = null ): string {
		$hidden   = $hidden ?? self::hidden();
		$extra    = trim( (string) get_option( self::EXTRA, '' ) );
		$extra_at = 'before' === get_option( self::POS, 'after' ) ? 'before' : 'after';
		$contact  = trim( (string) get_option( self::CONTACT, '' ) );
		$kind     = Content::ai_kind();
		$out      = '<div class="fc-how">';
		if ( '' !== $extra && 'before' === $extra_at ) {
			$out .= '<section class="fc-how-extra">' . wp_kses_post( $extra ) . '</section>';
		}
		foreach ( Content::sections() as $id => $s ) {
			if ( in_array( $id, $hidden, true ) ) {
				continue;
			}
			$intro = '@contact' === $s['intro'] ? ( '' !== $contact ? $contact : __( 'Please tell the newsroom about mistakes; they are looked at and corrected.', 'autonewshost' ) ) : $s['intro'];
			$out  .= '<section class="fc-how-section" id="fc-how-' . esc_attr( $id ) . '"><h2>' . esc_html( $s['title'] ) . '</h2><p>' . esc_html( $intro ) . '</p>';
			if ( $s['details'] ) {
				$out .= '<details><summary>' . esc_html__( 'Details', 'autonewshost' ) . '</summary>';
				foreach ( $s['details'] as $paragraph ) {
					$out .= '<p>' . esc_html( '@ai_now' === $paragraph ? Content::ai_now( $kind, $backend ) : $paragraph ) . '</p>';
				}
				$out .= '</details>';
			}
			$out .= '</section>';
		}
		if ( '' !== $extra && 'after' === $extra_at ) {
			$out .= '<section class="fc-how-extra">' . wp_kses_post( $extra ) . '</section>';
		}
		return $out . '</div>';
	}
}
