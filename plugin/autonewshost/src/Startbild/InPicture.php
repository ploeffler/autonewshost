<?php
/**
 * Whether the moderation stands in front of the studio or in the scene.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Startbild;

use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Avatar\Config;
use Autonewshost\Render\Avatar\Module;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Render\OpenHands\Renderer as OpenHands;

defined( 'ABSPATH' ) || exit;

/**
 * "In the scene" is the switch of the start pictures in 16:9 and nothing else, so that both
 * places show the same. Only the avatar service puts a person into the scene; OpenHands and this
 * server show her or him as before. Nothing here orders or stores anything.
 */
final class InPicture {

	/**
	 * The figure stands in front of the studio.
	 */
	public const EMBEDDED = 'embedded';

	/**
	 * The person sits or stands in the studio: start pictures in 16:9.
	 */
	public const SCENE = 'scene';

	public const CHOICES = array( self::EMBEDDED, self::SCENE );

	/**
	 * What a way shows of the moderation.
	 */
	public const PORTRAIT = 'portrait';
	public const NOBODY   = 'nobody';

	/**
	 * What the show has chosen.
	 *
	 * @param int $show Show.
	 */
	public static function of( int $show ): string {
		return Settings::uses( $show, Settings::LANDSCAPE ) ? self::SCENE : self::EMBEDDED;
	}

	/**
	 * Whether the avatar service can put the moderation into the scene: it is set up and this
	 * server can put its videos together. The same check as the one that registers its renderer.
	 */
	public static function possible(): bool {
		return Module::ready();
	}

	/**
	 * What the avatar service still lacks, empty if nothing.
	 */
	public static function missing(): string {
		if ( '' !== Config::missing() ) {
			return Config::missing();
		}
		if ( ! self::possible() ) {
			return 'This server cannot put videos together: ffmpeg with drawtext, libx264 and aac is missing.';
		}
		return '';
	}

	/**
	 * What each way makes of the moderation, with the reason of one that cannot work.
	 *
	 * @param array<string,mixed> $show Result of Show\Template::get().
	 * @return array<int,array{id:string,ok:bool,reason:string,shows:string}> `shows`: SCENE,
	 *         PORTRAIT (the portrait fills the picture, without studio), EMBEDDED or NOBODY.
	 *         Empty where the avatar service is not set up, see possible() and missing().
	 */
	public static function ways( array $show ): array {
		$scene = self::of( (int) $show['id'] ) === self::SCENE;
		$ways  = array();
		// Only the ways this server has set up; the avatar service joins once it is set up.
		foreach ( Renderers::all( $show ) as $id => $renderer ) {
			$shows = self::shows( (string) $id, $scene );
			if ( '' === $shows ) {
				continue;
			}
			$available = $renderer->available();
			$ways[]    = array(
				'id'     => (string) $id,
				'ok'     => $available->ok,
				'reason' => $available->reason,
				'shows'  => $shows,
			);
		}
		return $ways;
	}

	/**
	 * What one renderer shows of the moderation, empty for one this page knows nothing about.
	 *
	 * @param string $id    Id of the renderer.
	 * @param bool   $scene Whether the show has start pictures in 16:9.
	 */
	private static function shows( string $id, bool $scene ): string {
		return match ( $id ) {
			AvatarRenderer::ID => $scene ? self::SCENE : self::PORTRAIT,
			OpenHands::ID      => self::EMBEDDED,
			LocalRenderer::ID  => self::NOBODY,
			default            => '',
		};
	}
}
