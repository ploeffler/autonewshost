<?php
/**
 * Blocksy header element "Fact Check Traffic Light": settings in the header
 * builder. Only Free option types are used.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this fixed variable name.
$options = array(
	'anh_nd_ampel_general' => array(
		'title'   => __( 'General', 'autonewshost' ),
		'type'    => 'tab',
		'options' => array(
			'ampel_title'   => array(
				'label'   => __( 'Label', 'autonewshost' ),
				'type'    => 'text',
				'value'   => '',
				'desc'    => __( 'Optional text in front of the traffic light, for example "Fact check".', 'autonewshost' ),
				'divider' => 'bottom',
			),
			'ampel_labels'  => array(
				'label' => __( 'Show written labels', 'autonewshost' ),
				'type'  => 'ct-switch',
				'value' => 'yes',
				'desc'  => __( 'Turn off for a narrow header. The status stays available to screen readers and never relies on the colour alone.', 'autonewshost' ),
			),
			'ampel_counts'  => array(
				'label' => __( 'Show number of claims', 'autonewshost' ),
				'type'  => 'ct-switch',
				'value' => 'yes',
			),
			'ampel_compact' => array(
				'label' => __( 'Compact', 'autonewshost' ),
				'type'  => 'ct-switch',
				'value' => 'no',
			),
		),
	),
);
