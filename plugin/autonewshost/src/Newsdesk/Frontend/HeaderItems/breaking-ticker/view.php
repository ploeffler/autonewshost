<?php
/**
 * Blocksy header element "Breaking News Ticker": output.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$anh_nd_atts  = is_array( $atts ?? null ) ? $atts : array();
$anh_nd_class = 'ct-header-fc-ticker';

if ( function_exists( 'blocksy_default_akg' ) && function_exists( 'blocksy_visibility_classes' ) ) {
	$anh_nd_class .= ' ' . blocksy_visibility_classes(
		blocksy_default_akg(
			'visibility',
			$anh_nd_atts,
			array(
				'tablet' => true,
				'mobile' => true,
			)
		)
	);
}

$anh_nd_attributes = isset( $attr ) && function_exists( 'blocksy_attr_to_html' ) ? blocksy_attr_to_html( $attr ) : '';
$anh_nd_markup     = \Autonewshost\Newsdesk\Frontend\HeaderTicker::render( $anh_nd_atts, $anh_nd_class, $anh_nd_attributes );

if ( '' === $anh_nd_markup ) {
	return;
}

echo $anh_nd_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in HeaderTicker and Ticker.
