<?php
/**
 * Customizer control for the colour scheme.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Design;

defined( 'ABSPATH' ) || exit;

/**
 * A choice whose entries show their colours. `choices` holds the names.
 */
final class SchemeControl extends \WP_Customize_Control {

	/**
	 * Control type for the Customizer markup.
	 *
	 * @var string
	 */
	public $type = 'anh-schemes';

	/**
	 * Prints the choices.
	 */
	public function render_content(): void {
		$settings = Settings::get();
		?>
		<span class="customize-control-title"><?php echo esc_html( $this->label ); ?></span>
		<span class="description customize-control-description"><?php echo esc_html( $this->description ); ?></span>
		<div class="customize-control-notifications-container"></div>
		<div class="anh-schemes" role="radiogroup" aria-label="<?php echo esc_attr( $this->label ); ?>">
			<?php foreach ( $this->choices as $name => $label ) : ?>
				<?php $colors = Schemes::colors( array( 'scheme' => $name ) + $settings ); ?>
				<label class="anh-scheme">
					<input type="radio" name="<?php echo esc_attr( $this->id ); ?>" value="<?php echo esc_attr( $name ); ?>" <?php $this->link(); ?> <?php checked( $this->value(), $name ); ?>>
					<span class="anh-scheme-colors" aria-hidden="true">
						<?php foreach ( array( 'base', 'accent', 'link', 'surface' ) as $part ) : ?>
							<span style="background:<?php echo esc_attr( $colors[ $part ] ); ?>"></span>
						<?php endforeach; ?>
					</span>
					<span><?php echo esc_html( $label ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
