<?php
/**
 * Figures of the AI check per provider and model: costs, run times, errors and quality.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Admin;

use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\Check\Details;
use Autonewshost\Newsdesk\Stats\Evaluation;
use Autonewshost\Newsdesk\Stats\Extra;
use Autonewshost\Newsdesk\Stats\Quality;
use Autonewshost\Redaktion\Address;

defined( 'ABSPATH' ) || exit;

/**
 * Sections of the tab "Connections". All other statistics are in the workspace.
 */
final class AiFigures {

	private const DAYS_DEFAULT = Evaluation::DEFAULT_DAYS;
	private const PERIODS      = Evaluation::PERIODS;

	/**
	 * Id of the list of failed tools on the page.
	 */
	private const TOOLS = 'anh-failed-tools';

	/**
	 * Run times and errors, and why tools of the AI failed.
	 */
	public static function render_runs(): void {
		self::checks( 'runs' );
		self::tools();
	}

	/**
	 * Address of the tool errors of one event.
	 *
	 * @param int $event Event id.
	 */
	public static function tools_url( int $event ): string {
		return Backend::url( Backend::CONNECTIONS, 'runs', array( 'event' => $event ), self::TOOLS );
	}

	/**
	 * Failed tools with their messages, which can name connections and limits: of the chosen
	 * period including today, or all of the event in the request.
	 */
	private static function tools(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only selects what is shown.
		$event        = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
		list( $from ) = Evaluation::period( isset( $_GET['days'] ) ? absint( $_GET['days'] ) : self::DAYS_DEFAULT, time() );
		// phpcs:enable
		$rows = Quality::tool_failures( $event ? 0 : (int) strtotime( $from . ' 00:00:00 UTC' ), $event );
		echo '<h3 id="' . esc_attr( self::TOOLS ) . '">' . esc_html__( 'Failed tools', 'autonewshost' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Why tools failed that the AI used in a check. The check then went on without them. The newest 50 checks, including today.', 'autonewshost' ) . '</p>';
		if ( $event ) {
			/* translators: %d: number of the story. */
			echo '<p>' . esc_html( sprintf( __( 'Only story %d.', 'autonewshost' ), $event ) ) . ' <a href="' . esc_url( Backend::url( Backend::CONNECTIONS, 'runs', array(), self::TOOLS ) ) . '">' . esc_html__( 'Show all', 'autonewshost' ) . '</a></p>';
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Story', 'autonewshost' ) . '</th><th>' . esc_html__( 'Time', 'autonewshost' ) . '</th><th>' . esc_html__( 'Provider', 'autonewshost' ) . '</th><th>' . esc_html__( 'Model', 'autonewshost' ) . '</th><th>' . esc_html__( 'Error', 'autonewshost' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No tool failed.', 'autonewshost' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$errors = array();
			foreach ( $row['errors'] as $error ) {
				$name     = implode( ' · ', array_filter( array( $error['tool'], $error['server'] ) ) );
				$errors[] = ( '' === $name ? '' : '<strong>' . esc_html( Details::mask( $name ) ) . ':</strong> ' ) . esc_html( '' === $error['text'] ? __( 'no message', 'autonewshost' ) : Details::mask( $error['text'] ) );
			}
			echo '<tr><td><a href="' . esc_url( Address::url( 'meldungen/' . $row['event_id'] ) ) . '">' . esc_html( '' === $row['headline'] ? '#' . $row['event_id'] : $row['headline'] ) . '</a></td><td>' . esc_html( (string) wp_date( 'Y-m-d H:i', $row['at'] ) ) . '</td><td>' . esc_html( $row['provider'] ) . '</td><td>' . esc_html( $row['model'] ) . '</td><td>' . wp_kses_post( implode( '<br>', $errors ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Second rounds, held checks and broken answers.
	 */
	public static function render_quality(): void {
		self::checks( 'quality' );
	}

	/**
	 * Tab "AI cost": measured token use and cost per connection and model, and per finished check.
	 */
	public static function render_costs(): void {
		$rows = Extra::cost_report();
		echo '<p class="description">' . esc_html__( 'Measured from the real calls since the token count began, priced with the approximate price list. Per check = cost divided by the finished checks with this model since then; a check with a retry on a stronger model counts for both.', 'autonewshost' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Connection', 'autonewshost' ) . '</th><th>' . esc_html__( 'Model', 'autonewshost' ) . '</th><th>' . esc_html__( 'Calls', 'autonewshost' ) . '</th><th>' . esc_html__( 'Tokens', 'autonewshost' ) . '</th><th>' . esc_html__( 'Cost (USD)', 'autonewshost' ) . '</th><th>' . esc_html__( 'Checks', 'autonewshost' ) . '</th><th>' . esc_html__( 'Per check (USD)', 'autonewshost' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No token use measured yet.', 'autonewshost' ) . '</td></tr>';
		}
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( (string) $r['connection'] ) . '</td><td>' . esc_html( (string) $r['model'] ) . '</td><td>' . (int) $r['calls'] . '</td><td>' . esc_html( number_format_i18n( (int) $r['tokens'] ) ) . '</td><td>' . ( null === $r['usd'] ? '–' : esc_html( number_format_i18n( (float) $r['usd'], 2 ) ) ) . '</td><td>' . (int) $r['checks'] . '</td><td>' . ( null === $r['per_check'] ? '–' : esc_html( number_format_i18n( (float) $r['per_check'], 3 ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Run times and errors, or how often a check needed help, per provider and model: read-only figures, no judgement.
	 *
	 * @param string $section runs or quality.
	 */
	private static function checks( string $section ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects what is shown.
		list( $from, $to, $days ) = Evaluation::period( isset( $_GET['days'] ) ? absint( $_GET['days'] ) : self::DAYS_DEFAULT, time() );
		$start                    = (int) strtotime( $from . ' 00:00:00 UTC' );
		$end                      = (int) strtotime( $to . ' 00:00:00 UTC' ) + DAY_IN_SECONDS;
		self::period_form( $section, $days );
		$rows = Quality::by_provider( Quality::checks( $start, $end ) );
		if ( 'runs' === $section ) {
			echo '<p class="description">' . esc_html__( 'Duration and failures of the AI checks per provider and model. Shares are only shown from at least 20 checks.', 'autonewshost' ) . '</p>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Provider', 'autonewshost' ) . '</th><th>' . esc_html__( 'Model', 'autonewshost' ) . '</th><th>' . esc_html__( 'Checks', 'autonewshost' ) . '</th><th>' . esc_html__( 'Median (s)', 'autonewshost' ) . '</th><th>' . esc_html__( '90th percentile (s)', 'autonewshost' ) . '</th><th>' . esc_html__( 'Errors', 'autonewshost' ) . '</th><th>' . esc_html__( 'Kinds of error', 'autonewshost' ) . '</th></tr></thead><tbody>';
			if ( ! $rows ) {
				echo '<tr><td colspan="7">' . esc_html__( 'No checks in this period.', 'autonewshost' ) . '</td></tr>';
			}
			foreach ( $rows as $r ) {
				$kinds = array();
				foreach ( $r['error_kinds'] as $kind => $n ) {
					$kinds[] = $kind . ' ' . $n;
				}
				echo '<tr><td>' . esc_html( (string) $r['provider'] ) . '</td><td>' . esc_html( (string) $r['model'] ) . '</td><td>' . (int) $r['checks'] . '</td><td>' . ( null === $r['median_s'] ? '–' : esc_html( number_format_i18n( (float) $r['median_s'], 1 ) ) ) . '</td><td>' . ( null === $r['p90_s'] ? '–' : esc_html( number_format_i18n( (float) $r['p90_s'], 1 ) ) ) . '</td><td>' . (int) $r['errors'] . ' (' . esc_html( self::pct( $r['share_errors'] ) ) . ')</td><td>' . esc_html( implode( ', ', $kinds ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			return;
		}
		echo '<p class="description">' . esc_html__( 'How often a check needed a second round, was held because quotes were not found, or returned no valid JSON, per provider and model. Shares are only shown from at least 20 checks.', 'autonewshost' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Provider', 'autonewshost' ) . '</th><th>' . esc_html__( 'Model', 'autonewshost' ) . '</th><th>' . esc_html__( 'Checks', 'autonewshost' ) . '</th><th>' . esc_html__( 'Second round', 'autonewshost' ) . '</th><th>' . esc_html__( 'Held (quotes not found)', 'autonewshost' ) . '</th><th>' . esc_html__( 'No valid JSON', 'autonewshost' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No checks in this period.', 'autonewshost' ) . '</td></tr>';
		}
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( (string) $r['provider'] ) . '</td><td>' . esc_html( (string) $r['model'] ) . '</td><td>' . (int) $r['checks'] . '</td><td>' . (int) $r['corrected'] . ' (' . esc_html( self::pct( $r['share_corrected'] ) ) . ')</td><td>' . (int) $r['held'] . ' (' . esc_html( self::pct( $r['share_held'] ) ) . ')</td><td>' . (int) $r['no_json'] . ' (' . esc_html( self::pct( $r['share_no_json'] ) ) . ')</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Period selector.
	 *
	 * @param string $section Section.
	 * @param int    $days    Selected period.
	 */
	private static function period_form( string $section, int $days ): void {
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="' . esc_attr( Backend::SLUG ) . '"><input type="hidden" name="tab" value="' . esc_attr( Backend::CONNECTIONS ) . '"><input type="hidden" name="section" value="' . esc_attr( $section ) . '">';
		echo '<select name="days" aria-label="' . esc_attr__( 'Period', 'autonewshost' ) . '">';
		foreach ( self::PERIODS as $d ) {
			/* translators: %d: days */
			echo '<option value="' . (int) $d . '"' . selected( $days, $d, false ) . '>' . esc_html( sprintf( __( 'Last %d days', 'autonewshost' ), $d ) ) . '</option>';
		}
		echo '</select> <button class="button">' . esc_html_x( 'Show', 'newsdesk', 'autonewshost' ) . '</button></form>';
	}

	/**
	 * Share as percent text, "–" with too little data.
	 *
	 * @param float|null $value Share 0..1.
	 */
	private static function pct( ?float $value ): string {
		return null === $value ? '–' : number_format_i18n( $value * 100, 1 ) . ' %';
	}
}
