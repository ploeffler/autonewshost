<?php
/**
 * Blocksy header element "Language switch": output in the header.
 *
 * @package Autonewshost
 */

defined( 'ABSPATH' ) || exit;

$anh_nd_language_html = \Autonewshost\Newsdesk\Frontend\HeaderItems\LanguageSwitcher::render( is_array( $atts ) ? $atts : array() );
if ( '' === $anh_nd_language_html ) {
	return;
}

$anh_nd_language_visibility = blocksy_default_akg(
	'visibility',
	$atts,
	array(
		'tablet' => true,
		'mobile' => true,
	)
);
$anh_nd_language_class      = trim( 'ct-header-language fc-language-header ' . blocksy_visibility_classes( $anh_nd_language_visibility ) );

wp_enqueue_style(
	'factchecker-language-switcher',
	plugins_url( 'language.css', __FILE__ ),
	array(),
	defined( 'ANH_ND_VERSION' ) ? ANH_ND_VERSION : false
);
?>
<div class="<?php echo esc_attr( $anh_nd_language_class ); ?>" <?php echo blocksy_attr_to_html( is_array( $attr ) ? $attr : array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes are escaped by Blocksy. ?>>
	<?php echo $anh_nd_language_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in LanguageSwitcher::render(). ?>
</div>
