<?php
/**
 * The capability list of Autonewshost.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * The only place that names capabilities. Other components use these constants
 * and add no capabilities of their own.
 */
final class Capabilities {

	public const VIEW                = 'anh_view';
	public const MANAGE_SETTINGS     = 'anh_manage_settings';
	public const MANAGE_NEWSROOMS    = 'anh_manage_newsrooms';
	public const MANAGE_STAFF        = 'anh_manage_staff';
	public const MANAGE_SHOWS        = 'anh_manage_shows';
	public const EDIT_SCRIPTS        = 'anh_edit_scripts';
	public const REVIEW_SCRIPTS      = 'anh_review_scripts';
	public const APPROVE_EPISODES    = 'anh_approve_episodes';
	public const PUBLISH_EPISODES    = 'anh_publish_episodes';
	public const DELETE_EPISODES     = 'anh_delete_episodes';
	public const MANAGE_SCHEDULE     = 'anh_manage_schedule';
	public const TRIGGER_BREAKING    = 'anh_trigger_breaking';
	public const RUN_JOBS            = 'anh_run_jobs';
	public const VIEW_COSTS          = 'anh_view_costs';
	public const MANAGE_DISTRIBUTION = 'anh_manage_distribution';
	public const VIEW_LOG            = 'anh_view_log';
	public const MANAGE_STUDIO       = 'anh_manage_studio';
	public const MANAGE_MEDIA        = 'anh_manage_media';
	public const COUNTER_RESEARCH    = 'anh_counter_research';
	public const MANAGE_NEWSLETTER   = 'anh_manage_newsletter';

	/**
	 * Meta capability, checked with a newsroom id:
	 * current_user_can( Capabilities::EDIT_NEWSROOM, $newsroom_id ).
	 */
	public const EDIT_NEWSROOM = 'anh_edit_newsroom';

	/**
	 * All capabilities that roles can hold (the meta capability is not one of them).
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array(
			self::VIEW,
			self::MANAGE_SETTINGS,
			self::MANAGE_NEWSROOMS,
			self::MANAGE_STAFF,
			self::MANAGE_SHOWS,
			self::EDIT_SCRIPTS,
			self::REVIEW_SCRIPTS,
			self::APPROVE_EPISODES,
			self::PUBLISH_EPISODES,
			self::DELETE_EPISODES,
			self::MANAGE_SCHEDULE,
			self::TRIGGER_BREAKING,
			self::RUN_JOBS,
			self::VIEW_COSTS,
			self::MANAGE_DISTRIBUTION,
			self::VIEW_LOG,
			self::MANAGE_STUDIO,
			self::MANAGE_MEDIA,
			self::COUNTER_RESEARCH,
			self::MANAGE_NEWSLETTER,
		);
	}
}
