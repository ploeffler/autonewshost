<?php
/**
 * Folders of sources: the screen of WordPress for the taxonomy, with the filter rules and the
 * settings that a folder passes on to its sources.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Admin;

use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\Sources\Folders;
use Autonewshost\Newsdesk\Sources\SourcePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Has no menu entry; Website > Filters links to it.
 */
final class FolderScreen {

	/**
	 * Hooks the fields and the way back.
	 */
	public static function register(): void {
		add_action( Folders::TAXONOMY . '_add_form_fields', array( self::class, 'add_fields' ) );
		add_action( Folders::TAXONOMY . '_edit_form_fields', array( self::class, 'edit_fields' ) );
		add_action( 'created_' . Folders::TAXONOMY, array( self::class, 'save' ) );
		add_action( 'edited_' . Folders::TAXONOMY, array( self::class, 'save' ) );
		add_action( 'admin_notices', array( self::class, 'way_back' ) );
		add_filter( 'parent_file', array( self::class, 'parent_file' ) );
	}

	/**
	 * Address of the screen.
	 */
	public static function url(): string {
		return admin_url( 'edit-tags.php?taxonomy=' . Folders::TAXONOMY . '&post_type=' . SourcePostType::NAME );
	}

	/**
	 * Whether the screen is open.
	 */
	private static function open(): bool {
		$screen = get_current_screen();
		return $screen && Folders::TAXONOMY === $screen->taxonomy;
	}

	/**
	 * Marks the menu entry of the plugin as open.
	 *
	 * @param mixed $parent_file Parent file.
	 * @return mixed
	 */
	public static function parent_file( $parent_file ) {
		return self::open() ? Backend::SLUG : $parent_file;
	}

	/**
	 * Leads back to the page of the plugin.
	 */
	public static function way_back(): void {
		if ( self::open() ) {
			echo '<p><a href="' . esc_url( Backend::url( Backend::WEBSITE, 'filters' ) ) . '">' . esc_html( 'AutoNewsHost › ' . Backend::tabs()[ Backend::WEBSITE ] . ' › ' . __( 'Filters', 'autonewshost' ) ) . '</a></p>';
		}
	}

	/**
	 * Explains the filter rule syntax.
	 */
	public static function rules_help(): void {
		echo '<p class="description">' . esc_html__( 'One rule per line: "keyword: text", "section: name", "language: de" or "age: 7d" (h, d, w). A leading minus excludes: "-keyword: horoscope". Several include rules of the same kind are alternatives, different kinds must all match; any exclude rule drops the item. Items without section, language or date are not dropped by rules about them. Lines starting with # are comments. Rules apply when feeds are fetched.', 'autonewshost' ) . '</p>';
	}

	/**
	 * Fields when adding a folder.
	 */
	public static function add_fields(): void {
		echo '<div class="form-field"><label for="anh_nd_folder_rules">' . esc_html__( 'Filter rules', 'autonewshost' ) . '</label><textarea id="anh_nd_folder_rules" name="anh_nd_folder_rules" rows="4"></textarea>';
		self::rules_help();
		echo '</div>';
		self::apply_fields( false );
	}

	/**
	 * Fields when editing a folder.
	 *
	 * @param \WP_Term $term Folder.
	 */
	public static function edit_fields( \WP_Term $term ): void {
		echo '<tr class="form-field"><th><label for="anh_nd_folder_rules">' . esc_html__( 'Filter rules', 'autonewshost' ) . '</label></th><td><textarea id="anh_nd_folder_rules" name="anh_nd_folder_rules" rows="4" class="large-text code">' . esc_textarea( (string) get_term_meta( $term->term_id, Folders::RULES, true ) ) . '</textarea>';
		self::rules_help();
		echo '</td></tr>';
		self::apply_fields( true );
	}

	/**
	 * Shared settings that are applied to every source in the folder when saved.
	 *
	 * @param bool $table Render as table rows.
	 */
	private static function apply_fields( bool $table ): void {
		$choices = array(
			''  => __( '– leave unchanged –', 'autonewshost' ),
			'1' => __( 'on', 'autonewshost' ),
			'0' => __( 'off', 'autonewshost' ),
		);
		$fields  = array(
			'anh_nd_folder_active'   => __( 'Active', 'autonewshost' ),
			'anh_nd_folder_fulltext' => __( 'Load article text', 'autonewshost' ),
		);
		wp_nonce_field( 'anh_nd_folder', 'anh_nd_folder_nonce' );
		foreach ( $fields as $name => $label ) {
			echo $table ? '<tr class="form-field"><th><label for="' . esc_attr( $name ) . '">' : '<div class="form-field"><label for="' . esc_attr( $name ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
			echo esc_html( $label ) . ( $table ? '</label></th><td>' : '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
			self::select( $name, $choices, '' );
			echo $table ? '</td></tr>' : '</div>';
		}
		echo $table ? '<tr class="form-field"><th><label for="anh_nd_folder_interval">' : '<div class="form-field"><label for="anh_nd_folder_interval">'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
		echo esc_html__( 'Fetch interval (minutes)', 'autonewshost' ) . ( $table ? '</label></th><td>' : '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
		echo '<input type="number" min="1" max="1440" id="anh_nd_folder_interval" name="anh_nd_folder_interval" value="">';
		echo '<p class="description">' . esc_html__( 'Values you choose here are set on all sources in this folder and its subfolders when you save. Empty or unchanged leaves them as they are.', 'autonewshost' ) . '</p>';
		echo $table ? '</td></tr>' : '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
	}

	/**
	 * Renders a select element.
	 *
	 * @param string               $name    Field name.
	 * @param array<string,string> $options Choices.
	 * @param string               $value   Current value.
	 */
	private static function select( string $name, array $options, string $value ): void {
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '">';
		foreach ( $options as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Saves folder rules and applies shared settings.
	 *
	 * @param int $term_id Folder id.
	 */
	public static function save( int $term_id ): void {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['anh_nd_folder_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['anh_nd_folder_nonce'] ) ), 'anh_nd_folder' ) ) {
			return;
		}
		$value    = static fn( string $key ): string => isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		update_term_meta( $term_id, Folders::RULES, $value( 'anh_nd_folder_rules' ) );
		$settings = array();
		foreach ( array(
			'active'   => 'anh_nd_folder_active',
			'fulltext' => 'anh_nd_folder_fulltext',
		) as $key => $field ) {
			if ( in_array( $value( $field ), array( '0', '1' ), true ) ) {
				$settings[ $key ] = '1' === $value( $field );
			}
		}
		if ( (int) $value( 'anh_nd_folder_interval' ) > 0 ) {
			$settings['interval'] = (int) $value( 'anh_nd_folder_interval' );
		}
		if ( $settings ) {
			Folders::apply( Folders::source_ids( $term_id ), $settings );
		}
	}
}
