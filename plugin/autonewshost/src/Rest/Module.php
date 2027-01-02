<?php
/**
 * REST interface of the workspace.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Anchor\WardrobeApi;
use Autonewshost\Partner\Api as PartnerApi;
use Autonewshost\Special\Api as SpecialApi;
use Autonewshost\Studio\LayoutRest;

defined( 'ABSPATH' ) || exit;

/**
 * One controller per area of the workspace; large areas have several.
 */
final class Module {

	/**
	 * Controllers in the order of the navigation.
	 */
	public const CONTROLLERS = array(
		Heute::class,
		Meldungen::class,
		MeldungenSchwerpunkte::class,
		Sendungen::class,
		SendungenPlanung::class,
		SendungenFolgen::class,
		Redaktion::class,
		RedaktionQuellen::class,
		Auswertung::class,
		Fal::class,
		Kanaele::class,
		Clips::class,
		Startbilder::class,
		Videos::class,
		TelegramTests::class,
		Studioablage::class,
		Einladungen::class,
		Stimme::class,
		Gegenrecherche::class,
		Meldungsclip::class,
		Newsletter::class,
		LayoutRest::class,
		Produktion::class,
		Schreiben::class,
		WardrobeApi::class,
		SpecialApi::class,
		PartnerApi::class,
	);

	/**
	 * Hooks the routes.
	 */
	public static function register(): void {
		foreach ( self::CONTROLLERS as $controller ) {
			add_action( 'rest_api_init', array( $controller, 'register_routes' ) );
		}
	}

	/**
	 * Every route with the right it needs.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}> Method, path, capability, callback.
	 */
	public static function routes(): array {
		return array_merge( ...array_map( static fn( string $controller ): array => $controller::routes(), self::CONTROLLERS ) );
	}
}
