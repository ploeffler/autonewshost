<?php
/**
 * Wires the start pictures into WordPress.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Fal\Shelf\Shows;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * An area without an entry in the navigation; the page of a show links to it.
 */
final class Module {

	public const AREA = 'startbilder';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		add_action( 'anh_episode_rendered', array( Production::class, 'finish' ) );
		add_action( 'anh_episode_unapproved', array( Production::class, 'discarded' ) );
		Shows::register();
	}

	/**
	 * Adds the area for those who manage shows.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		return (array) $areas + array(
			self::AREA => array(
				'title'      => __( 'Start pictures', 'autonewshost' ),
				'capability' => Capabilities::MANAGE_SHOWS,
				'nav'        => false,
			),
		);
	}
}
