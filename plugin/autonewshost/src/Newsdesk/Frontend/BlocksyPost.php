<?php
/**
 * Single post choice for the Blocksy theme: the theme's post layout or the
 * Autonewshost post. The choice lives in the Customizer; the Autonewshost layout
 * replaces the whole single template through the Blocksy hook
 * "blocksy:single:canvas:custom-output" on single blog posts.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Customizer section "Single Post" inside the shared panel
 * "Autonewshost" and renders the Autonewshost layout when the author chooses it.
 */
final class BlocksyPost {

	public const PANEL   = BlocksyPanel::PANEL;
	public const SECTION = 'anh_nd_post_section';
	public const LAYOUT  = 'anh_nd_post_layout';
	public const STYLE   = 'anh-nd-customizer';

	public const LAYOUT_THEME    = 'theme';
	public const LAYOUT_NEWSDESK = 'factchecker';

	/** Blocksy applies this filter in template-parts/single.php (checked in 2.1.66, since 2.1.47). */
	public const FILTER = 'blocksy:single:canvas:custom-output';

	/**
	 * Narrower Blocksy hook that replaces only the post content area. Kept for
	 * the hook check in docs/newsdesk/blocksy-einzelseite.md; not hooked.
	 */
	public const CONTENT_FILTER = 'blocksy:single:content:custom-output';

	/**
	 * Hooks the Customizer, its stylesheet and the Blocksy output.
	 */
	public static function register(): void {
		add_action( 'customize_register', array( self::class, 'customize' ) );
		add_action( 'customize_controls_enqueue_scripts', array( self::class, 'styles' ) );
		add_filter( self::FILTER, array( self::class, 'output' ) );
	}

	/**
	 * Adds the panel, its section and the layout setting to the Customizer.
	 *
	 * @param \WP_Customize_Manager $wp_customize Customizer.
	 */
	public static function customize( $wp_customize ): void {
		BlocksyPanel::register( $wp_customize );

		$wp_customize->add_section(
			self::SECTION,
			array(
				'title'       => __( 'Single Post', 'autonewshost' ),
				'panel'       => BlocksyPanel::PANEL,
				'priority'    => 20,
				'description' => __( 'Choose what a single blog post shows. "Blocksy Post" keeps the theme layout; "Autonewshost Post" replaces it with the plugin layout.', 'autonewshost' ),
			)
		);

		$wp_customize->add_setting(
			self::LAYOUT,
			array(
				'default'           => self::LAYOUT_THEME,
				'transport'         => 'refresh',
				'sanitize_callback' => array( self::class, 'sanitize_layout' ),
			)
		);

		$wp_customize->add_control(
			new TileRadio(
				$wp_customize,
				self::LAYOUT,
				array(
					'label'   => __( 'Single Post', 'autonewshost' ),
					'section' => self::SECTION,
					'choices' => self::choices(),
				)
			)
		);
	}

	/**
	 * Loads the stylesheet that draws the preview tiles in the Customizer.
	 */
	public static function styles(): void {
		wp_enqueue_style(
			self::STYLE,
			plugins_url( 'assets/newsdesk/customizer.css', self::plugin_file() ),
			array(),
			defined( 'ANH_ND_VERSION' ) ? ANH_ND_VERSION : false
		);
	}

	/**
	 * Preview tiles: the Blocksy post and the Autonewshost post.
	 *
	 * @return array<string,array{title:string,src:string}>
	 */
	public static function choices(): array {
		return array(
			self::LAYOUT_THEME    => array(
				'title' => __( 'Blocksy Post', 'autonewshost' ),
				'src'   => self::asset( 'single-post-blocksy.svg' ),
			),
			self::LAYOUT_NEWSDESK => array(
				'title' => __( 'Autonewshost Post', 'autonewshost' ),
				'src'   => self::asset( 'single-post-autonewshost.svg' ),
			),
		);
	}

	/**
	 * Replaces the Blocksy single template with the Autonewshost layout.
	 *
	 * Blocksy short-circuits its whole single template for a non-empty value.
	 * The first other value wins, so a content block in canvas mode keeps its
	 * place.
	 *
	 * @param string|null $output Output of an earlier filter.
	 * @return string|null
	 */
	public static function output( $output ) {
		if ( ! is_singular( 'post' ) || ! self::active() ) {
			return $output;
		}
		if ( is_string( $output ) && '' !== trim( $output ) ) {
			return $output;
		}
		$html = self::render();
		if ( '' === $html ) {
			return $output;
		}
		return $html;
	}

	/**
	 * Builds the Autonewshost post: title, date and author, featured image and
	 * the filtered content. The content filters carry the check report.
	 */
	public static function render(): string {
		$title   = trim( (string) get_the_title() );
		$content = (string) apply_filters( 'the_content', (string) get_the_content() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		$excerpt = trim( (string) get_the_excerpt() );

		if ( '' === $title && '' === trim( wp_strip_all_tags( $content ) ) ) {
			return '';
		}

		$html  = '<div class="fc-single ct-container">';
		$html .= '<article class="fc-single-post">';
		$html .= '<header class="fc-single-post__header">';
		if ( has_post_thumbnail() ) {
			$html .= '<figure class="fc-single-post__media">' . get_the_post_thumbnail( null, 'large' ) . '</figure>';
		}
		$html .= '<div class="fc-single-post__text">';
		if ( '' !== $title ) {
			$html .= '<h1 class="fc-single-post__title">' . esc_html( $title ) . '</h1>';
		}
		$html .= self::meta();
		if ( '' !== $excerpt ) {
			$html .= '<p class="fc-single-post__excerpt">' . wp_kses_post( $excerpt ) . '</p>';
		}
		$html .= '</div>';
		$html .= '</header>';
		$html .= '<div class="entry-content fc-single-post__content">' . $content . '</div>';
		$html .= '</article>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Date and author line; empty parts are left out.
	 */
	private static function meta(): string {
		$parts = array();

		$date = (string) get_the_date();
		if ( '' !== trim( $date ) ) {
			$parts[] = '<time datetime="' . esc_attr( (string) get_the_date( 'c' ) ) . '">' . esc_html( $date ) . '</time>';
		}

		$author = (string) get_the_author();
		if ( '' !== trim( $author ) ) {
			$parts[] = '<span class="fc-single-post__author">' . esc_html( $author ) . '</span>';
		}

		if ( array() === $parts ) {
			return '';
		}

		return '<p class="fc-single-post__meta">' . implode( ' · ', $parts ) . '</p>';
	}

	/**
	 * Whether the Autonewshost layout owns single blog posts.
	 */
	public static function active(): bool {
		return self::LAYOUT_NEWSDESK === self::layout();
	}

	/**
	 * Chosen layout, "theme" or "factchecker".
	 */
	public static function layout(): string {
		$value = get_theme_mod( self::LAYOUT, self::LAYOUT_THEME );
		return self::LAYOUT_NEWSDESK === $value ? self::LAYOUT_NEWSDESK : self::LAYOUT_THEME;
	}

	/**
	 * Cleans the layout choice.
	 *
	 * @param mixed $value Submitted value.
	 */
	public static function sanitize_layout( $value ): string {
		return self::LAYOUT_NEWSDESK === $value ? self::LAYOUT_NEWSDESK : self::LAYOUT_THEME;
	}

	/**
	 * URL of a file in the plugin's assets folder.
	 *
	 * @param string $file File name.
	 */
	private static function asset( string $file ): string {
		return plugins_url( 'assets/newsdesk/' . $file, self::plugin_file() );
	}

	/**
	 * Main plugin file; the constant ships with the plugin, the fallback keeps
	 * the class usable in tests.
	 */
	private static function plugin_file(): string {
		return defined( 'ANH_ND_FILE' ) ? ANH_ND_FILE : dirname( __DIR__, 3 ) . '/autonewshost.php';
	}
}
