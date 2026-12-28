<?php
/**
 * One Customizer panel "Autonewshost" for the Blocksy start page and single post.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Groups the start page and single post sections under a single panel.
 *
 * The section and setting ids stay unchanged, so saved choices keep working;
 * only the place of both sections in the Customizer moves.
 */
final class BlocksyPanel {

	public const PANEL = 'autonewshost';

	/**
	 * Adds the shared panel once, before either section uses it.
	 *
	 * @param \WP_Customize_Manager $wp_customize Customizer.
	 */
	public static function register( $wp_customize ): void {
		if ( isset( $wp_customize->panels[ self::PANEL ] ) ) {
			return;
		}
		$wp_customize->add_panel(
			self::PANEL,
			array(
				'title'       => __( 'Autonewshost', 'autonewshost' ),
				'description' => __( 'Start page and single post layouts for the Blocksy theme.', 'autonewshost' ),
				'priority'    => 2,
			)
		);
	}
}
