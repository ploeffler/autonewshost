<?php
/**
 * Blocksy header element "Fact Check Traffic Light": name and description in
 * the header builder.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this fixed variable name.
$config = array(
	'name'              => __( 'Fact Check Traffic Light', 'autonewshost' ),
	'description'       => __( 'Traffic light of the check with the number of covered, partially covered, contradicted and not verifiable claims. Shows in the single view of a checked event; empty elsewhere.', 'autonewshost' ),
	'devices'           => array( 'desktop', 'mobile' ),
	'selective_refresh' => array(),
);
