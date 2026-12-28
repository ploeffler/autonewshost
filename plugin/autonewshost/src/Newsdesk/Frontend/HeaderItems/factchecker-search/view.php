<?php
/**
 * Blocksy header element "Search with prefilter": output.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$anh_nd_atts = is_array( $atts ?? null ) ? $atts : array();

if ( function_exists( 'blocksy_translate_dynamic' ) ) {
	foreach ( array( 'fc_search_placeholder', 'fc_search_button' ) as $anh_nd_key ) {
		if ( isset( $anh_nd_atts[ $anh_nd_key ] ) ) {
			$anh_nd_atts[ $anh_nd_key ] = blocksy_translate_dynamic(
				(string) $anh_nd_atts[ $anh_nd_key ],
				( $panel_type ?? '' ) . ':' . ( $section_id ?? '' ) . ':' . ( $item_id ?? '' ) . ':' . $anh_nd_key
			);
		}
	}
}

$anh_nd_class = 'ct-header-fc-search';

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

$anh_nd_attributes = isset( $attr ) && is_array( $attr ) && function_exists( 'blocksy_attr_to_html' ) ? blocksy_attr_to_html( $attr ) : '';

echo \Autonewshost\Newsdesk\Frontend\HeaderItems\HeaderSearch::render( $anh_nd_atts, $anh_nd_class, (string) $anh_nd_attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in HeaderSearch::render().
