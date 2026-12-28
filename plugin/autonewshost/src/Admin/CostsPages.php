<?php
/**
 * Screen of the cost and operations overview.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Approval\Policy;
use Autonewshost\Data\Episodes;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Schedule\Health;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Usage\Budget;
use Autonewshost\Usage\Forecast;
use Autonewshost\Usage\Report;

defined( 'ABSPATH' ) || exit;

/**
 * Costs per show, episode and purpose, limits and preview, jobs, errors and the tick.
 * People see only the shows of their newsrooms; administrators see everything.
 */
final class CostsPages {

	public const SLUG = 'anh-costs';

	/**
	 * Address of the screen.
	 *
	 * @param array<string,string> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Translated periods: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function periods(): array {
		return array(
			'today' => __( 'Today', 'autonewshost' ),
			'month' => __( 'This month', 'autonewshost' ),
			'30d'   => __( 'Last 30 days', 'autonewshost' ),
		);
	}

	/**
	 * Start of a period.
	 *
	 * @param string   $period Key of periods().
	 * @param int|null $now    Unix time.
	 */
	public static function since( string $period, ?int $now = null ): int {
		if ( 'today' === $period ) {
			return Budget::day_start( $now );
		}
		return '30d' === $period ? Budget::day_start( ( $now ?? time() ) - 29 * DAY_IN_SECONDS ) : Budget::month_start( $now );
	}

	/**
	 * Shows the actor may see the costs of, deactivated ones included.
	 *
	 * @param Actor $actor Who looks.
	 * @return array<int,array<string,mixed>> Id => template plus `active`.
	 */
	public static function shows( Actor $actor ): array {
		$shows = array();
		$posts = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$show = Template::get( (int) $post->ID );
			if ( $show && Matrix::allowed( $actor, Capabilities::VIEW_COSTS, (int) $show['newsroom_id'] ) ) {
				$shows[ (int) $post->ID ] = array( 'active' => 'publish' === $post->post_status ) + $show;
			}
		}
		return $shows;
	}

	/**
	 * Prints the screen.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::VIEW_COSTS, null ) ) {
			return;
		}
		$periods = self::periods();
		$period  = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects what is shown.
		$period  = isset( $periods[ $period ] ) ? $period : 'month';
		$shows   = self::shows( $actor );
		// Records of deleted shows belong to no newsroom; only administrators see those.
		$all = ! $actor->is_virtual() && user_can( $actor->user_id, 'manage_options' );
		$ids = $all ? null : array_keys( $shows );

		NewsroomForm::start( __( 'Costs and operations', 'autonewshost' ) );
		self::limits( $actor, $shows );
		self::preview( $shows );

		echo '<h2>' . esc_html__( 'Costs', 'autonewshost' ) . '</h2><p>';
		foreach ( $periods as $key => $label ) {
			echo $key === $period
				? '<strong>' . esc_html( $label ) . '</strong> '
				: '<a href="' . esc_url( self::url( array( 'period' => $key ) ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p>';
		$since = self::since( $period );
		self::by_show( $shows, Report::usage( 'show_id', $since, $ids ) );
		self::by_episode( $shows, Report::usage( 'episode_id', $since, $ids ) );
		self::by_purpose( Report::usage( 'purpose', $since, $ids ) );
		echo '<p class="description">' . esc_html(
			Newsdesk::blocked()
				? __( 'Calls without a currency have no known costs, e.g. rendering in OpenHands. Their limits are set in Cross-Source Fact Check.', 'autonewshost' )
				: __( 'Calls without a currency have no known costs, e.g. rendering in OpenHands. Their limits are set under Connections.', 'autonewshost' )
		) . '</p>';
		if ( $all ) {
			self::connections();
		}

		self::operations( $shows, $ids );
		NewsroomForm::end();
	}

	/**
	 * One line per show with its limits and what is left.
	 *
	 * @param Actor                          $actor Who looks.
	 * @param array<int,array<string,mixed>> $shows Shows.
	 */
	private static function limits( Actor $actor, array $shows ): void {
		echo '<h2>' . esc_html__( 'Limits per show', 'autonewshost' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Once a limit is reached, jobs wait and are tried again the next day. A daily limit of 0 pauses the show. An empty monthly limit means none. News held back for more than two days is dropped.', 'autonewshost' ) . '</p>';
		self::table( array( __( 'Show', 'autonewshost' ), __( 'Today (USD)', 'autonewshost' ), __( 'This month (USD)', 'autonewshost' ), __( 'State', 'autonewshost' ), __( 'Limits per day and month (USD)', 'autonewshost' ) ) );
		foreach ( $shows as $id => $show ) {
			$daily   = (float) Policy::show( $id )['max_cost_usd'];
			$monthly = Budget::monthly( $id );
			echo '<tr><td>' . esc_html( $show['title'] ) . '</td>';
			echo '<td>' . esc_html( self::amount( Budget::spent( $id, Budget::day_start() ) ) . ' / ' . number_format_i18n( $daily, 2 ) ) . '</td>';
			echo '<td>' . esc_html( self::amount( Budget::spent( $id, Budget::month_start() ) ) . ' / ' . ( null === $monthly ? '–' : number_format_i18n( $monthly, 2 ) ) ) . '</td>';
			echo '<td>' . esc_html( self::state( $show['active'], ! Budget::check( $id )->ok ) ) . '</td><td>';
			if ( CostsActions::may_limit( $actor, (int) $show['newsroom_id'] ) ) {
				self::limit_form( $id, $daily, $monthly );
			} else {
				echo '–';
			}
			echo '</td></tr>';
		}
		self::table_end( count( $shows ), 5, __( 'No shows yet.', 'autonewshost' ) );
	}

	/**
	 * The form for both limits of one show.
	 *
	 * @param int        $id      Show.
	 * @param float      $daily   Daily limit.
	 * @param float|null $monthly Monthly limit.
	 */
	private static function limit_form( int $id, float $daily, ?float $monthly ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		printf( '<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d">', esc_attr( CostsModule::ACTION ), (int) $id );
		wp_nonce_field( CostsModule::ACTION . '_' . $id );
		printf(
			'<input type="text" inputmode="decimal" size="7" name="max_cost_usd" value="%s" aria-label="%s"> ',
			esc_attr( (string) $daily ),
			esc_attr__( 'Daily limit in USD', 'autonewshost' )
		);
		printf(
			'<input type="text" inputmode="decimal" size="7" name="max_month_usd" value="%s" aria-label="%s"> ',
			esc_attr( null === $monthly ? '' : (string) $monthly ),
			esc_attr__( 'Monthly limit in USD', 'autonewshost' )
		);
		echo '<button type="submit" class="button">' . esc_html__( 'Save', 'autonewshost' ) . '</button></form>';
	}

	/**
	 * What the next runs will probably cost.
	 *
	 * @param array<int,array<string,mixed>> $shows Shows.
	 */
	private static function preview( array $shows ): void {
		echo '<h2>' . esc_html__( 'Preview of the next runs', 'autonewshost' ) . '</h2>';
		self::table(
			array(
				__( 'Show', 'autonewshost' ),
				__( 'Next run', 'autonewshost' ),
				__( 'Runs in 24 hours', 'autonewshost' ),
				__( 'Average per episode (USD)', 'autonewshost' ),
				__( 'Expected in 24 hours (USD)', 'autonewshost' ),
				__( 'Expected until month end (USD)', 'autonewshost' ),
				__( 'State', 'autonewshost' ),
			)
		);
		$rows = 0;
		foreach ( $shows as $show ) {
			if ( ! $show['active'] ) {
				continue;
			}
			++$rows;
			$f       = Forecast::of( $show );
			$average = $f['average_micro'];
			$state   = self::state( true, $f['paused'] );
			if ( ! $f['paused'] && $f['exceeds'] ) {
				$state = __( 'Will reach a limit', 'autonewshost' );
			}
			echo '<tr><td>' . esc_html( $show['title'] ) . '</td>';
			echo '<td>' . esc_html( $f['next'] ? wp_date( 'Y-m-d H:i', $f['next'] ) : __( 'not scheduled', 'autonewshost' ) ) . '</td>';
			echo '<td>' . (int) $f['runs_day'] . '</td>';
			echo '<td>' . esc_html( null === $average ? __( 'unknown', 'autonewshost' ) : self::amount( $average ) ) . '</td>';
			echo '<td>' . esc_html( null === $average ? '–' : self::amount( $average * $f['runs_day'] ) ) . '</td>';
			echo '<td>' . esc_html( null === $average ? '–' : self::amount( $average * $f['runs_month'] ) ) . '</td>';
			echo '<td>' . esc_html( $state ) . '</td></tr>';
		}
		self::table_end( $rows, 7, __( 'No active shows.', 'autonewshost' ) );
		echo '<p class="description">' . esc_html__( 'Estimate from the AI costs of the last 30 days. Breaking news is not planned and therefore not included.', 'autonewshost' ) . '</p>';
	}

	/**
	 * Costs per show.
	 *
	 * @param array<int,array<string,mixed>> $shows Shows.
	 * @param array<int,array<string,mixed>> $rows  Report::usage().
	 */
	private static function by_show( array $shows, array $rows ): void {
		echo '<h3>' . esc_html__( 'By show', 'autonewshost' ) . '</h3>';
		self::table( array( __( 'Show', 'autonewshost' ), __( 'Calls', 'autonewshost' ), __( 'Costs', 'autonewshost' ) ) );
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( self::title( $shows, (int) $row['key'] ) ) . '</td>';
			self::sums( $row );
		}
		self::table_end( count( $rows ), 3, __( 'No calls in this period.', 'autonewshost' ) );
	}

	/**
	 * Costs per episode.
	 *
	 * @param array<int,array<string,mixed>> $shows Shows.
	 * @param array<int,array<string,mixed>> $rows  Report::usage().
	 */
	private static function by_episode( array $shows, array $rows ): void {
		echo '<h3>' . esc_html__( 'By episode', 'autonewshost' ) . '</h3>';
		self::table( array( __( 'Episode', 'autonewshost' ), __( 'Calls', 'autonewshost' ), __( 'Costs', 'autonewshost' ) ) );
		foreach ( $rows as $row ) {
			$id = (int) $row['key'];
			echo '<tr><td>';
			if ( $id ) {
				$episode = Episodes::get( $id );
				$label   = '#' . $id . ' · ' . self::title( $shows, (int) $row['show_id'] );
				if ( $episode && $episode['planned_at'] ) {
					$label .= ' · ' . wp_date( 'Y-m-d H:i', $episode['planned_at'] );
				}
				echo '<a href="' . esc_url( PreviewPages::url( array( 'episode' => $id ) ) ) . '">' . esc_html( $label ) . '</a>';
			} else {
				echo esc_html__( 'Without an episode', 'autonewshost' );
			}
			echo '</td>';
			self::sums( $row );
		}
		self::table_end( count( $rows ), 3, __( 'No calls in this period.', 'autonewshost' ) );
	}

	/**
	 * Costs per purpose.
	 *
	 * @param array<int,array<string,mixed>> $rows Report::usage().
	 */
	private static function by_purpose( array $rows ): void {
		$names = array(
			'script_story'    => __( 'Writing the stories', 'autonewshost' ),
			'approval_review' => __( 'Second virtual review', 'autonewshost' ),
			'episode'         => __( 'Rendering', 'autonewshost' ),
		);
		echo '<h3>' . esc_html__( 'By purpose', 'autonewshost' ) . '</h3>';
		self::table( array( __( 'Purpose', 'autonewshost' ), __( 'Calls', 'autonewshost' ), __( 'Costs', 'autonewshost' ) ) );
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $names[ $row['key'] ] ?? ( $row['key'] ? $row['key'] : '–' ) ) . '</td>';
			self::sums( $row );
		}
		self::table_end( count( $rows ), 3, __( 'No calls in this period.', 'autonewshost' ) );
	}

	/**
	 * What the connections counted for the shows.
	 */
	private static function connections(): void {
		$today = Report::connections( 1 );
		$month = Report::connections( 30 );
		if ( null === $today || null === $month ) {
			return;
		}
		echo '<h3>' . esc_html( Newsdesk::blocked() ? __( 'Counted by Cross-Source Fact Check', 'autonewshost' ) : __( 'Counted by the connections', 'autonewshost' ) ) . '</h3>';
		self::table( array( __( 'Period', 'autonewshost' ), __( 'Calls', 'autonewshost' ), __( 'Tokens', 'autonewshost' ), __( 'Costs', 'autonewshost' ) ) );
		foreach ( array( array( __( 'Today', 'autonewshost' ), $today ), array( __( 'Last 30 days', 'autonewshost' ), $month ) ) as $line ) {
			list( $label, $sum ) = $line;
			echo '<tr><td>' . esc_html( $label ) . '</td><td>' . (int) $sum['calls'] . '</td><td>' . esc_html( number_format_i18n( $sum['tokens'] ) ) . '</td>';
			echo '<td>' . esc_html( number_format_i18n( $sum['usd'], 2 ) . ' USD' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Tick, jobs and errors.
	 *
	 * @param array<int,array<string,mixed>> $shows Shows.
	 * @param int[]|null                     $ids   Shows the lists are limited to.
	 */
	private static function operations( array $shows, ?array $ids ): void {
		echo '<h2>' . esc_html__( 'Operations', 'autonewshost' ) . '</h2>';
		$health = Health::status();
		if ( $health['stale'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The tick has not run lately. See the page "Schedule".', 'autonewshost' ) . '</p></div>';
		}
		$last = $health['at']
			/* translators: 1: date and time, 2: trigger. */
			? sprintf( __( 'Last tick: %1$s via %2$s.', 'autonewshost' ), wp_date( 'Y-m-d H:i:s T', $health['at'] ), $health['via'] )
			: __( 'No tick has run yet.', 'autonewshost' );
		echo '<p>' . esc_html( $last ) . '</p>';

		$states = array(
			'queued'    => __( 'Waiting', 'autonewshost' ),
			'running'   => __( 'Running', 'autonewshost' ),
			'done'      => __( 'Done', 'autonewshost' ),
			'failed'    => __( 'Failed', 'autonewshost' ),
			'cancelled' => __( 'Cancelled', 'autonewshost' ),
		);
		$counts = array();
		foreach ( Report::job_counts( $ids ) as $status => $number ) {
			$counts[] = ( $states[ $status ] ?? $status ) . ': ' . $number;
		}
		echo '<p>' . esc_html( __( 'Jobs', 'autonewshost' ) . ' · ' . implode( ' · ', $counts ) ) . '</p>';

		echo '<h3>' . esc_html__( 'Errors and waiting jobs', 'autonewshost' ) . '</h3>';
		self::table( array( __( 'Job', 'autonewshost' ), __( 'Show', 'autonewshost' ), __( 'State', 'autonewshost' ), __( 'Reason', 'autonewshost' ), __( 'Time', 'autonewshost' ) ) );
		$problems = Report::problems( $ids );
		foreach ( $problems as $job ) {
			$time = 'failed' === $job['status'] ? $job['finished_at'] : $job['available_at'];
			echo '<tr><td>' . esc_html( '#' . $job['id'] . ' ' . $job['type'] ) . '</td>';
			echo '<td>' . esc_html( $job['show_id'] ? self::title( $shows, $job['show_id'] ) : '–' ) . '</td>';
			echo '<td>' . esc_html( $states[ $job['status'] ] ?? $job['status'] ) . '</td>';
			echo '<td>' . esc_html( $job['error'] ) . '</td>';
			echo '<td>' . esc_html( $time ? wp_date( 'Y-m-d H:i', $time ) : '–' ) . '</td></tr>';
		}
		self::table_end( count( $problems ), 5, __( 'Nothing to report.', 'autonewshost' ) );
	}

	/**
	 * Opens a table.
	 *
	 * @param string[] $headings Column headings.
	 */
	private static function table( array $headings ): void {
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( $headings as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/**
	 * Closes a table, with a note if it has no rows.
	 *
	 * @param int    $rows    Number of rows.
	 * @param int    $columns Number of columns.
	 * @param string $note    Note.
	 */
	private static function table_end( int $rows, int $columns, string $note ): void {
		if ( ! $rows ) {
			echo '<tr><td colspan="' . (int) $columns . '">' . esc_html( $note ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The two last cells of a cost row.
	 *
	 * @param array<string,mixed> $row Report::usage() row.
	 */
	private static function sums( array $row ): void {
		$costs = '' === $row['currency'] ? __( 'unknown', 'autonewshost' ) : self::amount( (int) $row['cost_micro'] ) . ' ' . $row['currency'];
		echo '<td>' . (int) $row['calls'] . '</td><td>' . esc_html( $costs ) . '</td></tr>';
	}

	/**
	 * Name of a show.
	 *
	 * @param array<int,array<string,mixed>> $shows Shows.
	 * @param int                            $id    Show id, 0 for none.
	 */
	private static function title( array $shows, int $id ): string {
		if ( isset( $shows[ $id ] ) ) {
			return (string) $shows[ $id ]['title'];
		}
		return $id ? __( 'Deleted show', 'autonewshost' ) . ' #' . $id : __( 'Without a show', 'autonewshost' );
	}

	/**
	 * Word for the state of a show.
	 *
	 * @param bool $active Whether the show is active.
	 * @param bool $paused Whether a limit is reached.
	 */
	private static function state( bool $active, bool $paused ): string {
		if ( ! $active ) {
			return __( 'Deactivated', 'autonewshost' );
		}
		return $paused ? __( 'Paused: limit reached', 'autonewshost' ) : __( 'Runs', 'autonewshost' );
	}

	/**
	 * An amount with cents.
	 *
	 * @param int $micro Millionths.
	 */
	private static function amount( int $micro ): string {
		return number_format_i18n( $micro / 1000000, 2 );
	}
}
