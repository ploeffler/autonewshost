<?php
/**
 * Form, notice and command of the takeover from Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Migration;

use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\Module as Newsdesk;

defined( 'ABSPATH' ) || exit;

/**
 * First part of the page "Migration". Copying is one click; the page then goes on by itself, and
 * without JavaScript with a button. The hooks do not depend on the rest of the plugin, because the
 * notice is needed exactly when parts of it are off.
 */
final class TakeoverPage {

	public const ACTION = 'anh_takeover';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'submit' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'autonewshost takeover', array( self::class, 'cli' ) );
		}
	}

	/**
	 * Address of the page.
	 *
	 * @param array<string,string> $args Further arguments.
	 */
	private static function url( array $args = array() ): string {
		return Backend::url( Backend::MAINTENANCE, 'migration', $args );
	}

	/**
	 * Takes the buttons.
	 */
	public static function submit(): void {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( Module::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'autonewshost' ), '', array( 'response' => 403 ) );
		}
		if ( isset( $_POST['decline'] ) ) {
			Takeover::decline();
			wp_safe_redirect( self::url() );
			exit;
		}
		$state = Takeover::run();
		wp_safe_redirect( self::url( Takeover::RUNNING === $state['status'] ? array( 'anh-continue' => '1' ) : array() ) );
		exit;
	}

	/**
	 * Takes over the data of the plugin Cross-Source Fact Check.
	 *
	 * ## OPTIONS
	 *
	 * [--apply]
	 * : Copy. Without it the command only reports what there is.
	 *
	 * @param string[]             $args  Unused.
	 * @param array<string,string> $assoc Options.
	 */
	public static function cli( array $args, array $assoc ): void {
		$obstacle = Takeover::obstacle();
		if ( '' !== $obstacle ) {
			\WP_CLI::error( self::obstacle( $obstacle ) );
		}
		if ( isset( $assoc['apply'] ) ) {
			$state = Takeover::run( (float) DAY_IN_SECONDS );
			if ( Takeover::FAILED === $state['status'] ) {
				\WP_CLI::error( $state['error'] );
			}
			if ( Takeover::RUNNING === $state['status'] ) {
				\WP_CLI::error( 'Another takeover is running. Try again in a few minutes.' );
			}
		}
		$labels = self::labels();
		foreach ( Takeover::survey() as $kind => $row ) {
			\WP_CLI::line( sprintf( '%-24s %8d  missing here: %d', $labels[ $kind ], $row['total'], $row['missing'] ) );
		}
		if ( ! isset( $assoc['apply'] ) ) {
			\WP_CLI::success( 'Dry run, nothing was written. Add --apply to copy.' );
			return;
		}
		foreach ( self::duplicates() as $line ) {
			\WP_CLI::line( $line );
		}
		foreach ( Takeover::by_hand() as $line ) {
			\WP_CLI::line( $line );
		}
		if ( self::finished() ) {
			\WP_CLI::success( 'Everything was copied. Cross-Source Fact Check can be deactivated and deleted.' );
			return;
		}
		\WP_CLI::warning( 'Something is still missing. Run the command again before you deactivate Cross-Source Fact Check.' );
	}

	/**
	 * Points administrators to the page while the newsdesk is off.
	 */
	public static function notice(): void {
		$screen = get_current_screen();
		$id     = $screen ? $screen->id : '';
		if ( ! current_user_can( Module::CAPABILITY ) || ! ( 'plugins' === $id || 'dashboard' === $id || Backend::requested() ) || ( Backend::requested() && array( Backend::MAINTENANCE, 'migration' ) === Backend::current() ) ) {
			return;
		}
		if ( Newsdesk::blocked() ) {
			if ( '' !== Takeover::obstacle() ) {
				return;
			}
			$text = Takeover::copied() && ! Takeover::outdated()
				? __( 'The data of Cross-Source Fact Check has been taken over. Deactivate Cross-Source Fact Check now, so that Autonewshost collects, checks and publishes reports itself.', 'autonewshost' )
				: __( 'While Cross-Source Fact Check is active, the newsdesk of Autonewshost stays off. Take over sources, events, connections and posts first, then deactivate Cross-Source Fact Check.', 'autonewshost' );
		} elseif ( Takeover::waiting() ) {
			$text = __( 'The newsdesk of Autonewshost waits: there is data of Cross-Source Fact Check that has not been taken over completely. No reports are collected, checked or published until then.', 'autonewshost' );
		} else {
			return;
		}
		printf( '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>', esc_html( $text ), esc_url( self::url() ), esc_html__( 'To the takeover', 'autonewshost' ) );
	}

	/**
	 * Prints the part of the page. Nothing where Cross-Source Fact Check has never been.
	 */
	public static function render(): void {
		$obstacle = Takeover::obstacle();
		$state    = Takeover::state();
		if ( 'nothing' === $obstacle && '' === $state['status'] ) {
			return;
		}
		echo '<h3>' . esc_html__( 'Take over data from Cross-Source Fact Check', 'autonewshost' ) . '</h3>';
		if ( in_array( $obstacle, array( 'live', 'nothing' ), true ) && Takeover::copied() && ! Newsdesk::blocked() ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html( 'live' === $obstacle ? __( 'Everything has been taken over, and the newsdesk of Autonewshost is running. You can delete Cross-Source Fact Check.', 'autonewshost' ) : __( 'Everything has been taken over, and Cross-Source Fact Check has been deleted.', 'autonewshost' ) ) . '</p></div>';
			self::result( $state );
			return;
		}
		if ( '' !== $obstacle ) {
			echo '<p>' . esc_html( self::obstacle( $obstacle ) ) . '</p>';
			self::decline_form();
			self::result( $state );
			return;
		}
		echo '<p>' . esc_html__( 'Copies sources, events, checks, posts, focus topics, settings and connections with their keys. All sources go to the default newsroom. The data of Cross-Source Fact Check is neither changed nor deleted. Back up the database before you start.', 'autonewshost' ) . '</p>';
		$survey   = Takeover::survey();
		$finished = Takeover::copied() && ! Takeover::outdated() && 0 === array_sum( array_column( $survey, 'missing' ) );
		if ( $finished ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Everything has been taken over. You can now deactivate Cross-Source Fact Check and then delete it. What you still change there after this has to be taken over again first.', 'autonewshost' ) . '</p></div>';
		} elseif ( Takeover::FAILED === $state['status'] ) {
			/* translators: %s: error message. */
			echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf( __( 'The takeover stopped: %s Nothing is lost; continue once the cause is removed.', 'autonewshost' ), $state['error'] ) ) . '</p></div>';
		} elseif ( Takeover::RUNNING === $state['status'] ) {
			/* translators: 1: finished steps, 2: all steps. */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'The takeover is running: step %1$d of %2$d.', 'autonewshost' ), $state['step'] + 1, count( Copy::steps() ) ) ) . '</p></div>';
		} elseif ( $state['finished'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Since the last takeover Cross-Source Fact Check has got new data. Take it over again right before you deactivate it.', 'autonewshost' ) . '</p></div>';
		}

		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Data', 'autonewshost' ) . '</th><th scope="col">' . esc_html__( 'In Cross-Source Fact Check', 'autonewshost' ) . '</th><th scope="col">' . esc_html__( 'Still to be copied', 'autonewshost' ) . '</th></tr></thead><tbody>';
		$labels = self::labels();
		foreach ( $survey as $kind => $row ) {
			printf( '<tr><th scope="row">%s</th><td>%s</td><td>%s</td></tr>', esc_html( $labels[ $kind ] ), esc_html( number_format_i18n( $row['total'] ) ), esc_html( number_format_i18n( $row['missing'] ) ) );
		}
		echo '</tbody></table>';

		$continues = in_array( $state['status'], array( Takeover::RUNNING, Takeover::FAILED ), true );
		self::open( 'anh-takeover' );
		submit_button( $continues ? __( 'Continue', 'autonewshost' ) : ( $state['finished'] ? __( 'Take over again', 'autonewshost' ) : __( 'Take over now', 'autonewshost' ) ), $finished ? 'secondary' : 'primary', 'run' );
		echo '</form>';
		// Only goes on with what an administrator has started; the form carries its own nonce.
		if ( Takeover::RUNNING === $state['status'] && isset( $_GET['anh-continue'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_print_inline_script_tag( 'document.getElementById( "anh-takeover" ).requestSubmit();' );
		}
		self::decline_form();
		self::result( $state );
	}

	/**
	 * Whether Cross-Source Fact Check is no longer needed.
	 */
	private static function finished(): bool {
		return Takeover::copied() && ! Takeover::outdated() && 0 === array_sum( array_column( Takeover::survey(), 'missing' ) );
	}

	/**
	 * Opens a form.
	 *
	 * @param string $id Id of the form.
	 */
	private static function open( string $id ): void {
		printf( '<form method="post" id="%s" action="%s"><input type="hidden" name="action" value="%s">', esc_attr( $id ), esc_url( admin_url( 'admin-post.php' ) ), esc_attr( self::ACTION ) );
		wp_nonce_field( self::ACTION );
	}

	/**
	 * Button to start without the data, while nothing has been copied yet.
	 */
	private static function decline_form(): void {
		if ( Newsdesk::blocked() || ! Takeover::waiting() || ! in_array( Takeover::state()['status'], array( '', Takeover::OFFERED ), true ) ) {
			return;
		}
		self::open( 'anh-takeover-decline' );
		echo '<p>' . esc_html__( 'If you do not need the old data, the newsdesk can start empty. After that the data can no longer be taken over.', 'autonewshost' ) . '</p>';
		submit_button( __( 'Start without the data', 'autonewshost' ), 'secondary', 'decline' );
		echo '</form>';
	}

	/**
	 * Prints duplicates and what is left to do.
	 *
	 * @param array<string,mixed> $state State.
	 */
	private static function result( array $state ): void {
		if ( ! $state['finished'] ) {
			return;
		}
		self::list( __( 'Sources left out', 'autonewshost' ), self::duplicates() );
		self::list( __( 'To be done by hand', 'autonewshost' ), Takeover::by_hand() );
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
		echo '<h3>' . esc_html( $title ) . '</h3><ul class="ul-disc">';
		foreach ( $entries as $entry ) {
			echo '<li>' . esc_html( $entry ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Sentences about sources whose address existed already.
	 *
	 * @return string[]
	 */
	private static function duplicates(): array {
		$lines = array();
		foreach ( Takeover::report()['duplicates'] as $row ) {
			$lines[] = sprintf(
				$row['exists']
					/* translators: 1: source, 2: feed address, 3: other source. */
					? __( '%1$s: its new address %2$s already belongs to the source "%3$s", so it keeps the old one.', 'autonewshost' )
					/* translators: 1: source, 2: feed address, 3: other source. */
					: __( '%1$s: the address %2$s already belongs to the source "%3$s". Its reports are counted there.', 'autonewshost' ),
				$row['title'],
				$row['url'],
				$row['kept']
			);
		}
		return $lines;
	}

	/**
	 * Why the data cannot be taken over.
	 *
	 * @param string $reason Takeover::obstacle().
	 */
	private static function obstacle( string $reason ): string {
		$texts = array(
			'nothing' => __( 'There is no data of Cross-Source Fact Check to take over.', 'autonewshost' ),
			'live'    => __( 'The newsdesk of Autonewshost has already started. From then on both plugins give new events the same numbers, so no more data can be taken over.', 'autonewshost' ),
			'update'  => __( 'The data is from an older version of Cross-Source Fact Check. Update it to version 2.2.2, open a page of the website once and come back.', 'autonewshost' ),
			'own'     => __( 'The newsdesk of Autonewshost already has events or reports of its own, whose numbers would clash. Reset the newsdesk first if you want to take over the data.', 'autonewshost' ),
		);
		return $texts[ $reason ];
	}

	/**
	 * Names of the kinds in Takeover::survey().
	 *
	 * @return array<string,string>
	 */
	private static function labels(): array {
		return array(
			'sources'     => __( 'Sources', 'autonewshost' ),
			'fc_folder'   => __( 'Folders', 'autonewshost' ),
			'fc_source'   => __( 'Source archives', 'autonewshost' ),
			'fc_focus'    => __( 'Focus topics', 'autonewshost' ),
			'fc_rating'   => __( 'Ratings', 'autonewshost' ),
			'fc_region'   => __( 'Regions', 'autonewshost' ),
			'articles'    => __( 'Reports', 'autonewshost' ),
			'events'      => __( 'Events', 'autonewshost' ),
			'checks'      => __( 'Checks with claims and evidence', 'autonewshost' ),
			'reviews'     => __( 'Reviews by people', 'autonewshost' ),
			'decisions'   => __( 'Decisions on related reports', 'autonewshost' ),
			'statistics'  => __( 'Statistics', 'autonewshost' ),
			'fields'      => __( 'Posts and media with check data', 'autonewshost' ),
			'terms'       => __( 'Assignments of posts', 'autonewshost' ),
			'options'     => __( 'Settings, counters and widgets', 'autonewshost' ),
			'connections' => __( 'Connections', 'autonewshost' ),
			'connectors'  => __( 'Connectors', 'autonewshost' ),
			'theme'       => __( 'Theme settings', 'autonewshost' ),
		);
	}
}
