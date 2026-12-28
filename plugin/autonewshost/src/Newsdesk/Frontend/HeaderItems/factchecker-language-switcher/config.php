<?php
/**
 * Blocksy header element "Language switch": name in the header builder.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$config = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this variable from the included file.
	'name'              => __( 'Language switch', 'autonewshost' ),
	'clone'             => true,
	'selective_refresh' => array(
		'anh_nd_language_label',
	),
);
