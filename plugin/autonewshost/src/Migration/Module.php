<?php
/**
 * Admin page and command of the migration.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Migration;

use Autonewshost\Data\Log;

defined( 'ABSPATH' ) || exit;

/**
 * Page "Migration" and `wp autonewshost migrate`. The import creates newsrooms, so it
 * needs an administrator. The uploaded file is read and not stored.
 */
final class Module {

	public const SLUG       = 'autonewshost-migration';
	public const CAPABILITY = 'manage_options';
	public const ACTION     = 'anh_migrate';
	public const REPORT     = 'anh_migration_report_';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_admin_pages', array( self::class, 'pages' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'submit' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'autonewshost migrate', array( self::class, 'cli' ) );
		}
	}

	/**
	 * Adds the menu entry.
	 *
	 * @param array<string,array<string,mixed>> $pages Pages of other components.
	 * @return array<string,array<string,mixed>>
	 */
	public static function pages( array $pages ): array {
		$pages[ self::SLUG ] = array(
			'title'      => __( 'Migration', 'autonewshost' ),
			'capability' => self::CAPABILITY,
			'callback'   => array( self::class, 'render' ),
		);
		return $pages;
	}

	/**
	 * Takes the uploaded file.
	 */
	public static function submit(): void {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		$tmp    = isset( $_FILES['file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['file']['tmp_name'] ) ) : '';
		$json   = '' !== $tmp && is_uploaded_file( $tmp )
			? (string) file_get_contents( $tmp, false, null, 0, Migrator::MAX_BYTES + 1 ) // phpcs:ignore WordPress.WP.AlternativeFunctions -- uploaded local file.
			: '';
		$report = self::import( $json, ! empty( $_POST['apply'] ) );
		set_transient( self::REPORT . get_current_user_id(), is_wp_error( $report ) ? $report->get_error_message() : $report, 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Imports a configuration file of the Python version.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of config.json.
	 *
	 * [--apply]
	 * : Write. Without it the command only reports what it would do.
	 *
	 * @param string[]             $args  Path of the file.
	 * @param array<string,string> $assoc Options.
	 */
	public static function cli( array $args, array $assoc ): void {
		$file = (string) ( $args[0] ?? '' );
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			\WP_CLI::error( 'File not found: ' . $file );
		}
		$report = self::import( (string) file_get_contents( $file, false, null, 0, Migrator::MAX_BYTES + 1 ), isset( $assoc['apply'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
		if ( is_wp_error( $report ) ) {
			\WP_CLI::error( $report->get_error_message() );
		}
		foreach ( $report['items'] as $item ) {
			\WP_CLI::line( sprintf( '%-10s %-14s %s', $item['type'], $item['status'], $item['name'] ) );
		}
		foreach ( $report['notes'] as $note ) {
			\WP_CLI::line( $note );
		}
		if ( $report['not_imported'] ) {
			\WP_CLI::line( 'Not imported: ' . implode( ', ', $report['not_imported'] ) );
		}
		\WP_CLI::success( $report['applied'] ? 'Imported.' : 'Dry run, nothing was written. Add --apply to import.' );
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$report = get_transient( self::REPORT . get_current_user_id() );
		delete_transient( self::REPORT . get_current_user_id() );

		echo '<div class="wrap"><h1>' . esc_html__( 'Migration', 'autonewshost' ) . '</h1>';
		TakeoverPage::render();
		echo '<h2>' . esc_html__( 'Import the configuration of the Python version', 'autonewshost' ) . '</h2>';
		echo '<p>' . esc_html__( 'Takes over newsroom, presenters, shows and schedules from the config.json of the former Python version. Nothing that exists is changed. Imported schedules are switched off. Keys and passwords are not taken over, and the file is not stored.', 'autonewshost' ) . '</p>';
		if ( is_string( $report ) ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $report ) );
		} elseif ( is_array( $report ) ) {
			self::report( $report );
		}
		printf( '<form method="post" action="%s" enctype="multipart/form-data">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( self::ACTION ) );
		wp_nonce_field( self::ACTION );
		echo '<p><label for="anh-config">config.json</label> <input type="file" id="anh-config" name="file" accept=".json,application/json" required></p>';
		echo '<p><label><input type="checkbox" name="apply" value="1"> ' . esc_html__( 'Import now (otherwise this is a dry run that writes nothing)', 'autonewshost' ) . '</label></p>';
		submit_button( __( 'Check file', 'autonewshost' ) );
		echo '</form></div>';
	}

	/**
	 * Runs the import and records it.
	 *
	 * @param string $json  File content.
	 * @param bool   $apply Whether to write.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function import( string $json, bool $apply ) {
		$report = Migrator::run( $json, $apply );
		if ( $apply && ! is_wp_error( $report ) ) {
			$created = array_count_values( array_column( $report['items'], 'status' ) )['created'] ?? 0;
			Log::add( 'migration', 0, 'imported', 'real', get_current_user_id(), array( 'created' => $created ) );
		}
		return $report;
	}

	/**
	 * Prints a report.
	 *
	 * @param array<string,mixed> $report Result of Migrator::run().
	 */
	private static function report( array $report ): void {
		$types    = array(
			'newsroom'  => __( 'Newsroom', 'autonewshost' ),
			'presenter' => __( 'Presenter', 'autonewshost' ),
			'staff'     => __( 'Staff member', 'autonewshost' ),
			'show'      => __( 'Show', 'autonewshost' ),
			'schedule'  => __( 'Schedule', 'autonewshost' ),
		);
		$statuses = array(
			'create'  => __( 'would be created', 'autonewshost' ),
			'created' => __( 'created', 'autonewshost' ),
			'exists'  => __( 'exists, left unchanged', 'autonewshost' ),
			'failed'  => __( 'failed', 'autonewshost' ),
		);
		echo '<h3>' . esc_html( $report['applied'] ? __( 'Import report', 'autonewshost' ) : __( 'Dry run: nothing was written', 'autonewshost' ) ) . '</h3>';
		echo '<table class="widefat striped"><tbody>';
		foreach ( $report['items'] as $item ) {
			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td>%3$s</td></tr>',
				esc_html( $types[ $item['type'] ] ?? $item['type'] ),
				esc_html( $item['name'] ),
				esc_html( $statuses[ $item['status'] ] ?? $item['status'] )
			);
		}
		echo '</tbody></table>';
		self::list( __( 'Notes', 'autonewshost' ), $report['notes'] );
		self::list( __( 'Not imported', 'autonewshost' ), $report['not_imported'] );
	}

	/**
	 * Prints a titled list, nothing when it is empty.
	 *
	 * @param string   $title   Heading.
	 * @param string[] $entries Entries.
	 */
	private static function list( string $title, array $entries ): void {
		if ( ! $entries ) {
			return;
		}
		echo '<h3>' . esc_html( $title ) . '</h3><ul>';
		foreach ( $entries as $entry ) {
			echo '<li>' . esc_html( $entry ) . '</li>';
		}
		echo '</ul>';
	}
}
