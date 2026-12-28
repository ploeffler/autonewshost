<?php
/**
 * Blocksy header element "Language switch": options in the header builder.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$anh_nd_language_choices = array(
	'name' => __( 'Language name', 'autonewshost' ),
	'code' => __( 'Language code', 'autonewshost' ),
);

if ( function_exists( 'blocksy_ordered_keys' ) ) {
	$anh_nd_language_choices = blocksy_ordered_keys( $anh_nd_language_choices );
}

$options = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this variable from the included file.
	'anh_nd_language_general' => array(
		'title'   => __( 'General', 'autonewshost' ),
		'type'    => 'tab',
		'options' => array(
			'anh_nd_language_label' => array(
				'label'   => __( 'Entry', 'autonewshost' ),
				'type'    => 'ct-select',
				'value'   => 'name',
				'view'    => 'text',
				'design'  => 'inline',
				'choices' => $anh_nd_language_choices,
				'desc'    => __( 'The languages come from Polylang or WPML. Without a multilingual plugin the element stays empty.', 'autonewshost' ),
			),
		),
	),
);
