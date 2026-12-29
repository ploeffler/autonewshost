<?php
/**
 * Header element metadata for the Blocksy builder (P19-21).
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$config = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this variable from the included file.
	'name'             => __( 'Focus topics', 'autonewshost' ),
	'translation_keys' => array(
		array( 'key' => 'header_focus_label' ),
	),
);
