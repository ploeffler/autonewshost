<?php
/**
 * Admin page "Maintenance".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Maintenance;

defined( 'ABSPATH' ) || exit;

/**
 * Retention settings, export, import and the note on backups. The settings need
 * `anh_manage_settings`; export and import touch every newsroom and need an administrator.
 */
final class Page {

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( Module::CAPABILITY ) ) {
			return;
		}
		$notice = get_transient( Module::NOTICE . get_current_user_id() );
		delete_transient( Module::NOTICE . get_current_user_id() );

		if ( is_array( $notice ) ) {
			printf(
				'<div class="notice notice-%1$s"><p>%2$s</p></div>',
				empty( $notice['error'] ) ? 'success' : 'error',
				esc_html( (string) ( $notice['message'] ?? '' ) )
			);
		}

		echo '<h3>' . esc_html__( 'Retention', 'autonewshost' ) . '</h3>';
		echo '<p>' . esc_html__( 'Expired entries and files are deleted once a day and cannot be restored. 0 keeps them for ever.', 'autonewshost' ) . '</p>';
		self::open( 'anh_retention' );
		echo '<table class="form-table" role="presentation">';
		$labels = array(
			'jobs_days'         => __( 'Finished jobs (days)', 'autonewshost' ),
			'log_days'          => __( 'Log entries (days)', 'autonewshost' ),
			'usage_days'        => __( 'Usage records (days)', 'autonewshost' ),
			'unused_media_days' => __( 'Media that no published episode shows (days)', 'autonewshost' ),
		);
		$values = Retention::all();
		foreach ( array_intersect_key( $values, $labels ) as $key => $value ) {
			printf(
				'<tr><th scope="row"><label for="anh-%1$s">%2$s</label></th><td><input type="number" min="0" id="anh-%1$s" name="%1$s" value="%3$d" class="small-text"></td></tr>',
				esc_attr( $key ),
				esc_html( $labels[ $key ] ),
				(int) $value
			);
		}
		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="delete_archived_media" value="1"%2$s> %3$s</label></td></tr>',
			esc_html__( 'Media of published episodes', 'autonewshost' ),
			checked( (bool) $values['delete_archived_media'], true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper returns a safe attribute.
			esc_html__( 'Delete them when an episode leaves archive and feeds', 'autonewshost' )
		);
		echo '</table>';
		submit_button();
		echo '</form>';

		if ( current_user_can( 'manage_options' ) ) {
			echo '<h3>' . esc_html__( 'Export and import', 'autonewshost' ) . '</h3>';
			echo '<p>' . esc_html__( 'The file holds the retention settings, the style of the station, newsrooms with their virtual staff, studios, schedules and shows. Studios and style come without their pictures and clips. It holds no keys or passwords, no media or episodes.', 'autonewshost' ) . '</p>';
			echo '<p>' . esc_html__( 'While the newsdesk runs, the file also holds sources with their newsroom, focus topics and the settings of the newsdesk. Connections, access data in feed addresses and choices that point to this website (categories, author, standard image) are left out. A source whose address had access data is imported switched off.', 'autonewshost' ) . '</p>';
			self::open( 'anh_export' );
			echo '<p><strong>' . esc_html__( 'The file contains the e-mail addresses of the people in your newsrooms, with their roles there. Keep it safe.', 'autonewshost' ) . '</strong></p>';
			submit_button( __( 'Download export file', 'autonewshost' ), 'secondary' );
			echo '</form>';
			self::open( 'anh_import', ' enctype="multipart/form-data"' );
			echo '<p><label for="anh-file">' . esc_html__( 'Export file', 'autonewshost' ) . '</label> <input type="file" id="anh-file" name="file" accept=".json,application/json" required></p>';
			echo '<p>' . esc_html__( 'Entries with the same name are overwritten, including approval levels and limits. Nothing is removed.', 'autonewshost' ) . '</p>';
			echo '<p><label><input type="checkbox" name="people" value="1"> ' . esc_html__( 'Also take over the roles of people', 'autonewshost' ) . '</label><br>' . esc_html__( 'Whoever has an account here with an e-mail address of the file gets the roles of the file in the newsroom, in place of the ones held there. No accounts are created. Choose this only for a file that you exported yourself: it gives people rights.', 'autonewshost' ) . '</p>';
			submit_button( __( 'Import', 'autonewshost' ), 'secondary' );
			echo '</form>';
		}

		echo '<h3>' . esc_html__( 'Backup', 'autonewshost' ) . '</h3>';
		echo '<p>' . esc_html__( 'The export file is not a backup. Back up the whole database, including the tables whose names contain "anh_", and the uploads folder (wp-content/uploads), and try restoring the backup now and then.', 'autonewshost' ) . '</p>';
	}

	/**
	 * Opens a form for admin-post.php with its nonce.
	 *
	 * @param string $action     Action.
	 * @param string $attributes Further attributes, fixed text.
	 */
	private static function open( string $action, string $attributes = '' ): void {
		printf( '<form method="post" action="%1$s"%2$s>', esc_url( admin_url( 'admin-post.php' ) ), $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed text.
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
		wp_nonce_field( $action );
	}
}
