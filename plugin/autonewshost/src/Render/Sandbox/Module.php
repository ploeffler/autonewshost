<?php
/**
 * Adds the sandbox renderers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Sandbox;

defined( 'ABSPATH' ) || exit;

/**
 * Loaded by the plugin if it exists. Drivers are off by default.
 */
final class Module {

	/**
	 * Hooks the renderers and the clean-up.
	 */
	public static function register(): void {
		add_filter( 'anh_sandbox_drivers', array( self::class, 'drivers' ) );
		add_action( 'admin_post_' . AnthropicPage::ACTION, array( AnthropicPage::class, 'handle' ) );
		add_action( 'admin_post_' . OpenAiPage::ACTION, array( OpenAiPage::class, 'handle' ) );
		add_action( 'admin_post_' . PrepForm::ACTION, array( PrepForm::class, 'handle' ) );
		add_filter( 'anh_renderers', array( self::class, 'renderers' ) );
		add_action( 'anh_episode_rendered', array( self::class, 'delivered' ) );
		add_action( 'anh_render_run', array( self::class, 'sweep' ), 10, 0 );
	}

	/**
	 * Filter `anh_sandbox_drivers`.
	 *
	 * @param mixed $drivers Drivers of other components.
	 * @return array<int,mixed>
	 */
	public static function drivers( $drivers ): array {
		$drivers   = is_array( $drivers ) ? $drivers : array();
		$drivers[] = new Anthropic();
		$drivers[] = new OpenAi();
		return $drivers;
	}

	/**
	 * Filter `anh_renderers`.
	 *
	 * @param mixed $renderers Renderers of other components.
	 * @return array<int,mixed>
	 */
	public static function renderers( $renderers ): array {
		$renderers = is_array( $renderers ) ? $renderers : array();
		foreach ( Drivers::all() as $driver ) {
			$renderers[] = new Renderer( $driver );
		}
		return $renderers;
	}

	/**
	 * Action `anh_episode_rendered`: the files at the provider are not needed any more.
	 *
	 * @param int $episode_id Episode.
	 */
	public static function delivered( $episode_id ): void {
		( new Sandbox() )->delivered( (int) $episode_id );
	}

	/**
	 * Action `anh_render_run`.
	 */
	public static function sweep(): void {
		( new Sandbox() )->sweep();
	}
}
