<?php
/**
 * Wires the assistant "Create anchor" into WordPress and the workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * An area without an entry in the navigation; the team page links to it. The REST routes
 * belong to the area "redaktion".
 */
final class Module {

	public const AREA = 'anchor';

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		add_filter( 'anh_redaktion_areas', array( self::class, 'add_area' ) );
		add_action( TestVideo::HOOK, array( TestVideo::class, 'run' ) );
		add_action( 'before_delete_post', array( Lora::class, 'on_delete' ) );
		// The wardrobe and its outfit assistant have routes of their own.
		add_action( 'rest_api_init', array( WardrobeApi::class, 'register_routes' ) );
		// After Render\Avatar\Looks has added the first picture.
		add_filter( 'anh_render_presenter', array( Outfits::class, 'presenter' ), 30, 3 );
		add_filter( 'anh_render_co_presenters', array( Outfits::class, 'co_presenters' ), 30, 3 );
	}

	/**
	 * Adds the area for those who manage staff.
	 *
	 * @param mixed $areas Areas by key.
	 * @return array<string,array{title:string,capability:string,nav:bool}>
	 */
	public static function add_area( $areas ): array {
		return (array) $areas + array(
			self::AREA => array(
				'title'      => __( 'Create anchor', 'autonewshost' ),
				'capability' => Capabilities::MANAGE_STAFF,
				'nav'        => false,
			),
		);
	}
}
