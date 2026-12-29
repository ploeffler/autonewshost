<?php
/**
 * Header element settings for the Blocksy builder (P19-21).
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$options = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this variable from the included file.
	blocksy_rand_md5() => array(
		'title'   => __( 'General', 'autonewshost' ),
		'type'    => 'tab',
		'options' => array(
			'header_focus_label'      => array(
				'label' => __( 'Label', 'autonewshost' ),
				'type'  => 'text',
				'value' => __( 'Focus topics', 'autonewshost' ),
				'desc'  => __( 'Heading of the focus topic choice in the header.', 'autonewshost' ),
			),
			'header_focus_count'      => array(
				'label'   => __( 'Number of topics', 'autonewshost' ),
				'type'    => 'ct-number',
				'value'   => 5,
				'min'     => 0,
				'max'     => 20,
				'desc'    => __( '0 shows all running focus topics.', 'autonewshost' ),
				'divider' => 'top',
			),
			'header_focus_show_count' => array(
				'label'   => __( 'Show number of reports', 'autonewshost' ),
				'type'    => 'ct-switch',
				'value'   => 'yes',
				'divider' => 'top',
			),
		),
	),
);

if ( 'header' === ( $panel_type ?? '' ) ) {
	$options[ blocksy_rand_md5() ] = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this variable from the included file.
		'type'      => 'ct-condition',
		'condition' => array(
			'wp_customizer_current_view' => 'tablet|mobile',
		),
		'options'   => array(
			blocksy_rand_md5() => array(
				'type' => 'ct-divider',
			),
			'visibility'       => array(
				'label'       => __( 'Element Visibility', 'autonewshost' ),
				'type'        => 'ct-visibility',
				'design'      => 'block',
				'setting'     => array( 'transport' => 'postMessage' ),
				'allow_empty' => true,
				'value'       => blocksy_default_responsive_value(
					array(
						'tablet' => true,
						'mobile' => true,
					)
				),
				'choices'     => blocksy_ordered_keys(
					array(
						'tablet' => __( 'Tablet', 'autonewshost' ),
						'mobile' => __( 'Mobile', 'autonewshost' ),
					)
				),
			),
		),
	);
}
