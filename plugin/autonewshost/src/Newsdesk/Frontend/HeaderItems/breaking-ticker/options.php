<?php
/**
 * Blocksy header element "Breaking News Ticker": settings.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$options = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this exact variable name.
	blocksy_rand_md5() => array(
		'title'   => __( 'General', 'autonewshost' ),
		'type'    => 'tab',
		'options' => array(
			'fc_ticker_label' => array(
				'label'  => __( 'Label', 'autonewshost' ),
				'type'   => 'text',
				'design' => 'inline',
				'value'  => __( 'Breaking news', 'autonewshost' ),
				'desc'   => __( 'Shown in front of the running headlines.', 'autonewshost' ),
			),

			'fc_ticker_speed' => array(
				'label'  => __( 'Speed', 'autonewshost' ),
				'type'   => 'ct-number',
				'design' => 'inline',
				'value'  => 50,
				'min'    => 10,
				'max'    => 200,
				'desc'   => __( 'Pixels per second. Visitors who prefer reduced motion see a static list.', 'autonewshost' ),
			),

			'fc_ticker_meta'  => array(
				'label' => __( 'Show check status', 'autonewshost' ),
				'type'  => 'ct-switch',
				'value' => 'yes',
				'desc'  => __( 'Adds the rating or "Preliminary" after each headline.', 'autonewshost' ),
			),
		),
	),
);
