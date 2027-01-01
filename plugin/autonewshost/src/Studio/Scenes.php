<?php
/**
 * The scenes of a studio: what the workspace shows, and new pictures from fal.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\StudioActions;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Library;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Module as Newsdesk;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Show\Template;
use Autonewshost\Startbild\Shelf as Pictures;
use Autonewshost\Style\Layers;
use Autonewshost\Style\Prompt;
use Autonewshost\Style\Styles;

defined( 'ABSPATH' ) || exit;

/**
 * A new picture is one order for one scene, at a price the person has seen. It never gets into
 * the studio by itself: the person puts it there by saving the studio.
 */
final class Scenes {

	/**
	 * Template that is not a scene.
	 */
	public const BACKGROUND = 'background';

	/**
	 * Viewpoints to start with. They are written for a model, so they are not translated.
	 */
	public const VIEWPOINTS = array(
		'total'    => 'Wide shot of the whole empty studio from the front, slightly raised camera: desk, screens, floor and lighting rig are visible.',
		'desk'     => 'Medium shot of the news desk from the front at eye level. The desk is low in the picture, with a calm wall behind it, so that one presenter can be placed in front.',
		'screen'   => 'Medium shot of the news desk from a slight angle, with one large screen on the wall behind it. The screen shows a soft abstract glow only.',
		'pair'     => 'Medium shot of a wide news desk from the front at eye level, with room for two presenters side by side.',
		'talk'     => 'Conversation corner of the studio with two empty armchairs facing each other at a slight angle and a low table between them, at eye level.',
		'round'    => 'Discussion area of the studio with an empty round table and four empty chairs, seen from slightly above.',
		'close'    => 'Close view of the studio wall behind the desk, strongly out of focus, calm and even, as the background for the portrait of one speaker.',
		'breaking' => 'Medium shot of the news desk from the front at eye level, with stronger contrast and red accent light, urgent but orderly.',
	);

	/**
	 * The same viewpoints without a news desk, for the scenes that have one.
	 */
	public const DESKLESS = array(
		'total'    => 'Wide shot of the whole empty studio from the front, slightly raised camera: screens, free floor and lighting rig are visible.',
		'desk'     => 'Medium shot of the studio from the front at eye level, with free floor in the middle and a calm wall behind it, so that one presenter can stand in front.',
		'screen'   => 'Medium shot of the studio from a slight angle, with one large screen on the wall and free floor beside it. The screen shows a soft abstract glow only.',
		'pair'     => 'Medium shot of the studio from the front at eye level, with free floor for two presenters side by side.',
		'breaking' => 'Medium shot of the studio from the front at eye level, with free floor, stronger contrast and red accent light, urgent but orderly.',
	);

	private const NO_DESK          = 'There is no desk and no table in the picture, even if a text below or an attached picture has one.';
	private const TEMPLATE_NO_DESK = 'The attached picture shows the same studio. Keep its room, materials, colours and light and all furniture except desks and tables, which are left out; the viewpoint of the camera changes.';
	private const RESTYLE_NO_DESK  = 'The attached picture shows the same studio. Keep its room and materials and all furniture except desks and tables recognisable as far as the visual style of the scene given below allows, and show all of it in that style, even if the attached picture looks different. The viewpoint of the camera changes too.';

	private const TASK     = '%1\$s picture of %2\$s, used as the background of a broadcast. Nobody is in the picture: no people, no figures, no reflections of people. No readable text, letters, numbers, logos or watermarks anywhere; screens show soft abstract shapes only.';
	private const TEMPLATE = 'The attached picture shows the same studio. Keep its room, furniture, materials, colours and light; only the viewpoint of the camera changes.';

	/**
	 * The same with a visual style: the picture says what is shown, the style how.
	 */
	private const RESTYLE = 'The attached picture shows the same studio. Keep its room, furniture and materials recognisable as far as the visual style of the scene given below allows, and show all of it in that style, even if the attached picture looks different. The viewpoint of the camera changes too.';

	/**
	 * What the workspace shows of the scenes of a studio.
	 *
	 * @param Actor $actor   Who asks.
	 * @param int   $id      Existing studio.
	 * @param int   $show_id Show the studio is opened from, 0 for none.
	 * @return array<string,mixed>|\WP_Error `show` has the visual style that applies, null without a show. `make`, `library` and `shelf` are null if this person cannot change the studio or fal is not connected; of the last two there is one at most.
	 */
	public static function data( Actor $actor, int $id, int $show_id = 0 ) {
		$show = self::show( $actor, $id, $show_id );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$studio = Repository::get( $id );
		$kind   = Kind::sanitize( $studio['kind'] ?? '' );
		$names  = Kind::labels( $kind );
		$hints  = Kind::hints( $kind );
		$views  = Kind::viewpoints( $kind );
		$desk   = Kind::has_desk( $kind );
		$scenes = array();
		foreach ( $studio['scenes'] as $scene => $entry ) {
			$scenes[ $scene ] = $entry + array(
				'file'      => self::file( $entry['id'] ),
				'origin'    => self::origin( $entry['id'] ),
				'viewpoint' => $views[ $scene ] ?? '',
				'deskless'  => $desk ? ( self::DESKLESS[ $scene ] ?? '' ) : '',
				'label'     => $names[ $scene ] ?? $scene,
				'hint'      => $hints[ $scene ] ?? '',
				'shown'     => self::shown( $studio, $scene ),
				// Ready to copy into another service: no order, no cost.
				'copy'      => self::prompt( $studio, '' !== (string) $entry['prompt'] ? (string) $entry['prompt'] : ( $views[ $scene ] ?? '' ), false, $show, ! $desk )['text'],
			);
		}
		$edit  = null === StudioActions::deny( $actor, $id );
		$shelf = $edit ? StudioShelf::data( $id ) : null;
		return array(
			'id'          => $id,
			'title'       => $studio['title'],
			'kind'        => $kind,
			'kind_name'   => Kind::catalogue()[ $kind ],
			'kinds'       => Kind::catalogue(),
			'look'        => (object) ( $studio['look'] ?? array() ),
			'look_fields' => Kind::fields(),
			'look_pieces' => Kind::suggestions(),
			'appearance'  => Kind::appearance( (array) ( $studio['look'] ?? array() ) ),
			'zip_prompt'  => self::zip_prompt( $kind, $views ),
			'show'        => $show ? array(
				'id'         => $show_id,
				'title'      => $show['title'],
				'style'      => $show['style'],
				'style_name' => array_column( Styles::choices(), 'name', 'id' )[ $show['style'] ] ?? '',
				'style_text' => $show['style_text'],
			) : null,
			'environment' => $studio['environment'],
			'style_text'  => $studio['style_text'],
			'background'  => self::file( $studio['media']['background']['id'] ),
			'scenes'      => $scenes,
			'can'         => array( 'edit' => $edit ),
			'make'        => $edit && self::connected() ? array(
				'models' => array_map(
					static fn( string $model, array $about ): array => array(
						'id'       => $model,
						'label'    => $about['label'],
						'template' => '' !== $about['edit'],
					),
					array_keys( ImageMaker::MODELS ),
					ImageMaker::MODELS
				),
				'jobs'   => ImageMaker::of_context( 'studio', $id ),
			) : null,
			// On a click, or by itself.
			'library'     => $edit && ! $shelf && self::connected() ? FalEntries::data( self::connection(), $id ) : null,
			'shelf'       => $shelf,
			'kept'        => (object) ( $edit ? FalRows::kept( $studio ) : array() ),
			'link'        => Shelf::LINK,
		);
	}

	/**
	 * Uses a picture that is there already for a scene: a picture of this studio or, with the
	 * WordPress right `upload_files`, one of the media library. Source and rights stay required and
	 * are taken over from the picture where they are known.
	 *
	 * @param Actor               $actor Who acts.
	 * @param int                 $id    Existing studio.
	 * @param array<string,mixed> $input `scene`, `picker` (studio or mediathek), `id` (attachment),
	 *                                   `source` and `rights` (may be left out where the picture knows them).
	 * @return array<string,mixed>|\WP_Error Data of the scenes.
	 */
	public static function choose( Actor $actor, int $id, array $input ) {
		$denied = StudioActions::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		$scene = NewsroomGuard::text( $input['scene'] ?? '' );
		if ( ! in_array( $scene, Repository::SCENES, true ) ) {
			return NewsroomGuard::invalid( array( __( 'There is no such scene.', 'autonewshost' ) ) );
		}
		$studio = Repository::get( $id );
		$image  = Pictures::attachment( $actor, $id, 0, sanitize_key( NewsroomGuard::text( $input['picker'] ?? '' ) ), absint( $input['id'] ?? 0 ), 'landscape' );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		$known  = self::rights( $studio, $image );
		$source = trim( sanitize_text_field( NewsroomGuard::text( $input['source'] ?? '' ) ) );
		$rights = trim( sanitize_text_field( NewsroomGuard::text( $input['rights'] ?? '' ) ) );
		$source = '' === $source ? $known['source'] : $source;
		$rights = '' === $rights ? $known['rights'] : $rights;
		if ( '' === $source || '' === $rights ) {
			return NewsroomGuard::invalid( array( __( 'Enter the source and the rights of use.', 'autonewshost' ) ) );
		}
		$studio['scenes'][ $scene ] = array(
			'id'     => $image,
			'source' => $source,
			'rights' => $rights,
		) + $studio['scenes'][ $scene ];
		$saved                      = StudioActions::save( $actor, array( 'shows' => array_keys( Repository::shows_of( $id ) ) ) + $studio, $id );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		NewsroomGuard::log(
			$actor,
			'studio',
			$id,
			'scene_chosen',
			array(
				'scene' => $scene,
				'file'  => $image,
			)
		);
		return self::data( $actor, $id, absint( NewsroomGuard::text( $input['show'] ?? 0 ) ) );
	}

	/**
	 * Source and rights of a picture the studio uses in another slot, empty where it is not known.
	 *
	 * @param array<string,mixed> $studio Result of Repository::get().
	 * @param int                 $image  Attachment.
	 * @return array{source:string,rights:string}
	 */
	private static function rights( array $studio, int $image ): array {
		$entries = array( $studio['media']['background'] ?? array() );
		foreach ( Repository::SCENES as $scene ) {
			$entries[] = $studio['scenes'][ $scene ] ?? array();
		}
		foreach ( $entries as $entry ) {
			if ( (int) ( $entry['id'] ?? 0 ) === $image && ( '' !== (string) ( $entry['source'] ?? '' ) || '' !== (string) ( $entry['rights'] ?? '' ) ) ) {
				return array(
					'source' => (string) ( $entry['source'] ?? '' ),
					'rights' => (string) ( $entry['rights'] ?? '' ),
				);
			}
		}
		$taken = array();
		foreach ( array( 'source', 'rights' ) as $field ) {
			$taken[ $field ] = (string) get_post_meta( $image, \Autonewshost\Import\Store::META . '_' . $field, true );
		}
		if ( '' !== $taken['source'] || '' !== $taken['rights'] ) {
			return $taken;
		}
		$origin = get_post_meta( $image, Importer::META, true );
		if ( is_array( $origin ) && '' !== (string) ( $origin['kind'] ?? '' ) ) {
			/* translators: %s: where the picture comes from, such as fal. */
			$source = sprintf( __( 'Taken over from %s', 'autonewshost' ), (string) $origin['kind'] );
			return array(
				'source' => $source,
				'rights' => '',
			);
		}
		return array(
			'source' => '',
			'rights' => '',
		);
	}

	/**
	 * Price of a picture. Free, and nothing is ordered.
	 *
	 * @param Actor               $actor Who asks.
	 * @param int                 $id    Existing studio.
	 * @param array<string,mixed> $input scene, prompt (viewpoint), model, template (key of a scene, "background" or empty), show (whose visual style applies),
	 *                                   nodesk (version without a news desk, for the scenes in DESKLESS).
	 * @return array{usd:float|null,refusal:string}|\WP_Error
	 */
	public static function price( Actor $actor, int $id, array $input ) {
		$order = self::order_data( $actor, $id, $input );
		return is_wp_error( $order ) ? $order : ImageMaker::estimate( $order['request'] );
	}

	/**
	 * Orders one picture for one scene.
	 *
	 * @param Actor               $actor Who orders.
	 * @param int                 $id    Existing studio.
	 * @param array<string,mixed> $input As for price(), and id (UUID) and usd (the price that was shown).
	 * @return array<string,mixed>|\WP_Error Job as from ImageMaker::poll().
	 */
	public static function order( Actor $actor, int $id, array $input ) {
		$order = self::order_data( $actor, $id, $input );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$job = ImageMaker::submit(
			NewsroomGuard::text( $input['id'] ?? '' ),
			$order['request'],
			(float) NewsroomGuard::text( $input['usd'] ?? 0 ),
			$actor->user_id,
			array(
				'studio' => $id,
				'scene'  => $order['scene'],
				'title'  => 'Studio ' . $id . ' ' . $order['scene'],
			),
			$order['style']
		);
		if ( ! is_wp_error( $job ) ) {
			NewsroomGuard::log(
				$actor,
				'studio',
				$id,
				'scene_ordered',
				array(
					'scene' => $order['scene'],
					'job'   => $job['id'],
				)
			);
		}
		return $job;
	}

	/**
	 * State of an order of this studio.
	 *
	 * @param Actor  $actor Who asks.
	 * @param int    $id    Existing studio.
	 * @param string $job   Job id.
	 * @param bool   $again Fetch the picture of a failed order again, free of charge.
	 * @return array<string,mixed>|\WP_Error|null Null if this studio has no such order.
	 */
	public static function job( Actor $actor, int $id, string $job, bool $again = false ) {
		$denied = StudioActions::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		$found = ImageMaker::poll( $job );
		if ( ! $found || ( $found['context']['studio'] ?? 0 ) !== $id ) {
			return null;
		}
		return $again ? ImageMaker::store( $job ) : $found;
	}

	/**
	 * The show a studio is opened from. Its title and style may only be seen by those who may see
	 * the show, and it has to use this studio.
	 *
	 * @param Actor $actor   Who asks.
	 * @param int   $id      Studio.
	 * @param int   $show_id Show, 0 for none.
	 * @return array<string,mixed>|\WP_Error Empty for none.
	 */
	private static function show( Actor $actor, int $id, int $show_id ) {
		if ( ! $show_id ) {
			return array();
		}
		$show = Template::get( $show_id );
		if ( ! $show ) {
			return NewsroomGuard::invalid( array( __( 'This show does not exist.', 'autonewshost' ) ) );
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::VIEW, (int) $show['newsroom_id'] );
		if ( $denied ) {
			return $denied;
		}
		return $id === (int) $show['studio_id'] ? $show : NewsroomGuard::invalid( array( __( 'This show uses another studio. Open the scenes from its present one.', 'autonewshost' ) ) );
	}

	/**
	 * Checks an order and builds its prompt from the station, the show, the studio and the viewpoint.
	 *
	 * @param Actor               $actor Who asks.
	 * @param int                 $id    Studio.
	 * @param array<string,mixed> $input Input of price().
	 * @return array{scene:string,request:array<string,mixed>,style:array<string,mixed>}|\WP_Error
	 */
	private static function order_data( Actor $actor, int $id, array $input ) {
		$denied = StudioActions::deny( $actor, $id );
		if ( $denied ) {
			return $denied;
		}
		$show = self::show( $actor, $id, absint( NewsroomGuard::text( $input['show'] ?? 0 ) ) );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$scene = NewsroomGuard::text( $input['scene'] ?? '' );
		if ( ! in_array( $scene, Repository::SCENES, true ) ) {
			return NewsroomGuard::invalid( array( __( 'There is no such scene.', 'autonewshost' ) ) );
		}
		if ( ! self::connected() ) {
			return NewsroomGuard::invalid( array( __( 'There is no fal connection with a key that is switched on.', 'autonewshost' ) ) );
		}
		$studio   = Repository::get( $id );
		$template = NewsroomGuard::text( $input['template'] ?? '' );
		$picture  = 0;
		if ( '' !== $template ) {
			$picture = (int) ( self::BACKGROUND === $template ? $studio['media']['background']['id'] : ( $studio['scenes'][ $template ]['id'] ?? 0 ) );
			if ( ! $picture ) {
				return NewsroomGuard::invalid( array( __( 'The studio has no such picture to use as a template.', 'autonewshost' ) ) );
			}
		}
		$viewpoint = trim( sanitize_textarea_field( NewsroomGuard::text( $input['prompt'] ?? '' ) ) );
		$kind      = Kind::sanitize( $studio['kind'] ?? '' );
		$usual     = Kind::viewpoints( $kind )[ $scene ] ?? '';
		// Without a desk in the studio there is none in the picture, whatever the scene is called.
		$nodesk = ! Kind::has_desk( $kind );
		if ( ! $nodesk ) {
			$nodesk = isset( self::DESKLESS[ $scene ] ) && filter_var( $input['nodesk'] ?? false, FILTER_VALIDATE_BOOLEAN );
			$usual  = $nodesk ? ( self::DESKLESS[ $scene ] ?? $usual ) : $usual;
		}
		$style = self::prompt( $studio, '' === $viewpoint ? $usual : $viewpoint, $picture > 0, $show, $nodesk );
		if ( mb_strlen( $style['text'] ) > ImageMaker::MAX_PROMPT ) {
			/* translators: 1: number of characters, 2: highest number of characters. */
			return NewsroomGuard::invalid( array( sprintf( __( 'Station style, studio texts and viewpoint are too long together: %1$d of at most %2$d characters. Shorten one of them.', 'autonewshost' ), mb_strlen( $style['text'] ), ImageMaker::MAX_PROMPT ) ) );
		}
		return array(
			'scene'   => $scene,
			'request' => array(
				'prompt'    => $style['text'],
				'model'     => NewsroomGuard::text( $input['model'] ?? '' ),
				'format'    => 'landscape',
				'templates' => $picture ? array( $picture ) : array(),
			),
			'style'   => $style,
		);
	}

	/**
	 * The whole prompt with its parts.
	 *
	 * @param int                 $id        Studio.
	 * @param string              $viewpoint What the camera sees.
	 * @param bool                $template  Whether a picture is sent along.
	 * @param array<string,mixed> $show      Show whose visual style applies, empty for none.
	 * @param bool                $nodesk    Whether desk and table are left out.
	 * @return array<string,mixed> As from Prompt::snapshot().
	 */
	private static function prompt( array $studio, string $viewpoint, bool $template, array $show, bool $nodesk ): array {
		$layers = Layers::studio( (int) ( $studio['id'] ?? 0 ), (int) ( $show['id'] ?? 0 ) );
		// What was clicked together in the assistant belongs in front of the written environment.
		$look = Kind::appearance( (array) ( $studio['look'] ?? array() ) );
		if ( '' !== $look ) {
			$layers[ Prompt::STUDIO ]['environment'] = trim( $look . ' ' . (string) ( $layers[ Prompt::STUDIO ]['environment'] ?? '' ) );
		}
		$style = Prompt::snapshot( $layers + array( Prompt::EPISODE => array( 'framing' => $viewpoint ) ) );
		// Only the scene counts: a style with another word for the person would describe somebody.
		$word = Styles::all()[ $show['style'] ?? '' ]['scene']['word'] ?? Styles::word( $show );
		$task = sprintf( self::TASK, ucfirst( $word ), Kind::setting( Kind::sanitize( $studio['kind'] ?? '' ) ) );
		if ( $template ) {
			$keep  = $nodesk ? array( self::TEMPLATE_NO_DESK, self::RESTYLE_NO_DESK ) : array( self::TEMPLATE, self::RESTYLE );
			$task .= ' ' . $keep[ isset( $layers[ Prompt::SHOW ] ) ? 1 : 0 ];
		}
		if ( $nodesk ) {
			$task .= ' ' . self::NO_DESK;
		}
		array_unshift(
			$style['parts'],
			array(
				'level'    => Prompt::PLUGIN,
				'field'    => 'task',
				'text'     => $task,
				'line'     => $task,
				'replaces' => array(),
			)
		);
		$style['text'] = implode( "\n", array_column( $style['parts'], 'line' ) );
		return $style;
	}

	/**
	 * What an episode shows in a scene, by the rule of the renderer: its own picture, else the desk,
	 * else the background, else the background colour.
	 *
	 * @param array<string,mixed> $studio Result of Repository::get().
	 * @param string              $scene  Scene.
	 * @return string "own", "desk", "background" or "colour".
	 */
	private static function shown( array $studio, string $scene ): string {
		if ( (int) ( $studio['scenes'][ $scene ]['id'] ?? 0 ) > 0 ) {
			return 'own';
		}
		if ( (int) ( $studio['scenes'][ Repository::FALLBACK_SCENE ]['id'] ?? 0 ) > 0 ) {
			return 'desk';
		}
		return (int) ( $studio['media']['background']['id'] ?? 0 ) > 0 ? 'background' : 'colour';
	}

	/**
	 * One text that asks another service for all pictures of the studio under the names an import
	 * knows. Nothing is ordered here.
	 *
	 * @param string                $kind  Kind.
	 * @param array<string,string>  $views Viewpoints by scene.
	 */
	public static function zip_prompt( string $kind, array $views ): string {
		$lines = array();
		foreach ( Repository::SCENES as $scene ) {
			$lines[] = $scene . '.png: ' . (string) ( $views[ $scene ] ?? '' );
		}
		return 'Make ' . count( $lines ) . ' pictures of ' . Kind::setting( $kind ) . ', all in 16:9 and at least 1664 x 936 pixels. '
			. 'Keep the room, the furniture, the materials, the colours and the light the same in every picture; only the camera position changes. '
			. 'Nobody is in the pictures: no people, no figures, no readable text, letters, numbers, logos or watermarks. Screens show soft abstract shapes only. '
			. "Give the files exactly these names, then pack them into one ZIP file without folders:\n" . implode( "\n", $lines );
	}

	/**
	 * Whether pictures can be ordered; the fal connection belongs to the newsdesk.
	 */
	private static function connected(): bool {
		return null !== self::connection();
	}

	/**
	 * The fal connection, if the newsdesk runs.
	 */
	public static function connection(): ?Connection {
		return Newsdesk::running() ? Library::connection() : null;
	}

	/**
	 * A picture with a smaller copy for the workspace.
	 *
	 * @param int $id Attachment, 0 for none.
	 * @return array{id:int,name:string,url:string,preview:string}
	 */
	private static function file( int $id ): array {
		return Files::describe( $id ) + array( 'preview' => $id ? (string) wp_get_attachment_image_url( $id, 'large' ) : '' );
	}

	/**
	 * How a picture was made, read from the picture itself.
	 *
	 * @param int $id Attachment, 0 for none.
	 * @return array{model:string,prompt:string,at:int}|null Null if it was not made here.
	 */
	private static function origin( int $id ): ?array {
		$origin = $id ? get_post_meta( $id, Importer::META, true ) : null;
		if ( ! is_array( $origin ) || 'generated' !== ( $origin['kind'] ?? '' ) ) {
			return null;
		}
		return array(
			'model'  => (string) ( $origin['model'] ?? '' ),
			'prompt' => (string) ( $origin['prompt'] ?? '' ),
			'at'     => (int) ( $origin['at'] ?? 0 ),
		);
	}
}
