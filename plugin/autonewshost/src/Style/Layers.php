<?php
/**
 * Reads the levels of a prompt from what is stored.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Style;

use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Show\Template;
use Autonewshost\Staff\Presenters;
use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

/**
 * Only reads, and hands over only what Prompt lists: no biographies, no names of people, no
 * access data. The caller adds the level of the episode.
 */
final class Layers {

	/**
	 * Levels of a newsroom, with a show and its studio, and a presenter. A show or presenter of
	 * another newsroom is left out. Without a newsroom, that of the show or presenter counts.
	 *
	 * @param int                      $newsroom_id Newsroom, 0 for none.
	 * @param int                      $show_id     Show, 0 for none.
	 * @param int                      $person_id   Presenter, 0 for none.
	 * @param array<string,mixed>|null $style       Station style instead of the active one.
	 * @return array<string,array<string,mixed>> For Prompt::compose() and Prompt::snapshot().
	 */
	public static function of( int $newsroom_id, int $show_id = 0, int $person_id = 0, ?array $style = null ): array {
		$show        = $show_id > 0 ? Template::get( $show_id ) : array();
		$person      = $person_id > 0 ? Newsrooms::member( $person_id ) : null;
		$newsroom_id = $newsroom_id > 0 ? $newsroom_id : (int) ( $show['newsroom_id'] ?? $person?->newsroom_id );
		$newsroom    = $newsroom_id > 0 ? Newsrooms::find( $newsroom_id ) : null;

		$layers = array( Prompt::STATION => Store::layer( $style ) );
		if ( ! $newsroom ) {
			return array_filter( $layers );
		}
		$layers[ Prompt::NEWSROOM ] = array( 'description' => $newsroom->description );
		if ( $show && (int) $show['newsroom_id'] === $newsroom->id ) {
			$texts                    = Styles::texts( $show );
			$layers[ Prompt::SHOW ]   = array( 'title' => $show['title'] ) + self::filled( $texts['scene'], $texts['figure'] );
			$layers[ Prompt::STUDIO ] = self::studio_layer( (int) $show['studio_id'] );
		}
		if ( $person && $person->newsroom_id === $newsroom->id && Roles::PRESENTER === $person->role ) {
			$layers[ Prompt::PERSON ] = array( 'appearance' => Presenters::appearance( $person->id ) ) + self::filled( '', Styles::texts( Presenters::style( $person->id ) )['figure'] );
		}
		return array_filter( $layers );
	}

	/**
	 * Levels of a studio alone, without a newsroom or show, because shows of several newsrooms
	 * can use it. If it is opened from a show, the visual style of its scene is added; there is
	 * nobody in the picture, so that of the person is not. Callers check that the show may be read.
	 *
	 * @param int $id      Studio, 0 for the standard studio.
	 * @param int $show_id Show, 0 for none.
	 * @return array<string,array<string,mixed>> For Prompt::compose() and Prompt::snapshot().
	 */
	public static function studio( int $id, int $show_id = 0 ): array {
		return array_filter(
			array(
				Prompt::STATION => Store::layer(),
				Prompt::SHOW    => $show_id > 0 ? self::filled( Styles::texts( Template::get( $show_id ) )['scene'], '' ) : array(),
				Prompt::STUDIO  => self::studio_layer( $id ),
			)
		);
	}

	/**
	 * Visual styles that are set. Without one there is no field, so that nothing differs from before.
	 *
	 * @param string $scene  Text for the scene.
	 * @param string $figure Text for the person.
	 * @return array<string,string>
	 */
	private static function filled( string $scene, string $figure ): array {
		return array_filter(
			array(
				'style_scene'  => $scene,
				'style_figure' => $figure,
			),
			static fn( string $text ): bool => '' !== $text
		);
	}

	/**
	 * Texts and colours of a studio.
	 *
	 * @param int $id Studio, 0 for the standard studio.
	 * @return array<string,string>
	 */
	private static function studio_layer( int $id ): array {
		$studio = Studios::get( $id );
		return array(
			'style_text'  => $studio['style_text'] ?? '',
			'environment' => $studio['environment'] ?? '',
			'colors'      => self::studio_colors( $id ),
		);
	}

	/**
	 * Colours of a studio. A studio always has some; as long as they are those of the standard
	 * studio nobody has chosen them, and they must not displace the colours of the station.
	 *
	 * @param int $id Studio, 0 for the standard studio.
	 */
	private static function studio_colors( int $id ): string {
		$studio   = Studios::get( $id );
		$standard = Studios::defaults();
		if ( ! $studio || ( $studio['background_color'] === $standard['background_color'] && $studio['accent_color'] === $standard['accent_color'] ) ) {
			return '';
		}
		return sprintf( 'background %1$s, accent %2$s', $studio['background_color'], $studio['accent_color'] );
	}
}
