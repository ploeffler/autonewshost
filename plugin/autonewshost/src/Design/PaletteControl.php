<?php
/**
 * Customizer control that copies the scheme into the palette of Blocksy.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

defined( 'ABSPATH' ) || exit;

/**
 * Two buttons; assets/newsdesk/design-customizer.js does the work. The setting is the backup.
 */
final class PaletteControl extends \WP_Customize_Control {

	/**
	 * Control type for the Customizer markup.
	 *
	 * @var string
	 */
	public $type = 'anh-palette';

	/**
	 * Prints the buttons.
	 */
	public function render_content(): void {
		?>
		<span class="customize-control-title"><?php echo esc_html( $this->label ); ?></span>
		<span class="description customize-control-description"><?php echo esc_html( $this->description ); ?></span>
		<p>
			<button type="button" class="button anh-palette-use"><?php esc_html_e( 'Copy colours to Blocksy', 'autonewshost' ); ?></button>
			<button type="button" class="button anh-palette-back"><?php esc_html_e( 'Bring back the former colours', 'autonewshost' ); ?></button>
		</p>
		<p class="anh-palette-status" role="status"></p>
		<?php
	}
}
