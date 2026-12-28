<?php
/**
 * Header element view: focus topic choice (P19-21).
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$anh_nd_atts = is_array( $atts ?? null ) ? $atts : array();

if ( function_exists( 'blocksy_translate_dynamic' ) && isset( $anh_nd_atts['header_focus_label'] ) ) {
	$anh_nd_atts['header_focus_label'] = blocksy_translate_dynamic(
		(string) $anh_nd_atts['header_focus_label'],
		( $panel_type ?? '' ) . ':' . ( $section_id ?? '' ) . ':' . ( $item_id ?? '' ) . ':header_focus_label'
	);
}

$anh_nd_markup = \Autonewshost\Newsdesk\Frontend\HeaderItems\FocusSelect::markup( $anh_nd_atts );

if ( '' === $anh_nd_markup ) {
	return;
}

$anh_nd_attr       = isset( $attr ) && is_array( $attr ) ? $attr : array();
$anh_nd_visibility = blocksy_default_akg(
	'visibility',
	$anh_nd_atts,
	array(
		'tablet' => true,
		'mobile' => true,
	)
);
$anh_nd_class      = trim( 'ct-header-focus-select ' . blocksy_visibility_classes( $anh_nd_visibility ) );
?>
<div class="<?php echo esc_attr( $anh_nd_class ); ?>" <?php echo blocksy_attr_to_html( $anh_nd_attr ); // phpcs:ignore WordPress.Security.EscapeOutput -- Blocksy escapes the attribute values. ?>>
	<?php echo $anh_nd_markup; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in FocusSelect::markup(). ?>
</div>
