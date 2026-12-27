<?php
/**
 * HTML of the newsroom and show screens.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Small printers; every value is escaped here. Also holds the notice of the
 * current screen.
 */
final class NewsroomForm {

	/**
	 * Result of the last form.
	 *
	 * @var array{errors:string[],form:string,input:array<string,mixed>}|null
	 */
	private static ?array $notice = null;

	/**
	 * Starts a screen: heading and the result of the last form.
	 *
	 * @param string $title   Heading.
	 * @param string $add_url Link of the "add" button, empty for none.
	 * @param string $add     Its text.
	 */
	public static function start( string $title, string $add_url = '', string $add = '' ): void {
		self::$notice = NewsroomNotice::take();
		echo '<div class="wrap anh-admin"><h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
		if ( '' !== $add_url ) {
			echo ' <a class="page-title-action" href="' . esc_url( $add_url ) . '">' . esc_html( $add ) . '</a>';
		}
		echo '<hr class="wp-header-end">';
		if ( self::$notice ) {
			if ( self::$notice['errors'] ) {
				foreach ( self::$notice['errors'] as $error ) {
					echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
				}
			} else {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'autonewshost' ) . '</p></div>';
			}
		}
	}

	/**
	 * Ends a screen.
	 */
	public static function end(): void {
		echo '</div>';
	}

	/**
	 * The stored values with those of a rejected form on top.
	 *
	 * @param string              $form   Form key, "<action>_<id>".
	 * @param array<string,mixed> $values Stored values.
	 * @param string[]            $flags  Checkbox fields: absent from the input means off.
	 * @return array<string,mixed>
	 */
	public static function values( string $form, array $values, array $flags = array() ): array {
		if ( ! self::$notice || self::$notice['form'] !== $form || ! self::$notice['input'] ) {
			return $values;
		}
		foreach ( $flags as $flag ) {
			$values[ $flag ] = is_array( $values[ $flag ] ?? null ) ? array() : false;
		}
		return array_merge( $values, self::$notice['input'] );
	}

	/**
	 * Opens a form to admin-post.php.
	 *
	 * @param string $action   One of NewsroomModule::ACTIONS.
	 * @param int    $id       Object id, 0 for a new one.
	 * @param bool   $editable False shows the fields read-only.
	 */
	public static function open( string $action, int $id, bool $editable = true ): void {
		if ( $editable ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d">', esc_attr( $action ), (int) $id );
			wp_nonce_field( $action . '_' . $id );
		} else {
			echo '<form>';
		}
		echo '<fieldset' . ( $editable ? '' : ' disabled' ) . '><table class="form-table" role="presentation">';
	}

	/**
	 * Closes a form, with a button if it can be sent.
	 *
	 * @param bool   $editable As in open().
	 * @param string $button   Button text.
	 */
	public static function close( bool $editable, string $button ): void {
		echo '</table></fieldset>';
		if ( $editable ) {
			echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html( $button ) . '</button></p>';
		}
		echo '</form>';
	}

	/**
	 * A one-button form, e.g. "Deactivate".
	 *
	 * @param string              $action One of NewsroomModule::ACTIONS.
	 * @param int                 $id     Object id.
	 * @param string              $button Button text.
	 * @param array<string,mixed> $fields Hidden fields.
	 */
	public static function button( string $action, int $id, string $button, array $fields = array() ): void {
		echo '<form class="anh-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d">', esc_attr( $action ), (int) $id );
		foreach ( $fields as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( (string) $value ) );
		}
		wp_nonce_field( $action . '_' . $id );
		echo '<button type="submit" class="button">' . esc_html( $button ) . '</button></form>';
	}

	/**
	 * Table row with a text or number input.
	 *
	 * @param string $name  Field name; "a[b]" is allowed.
	 * @param string $label Label.
	 * @param mixed  $value Value.
	 * @param string $help  Explanation.
	 * @param string $type  Input type.
	 */
	public static function input( string $name, string $label, mixed $value, string $help = '', string $type = 'text' ): void {
		self::row( $name, $label );
		printf(
			'<input type="%s" class="regular-text" id="%s" name="%s" value="%s"%s>',
			esc_attr( $type ),
			esc_attr( self::id( $name ) ),
			esc_attr( $name ),
			esc_attr( NewsroomGuard::text( $value ) ),
			'number' === $type ? ' min="0"' : ''
		);
		self::row_end( $help );
	}

	/**
	 * Table row with a text area. A list becomes one entry per line.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param mixed  $value Text or list of strings.
	 * @param string $help  Explanation.
	 */
	public static function textarea( string $name, string $label, mixed $value, string $help = '' ): void {
		self::row( $name, $label );
		printf(
			'<textarea class="large-text" rows="4" id="%s" name="%s">%s</textarea>',
			esc_attr( self::id( $name ) ),
			esc_attr( $name ),
			esc_textarea( is_array( $value ) ? implode( "\n", $value ) : NewsroomGuard::text( $value ) )
		);
		self::row_end( $help );
	}

	/**
	 * Table row with a selection.
	 *
	 * @param string                   $name    Field name.
	 * @param string                   $label   Label.
	 * @param mixed                    $value   Selected key.
	 * @param array<int|string,string> $options Key => text.
	 * @param string                   $help    Explanation.
	 */
	public static function select( string $name, string $label, mixed $value, array $options, string $help = '' ): void {
		self::row( $name, $label );
		printf( '<select id="%s" name="%s">', esc_attr( self::id( $name ) ), esc_attr( $name ) );
		foreach ( $options as $key => $text ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( (string) $key ),
				NewsroomGuard::text( $value ) === (string) $key ? ' selected' : '',
				esc_html( $text )
			);
		}
		echo '</select>';
		self::row_end( $help );
	}

	/**
	 * Table row with one checkbox.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param mixed  $value Whether ticked.
	 * @param string $text  Text beside the box.
	 */
	public static function checkbox( string $name, string $label, mixed $value, string $text ): void {
		self::row( $name, $label );
		printf(
			'<label><input type="checkbox" id="%s" name="%s" value="1"%s> %s</label>',
			esc_attr( self::id( $name ) ),
			esc_attr( $name ),
			$value ? ' checked' : '',
			esc_html( $text )
		);
		self::row_end( '' );
	}

	/**
	 * Table row with several checkboxes.
	 *
	 * @param string                $name    Field name without "[]".
	 * @param string                $label   Label.
	 * @param mixed                 $values  Ticked keys.
	 * @param array<string,string>  $options Key => text.
	 */
	public static function checkboxes( string $name, string $label, mixed $values, array $options ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		foreach ( $options as $key => $text ) {
			printf(
				'<label class="anh-choice"><input type="checkbox" name="%s[]" value="%s"%s> %s</label>',
				esc_attr( $name ),
				esc_attr( $key ),
				in_array( $key, (array) $values, true ) ? ' checked' : '',
				esc_html( $text )
			);
		}
		echo '</td></tr>';
	}

	/**
	 * Start of a labelled row.
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 */
	private static function row( string $name, string $label ): void {
		echo '<tr><th scope="row"><label for="' . esc_attr( self::id( $name ) ) . '">' . esc_html( $label ) . '</label></th><td>';
	}

	/**
	 * End of a row.
	 *
	 * @param string $help Explanation.
	 */
	private static function row_end( string $help ): void {
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Element id of a field name.
	 *
	 * @param string $name Field name.
	 */
	private static function id( string $name ): string {
		return 'anh-' . trim( (string) preg_replace( '/[^a-z0-9_]+/i', '-', $name ), '-' );
	}
}
