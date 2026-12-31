<?php
/**
 * Settings of the newsdesk in the tabs "Run" and "Website" of the page AutoNewsHost: basic
 * fields first, advanced ones folded away, searchable, with help texts.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Admin;

use Autonewshost\Admin\Backend;
use Autonewshost\Newsdesk\Breaking\Banner;
use Autonewshost\Newsdesk\Breaking\BreakingStage;
use Autonewshost\Newsdesk\Breaking\Detector;
use Autonewshost\Newsdesk\Check\CheckStage;
use Autonewshost\Newsdesk\Check\Independence;
use Autonewshost\Newsdesk\Check\Length;
use Autonewshost\Newsdesk\Display\EventList;
use Autonewshost\Newsdesk\Display\Frontend;
use Autonewshost\Newsdesk\Display\Style;
use Autonewshost\Newsdesk\Focus\Description;
use Autonewshost\Newsdesk\Focus\Menu;
use Autonewshost\Newsdesk\Focus\Proposals;
use Autonewshost\Newsdesk\Grouping\Grouper;
use Autonewshost\Newsdesk\Lang\Target;
use Autonewshost\Newsdesk\Maintenance\Reset;
use Autonewshost\Newsdesk\Publish\Backfill;
use Autonewshost\Newsdesk\Publish\Categories;
use Autonewshost\Newsdesk\Publish\ClaimReview;
use Autonewshost\Newsdesk\Publish\Image\Commons;
use Autonewshost\Newsdesk\Publish\Images;
use Autonewshost\Newsdesk\Publish\Publisher;
use Autonewshost\Newsdesk\Publish\Repair;
use Autonewshost\Newsdesk\Publish\Rights;
use Autonewshost\Newsdesk\Publish\SectionNames;
use Autonewshost\Newsdesk\Publish\Sections;
use Autonewshost\Newsdesk\Run\RunLog;
use Autonewshost\Newsdesk\Run\Triggers;
use Autonewshost\Redaktion\Address;

defined( 'ABSPATH' ) || exit;

/**
 * General settings.
 */
final class SettingsPage {

	/**
	 * Prefix of the settings groups, one per form. WordPress empties every option of the submitted
	 * group that the form did not send, so an option must be in the group of the form that shows it.
	 */
	private const GROUP = 'anh_nd_settings_';

	/**
	 * Group of the switches that the workspace changes. No form uses it; the registration only
	 * cleans the values of an import.
	 */
	private const WORKSPACE = 'workspace';

	/**
	 * Registers the settings.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'settings' ) );
	}

	/**
	 * Number settings: option => default, min, max, label.
	 *
	 * @return array<string,array{0:int,1:int,2:int,3:string}>
	 */
	public static function numbers(): array {
		return array(
			'anh_nd_interval_minutes'          => array( 15, 1, 1440, __( 'Run every this many minutes (page-view trigger and Docker cron)', 'autonewshost' ) ),
			RunLog::LIMIT_OPTION               => array( RunLog::DEFAULT_LIMIT, 1, RunLog::MAX_LIMIT, __( 'Keep this many runs in the history', 'autonewshost' ) ),
			'anh_nd_fetch_batch'               => array( 20, 1, 500, __( 'At most this many feeds per run', 'autonewshost' ) ),
			'anh_nd_fulltext_per_run'          => array( 12, 0, 100, __( 'Load at most this many article pages per run', 'autonewshost' ) ),
			'anh_nd_group_window_hours'        => array( 48, 6, 336, __( 'Grouping window in hours', 'autonewshost' ) ),
			'anh_nd_pair_max'                  => array( 40, 0, 200, __( 'At most this many AI borderline cases per run', 'autonewshost' ) ),
			'anh_nd_retention_days'            => array( 14, 1, 365, __( 'Delete reports without a post after this many days', 'autonewshost' ) ),
			Images::DEFAULT_OPTION             => array( 0, 0, 999999999, __( 'Default featured image (media ID, 0 = none)', 'autonewshost' ) ),
			Sections::PER_DAY_OPTION           => array( 5, 0, 50, __( 'At most this many new sub-sections per day', 'autonewshost' ) ),
			Menu::MAX_OPTION                   => array( 0, 0, 100, __( 'Menu placeholder "Running focus topics": at most this many entries (0 = all)', 'autonewshost' ) ),
			Publisher::TITLE_MAX_OPTION        => array( 90, 40, 160, __( 'Title length (characters the AI aims for)', 'autonewshost' ) ),
			Publisher::THRESHOLD_OPTION        => array( 2, 1, 10, __( 'Post from this many outlets (officially confirmed events always)', 'autonewshost' ) ),
			'anh_nd_fulltext_priority_per_run' => array( 12, 0, 100, __( 'Load at most this many pages of events with several outlets first', 'autonewshost' ) ),
			Independence::OPTION_SHINGLE       => array( 50, 20, 100, __( 'Same origin: identical text at least (percent)', 'autonewshost' ) ),
			Independence::OPTION_LEAD          => array( 70, 30, 100, __( 'Same origin: opening sentences at least (percent, together with the facts)', 'autonewshost' ) ),
			Independence::OPTION_FACTS         => array( 60, 30, 100, __( 'Same origin: shared names and numbers at least (percent)', 'autonewshost' ) ),
			Independence::OPTION_AGENCY        => array( 25, 5, 100, __( 'Same origin with the same news agency: text at least (percent)', 'autonewshost' ) ),
		) + CheckStage::settings();
	}

	/**
	 * Checkbox settings: option => default, label.
	 *
	 * @return array<string,array{0:bool,1:string}>
	 */
	public static function switches(): array {
		return array(
			'anh_nd_trigger_on_visit'  => array( true, __( 'Page views in frontend and admin start a due run', 'autonewshost' ) ),
			Commons::CC_BY_SA_OPTION   => array( true, __( 'Allow CC BY-SA images from Wikimedia Commons', 'autonewshost' ) ),
			Images::PERSON_RULE_OPTION => array( false, __( 'Person rule for images', 'autonewshost' ) ),
			'anh_nd_pair_judge'        => array( true, __( 'Let the language model decide borderline grouping cases', 'autonewshost' ) ),
			Grouper::CROSS_OPTION      => array( true, __( 'Merge reports in different languages about the same event', 'autonewshost' ) ),
			Sections::BACKFILL_OPTION  => array( true, __( 'Assign sub-sections to existing posts in the background', 'autonewshost' ) ),
			Frontend::CARDS_OPTION     => array( true, __( 'Tidy event cards on the home page and in archives (titles on up to four lines, credit on one line)', 'autonewshost' ) ),
			Independence::OPTION_DEBUG => array( false, __( 'Show the similarity values of the reports in the events list (diagnostic, administrators only)', 'autonewshost' ) ),
			ClaimReview::OPTION        => array( true, __( 'Add fact-check markup (schema.org ClaimReview) to event posts', 'autonewshost' ) ),
			EventList::IMAGES_OPTION   => array( false, __( 'Small images (about 150 × 150) before the event title', 'autonewshost' ) ),
			Reset::MODE_OPTION         => array( false, __( 'Test mode: show the page "Reset" that sets the test system back to zero', 'autonewshost' ) ),
			Proposals::OPTION          => array( false, __( 'AI proposes new focus topics on click', 'autonewshost' ) ),
			Description::OPTION        => array( true, __( 'Update focus topic descriptions automatically', 'autonewshost' ) ),
		);
	}

	/**
	 * Registers the options.
	 */
	public static function settings(): void {
		$website = self::GROUP . Backend::WEBSITE;
		foreach ( self::numbers() as $option => [ $default, $min, $max ] ) {
			register_setting(
				self::group( $option ),
				$option,
				array(
					'type'              => 'integer',
					'default'           => $default,
					'sanitize_callback' => static fn( $value ): int => min( $max, max( $min, (int) $value ) ),
				)
			);
		}
		register_setting(
			$website,
			Publisher::MODE_OPTION,
			array(
				'type'              => 'string',
				'default'           => 'after_check',
				'sanitize_callback' => static fn( $value ): string => isset( Publisher::modes()[ $value ] ) ? (string) $value : 'after_check',
			)
		);
		register_setting(
			$website,
			Style::OPTION,
			array(
				'type'              => 'string',
				'default'           => Style::DEFAULT,
				'sanitize_callback' => static fn( $value ): string => Style::sanitize( $value ),
			)
		);
		register_setting(
			$website,
			Publisher::BASIS_OPTION,
			array(
				'type'              => 'string',
				'default'           => 'any',
				'sanitize_callback' => static fn( $value ): string => isset( Publisher::bases()[ $value ] ) ? (string) $value : 'any',
			)
		);
		register_setting(
			$website,
			Images::BUILTIN_OPTION,
			array(
				'type'              => 'string',
				'default'           => 'mosaic',
				'sanitize_callback' => static fn( $value ): string => isset( Images::builtins()[ $value ] ) ? (string) $value : ( '' === $value ? '' : 'mosaic' ),
			)
		);
		register_setting(
			$website,
			Images::MODE_OPTION,
			array(
				'type'              => 'string',
				'default'           => 'list',
				'sanitize_callback' => static fn( $value ): string => isset( Images::modes()[ $value ] ) ? (string) $value : 'list',
			)
		);
		register_setting(
			$website,
			Images::STAGES_OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitize_stages' ),
			)
		);
		register_setting(
			$website,
			Commons::EMAIL_OPTION,
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( Commons::class, 'sanitize_email' ),
			)
		);
		register_setting(
			$website,
			Target::OPTION,
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( Target::class, 'sanitize' ),
			)
		);
		register_setting(
			$website,
			Length::OPTION,
			array(
				'type'              => 'string',
				'default'           => Length::DEFAULT_LEVEL,
				'sanitize_callback' => array( Length::class, 'sanitize' ),
			)
		);
		register_setting(
			$website,
			Length::LANGUAGES_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Length::class, 'sanitize_languages' ),
			)
		);
		register_setting(
			$website,
			Categories::PARENT_OPTION,
			array(
				'type'              => 'integer',
				'sanitize_callback' => static fn( $value ): int => max( 0, (int) $value ),
			)
		);
		register_setting(
			$website,
			Categories::BREAKING_OPTION,
			array(
				'type'              => 'integer',
				'sanitize_callback' => static fn( $value ): int => max( 0, (int) $value ),
			)
		);
		register_setting(
			$website,
			Categories::RESSORTS_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => static fn( $value ): string => Categories::tree_text( Categories::parse_tree( sanitize_textarea_field( (string) $value ) ) ),
			)
		);
		register_setting(
			$website,
			\Autonewshost\Newsdesk\Keywords\Tags::ALIAS_OPTION,
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_textarea_field',
			)
		);
		register_setting(
			$website,
			\Autonewshost\Newsdesk\Display\Limits::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( \Autonewshost\Newsdesk\Display\Limits::class, 'sanitize' ),
			)
		);
		register_setting(
			$website,
			\Autonewshost\Newsdesk\Display\Dedupe::OPTION,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( \Autonewshost\Newsdesk\Display\Dedupe::class, 'sanitize' ),
			)
		);
		register_setting(
			$website,
			\Autonewshost\Newsdesk\Related\Related::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( \Autonewshost\Newsdesk\Related\Related::class, 'sanitize' ),
			)
		);
		register_setting(
			$website,
			Sections::BLOCKLIST_OPTION,
			array(
				'type'              => 'string',
				'default'           => Sections::DEFAULT_BLOCKLIST,
				'sanitize_callback' => 'sanitize_textarea_field',
			)
		);
		register_setting(
			$website,
			Rights::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => static fn( $value ): array => Rights::sanitize( $value, Categories::paths( Categories::tree_with_fallback() ), array_keys( wp_roles()->get_names() ) ),
			)
		);
		register_setting(
			$website,
			Categories::DEPTH_OPTION,
			array(
				'type'              => 'integer',
				'default'           => 3,
				'sanitize_callback' => static fn( $value ): int => min( 5, max( 2, (int) $value ) ),
			)
		);
		register_setting(
			$website,
			Publisher::AUTHOR_OPTION,
			array(
				'type'              => 'integer',
				'sanitize_callback' => static fn( $value ): int => max( 0, (int) $value ),
			)
		);
		register_setting(
			$website,
			BreakingStage::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize_breaking' ),
			)
		);
		register_setting(
			$website,
			Banner::AUTO_OPTION,
			array(
				'type'              => 'string',
				'default'           => '1',
				'sanitize_callback' => static fn( $value ): string => $value ? '1' : '0',
			)
		);
		register_setting(
			$website,
			'anh_nd_filter_rules',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_textarea_field',
			)
		);
		register_setting(
			$website,
			Images::PERSON_REVIEW_OPTION,
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( self::class, 'sanitize_review' ),
			)
		);
		foreach ( self::switches() as $option => [ $default ] ) {
			if ( self::is_fixed( $option ) ) {
				continue; // Not registered, so saving the page keeps the stored value.
			}
			register_setting(
				self::group( $option ),
				$option,
				array(
					'type'              => 'boolean',
					'default'           => $default,
					'sanitize_callback' => static fn( $value ): bool => (bool) $value,
				)
			);
		}
	}

	/**
	 * Cleans the reference of the documented legal review. It stays plain text:
	 * no markup, no line breaks, trimmed. An empty result keeps the person rule off.
	 *
	 * @param mixed $value Submitted value.
	 */
	public static function sanitize_review( $value ): string {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Sections with settings by tab of the page: key => label.
	 *
	 * @param string $tab Tab, see Backend.
	 * @return array<string,string>
	 */
	public static function tabs( string $tab ): array {
		return array(
			Backend::RUN     => array(
				'run'   => __( 'Run', 'autonewshost' ),
				'runs'  => __( 'Runs', 'autonewshost' ),
				'check' => __( 'Grouping & check', 'autonewshost' ),
			),
			Backend::WEBSITE => array(
				'posts'    => __( 'Posts', 'autonewshost' ),
				'sections' => __( 'Sections', 'autonewshost' ),
				'rights'   => __( 'Rights & pages', 'autonewshost' ),
				'images'   => __( 'Images', 'autonewshost' ),
				'focus'    => __( 'Focus topics', 'autonewshost' ),
				'filters'  => __( 'Filters', 'autonewshost' ),
				'breaking' => __( 'Breaking news', 'autonewshost' ),
			),
		)[ $tab ] ?? array();
	}

	/**
	 * Settings group of a number or switch.
	 *
	 * @param string $option Option name.
	 */
	private static function group( string $option ): string {
		$section = self::tab_of( $option );
		foreach ( array( Backend::RUN, Backend::WEBSITE ) as $tab ) {
			if ( isset( self::tabs( $tab )[ $section ] ) ) {
				return self::GROUP . $tab;
			}
		}
		return self::GROUP . $section;
	}

	/**
	 * Help text, unit and advanced flag of the settings: option => help, unit, advanced.
	 *
	 * @return array<string,array{0:string,1:string,2:bool}>
	 */
	public static function info(): array {
		return array(
			'anh_nd_interval_minutes'     => array( __( 'How often a run starts: fetching feeds, grouping, checking and publishing. Recommended: 15.', 'autonewshost' ), __( 'minutes', 'autonewshost' ), false ),
			RunLog::LIMIT_OPTION          => array( __( 'Every run of fetching, grouping, breaking news, checking and publishing adds one row to the Runs tab. Older rows are dropped.', 'autonewshost' ), __( 'runs', 'autonewshost' ), false ),
			'anh_nd_fetch_batch'          => array( __( 'Limits the load of one run. Feeds not reached are fetched in the next run.', 'autonewshost' ), __( 'feeds', 'autonewshost' ), true ),
			'anh_nd_fulltext_per_run'     => array( __( 'Only for sources with "load article text". 0 turns loading article pages off.', 'autonewshost' ), __( 'pages', 'autonewshost' ), true ),
			'anh_nd_retention_days'       => array( __( 'Reports that did not become a post are removed after this time. Posts stay.', 'autonewshost' ), __( 'days', 'autonewshost' ), true ),
			'anh_nd_group_window_hours'   => array( __( 'Reports further apart than this are not put into one event.', 'autonewshost' ), __( 'hours', 'autonewshost' ), true ),
			'anh_nd_pair_max'             => array( __( 'Limits the AI calls for grouping in one run. 0 never asks the AI.', 'autonewshost' ), __( 'cases', 'autonewshost' ), true ),
			'anh_nd_check_min_publishers' => array( __( 'Events with fewer outlets wait for more reports before the AI checks them.', 'autonewshost' ), __( 'outlets', 'autonewshost' ), false ),
			'anh_nd_check_per_run'        => array( __( 'Protects your AI budget and keeps a run short.', 'autonewshost' ), __( 'checks', 'autonewshost' ), true ),
			'anh_nd_check_daily_limit'    => array( __( 'Hard limit per 24 hours, whatever the other settings say.', 'autonewshost' ), __( 'checks', 'autonewshost' ), true ),
			Images::DEFAULT_OPTION        => array( __( 'Used when neither the sources nor the AI supply an image.', 'autonewshost' ), '', true ),
			Images::STAGES_OPTION         => array( __( 'Applies when the preset above is "as in the list". The stages run from top to bottom; a stage that cannot deliver hands over to the next one. The list is the whole order: move a stage with the arrows and switch it off with its checkbox. The default image is always the last stage and cannot be moved or switched off. For sensitive topics (image_sensitivity "violence" or "people") only the source image with approved rights and the default image run; the focus stage and the AI stage never run there.', 'autonewshost' ), '', false ),
			Commons::EMAIL_OPTION         => array( __( 'Only goes into the user agent of requests to Wikimedia Commons, nowhere else. Empty uses the admin email of the site.', 'autonewshost' ), '', false ),
			Commons::CC_BY_SA_OPTION      => array( __( 'CC BY-SA needs the author, the licence and a link. Switch it off to use only CC0, public domain and CC BY files.', 'autonewshost' ), '', false ),
			Images::PERSON_RULE_OPTION    => array( __( 'Off by default. The rule only runs when this switch is on and the documented legal review is recorded below: the switch alone enables nothing. While the rule is off, every person topic keeps the strict handling.', 'autonewshost' ), '', false ),
			Images::PERSON_REVIEW_OPTION  => array( __( 'Reference of the documented legal review (right to one\'s own image, GDPR), for example a date and where the document is filed. An empty field keeps the person rule off, even when the switch above is on.', 'autonewshost' ), '', false ),
			Categories::DEPTH_OPTION      => array( __( 'Including the parent category: 3 means parent category, section and sub-section.', 'autonewshost' ), __( 'levels', 'autonewshost' ), true ),
			Sections::PER_DAY_OPTION      => array( __( 'When the limit is reached, further posts go into the section only. 0 creates no new sub-sections.', 'autonewshost' ), __( 'per day', 'autonewshost' ), true ),
			Sections::BACKFILL_OPTION     => array( __( 'A few posts per run, starting with the oldest. Posts whose categories you changed by hand are not touched.', 'autonewshost' ), '', true ),
			Menu::MAX_OPTION              => array( __( 'The menu entry is added in Appearance → Menus, box "Running focus topics". The most active topics come first.', 'autonewshost' ), __( 'entries', 'autonewshost' ), false ),
			Publisher::TITLE_MAX_OPTION   => array( __( 'Length the AI aims for in the short title of a post. Titles are never cut off; cards show at most four lines. The longer headline opens the post.', 'autonewshost' ), __( 'characters', 'autonewshost' ), false ),
			Publisher::THRESHOLD_OPTION   => array( __( 'Events with fewer outlets wait until more report; officially confirmed events are always posted.', 'autonewshost' ), __( 'outlets', 'autonewshost' ), false ),
			'anh_nd_trigger_on_visit'     => array( __( 'Without a system cron this keeps the plugin running. With an external cron you can switch it off.', 'autonewshost' ), '', false ),
			Grouper::CROSS_OPTION         => array( __( 'Candidates are found by shared names and numbers; the AI decides, so this only works while the AI decides borderline cases. Each pair costs two AI calls.', 'autonewshost' ), '', false ),
			'anh_nd_pair_judge'           => array( __( 'Reports that are neither clearly the same nor clearly different are decided by the AI. Without it they stay apart.', 'autonewshost' ), '', false ),
			ClaimReview::OPTION           => array( __( 'Helps search engines show the rating. Does not change what visitors see.', 'autonewshost' ), '', true ),
			Reset::MODE_OPTION            => array( __( 'Only for test and development sites. Never switch it on for a live site. Alternatively set ANH_ND_ALLOW_RESET to true in wp-config.php.', 'autonewshost' ), '', true ),
			EventList::IMAGES_OPTION      => array( __( 'Applies to the event table, for example in a focus topic: the featured image of the post stands small before the title. Posts without a featured image stay text only.', 'autonewshost' ), '', false ),
		);
	}

	/**
	 * Section of an option.
	 *
	 * @param string $option Option name.
	 */
	private static function tab_of( string $option ): string {
		$map = array(
			'anh_nd_interval_minutes'          => 'run',
			RunLog::LIMIT_OPTION               => 'runs',
			'anh_nd_fetch_batch'               => 'run',
			'anh_nd_fulltext_per_run'          => 'run',
			'anh_nd_fulltext_priority_per_run' => 'run',
			'anh_nd_retention_days'            => 'run',
			'anh_nd_trigger_on_visit'          => 'run',
			'anh_nd_group_window_hours'        => 'check',
			'anh_nd_pair_max'                  => 'check',
			'anh_nd_pair_judge'                => 'check',
			Grouper::CROSS_OPTION              => 'check',
			'anh_nd_check_min_publishers'      => 'check',
			'anh_nd_check_per_run'             => 'check',
			'anh_nd_check_daily_limit'         => 'check',
			Independence::OPTION_SHINGLE       => 'check',
			Independence::OPTION_LEAD          => 'check',
			Independence::OPTION_FACTS         => 'check',
			Independence::OPTION_AGENCY        => 'check',
			Independence::OPTION_DEBUG         => 'check',
			Images::DEFAULT_OPTION             => 'images',
			Images::STAGES_OPTION              => 'images',
			Commons::EMAIL_OPTION              => 'images',
			Commons::CC_BY_SA_OPTION           => 'images',
			Images::PERSON_RULE_OPTION         => 'images',
			Images::PERSON_REVIEW_OPTION       => 'images',
			Sections::PER_DAY_OPTION           => 'sections',
			Sections::BACKFILL_OPTION          => 'sections',
			Categories::DEPTH_OPTION           => 'sections',
			Menu::MAX_OPTION                   => 'focus',
			Proposals::OPTION                  => self::WORKSPACE,
			Description::OPTION                => self::WORKSPACE,
			EventList::IMAGES_OPTION           => 'focus',
			Publisher::THRESHOLD_OPTION        => 'posts',
			Publisher::TITLE_MAX_OPTION        => 'posts',
			ClaimReview::OPTION                => 'posts',
			Reset::MODE_OPTION                 => 'reset',
		);
		return $map[ $option ] ?? 'posts';
	}

	/**
	 * Scripts and styles of the settings and the repair tools.
	 */
	public static function assets(): void {
		wp_enqueue_media();
		wp_enqueue_style( Frontend::STYLE, plugins_url( 'assets/newsdesk/frontend.css', ANH_ND_FILE ), array(), ANH_ND_VERSION );
		wp_enqueue_script( 'anh-nd-admin-settings', plugins_url( 'assets/newsdesk/admin-settings.js', ANH_ND_FILE ), array(), ANH_ND_VERSION, true );
		wp_enqueue_script( 'anh-nd-admin-repair', plugins_url( 'assets/newsdesk/admin-repair.js', ANH_ND_FILE ), array(), ANH_ND_VERSION, true );
		wp_localize_script(
			'anh-nd-admin-repair',
			'anhNdRepair',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'action' => \Autonewshost\Newsdesk\Publish\Repair::AJAX_ACTION,
				'nonce'  => wp_create_nonce( \Autonewshost\Newsdesk\Publish\Repair::ACTION ),
				'i18n'   => array(
					'failed'        => __( 'The preview failed. Reload the page and try again.', 'autonewshost' ),
					'running'       => __( 'Preview running …', 'autonewshost' ),
					'summaryFailed' => __( 'Preview failed', 'autonewshost' ),
				),
			)
		);
		wp_localize_script(
			'anh-nd-admin-settings',
			'anhNdSettings',
			array(
				'maxDepth' => Categories::max_depth() - 1,
				'i18n'     => array(
					'noMatch'   => __( 'No setting matches your search.', 'autonewshost' ),
					'unsaved'   => __( 'You have unsaved changes.', 'autonewshost' ),
					'copied'    => __( 'Copied', 'autonewshost' ),
					'chooseImg' => __( 'Choose default image', 'autonewshost' ),
					'useImg'    => __( 'Use this image', 'autonewshost' ),
					'remove'    => __( 'Remove', 'autonewshost' ),
					'up'        => __( 'Move up', 'autonewshost' ),
					'down'      => __( 'Move down', 'autonewshost' ),
					'indent'    => __( 'Make a sub-section', 'autonewshost' ),
					'outdent'   => __( 'Move out of the sub-section', 'autonewshost' ),
					'add'       => __( 'Add section', 'autonewshost' ),
					'name'      => __( 'Section name', 'autonewshost' ),
					'drag'      => __( 'Drag to reorder', 'autonewshost' ),
				),
			)
		);
	}

	/**
	 * Starts a table row; the closing is done by row_end().
	 *
	 * @param string $label Label text.
	 * @param string $field_id Id of the field the label belongs to ('' = plain heading).
	 */
	private static function row_start( string $label, string $field_id = '' ): void {
		echo '<tr class="fc-field"><th scope="row">';
		echo '' === $field_id ? esc_html( $label ) : '<label for="' . esc_attr( $field_id ) . '">' . esc_html( $label ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		echo '</th><td>';
	}

	/**
	 * Ends a table row, with an optional help text.
	 *
	 * @param string $help Help text.
	 */
	private static function row_end( string $help = '' ): void {
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * One number field with unit, default and range.
	 *
	 * @param string $option Option name.
	 * @param int[]  $spec   default, min, max.
	 * @param string $label  Label.
	 * @param int    $value  Current value (default: the option).
	 */
	private static function number_row( string $option, array $spec, string $label, ?int $value = null ): void {
		[ $default, $min, $max ] = $spec;
		$help                    = self::info()[ $option ][0] ?? '';
		$unit                    = self::info()[ $option ][1] ?? '';
		$id                      = 'anh_nd_' . sanitize_key( $option );
		self::row_start( $label, $id );
		echo '<input type="number" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $option ) . '" min="' . (int) $min . '" max="' . (int) $max . '" value="' . (int) ( $value ?? get_option( $option, $default ) ) . '" data-default="' . (int) $default . '">';
		echo '' !== $unit ? ' <span class="fc-unit">' . esc_html( $unit ) . '</span>' : '';
		/* translators: 1: default value, 2: smallest value, 3: largest value */
		self::row_end( trim( $help . ' ' . sprintf( __( 'Default: %1$d (allowed: %2$d to %3$d).', 'autonewshost' ), $default, $min, $max ) ) );
	}

	/**
	 * Whether the server fixes an option, as the Docker stack does with runs by
	 * page views. A saved value would have no effect then.
	 *
	 * @param string $option Option name.
	 */
	private static function is_fixed( string $option ): bool {
		return (bool) has_filter( 'pre_option_' . $option );
	}

	/**
	 * One on/off switch; only shown, not editable, when the server fixes it.
	 *
	 * @param string $option  Option name.
	 * @param bool   $on_by_default Default.
	 * @param string $label         Label.
	 */
	private static function switch_row( string $option, bool $on_by_default, string $label ): void {
		self::row_start( $label );
		if ( self::is_fixed( $option ) ) {
			echo '<label><input type="checkbox" disabled' . checked( (bool) get_option( $option, $on_by_default ), true, false ) . '> ' . esc_html__( 'on', 'autonewshost' ) . '</label>';
			$help = __( 'Set by the server and cannot be changed here.', 'autonewshost' );
			if ( 'anh_nd_trigger_on_visit' === $option ) {
				$help .= ' ' . __( 'In the Docker stack the cron service starts every due run, so page views are not needed.', 'autonewshost' );
			}
			self::row_end( $help );
			return;
		}
		echo '<input type="hidden" name="' . esc_attr( $option ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( $option ) . '" value="1" data-default="' . (int) $on_by_default . '"' . checked( (bool) get_option( $option, $on_by_default ), true, false ) . '> ' . esc_html__( 'on', 'autonewshost' ) . '</label>';
		self::row_end( self::info()[ $option ][0] ?? '' );
	}

	/**
	 * Opens the table of a tab part; advanced parts are folded away.
	 *
	 * @param bool $advanced Advanced part.
	 */
	private static function part_start( bool $advanced ): void {
		if ( $advanced ) {
			echo '<details class="fc-advanced"><summary>' . esc_html__( 'Advanced settings', 'autonewshost' ) . '</summary><p><button type="button" class="button-link fc-reset">' . esc_html__( 'Reset these fields to their defaults', 'autonewshost' ) . '</button></p>';
		}
		echo '<table class="form-table" role="presentation">';
	}

	/**
	 * Closes a tab part.
	 *
	 * @param bool $advanced Advanced part.
	 */
	private static function part_end( bool $advanced ): void {
		echo '</table>';
		if ( $advanced ) {
			echo '</details>';
		}
	}

	/**
	 * Number and switch settings of a tab, basic first, then advanced.
	 *
	 * @param string $tab Tab key.
	 */
	private static function simple_fields( string $tab ): void {
		foreach ( array( false, true ) as $advanced ) {
			ob_start();
			foreach ( self::numbers() as $option => $spec ) {
				if ( self::tab_of( $option ) === $tab && ( self::info()[ $option ][2] ?? false ) === $advanced ) {
					self::number_row( $option, $spec, $spec[3] );
				}
			}
			foreach ( self::switches() as $option => [ $default, $label ] ) {
				if ( self::tab_of( $option ) === $tab && ( self::info()[ $option ][2] ?? false ) === $advanced ) {
					self::switch_row( $option, $default, $label );
				}
			}
			$rows = (string) ob_get_clean();
			if ( '' !== $rows ) {
				self::part_start( $advanced );
				echo $rows; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped rows above.
				self::part_end( $advanced );
			}
		}
	}

	/**
	 * Tab "Run": interval, trigger, feed limits, retention and the cron address.
	 */
	private static function tab_run(): void {
		self::simple_fields( 'run' );
		$url = add_query_arg( 'key', Triggers::key(), rest_url( 'autonewshost/v1/newsdesk/run' ) );
		echo '<h2>' . esc_html__( 'External cron', 'autonewshost' ) . '</h2><p>' . esc_html__( 'This address starts a run, for example from a system cron or an uptime service. It contains a secret key.', 'autonewshost' ) . '</p>';
		echo '<p><input type="text" readonly class="large-text code" id="anh_nd_cron_url" value="' . esc_attr( $url ) . '"> <button type="button" class="button fc-copy" data-target="anh_nd_cron_url">' . esc_html__( 'Copy', 'autonewshost' ) . '</button></p>';
		echo '<p>' . esc_html__( 'Or on the server:', 'autonewshost' ) . ' <code>wp autonewshost newsdesk run</code></p>';
	}

	/**
	 * Tab "Runs": the run history, newest first.
	 */
	private static function tab_runs(): void {
		self::simple_fields( 'runs' );
		echo '<p><button type="submit" class="button" form="fc-run-now">' . esc_html__( 'Fetch now (runs in the background)', 'autonewshost' ) . '</button></p>';
		$check = (array) get_option( 'anh_nd_last_check_summary', array() );
		if ( ! empty( $check['limited'] ) ) {
			echo '<p><strong>' . self::limit_html( $check ) . '</strong></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
		echo '<h2>' . esc_html__( 'Last runs', 'autonewshost' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'One row per run of a pipeline stage, newest first. The result column shows what that run did; errors appear in the last column.', 'autonewshost' ) . '</p>';
		$rows = RunLog::all();
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No runs recorded yet.', 'autonewshost' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped fc-runs"><thead><tr><th>' . esc_html__( 'When', 'autonewshost' ) . '</th><th>' . esc_html__( 'Type', 'autonewshost' ) . '</th><th>' . esc_html__( 'Result', 'autonewshost' ) . '</th><th>' . esc_html__( 'Error', 'autonewshost' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$parts = array();
			foreach ( RunLog::fields()[ $row['type'] ] ?? array() as $key => $label ) {
				if ( isset( $row['counts'][ $key ] ) ) {
					$parts[] = $label . ': ' . number_format_i18n( $row['counts'][ $key ] );
				}
			}
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', $row['at'] ) ) . '</td><td>' . esc_html( RunLog::types()[ $row['type'] ] ?? $row['type'] ) . '</td><td>' . esc_html( implode( ', ', $parts ) ) . '</td><td>' . esc_html( $row['error'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Names the limit that stopped the last check run, with a link to its setting.
	 *
	 * @param array<string,mixed> $check Summary of the run.
	 */
	public static function limit_html( array $check ): string {
		$used  = (int) ( $check['used'] ?? 0 );
		$daily = (int) ( $check['daily'] ?? 0 );
		if ( $used < $daily ) {
			$text  = __( 'Stopped by the limit of checks per run.', 'autonewshost' );
			$field = 'anh_nd_anh_nd_check_per_run';
		} else {
			/* translators: 1: checks in the last 24 hours, 2: limit */
			$text  = sprintf( __( 'Daily limit for checks reached: %1$d of %2$d in the last 24 hours.', 'autonewshost' ), $used, $daily );
			$field = 'anh_nd_anh_nd_check_daily_limit';
		}
		return esc_html( $text ) . ' <a href="' . esc_url( Backend::url( Backend::RUN, 'check', array(), $field ) ) . '">' . esc_html__( 'Change in Settings, Grouping & check', 'autonewshost' ) . '</a>';
	}

	/**
	 * Tab "Grouping & check".
	 */
	private static function tab_check(): void {
		self::simple_fields( 'check' );
	}

	/**
	 * Row with radio buttons.
	 *
	 * @param string               $label   Row label.
	 * @param string               $name    Field name.
	 * @param array<string,string> $choices Choices.
	 * @param string               $current Current value.
	 * @param string               $help    Help text.
	 */
	private static function radio_row( string $label, string $name, array $choices, string $current, string $help = '' ): void {
		self::row_start( $label );
		foreach ( $choices as $key => $text ) {
			echo '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $key ) . '"' . checked( $current, (string) $key, false ) . '> ' . esc_html( $text ) . '</label><br>';
		}
		self::row_end( $help );
	}

	/**
	 * Tab "Posts".
	 */
	private static function tab_posts(): void {
		self::part_start( false );
		self::radio_row( _x( 'Publishing', 'newsdesk', 'autonewshost' ), Publisher::MODE_OPTION, Publisher::modes(), Publisher::mode() );
		self::number_row( Publisher::THRESHOLD_OPTION, self::numbers()[ Publisher::THRESHOLD_OPTION ], self::numbers()[ Publisher::THRESHOLD_OPTION ][3] );
		self::number_row( Publisher::TITLE_MAX_OPTION, self::numbers()[ Publisher::TITLE_MAX_OPTION ], self::numbers()[ Publisher::TITLE_MAX_OPTION ][3] );
		self::radio_row( __( 'Publish from', 'autonewshost' ), Publisher::BASIS_OPTION, Publisher::bases(), Publisher::basis_setting(), __( 'Posts written from teasers or metadata only are always marked. Officially confirmed events and breaking news are not held back.', 'autonewshost' ) );
		self::limits_rows();
		self::dedupe_row();
		self::related_rows();
		self::row_start( __( 'Keyword aliases', 'autonewshost' ), 'anh_nd_keyword_aliases' );
		echo '<textarea id="anh_nd_keyword_aliases" name="' . esc_attr( \Autonewshost\Newsdesk\Keywords\Tags::ALIAS_OPTION ) . '" rows="5" cols="40" placeholder="GTA 6 = GTA VI">' . esc_textarea( (string) get_option( \Autonewshost\Newsdesk\Keywords\Tags::ALIAS_OPTION, '' ) ) . '</textarea>';
		self::row_end( __( 'One line per keyword: the spelling that stays first, then the variants, separated by "=" (for example "USA = United States = Vereinigte Staaten"). New posts use the first spelling; the repair tool on the Sections tab merges existing duplicates.', 'autonewshost' ) );
		self::row_start( __( 'Language of posts', 'autonewshost' ), 'anh_nd_target_language' );
		echo '<select id="anh_nd_target_language" name="' . esc_attr( Target::OPTION ) . '">';
		$chosen = Target::sanitize( get_option( Target::OPTION, '' ) );
		/* translators: %s: language of the WordPress site */
		echo '<option value=""' . selected( $chosen, '', false ) . '>' . esc_html( sprintf( __( 'Language of this site (%s)', 'autonewshost' ), Target::name( (string) get_locale() ) ) ) . '</option>';
		foreach ( Target::names() as $code => $name ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $chosen, $code, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select>';
		self::row_end( __( 'Summary, claims, section names and labels of the posts are written in this language, whatever language the sources use. Quotes stay in their original language. Labels such as ratings are translated only for languages with a translation of this plugin (English, German, French, Spanish, Italian, Hungarian, Polish, Slovak, Croatian, Czech, Dutch, Portuguese, Romanian and Bulgarian); the AI text follows any language.', 'autonewshost' ) );
		self::radio_row( __( 'Length of posts', 'autonewshost' ), Length::OPTION, Length::labels(), Length::level(), __( 'The word count is a guideline for the AI, not a hard limit. Longer texts only use statements from the sources and mark them with [Q1], [Q2] …', 'autonewshost' ) );
		self::radio_row( __( 'Display style', 'autonewshost' ), Style::OPTION, Style::choices(), Style::current(), __( 'Changes how check reports in posts and the event list look, also for existing posts. Blocks, widgets and the shortcode attribute style="a" can use their own style.', 'autonewshost' ) );
		self::row_start( __( 'Preview of the display styles', 'autonewshost' ) );
		foreach ( Style::choices() as $key => $label ) {
			echo '<details class="fc-style-details"><summary>' . esc_html( $label ) . '</summary>' . Style::preview( (string) $key ) . '</details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Style::preview().
		}
		self::row_end();
		self::row_start( __( 'Author of posts', 'autonewshost' ), 'anh_nd_author' );
		wp_dropdown_users(
			array(
				'name'             => Publisher::AUTHOR_OPTION,
				'id'               => 'anh_nd_author',
				'selected'         => (int) get_option( Publisher::AUTHOR_OPTION, 0 ),
				'show_option_none' => __( 'first administrator', 'autonewshost' ),
				'capability'       => array( 'edit_posts' ),
			)
		);
		self::row_end();
		self::part_end( false );
		self::part_start( true );
		self::row_start( __( 'Different length per language', 'autonewshost' ) );
		self::length_table();
		self::row_end( __( 'Overrides the length above for posts in that language.', 'autonewshost' ) );
		self::switch_row( ClaimReview::OPTION, true, self::switches()[ ClaimReview::OPTION ][1] );
		self::switch_row( Frontend::CARDS_OPTION, true, self::switches()[ Frontend::CARDS_OPTION ][1] );
		self::part_end( true );
	}

	/**
	 * Table "language → length"; further rows are added by the script.
	 */
	private static function length_table(): void {
		$name = Length::LANGUAGES_OPTION;
		$rows = array();
		foreach ( (array) get_option( $name, array() ) as $code => $level ) {
			$rows[] = array( (string) $code, (string) $level );
		}
		$rows[] = array( '', Length::DEFAULT_LEVEL );
		echo '<table class="widefat fc-lang-table" style="max-width:34em"><tbody>';
		foreach ( $rows as $i => [ $code, $level ] ) {
			echo '<tr><td><select name="' . esc_attr( $name . '[' . $i . '][code]' ) . '" aria-label="' . esc_attr__( 'Language', 'autonewshost' ) . '"><option value="">' . esc_html__( '– language –', 'autonewshost' ) . '</option>';
			foreach ( Target::names() as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $code, $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td><td><select name="' . esc_attr( $name . '[' . $i . '][level]' ) . '" aria-label="' . esc_attr__( 'Length', 'autonewshost' ) . '">';
			foreach ( Length::labels() as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $level, $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table><p><button type="button" class="button fc-add-lang">' . esc_html__( 'Add language', 'autonewshost' ) . '</button></p>';
	}

	/**
	 * Rows for the limits on the front page.
	 */
	private static function limits_rows(): void {
		$name = \Autonewshost\Newsdesk\Display\Limits::OPTION;
		$s    = \Autonewshost\Newsdesk\Display\Limits::settings();
		self::row_start( __( 'Front page limits', 'autonewshost' ) );
		echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[enabled]" value="1"' . checked( $s['enabled'], true, false ) . '> ' . esc_html__( 'limit posts per source and section on the posts page', 'autonewshost' ) . '</label><br>';
		$fields = array(
			'per_source'   => __( 'Per source', 'autonewshost' ),
			'per_official' => __( 'Per authority or police source', 'autonewshost' ),
			'per_section'  => __( 'Per section', 'autonewshost' ),
			'window_days'  => __( 'Within the last days', 'autonewshost' ),
		);
		foreach ( $fields as $key => $label ) {
			echo '<label>' . esc_html( $label ) . ' <input type="number" min="' . ( 'window_days' === $key ? 1 : 0 ) . '" max="' . ( 'window_days' === $key ? 30 : 100 ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="' . esc_attr( (string) $s[ $key ] ) . '" style="width:5em"></label> ';
		}
		echo '<br><label><input type="checkbox" name="' . esc_attr( $name ) . '[mix]" value="1"' . checked( $s['mix'], true, false ) . '> ' . esc_html__( 'mix sources so that posts of one source do not follow each other', 'autonewshost' ) . '</label>';
		self::row_end( __( 'Only the posts page is affected. Posts over a limit stay published and appear in category pages, the search and the archives. Breaking news and posts with several outlets never count. 0 means no limit; a source can have its own limit. With a page cache, clear it after changing these values.', 'autonewshost' ) );
	}

	/**
	 * Row for showing posts only once across the query blocks of the front page.
	 */
	private static function dedupe_row(): void {
		$name = \Autonewshost\Newsdesk\Display\Dedupe::OPTION;
		self::row_start( __( 'Each post only once on the front page', 'autonewshost' ) );
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( \Autonewshost\Newsdesk\Display\Dedupe::enabled(), true, false ) . '> ' . esc_html__( 'leave posts out that an earlier query block of the front page has already shown', 'autonewshost' ) . '</label>';
		self::row_end( __( 'Works on the start page and only for query blocks that carry the additional CSS class "fc-dedupe". Those blocks no longer need fixed offsets; each block keeps its own filters and fills free places with the next matching posts. Unmarked query blocks, the archives and the search stay untouched.', 'autonewshost' ) );
	}

	/**
	 * Rows for the related reports.
	 */
	private static function related_rows(): void {
		$name = \Autonewshost\Newsdesk\Related\Related::OPTION;
		$s    = \Autonewshost\Newsdesk\Related\Related::settings();
		self::row_start( __( 'Related reports', 'autonewshost' ) );
		echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[auto]" value="1"' . checked( $s['auto'], true, false ) . '> ' . esc_html__( 'show related reports at the end of each report', 'autonewshost' ) . '</label><br>';
		echo '<label>' . esc_html__( 'Number', 'autonewshost' ) . ' <input type="number" min="1" max="10" name="' . esc_attr( $name ) . '[count]" value="' . esc_attr( (string) $s['count'] ) . '" style="width:5em"></label> ';
		echo '<label>' . esc_html__( 'Look back (days, 0 = all)', 'autonewshost' ) . ' <input type="number" min="0" max="3650" name="' . esc_attr( $name ) . '[days]" value="' . esc_attr( (string) $s['days'] ) . '" style="width:6em"></label> ';
		echo '<label>' . esc_html__( 'Minimum points', 'autonewshost' ) . ' <input type="number" min="1" max="50" step="0.5" name="' . esc_attr( $name ) . '[min]" value="' . esc_attr( (string) $s['min'] ) . '" style="width:5em"></label>';
		self::row_end( __( 'Calculated from keywords, section, country, focus topic and age of the posts, without AI calls. Below the minimum nothing is shown. Also available as the block, shortcode [factchecker_related] and widget "Related reports".', 'autonewshost' ) );
	}

	/**
	 * Tab "Sections": editable list with sub-sections.
	 */
	private static function tab_sections(): void {
		echo '<p class="description">' . esc_html__( 'The AI assigns each event to one of these sections and, where one fits, to a sub-section. "Other" is always included. Drag rows to reorder them, use the arrows to make a row a sub-section.', 'autonewshost' ) . '</p>';
		echo '<div class="fc-ressorts" data-max-depth="' . (int) ( Categories::max_depth() - 1 ) . '"><textarea id="anh_nd_ressorts" class="fc-ressorts-text large-text code" name="' . esc_attr( Categories::RESSORTS_OPTION ) . '" rows="10">' . esc_textarea( Categories::tree_text( Categories::tree() ) ) . '</textarea></div>';
		echo '<p class="description fc-ressorts-nojs">' . esc_html__( 'Without the script: one section per line, a sub-section as "Politics > Domestic".', 'autonewshost' ) . '</p>';
		self::part_start( false );
		self::row_start( __( 'Parent category', 'autonewshost' ), 'anh_nd_parent' );
		wp_dropdown_categories(
			array(
				'name'              => Categories::PARENT_OPTION,
				'id'                => 'anh_nd_parent',
				'hide_empty'        => false,
				'hierarchical'      => true,
				'selected'          => Categories::parent(),
				'show_option_none'  => __( '– none –', 'autonewshost' ),
				'option_none_value' => 0,
			)
		);
		self::row_end( __( 'All sections are children of this category.', 'autonewshost' ) );
		self::row_start( __( 'Breaking news category', 'autonewshost' ), 'anh_nd_breaking_category' );
		wp_dropdown_categories(
			array(
				'name'              => Categories::BREAKING_OPTION,
				'id'                => 'anh_nd_breaking_category',
				'hide_empty'        => false,
				'hierarchical'      => true,
				'selected'          => Categories::breaking( false ),
				'show_option_none'  => __( '– created automatically –', 'autonewshost' ),
				'option_none_value' => 0,
			)
		);
		self::row_end( __( 'Posts about breaking news go into this category. Display time and the other breaking news settings are on the Breaking news tab.', 'autonewshost' ) );
		self::part_end( false );
		self::part_start( true );
		self::number_row( Categories::DEPTH_OPTION, array( 3, 2, 5 ), __( 'Category levels', 'autonewshost' ), Categories::max_depth() );
		self::number_row( Sections::PER_DAY_OPTION, self::numbers()[ Sections::PER_DAY_OPTION ], self::numbers()[ Sections::PER_DAY_OPTION ][3] );
		self::row_start( __( 'Never use as section', 'autonewshost' ), 'anh_nd_section_blocklist' );
		echo '<textarea id="anh_nd_section_blocklist" name="' . esc_attr( Sections::BLOCKLIST_OPTION ) . '" rows="6" cols="30" data-default="' . esc_attr( Sections::DEFAULT_BLOCKLIST ) . '">' . esc_textarea( (string) get_option( Sections::BLOCKLIST_OPTION, Sections::DEFAULT_BLOCKLIST ) ) . '</textarea>';
		self::row_end( __( 'One name per line, "*" matches any ending. Feed categories, address names and AI suggestions with these names never become a sub-section.', 'autonewshost' ) );
		self::switch_row( Sections::BACKFILL_OPTION, true, self::switches()[ Sections::BACKFILL_OPTION ][1] );
		$progress = Backfill::progress();
		echo '<tr class="fc-field"><th scope="row">' . esc_html__( 'Progress', 'autonewshost' ) . '</th><td>' . esc_html( sprintf( /* translators: 1: posts done, 2: all posts */ __( '%1$d of %2$d posts assigned.', 'autonewshost' ), $progress['done'], $progress['total'] ) ) . '</td></tr>';
		self::part_end( true );
		self::standard_names_table();
	}

	/**
	 * Standard section names and the categories of the site that stand for them.
	 */
	private static function standard_names_table(): void {
		$parent = Categories::parent();
		$terms  = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'parent'     => $parent,
				'fields'     => 'names',
			)
		);
		$found  = SectionNames::assign( is_array( $terms ) ? $terms : array() );
		echo '<h3>' . esc_html__( 'Standard section names', 'autonewshost' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'These names mean the same section in every language, so "Sports" and "Sport" never become two categories. The second column shows your category for it. To merge categories that already exist twice, use "Merge duplicate sections" below.', 'autonewshost' ) . '</p>';
		echo '<table class="widefat striped fc-standard-names"><thead><tr><th>' . esc_html__( 'Recognised names', 'autonewshost' ) . '</th><th>' . esc_html__( 'Your category', 'autonewshost' ) . '</th></tr></thead><tbody>';
		foreach ( SectionNames::groups() as $group => $names ) {
			$mine = $found[ $group ] ?? array();
			echo '<tr class="fc-field"><td>' . esc_html( implode( ', ', array_unique( $names ) ) ) . '</td><td>' . ( $mine ? esc_html( implode( ', ', $mine ) ) : '<em>' . esc_html__( 'none yet', 'autonewshost' ) . '</em>' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Tab "Rights & pages": rights per section and group, then default pages (more kinds of default pages can follow).
	 */
	private static function tab_rights(): void {
		self::rights_table();
	}

	/**
	 * Rights per section and group, and the default page of each section.
	 */
	private static function rights_table(): void {
		$paths  = Categories::paths( Categories::tree_with_fallback() );
		$config = Rights::config();
		$roles  = wp_roles()->get_names();
		echo '<h2>' . esc_html__( 'Groups, rights and default pages', 'autonewshost' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Publishing: with "manual approval" new posts of the section wait as "Pending"; whoever publishes one becomes its author, and the groups with the right to publish are told by mail. Breaking news is never held back. A sub-section follows its parent section.', 'autonewshost' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Per section you can limit which groups (user roles) see its events, check them and publish its posts. A section without entry follows its parent section; without any entry everyone with access to the plugin sees the events, only administrators check, and publishing follows WordPress. Administrators may always do everything. Changes to the section list on the Sections tab apply here after saving.', 'autonewshost' ) . '</p>';
		echo '<table class="widefat striped fc-rights"><thead><tr><th>' . esc_html__( 'Section', 'autonewshost' ) . '</th>';
		foreach ( Rights::actions() as $label ) {
			echo '<th>' . esc_html( $label ) . '</th>';
		}
		echo '<th>' . esc_html_x( 'Publishing', 'newsdesk', 'autonewshost' ) . '</th><th>' . esc_html__( 'Default page', 'autonewshost' ) . '</th></tr></thead><tbody>';
		foreach ( $paths as $i => $path ) {
			$entry = (array) ( $config[ $path ] ?? array() );
			$name  = Rights::OPTION . '[' . $i . ']';
			$depth = substr_count( $path, '>' );
			$last  = trim( (string) preg_replace( '/^.*>/u', '', $path ) );
			echo '<tr class="fc-field"><td><input type="hidden" name="' . esc_attr( $name ) . '[path]" value="' . esc_attr( $path ) . '">' . esc_html( str_repeat( '– ', $depth ) . $last ) . '</td>';
			foreach ( array_keys( Rights::actions() ) as $action ) {
				echo '<td><select multiple size="3" name="' . esc_attr( $name . '[' . $action . '][]' ) . '" aria-label="' . esc_attr( Rights::actions()[ $action ] . ': ' . $path ) . '">';
				foreach ( $roles as $key => $label ) {
					echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( in_array( $key, (array) ( $entry[ $action ] ?? array() ), true ), true, false ) . '>' . esc_html( translate_user_role( $label ) ) . '</option>';
				}
				echo '</select></td>';
			}
			echo '<td><select name="' . esc_attr( $name . '[mode]' ) . '" aria-label="' . esc_attr_x( 'Publishing', 'newsdesk', 'autonewshost' ) . ': ' . esc_attr( $path ) . '">';
			foreach ( array(
				''       => __( '– as parent section –', 'autonewshost' ),
				'auto'   => __( 'automatic', 'autonewshost' ),
				'manual' => __( 'manual approval', 'autonewshost' ),
			) as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) ( $entry['mode'] ?? '' ), $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td><td>';
			// phpcs:disable WordPress.Security.EscapeOutput -- the arguments are escaped or integers; WordPress prints the select.
			wp_dropdown_pages(
				array(
					'name'              => esc_attr( $name . '[page]' ),
					'selected'          => (int) ( $entry['page'] ?? 0 ),
					'show_option_none'  => __( '– none –', 'autonewshost' ),
					'option_none_value' => 0,
				)
			);
			// phpcs:enable WordPress.Security.EscapeOutput
			if ( empty( $entry['page'] ) ) {
				echo '<br><a href="' . esc_url(
					wp_nonce_url(
						add_query_arg(
							array(
								'action' => 'anh_nd_section_page',
								'path'   => $path,
							),
							admin_url( 'admin-post.php' )
						),
						'anh_nd_section_page'
					)
				) . '">' . esc_html__( 'Create page with the events of this section', 'autonewshost' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p class="description">' . esc_html__( 'The default page replaces the category archive of the section where the plugin links to it.', 'autonewshost' ) . '</p>';
	}

	/**
	 * Section "Focus topics": how the website shows them. The topics themselves are in the workspace.
	 */
	private static function tab_focus(): void {
		echo '<p class="description">' . esc_html__( 'A focus topic gathers the events of a large subject (a conflict, an election) on its own page. Keyword rules assign new posts automatically; a post may belong to several focus topics. Show one with the block or shortcode [factchecker_focus slug="…"], the running ones with [factchecker_focus_running]. The attribute visible="0" (the default) shows all events in one table, a positive number puts the rest into an accordion.', 'autonewshost' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( Address::url( 'meldungen/schwerpunkte' ) ) . '">' . esc_html__( 'Manage focus topics', 'autonewshost' ) . '</a> <a href="' . esc_url( Repair::tools_url() ) . '">' . esc_html__( 'Assign existing posts by the rules (preview first)', 'autonewshost' ) . '</a></p>';
		self::simple_fields( 'focus' );
	}

	/**
	 * The sortable list of the image stages: one row per stage with its switch and
	 * two arrows. The order of the rows is the order of the chain; the default image
	 * is the last row, cannot be moved and cannot be switched off.
	 */
	private static function stages_row(): void {
		$names = Images::stage_names();
		$hints = array(
			'source'  => __( 'only with approved image rights', 'autonewshost' ),
			'commons' => __( 'free image, with author and licence', 'autonewshost' ),
			'ai'      => __( 'marked as AI-generated', 'autonewshost' ),
			'focus'   => __( 'image of a focus topic the post belongs to', 'autonewshost' ),
		);
		self::row_start( __( 'Order of the image sources', 'autonewshost' ) );
		echo '<ol class="fc-stages" id="fc-image-stages">';
		$no = 0;
		foreach ( Images::stage_map() as $stage => $on ) {
			++$no;
			$name = Images::STAGES_OPTION . '[' . $stage . ']';
			echo '<li class="fc-stage" data-stage="' . esc_attr( $stage ) . '" data-name="' . esc_attr( $names[ $stage ] ) . '"><span class="fc-stage-no">' . (int) $no . '.</span> <input type="hidden" name="' . esc_attr( $name ) . '" value="0"><label><input type="checkbox" id="anh_nd_image_stage_' . esc_attr( $stage ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( $on, true, false ) . '> ' . esc_html( $names[ $stage ] ) . ' <span class="description">' . esc_html( $hints[ $stage ] ) . '</span></label> <button type="button" class="button-link fc-stage-up" aria-label="' . esc_attr__( 'Move up', 'autonewshost' ) . '">↑</button> <button type="button" class="button-link fc-stage-down" aria-label="' . esc_attr__( 'Move down', 'autonewshost' ) . '">↓</button></li>';
		}
		++$no;
		echo '<li class="fc-stage fc-stage-fixed" data-name="' . esc_attr( $names['default'] ) . '"><span class="fc-stage-no">' . (int) $no . '.</span> <label><input type="checkbox" checked disabled> ' . esc_html( $names['default'] ) . ' <span class="description">' . esc_html__( 'always at the end', 'autonewshost' ) . '</span></label></li>';
		echo '</ol>';
		echo '<p class="description fc-stage-preview" id="fc-image-preview">' . esc_html( Images::preview() ) . '</p>';
		self::row_end( self::info()[ Images::STAGES_OPTION ][0] );
	}

	/**
	 * Tab "Images".
	 */
	private static function tab_images(): void {
		self::part_start( false );
		$usable = Images::usable();
		$state  = $usable
			? sprintf( /* translators: %s: connection name */ __( 'AI images: ready, main provider %s.', 'autonewshost' ), $usable[0]->label )
			: __( 'AI images: not possible. Set up an image connection (fal.ai or OpenAI Images) with a key and a limit under Connections.', 'autonewshost' );
		$error  = (array) get_option( Images::ERROR_OPTION, array() );
		if ( ! empty( $error['message'] ) ) {
			$state .= ' ' . sprintf( /* translators: 1: time, 2: message */ __( 'Last error (%1$s): %2$s', 'autonewshost' ), wp_date( 'j.n. H:i', (int) $error['at'] ), $error['message'] );
		}
		self::radio_row( __( 'Featured image', 'autonewshost' ), Images::MODE_OPTION, Images::modes(), Images::mode(), $state . ' ' . __( '"As in the list" takes the sources, their order and their switches from the list below. "Always the default image" uses the default image without looking at the list. "No featured image" adds no image. Source images are shown with credit; copyright stays with the owner, switch it off per source if needed. AI images need an image connection with a key and a limit, are marked as AI-generated in alt text and caption and never show real people or events. A featured image you set yourself is never replaced.', 'autonewshost' ) );
		self::stages_row();
		$commons = Commons::usable();
		$search  = $commons
			? sprintf( /* translators: %s: connection name */ __( 'Wikimedia Commons: ready (%s).', 'autonewshost' ), $commons[0]->label )
			: __( 'Wikimedia Commons: not set up. Add an "Image search" connection under Connections.', 'autonewshost' );
		self::row_start( __( 'Free images from Wikimedia Commons', 'autonewshost' ), 'anh_nd_image_contact_email' );
		echo '<p>' . esc_html( $search ) . '</p><label for="anh_nd_image_contact_email">' . esc_html__( 'Contact address', 'autonewshost' ) . '</label> <input type="email" class="regular-text" id="anh_nd_image_contact_email" name="' . esc_attr( Commons::EMAIL_OPTION ) . '" value="' . esc_attr( (string) get_option( Commons::EMAIL_OPTION, '' ) ) . '" placeholder="' . esc_attr( (string) get_option( 'admin_email', '' ) ) . '">';
		self::row_end( self::info()[ Commons::EMAIL_OPTION ][0] );
		self::switch_row( Commons::CC_BY_SA_OPTION, true, self::switches()[ Commons::CC_BY_SA_OPTION ][1] );
		self::switch_row( Images::PERSON_RULE_OPTION, false, self::switches()[ Images::PERSON_RULE_OPTION ][1] );
		self::row_start( __( 'Evidence of the legal review', 'autonewshost' ), 'anh_nd_image_person_review' );
		echo '<input type="text" class="large-text" id="anh_nd_image_person_review" name="' . esc_attr( Images::PERSON_REVIEW_OPTION ) . '" value="' . esc_attr( (string) get_option( Images::PERSON_REVIEW_OPTION, '' ) ) . '">';
		self::row_end( self::info()[ Images::PERSON_REVIEW_OPTION ][0] );
		self::part_end( false );
		self::part_start( true );
		$id = (int) get_option( Images::DEFAULT_OPTION, 0 );
		self::row_start( __( 'Default featured image', 'autonewshost' ), 'anh_nd_default_image' );
		echo '<div class="fc-media"><span class="fc-media-preview">' . ( $id ? wp_get_attachment_image( $id, array( 96, 96 ) ) : '' ) . '</span> <input type="hidden" id="anh_nd_default_image" name="' . esc_attr( Images::DEFAULT_OPTION ) . '" value="' . (int) $id . '" data-default="0"> <button type="button" class="button fc-media-pick">' . esc_html__( 'Choose image', 'autonewshost' ) . '</button> <button type="button" class="button-link fc-media-clear">' . esc_html__( 'Remove', 'autonewshost' ) . '</button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- image tag from WordPress.
		self::row_end( self::info()[ Images::DEFAULT_OPTION ][0] );
		self::row_start( __( 'Built-in default image', 'autonewshost' ) );
		$builtin = Images::builtin();
		echo '<div class="fc-builtin">';
		foreach ( Images::builtins() as $slug => $name ) {
			echo '<label style="display:inline-block;margin:0 12px 8px 0;vertical-align:top"><input type="radio" name="' . esc_attr( Images::BUILTIN_OPTION ) . '" value="' . esc_attr( $slug ) . '"' . checked( $builtin, $slug, false ) . '><br><img src="' . esc_url( Images::builtin_url( $slug ) ) . '" alt="" width="160" height="90" style="border:1px solid #c3c4c7"><br>' . esc_html( $name ) . '</label>';
		}
		echo '<label style="display:inline-block;vertical-align:top"><input type="radio" name="' . esc_attr( Images::BUILTIN_OPTION ) . '" value=""' . checked( $builtin, '', false ) . '> ' . esc_html__( 'None', 'autonewshost' ) . '</label></div>';
		self::row_end( __( 'Neutral images that come with the plugin: no photo, no text, no people. Used when no default image is chosen above.', 'autonewshost' ) );
		self::part_end( true );
	}

	/**
	 * Tab "Filters".
	 */
	private static function tab_filters(): void {
		self::part_start( false );
		self::row_start( __( 'Rules for all sources', 'autonewshost' ), 'anh_nd_filter_rules' );
		echo '<textarea id="anh_nd_filter_rules" name="anh_nd_filter_rules" class="large-text code" rows="8">' . esc_textarea( (string) get_option( 'anh_nd_filter_rules', '' ) ) . '</textarea>';
		FolderScreen::rules_help();
		self::row_end();
		self::row_start( __( 'Rules for single folders', 'autonewshost' ) );
		echo '<a href="' . esc_url( FolderScreen::url() ) . '">' . esc_html__( 'Manage folders', 'autonewshost' ) . '</a>';
		self::row_end();
		self::part_end( false );
		self::part_start( true );
		self::row_start( __( 'External services (optional)', 'autonewshost' ) );
		echo '<p class="description">' . esc_html__( 'Optional paid services next to the built-in fetching (Yep, Tavily, Apify) are set up under Connections. They are off without your own key, and without a limit nothing runs.', 'autonewshost' ) . ' <a href="' . esc_url( Backend::url( Backend::CONNECTIONS ) ) . '">' . esc_html__( 'Open Connections', 'autonewshost' ) . '</a></p>';
		self::row_end();
		self::part_end( true );
	}

	/**
	 * Breaking-news numbers: key => label, with bounds from Detector::settings().
	 *
	 * @return array<string,string>
	 */
	public static function breaking_numbers(): array {
		return array(
			'freshness_minutes' => __( 'Newest report at most this many minutes old', 'autonewshost' ),
			'window_minutes'    => __( 'Second source within this many minutes', 'autonewshost' ),
			'max_age_hours'     => __( 'Event began at most this many hours ago', 'autonewshost' ),
			'display_hours'     => __( 'Show as breaking news for this many hours', 'autonewshost' ),
			'min_publishers'    => __( 'At least this many outlets (except when marked)', 'autonewshost' ),
			'max_per_day'       => __( 'At most this many breaking news per day', 'autonewshost' ),
			'interval_minutes'  => __( 'At least this many minutes apart', 'autonewshost' ),
		);
	}

	/**
	 * Breaking-news word lists: key => label and help text. The defaults come from Detector.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function breaking_texts(): array {
		return array(
			'marked_words'        => array(
				__( 'Words that mark a report as breaking news', 'autonewshost' ),
				__( 'One term per line; a trailing * matches any ending. One of these words makes a report breaking news even from a single source.', 'autonewshost' ),
			),
			'death_words'         => array(
				__( 'Deaths: words in a headline', 'autonewshost' ),
				__( 'A report with one of these words counts as a death report. Add "verstorben" and "gestorben" here to let them count without an office.', 'autonewshost' ),
			),
			'serious_words'       => array(
				__( 'Severe events: words in a headline', 'autonewshost' ),
				__( 'Storms, attacks, accidents and similar events. One term per line; a trailing * matches any ending.', 'autonewshost' ),
			),
			'office_words'        => array(
				__( 'Top office: offices and roles', 'autonewshost' ),
				__( 'Together with a change word below, these offices make a report breaking news. One term per line; a trailing * matches any ending.', 'autonewshost' ),
			),
			'prominent_words'     => array(
				__( 'Prominent people: additional roles and categories', 'autonewshost' ),
				__( 'One term per line, for example "Schauspieler", "Sänger", "Sportler" or "Promi". Together with a change word such as "gestorben" a report about them becomes breaking news. Empty keeps the rule as before.', 'autonewshost' ),
			),
			'office_change_words' => array(
				__( 'Top office and prominent people: changes', 'autonewshost' ),
				__( 'Resignation, dismissal, death and similar changes. One term per line; a trailing * matches any ending.', 'autonewshost' ),
			),
			'urgent_words'        => array(
				__( 'Urgent events in the region: words in a headline', 'autonewshost' ),
				__( 'Needs a place from the region list and one of these words. One term per line; a trailing * matches any ending.', 'autonewshost' ),
			),
		);
	}

	/**
	 * Cleans the list of the image stages: only known stages, the order of the form
	 * counts. The default image is no stage of the list; it stays at the end whatever
	 * the form sends.
	 *
	 * @param mixed $value Submitted value.
	 * @return array<string,bool> Stage => switched on, in the submitted order.
	 */
	public static function sanitize_stages( $value ): array {
		$value = is_array( $value ) ? $value : array();
		$clean = array();
		foreach ( $value as $stage => $on ) {
			if ( ! is_string( $stage ) || ! in_array( $stage, Images::stage_keys(), true ) ) {
				continue;
			}
			$clean[ $stage ] = ! empty( $on );
		}
		return $clean;
	}

	/**
	 * Cleans the breaking-news settings.
	 *
	 * @param mixed $value Submitted value.
	 * @return array<string,mixed>
	 */
	public static function sanitize_breaking( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$region = sanitize_textarea_field( (string) ( $value['region'] ?? '' ) );
		$texts  = array();
		foreach ( array_keys( self::breaking_texts() ) as $key ) {
			if ( array_key_exists( $key, $value ) ) {
				$texts[ $key ] = sanitize_textarea_field( (string) $value[ $key ] );
			}
		}
		$clean = Detector::settings(
			array(
				'enabled' => ! empty( $value['enabled'] ),
				'region'  => $region,
			) + $texts + array_map( 'intval', array_intersect_key( $value, self::breaking_numbers() ) )
		);
		unset( $clean['breaking_sources'] );
		return $clean;
	}

	/**
	 * Tab "Breaking news".
	 */
	private static function tab_breaking(): void {
		$s    = BreakingStage::settings();
		$name = BreakingStage::OPTION;
		echo '<p class="description">' . esc_html__( 'Breaking news is published at once as a post with the note "Check in progress", in the category "Breaking news" and in the banner. Its AI check comes first. The mark ends after the set number of hours, the post stays. Only events that began recently count. Mark breaking feeds on the source.', 'autonewshost' ) . '</p>';
		self::part_start( false );
		self::row_start( __( 'Detection', 'autonewshost' ) );
		echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[enabled]" value="1"' . checked( $s['enabled'], true, false ) . '> ' . esc_html__( 'on', 'autonewshost' ) . '</label>';
		self::row_end();
		self::row_start( __( 'Region', 'autonewshost' ), 'anh_nd_breaking_region' );
		echo '<textarea id="anh_nd_breaking_region" name="' . esc_attr( $name ) . '[region]" rows="8" cols="30">' . esc_textarea( $s['region'] ) . '</textarea>';
		self::row_end( __( 'Places, countries and institutions of your region, one per line; a trailing * matches any ending. Urgent events there (storms, power cuts, major emergencies …) become breaking news from the minimum number of outlets. Empty turns the rule off.', 'autonewshost' ) );
		self::row_start( __( 'Ticker', 'autonewshost' ) );
		echo '<input type="hidden" name="' . esc_attr( Banner::AUTO_OPTION ) . '" value="0"><label><input type="checkbox" name="' . esc_attr( Banner::AUTO_OPTION ) . '" value="1"' . checked( (string) get_option( Banner::AUTO_OPTION, '1' ), '1', false ) . '> ' . esc_html__( 'show as a scrolling line below the header of every page', 'autonewshost' ) . '</label>';
		self::row_end( __( 'Otherwise anywhere with the block "Breaking news" or the shortcode [factchecker_breaking]; add style="ticker" to show the scrolling line there.', 'autonewshost' ) );
		self::part_end( false );
		self::part_start( true );
		foreach ( self::breaking_numbers() as $key => $label ) {
			$min  = Detector::settings( array( $key => PHP_INT_MIN ) )[ $key ];
			$max  = Detector::settings( array( $key => PHP_INT_MAX ) )[ $key ];
			$unit = str_ends_with( $key, '_minutes' ) ? __( 'minutes', 'autonewshost' ) : ( str_ends_with( $key, '_hours' ) ? __( 'hours', 'autonewshost' ) : '' );
			$id   = 'anh_nd_breaking_' . $key;
			self::row_start( $label, $id );
			echo '<input type="number" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" min="' . (int) $min . '" max="' . (int) $max . '" value="' . (int) $s[ $key ] . '" data-default="' . (int) Detector::settings( array() )[ $key ] . '">';
			echo '' !== $unit ? ' <span class="fc-unit">' . esc_html( $unit ) . '</span>' : '';
			self::row_end();
		}
		$defaults = Detector::settings( array() );
		foreach ( self::breaking_texts() as $key => [ $label, $help ] ) {
			$id = 'anh_nd_breaking_' . $key;
			self::row_start( $label, $id );
			echo '<textarea class="large-text code" rows="6" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" data-default="' . esc_attr( (string) $defaults[ $key ] ) . '">' . esc_textarea( (string) $s[ $key ] ) . '</textarea>';
			self::row_end( $help );
		}
		self::part_end( true );
	}

	/**
	 * Prints the settings of the open tab: one form, all its sections, only the chosen one visible.
	 */
	public static function render(): void {
		list( $tab, $active ) = Backend::current();
		echo '<div class="fc-settings">';
		settings_errors();
		echo '<p class="fc-search"><label class="screen-reader-text" for="fc-settings-search">' . esc_html__( 'Search settings', 'autonewshost' ) . '</label><input type="search" id="fc-settings-search" class="regular-text" placeholder="' . esc_attr__( 'Search settings …', 'autonewshost' ) . '"></p>';
		echo '<form method="post" action="options.php" id="fc-settings-form">';
		settings_fields( self::GROUP . $tab );
		foreach ( self::tabs( $tab ) as $key => $label ) {
			echo '<section class="fc-panel" id="fc-panel-' . esc_attr( $key ) . '" data-tab="' . esc_attr( $key ) . '"' . ( $key === $active ? '' : ' hidden' ) . '><h2>' . esc_html( $label ) . '</h2>';
			self::{'tab_' . $key}();
			echo '</section>';
		}
		echo '<p class="fc-nomatch" hidden></p>';
		echo '<div class="fc-savebar">';
		submit_button( '', 'primary', 'submit', false );
		echo ' <span class="fc-dirty" hidden>' . esc_html__( 'You have unsaved changes.', 'autonewshost' ) . '</span></div>';
		echo '</form>';
		if ( Backend::RUN === $tab ) {
			// The button is in the section "Runs", inside the form above.
			echo '<form method="post" id="fc-run-now" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="anh_nd_run">';
			wp_nonce_field( 'anh_nd_run' );
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Prints the repair tools for existing posts.
	 */
	public static function render_repair(): void {
		echo '<div class="fc-settings">' . Repair::render() . Repair::forms() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
	}

	/**
	 * Prints the switch of the test mode, a form of its own.
	 */
	public static function render_test_mode(): void {
		echo '<div class="fc-settings"><form method="post" action="options.php">';
		settings_errors();
		settings_fields( self::group( Reset::MODE_OPTION ) );
		self::part_start( false );
		self::switch_row( Reset::MODE_OPTION, ...self::switches()[ Reset::MODE_OPTION ] );
		self::part_end( false );
		submit_button();
		echo '</form></div>';
	}
}
