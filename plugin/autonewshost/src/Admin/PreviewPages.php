<?php
/**
 * Screens of the episode preview.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

use Autonewshost\Approval\Episode;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Rules;
use Autonewshost\Approval\Status;
use Autonewshost\Approval\Store;
use Autonewshost\Data\Log;
use Autonewshost\Data\Usage;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Show\PostType;
use Autonewshost\Show\Template;
use Autonewshost\Source\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * List, preview of one episode and the release settings. People see only their newsrooms.
 */
final class PreviewPages {

	public const SLUG = 'anh-episodes';

	/**
	 * Address of a screen.
	 *
	 * @param array<string,int|string> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Prints the screen the query asks for.
	 */
	public static function render(): void {
		$actor = Actor::current();
		if ( ! $actor || ! Matrix::allowed( $actor, Capabilities::VIEW, null ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only selects what is shown.
		$episode = isset( $_GET['episode'] ) ? absint( $_GET['episode'] ) : 0;
		$release = isset( $_GET['release'] ) ? sanitize_key( wp_unslash( $_GET['release'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $episode ) {
			self::preview( $actor, $episode );
		} elseif ( '' !== $release ) {
			self::release( $actor );
		} else {
			self::index( $actor );
		}
		NewsroomForm::end();
	}

	/**
	 * Translated approval levels.
	 *
	 * @return array<string,string>
	 */
	private static function levels(): array {
		return array(
			'auto'           => __( 'Fully automatic', 'autonewshost' ),
			'auto_rules'     => __( 'Automatic with check rules', 'autonewshost' ),
			'human_draft'    => __( 'Draft for people', 'autonewshost' ),
			'human_required' => __( 'Approval by a person required', 'autonewshost' ),
		);
	}

	/**
	 * Shows the actor sees, deactivated ones included.
	 *
	 * @param Actor $actor Who looks.
	 * @return array<int,array<string,mixed>> Templates by id.
	 */
	private static function shows( Actor $actor ): array {
		$shows = array();
		$ids   = get_posts(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$show = Template::get( (int) $id );
			if ( $show && NewsroomGuard::sees( $actor, (int) $show['newsroom_id'] ) ) {
				$shows[ (int) $id ] = $show;
			}
		}
		return $shows;
	}

	/**
	 * Newest episodes.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function index( Actor $actor ): void {
		NewsroomForm::start( __( 'Episodes', 'autonewshost' ), self::url( array( 'release' => '1' ) ), __( 'Release settings', 'autonewshost' ) );
		$shows  = self::shows( $actor );
		$labels = Status::labels();
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Episode', 'autonewshost' ), __( 'Show', 'autonewshost' ), __( 'Planned for', 'autonewshost' ), __( 'State', 'autonewshost' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$ids = Store::recent( array_keys( $shows ) );
		foreach ( $ids as $id ) {
			$e = Episode::load( $id );
			if ( ! $e ) {
				continue;
			}
			echo '<tr><td><a href="' . esc_url( self::url( array( 'episode' => $id ) ) ) . '">#' . (int) $id . '</a></td>';
			echo '<td>' . esc_html( $shows[ $e->show_id ]['title'] ?? '–' ) . '</td>';
			echo '<td>' . esc_html( $e->planned_at ? wp_date( 'Y-m-d H:i', $e->planned_at ) : '–' ) . '</td>';
			echo '<td>' . esc_html( $labels[ $e->status ] ?? $e->status ) . '</td></tr>';
		}
		if ( ! $ids ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No episodes yet.', 'autonewshost' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Text, flow, costs, rules, log and the decisions of one episode.
	 *
	 * @param Actor $actor Who looks.
	 * @param int   $id    Episode.
	 */
	private static function preview( Actor $actor, int $id ): void {
		$e    = Episode::load( $id );
		$show = $e ? Template::get( $e->show_id ) : array();
		NewsroomForm::start( __( 'Episode preview', 'autonewshost' ) );
		if ( ! $e || ! $show || ! NewsroomGuard::sees( $actor, (int) $show['newsroom_id'] ) ) {
			echo '<p>' . esc_html__( 'Not found, or you have no access.', 'autonewshost' ) . '</p>';
			return;
		}
		$labels = Status::labels();
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'All episodes', 'autonewshost' ) . '</a></p>';
		echo '<p><strong>' . esc_html( $show['title'] ) . '</strong> · ' . esc_html( $labels[ $e->status ] ?? $e->status ) . ' · ';
		echo esc_html( self::levels()[ Policy::level( $show, $e->breaking ) ] ) . '</p>';

		self::buttons( $actor, $e, (int) $show['newsroom_id'] );

		echo '<h2>' . esc_html__( 'Text and flow', 'autonewshost' ) . '</h2>';
		if ( $e->script ) {
			echo '<ol>';
			foreach ( $e->script->segments as $segment ) {
				echo '<li><code>' . esc_html( $segment->type ) . '</code> ' . esc_html( $segment->text ) . '</li>';
			}
			echo '</ol>';
		} else {
			echo '<p>' . esc_html__( 'There is no script.', 'autonewshost' ) . '</p>';
		}
		self::costs( $e );
		self::rules( $e, $show );
		if ( Matrix::allowed( $actor, Capabilities::VIEW_LOG, (int) $show['newsroom_id'] ) ) {
			self::log( $e->id );
		}
	}

	/**
	 * The decisions that are open to this actor.
	 *
	 * @param Actor   $actor    Who looks.
	 * @param Episode $e        Episode.
	 * @param int     $newsroom Newsroom.
	 */
	private static function buttons( Actor $actor, Episode $e, int $newsroom ): void {
		$hash = array( 'hash' => $e->script_hash );
		if ( Matrix::allowed( $actor, Capabilities::APPROVE_EPISODES, $newsroom ) ) {
			if ( in_array( $e->status, array( Status::DRAFT, Status::PENDING, Status::REJECTED ), true ) && $e->script ) {
				NewsroomForm::button( 'anh_episode_approve', $e->id, __( 'Approve', 'autonewshost' ), $hash );
			}
			if ( in_array( $e->status, array( Status::PLANNED, Status::DRAFT, Status::PENDING, Status::APPROVED ), true ) ) {
				NewsroomForm::button( 'anh_episode_reject', $e->id, __( 'Reject', 'autonewshost' ), $hash );
			}
			if ( Status::APPROVED === $e->status ) {
				NewsroomForm::button( 'anh_episode_withdraw', $e->id, __( 'Withdraw approval', 'autonewshost' ), $hash );
			}
		}
		if ( Status::DISCARDED !== $e->status && Matrix::allowed( $actor, Capabilities::DELETE_EPISODES, $newsroom ) ) {
			NewsroomForm::button( 'anh_episode_delete', $e->id, __( 'Delete', 'autonewshost' ), $hash );
		}
	}

	/**
	 * Length and costs before anything is produced.
	 *
	 * @param Episode $e Episode.
	 */
	private static function costs( Episode $e ): void {
		$today = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp();
		$spent = ( Usage::totals( $today, $e->show_id )['USD']['cost_micro'] ?? 0 ) / 1000000;
		echo '<h2>' . esc_html__( 'Length and costs', 'autonewshost' ) . '</h2><ul>';
		/* translators: %d: seconds. */
		echo '<li>' . esc_html( sprintf( __( 'Estimated length: %d seconds', 'autonewshost' ), $e->seconds ) ) . '</li>';
		/* translators: 1: spent today, 2: daily limit, both in US dollars. */
		echo '<li>' . esc_html( sprintf( __( 'AI costs of this show today: %1$.2f of %2$.2f USD', 'autonewshost' ), $spent, (float) Policy::show( $e->show_id )['max_cost_usd'] ) ) . '</li>';
		echo '<li>' . esc_html__( 'Speech and video costs are not known before production exists.', 'autonewshost' ) . '</li></ul>';
	}

	/**
	 * Current result of the check rules.
	 *
	 * @param Episode             $e    Episode.
	 * @param array<string,mixed> $show Template.
	 */
	private static function rules( Episode $e, array $show ): void {
		$source = Provider::get();
		echo '<h2>' . esc_html__( 'Check rules (now)', 'autonewshost' ) . '</h2>';
		if ( ! $source || ! $e->script ) {
			echo '<p>–</p>';
			return;
		}
		$labels = Rules::labels();
		echo '<table class="widefat striped"><tbody>';
		foreach ( ( new Rules( $source ) )->check( $e, $show ) as $check ) {
			echo '<tr><td>' . esc_html( $labels[ $check->rule ] ?? $check->rule ) . '</td>';
			echo '<td>' . esc_html( $check->ok ? __( 'passed', 'autonewshost' ) : __( 'failed', 'autonewshost' ) ) . '</td>';
			echo '<td>' . esc_html( $check->detail ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Audit log of the episode, with the kind of actor.
	 *
	 * @param int $episode_id Episode.
	 */
	private static function log( int $episode_id ): void {
		echo '<h2>' . esc_html__( 'Log', 'autonewshost' ) . '</h2><ul>';
		foreach ( Log::of( 'episode', $episode_id ) as $row ) {
			$who = Log::VIRTUAL === $row['actor_type'] ? __( 'virtual', 'autonewshost' ) : __( 'person', 'autonewshost' );
			echo '<li>' . esc_html( wp_date( 'Y-m-d H:i', (int) $row['created_at'] ) . ' · ' . $row['action'] . ' · ' . $who . ' #' . $row['actor_id'] );
			if ( ! empty( $row['details']['rules'] ) ) {
				echo ' · ' . esc_html( implode( ', ', (array) $row['details']['rules'] ) );
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Release settings of newsrooms and shows.
	 *
	 * @param Actor $actor Who looks.
	 */
	private static function release( Actor $actor ): void {
		NewsroomForm::start( __( 'Release settings', 'autonewshost' ) );
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'All episodes', 'autonewshost' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'The level of a show is set in the show itself. Here a newsroom can ask for a stricter one; the stricter of the two counts.', 'autonewshost' ) . '</p>';
		$same = array( '' => __( 'As usual', 'autonewshost' ) ) + self::levels();
		foreach ( NewsroomGuard::newsrooms() as $id => $newsroom ) {
			if ( ! NewsroomGuard::sees( $actor, $id ) ) {
				continue;
			}
			$values   = Policy::newsroom( $id );
			$editable = PreviewActions::may_release( $actor, Capabilities::MANAGE_NEWSROOMS, $id );
			echo '<h2>' . esc_html( $newsroom['name'] ) . '</h2>';
			NewsroomForm::open( 'anh_newsroom_release', $id, $editable );
			NewsroomForm::select( 'level', __( 'Strictest level at least', 'autonewshost' ), $values['level'], $same );
			NewsroomForm::select( 'breaking_level', __( 'For breaking news', 'autonewshost' ), $values['breaking_level'], $same );
			NewsroomForm::close( $editable, __( 'Save', 'autonewshost' ) );
		}
		$failures = array(
			'draft'   => __( 'Keep as draft', 'autonewshost' ),
			'discard' => __( 'Discard and go on', 'autonewshost' ),
			'retry'   => __( 'Write again, then keep as draft', 'autonewshost' ),
		);
		foreach ( self::shows( $actor ) as $id => $show ) {
			$values   = Policy::show( $id );
			$editable = PreviewActions::may_release( $actor, Capabilities::MANAGE_SHOWS, (int) $show['newsroom_id'] );
			echo '<h2>' . esc_html( $show['title'] ) . '</h2>';
			NewsroomForm::open( 'anh_show_release', $id, $editable );
			NewsroomForm::select( 'breaking_level', __( 'Level for breaking news', 'autonewshost' ), $values['breaking_level'], $same );
			NewsroomForm::select( 'on_failure', __( 'If a rule fails', 'autonewshost' ), $values['on_failure'], $failures );
			NewsroomForm::checkbox( 'second_review', __( 'Second review', 'autonewshost' ), $values['second_review'], __( 'Another virtual staff member checks the text with the AI.', 'autonewshost' ) );
			NewsroomForm::input( 'max_per_day', __( 'Approved episodes per day at most', 'autonewshost' ), $values['max_per_day'], '', 'number' );
			NewsroomForm::input( 'max_cost_usd', __( 'AI costs per day at most (USD)', 'autonewshost' ), $values['max_cost_usd'] );
			NewsroomForm::close( $editable, __( 'Save', 'autonewshost' ) );
		}
	}
}
