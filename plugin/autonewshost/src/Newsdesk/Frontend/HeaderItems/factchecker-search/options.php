<?php
/**
 * Blocksy header element "Search with prefilter": settings.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$options = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this exact variable name.
	blocksy_rand_md5() => array(
		'title'   => __( 'General', 'autonewshost' ),
		'type'    => 'tab',
		'options' => array(
			'fc_search_placeholder' => array(
				'label'  => __( 'Placeholder', 'autonewshost' ),
				'type'   => 'text',
				'design' => 'inline',
				'value'  => __( 'Search', 'autonewshost' ),
				'desc'   => __( 'Text in the empty search field.', 'autonewshost' ),
			),

			'fc_search_button'      => array(
				'label'  => __( 'Button', 'autonewshost' ),
				'type'   => 'text',
				'design' => 'inline',
				'value'  => __( 'Search', 'autonewshost' ),
				'desc'   => __( 'Label of the submit button.', 'autonewshost' ),
			),

			'fc_search_ressort'     => array(
				'label' => __( 'Section filter', 'autonewshost' ),
				'type'  => 'ct-switch',
				'value' => 'yes',
				'desc'  => __( 'Lets visitors narrow the search to one section.', 'autonewshost' ),
			),

			'fc_search_focus'       => array(
				'label' => __( 'Focus topic filter', 'autonewshost' ),
				'type'  => 'ct-switch',
				'value' => 'yes',
				'desc'  => __( 'Lets visitors narrow the search to one focus topic.', 'autonewshost' ),
			),
		),
	),
);

if ( 'header' === ( $panel_type ?? '' ) ) {
	$options[ blocksy_rand_md5() ] = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this exact variable name.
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
