<?php
/**
 * Blocksy header element "Breaking News Ticker": configuration.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$config = array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Blocksy reads this exact variable name.
	'name'             => __( 'Breaking News Ticker', 'autonewshost' ),
	'description'      => __( 'Shows current breaking news as a moving line. The element stays hidden while there is no current alert.', 'autonewshost' ),
	'excluded_from'    => array( 'offcanvas' ),
	'translation_keys' => array(
		array( 'key' => 'fc_ticker_label' ),
	),
);
