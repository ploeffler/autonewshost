<?php
/**
 * The choices in the Customizer.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

use Autonewshost\Newsdesk\Frontend\BlocksyPanel;
use Autonewshost\Newsdesk\Frontend\TileRadio;

defined( 'ABSPATH' ) || exit;

/**
 * Section "Style and colours" and two more choices in the section "Shows", all in the panel
 * "Autonewshost".
 */
final class Customizer {

	public const SECTION = 'anh_design';

	/**
	 * Section made by Episode\Mentions.
	 */
	private const SHOWS = 'anh_shows';

	/**
	 * AJAX action, also the name of its nonce.
	 */
	public const ACTION = 'anh_design_colors';

	private const CAPABILITY = 'edit_theme_options';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		// After Episode\Mentions, which adds the section "Shows".
		add_action( 'customize_register', array( self::class, 'customize' ), 11 );
		add_action( 'customize_controls_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( self::class, 'answer' ) );
	}

	/**
	 * Adds settings and controls.
	 *
	 * @param \WP_Customize_Manager $customizer Customizer.
	 */
	public static function customize( $customizer ): void {
		BlocksyPanel::register( $customizer );
		$customizer->add_section(
			self::SECTION,
			array(
				'title'       => __( 'Style and Colours', 'autonewshost' ),
				'panel'       => BlocksyPanel::PANEL,
				'priority'    => 5,
				'description' => __( 'The look of news, shows, player and the Autonewshost elements of the header. The layouts of the start page, single posts, episodes and the page "Shows" are chosen in the other sections.', 'autonewshost' ),
			)
		);
		foreach ( array_keys( Settings::DEFAULTS ) as $key ) {
			$customizer->add_setting(
				self::id( $key ),
				array(
					'type'              => 'option',
					'capability'        => self::CAPABILITY,
					'default'           => Settings::DEFAULTS[ $key ],
					'sanitize_callback' => static fn( $value ) => Settings::sanitize_value( $key, $value ),
				)
			);
		}

		self::tiles( $customizer, 'style', self::SECTION, __( 'Style', 'autonewshost' ), __( 'Shapes, spacing and font.', 'autonewshost' ), __( 'Like Blocksy', 'autonewshost' ), __( 'Autonewshost', 'autonewshost' ) );
		$customizer->add_control(
			new SchemeControl(
				$customizer,
				self::id( 'scheme' ),
				array(
					'label'       => __( 'Colour scheme', 'autonewshost' ),
					'description' => __( 'The colours of ratings and breaking news stay the same in every scheme.', 'autonewshost' ),
					'section'     => self::SECTION,
					'choices'     => Schemes::labels(),
				)
			)
		);
		$custom = static fn(): bool => Schemes::CUSTOM === Settings::get()['scheme'];
		$labels = array(
			'base'   => __( 'Dark base colour', 'autonewshost' ),
			'accent' => __( 'Accent', 'autonewshost' ),
		);
		foreach ( $labels as $key => $label ) {
			$customizer->add_control(
				new \WP_Customize_Color_Control(
					$customizer,
					self::id( $key ),
					array(
						'label'           => $label,
						'section'         => self::SECTION,
						'active_callback' => $custom,
					)
				)
			);
		}
		$customizer->add_control(
			self::id( 'newsroom' ),
			array(
				'type'        => 'checkbox',
				'label'       => __( 'Use in the newsroom, too', 'autonewshost' ),
				'description' => __( 'The newsroom workspace takes over the colour scheme. Its pages stay light, and the colours of ratings, warnings and errors stay the same. Reload the newsroom after publishing.', 'autonewshost' ),
				'section'     => self::SECTION,
			)
		);
		$customizer->add_control(
			self::id( 'font' ),
			array(
				'type'            => 'radio',
				'label'           => __( 'Font in the newsroom', 'autonewshost' ),
				'description'     => __( 'Fonts are never loaded from other servers. If the website does that, the newsroom shows the font only on devices where it is installed.', 'autonewshost' ),
				'section'         => self::SECTION,
				'choices'         => array(
					Settings::AUTONEWSHOST => __( 'Autonewshost', 'autonewshost' ),
					Settings::THEME        => __( 'Font of the website', 'autonewshost' ),
				),
				'active_callback' => array( Workspace::class, 'active' ),
			)
		);
		if ( Palette::available() ) {
			$customizer->add_setting(
				self::backup_id(),
				array(
					'type'              => 'option',
					'capability'        => self::CAPABILITY,
					'default'           => '',
					'transport'         => 'postMessage',
					'sanitize_callback' => array( Palette::class, 'sanitize_backup' ),
				)
			);
			$customizer->add_control(
				new PaletteControl(
					$customizer,
					self::backup_id(),
					array(
						'label'       => __( 'Header, footer and the rest of the website', 'autonewshost' ),
						'description' => __( 'These follow the palette of Blocksy. Copy the scheme there if they should match. The former colours are kept, and nothing changes for visitors until you publish.', 'autonewshost' ),
						'section'     => self::SECTION,
					)
				)
			);
		}

		self::tiles( $customizer, 'episode', self::SHOWS, __( 'Episode page', 'autonewshost' ), '', __( 'Blocksy Page', 'autonewshost' ), __( 'Player with chapters beside it', 'autonewshost' ) );
		self::tiles( $customizer, 'shows', self::SHOWS, __( 'Page "Shows"', 'autonewshost' ), __( 'For the page with the block "Shows".', 'autonewshost' ), __( 'Blocksy Page', 'autonewshost' ), __( 'Full width without sidebar', 'autonewshost' ) );
	}

	/**
	 * Loads style and script of the controls.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( Output::ASSET . '-customizer', plugins_url( 'assets/newsdesk/customizer.css', ANH_FILE ), array(), ANH_VERSION );
		wp_enqueue_script( Output::ASSET . '-customizer', plugins_url( 'assets/newsdesk/design-customizer.js', ANH_FILE ), array( 'customize-controls' ), ANH_VERSION, true );
		wp_add_inline_script(
			Output::ASSET . '-customizer',
			'window.anhDesign = ' . wp_json_encode(
				array(
					'action'  => self::ACTION,
					'nonce'   => wp_create_nonce( self::ACTION ),
					'option'  => Settings::OPTION,
					'backup'  => self::backup_id(),
					'palette' => Palette::SETTING,
					'texts'   => array(
						'used'   => __( 'The colours are in the preview. Publish to keep them.', 'autonewshost' ),
						'back'   => __( 'The former colours are in the preview. Publish to keep them.', 'autonewshost' ),
						'theme'  => __( 'The scheme already comes from Blocksy. Choose another one to copy it.', 'autonewshost' ),
						'failed' => __( 'The colours could not be loaded. Reload the page and try again.', 'autonewshost' ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/**
	 * AJAX: a scheme as a palette, and what is hard to read in own colours. Changes nothing.
	 */
	public static function answer(): void {
		if ( ! check_ajax_referer( self::ACTION, 'nonce', false ) || ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( null, 403 );
		}
		$input = array();
		foreach ( array( 'scheme', 'base', 'accent' ) as $key ) {
			$input[ $key ] = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		$settings = Settings::sanitize( $input );
		wp_send_json_success(
			array(
				'palette'  => Palette::from( Schemes::colors( $settings ) ),
				'warnings' => (object) ( Schemes::CUSTOM === $settings['scheme'] ? Schemes::warnings( $settings['base'], $settings['accent'] ) : array() ),
			)
		);
	}

	/**
	 * Customizer id of a choice.
	 *
	 * @param string $key Key of Settings::DEFAULTS.
	 */
	public static function id( string $key ): string {
		return Settings::OPTION . "[$key]";
	}

	/**
	 * Customizer id of the backup for the current theme; a child theme has a palette of its own.
	 */
	public static function backup_id(): string {
		return Palette::BACKUP . '[' . sanitize_key( get_stylesheet() ) . ']';
	}

	/**
	 * A choice between the theme and Autonewshost, with pictures.
	 *
	 * @param \WP_Customize_Manager $customizer  Customizer.
	 * @param string                $key         Key of Settings::DEFAULTS, also the name of the pictures.
	 * @param string                $section     Section.
	 * @param string                $label       Label.
	 * @param string                $description Description, may be empty.
	 * @param string                $theme       Name of the first choice.
	 * @param string                $own         Name of the second choice.
	 */
	private static function tiles( $customizer, string $key, string $section, string $label, string $description, string $theme, string $own ): void {
		$choices = array();
		foreach ( array(
			Settings::THEME        => $theme,
			Settings::AUTONEWSHOST => $own,
		) as $value => $title ) {
			$choices[ $value ] = array(
				'title' => $title,
				'src'   => plugins_url( "assets/newsdesk/design-$key-$value.svg", ANH_FILE ),
			);
		}
		$customizer->add_control(
			new TileRadio(
				$customizer,
				self::id( $key ),
				array(
					'label'       => $label,
					'description' => $description,
					'section'     => $section,
					'choices'     => $choices,
				)
			)
		);
	}
}
