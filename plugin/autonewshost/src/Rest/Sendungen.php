<?php
/**
 * REST routes for the area "Sendungen": shows and their settings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\CostsActions;
use Autonewshost\Admin\EpisodeActions;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Admin\PreviewActions;
use Autonewshost\Admin\ScheduleActions;
use Autonewshost\Admin\ShowActions;
use Autonewshost\Admin\StaffActions;
use Autonewshost\Admin\StudioActions;
use Autonewshost\Ai\Writing as WritingModel;
use Autonewshost\Clip\Way as ClipWay;
use Autonewshost\Approval\Policy;
use Autonewshost\Approval\Videos as OwnVideos;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Publish\Feed\Rss;
use Autonewshost\Publish\Telegram\Actions as TelegramActions;
use Autonewshost\Publish\Telegram\Config as Telegram;
use Autonewshost\Render\Avatar\Voiceover;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Render\Avatar\AvatarRenderer;
use Autonewshost\Render\Core\Ways;
use Autonewshost\Render\Local\LocalRenderer;
use Autonewshost\Render\OpenHands\Renderer as OpenHandsRenderer;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Roles\Matrix;
use Autonewshost\Schedule\Plan;
use Autonewshost\Schedule\Schedules;
use Autonewshost\Show\Breaking;
use Autonewshost\Show\Focus;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Readiness;
use Autonewshost\Show\Template;
use Autonewshost\Show\Videos as ShowVideos;
use Autonewshost\Special\Link;
use Autonewshost\Special\Logics;
use Autonewshost\Special\Repository;
use Autonewshost\Staff\Presenters;
use Autonewshost\Staff\Rotation;
use Autonewshost\Startbild\Actions as StartActions;
use Autonewshost\Startbild\Settings as StartSettings;
use Autonewshost\Studio\Station;
use Autonewshost\Style\Styles;
use Autonewshost\Usage\Budget;
use Autonewshost\Writing\Service as Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Checks and changes are in the *Actions classes of Admin, which the pages use as well.
 */
final class Sendungen extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$show = '/sendungen/(?P<id>\d+)';
		return array(
			array( 'GET', '/sendungen', Capabilities::VIEW, 'index' ),
			array( 'GET', '/sendungen/formate', Capabilities::VIEW, 'formats' ),
			array( 'GET', '/sendungen/schwerpunkte', Capabilities::VIEW, 'topics' ),
			array( 'GET', '/sendungen/stile', Capabilities::VIEW, 'styles' ),
			array( 'GET', $show, Capabilities::VIEW, 'show' ),
			array( 'POST', '/sendungen', Capabilities::MANAGE_SHOWS, 'create' ),
			array( 'POST', $show, Capabilities::MANAGE_SHOWS, 'update' ),
			array( 'POST', $show . '/status', Capabilities::MANAGE_SHOWS, 'status' ),
			array( 'POST', $show . '/moderation', Capabilities::MANAGE_SHOWS, 'presenters' ),
			array( 'POST', $show . '/moderation-im-bild', Capabilities::MANAGE_SHOWS, 'in_picture' ),
			array( 'POST', $show . '/eilmeldung', Capabilities::MANAGE_SHOWS, 'breaking' ),
			array( 'POST', $show . '/videos', Capabilities::MANAGE_SHOWS, 'videos' ),
			array( 'POST', $show . '/freigaberegeln', Capabilities::MANAGE_SHOWS, 'release_rules' ),
			array( 'POST', $show . '/grenzen', Capabilities::VIEW_COSTS, 'limits' ),
			array( 'POST', $show . '/zeitplan', Capabilities::MANAGE_SCHEDULE, 'schedule' ),
			array( 'POST', $show . '/studio', Capabilities::MANAGE_STUDIO, 'studio' ),
			array( 'POST', $show . '/telegram', Capabilities::MANAGE_DISTRIBUTION, 'telegram' ),
			array( 'POST', $show . '/folge', Capabilities::RUN_JOBS, 'produce' ),
			array( 'GET', $show . '/schreiben', Capabilities::VIEW, 'writing' ),
			array( 'POST', $show . '/schreiben', Capabilities::MANAGE_SHOWS, 'writing_save' ),
			array( 'GET', $show . '/wege', Capabilities::VIEW, 'ways' ),
			array( 'POST', $show . '/wege', Capabilities::MANAGE_SHOWS, 'ways_save' ),
		);
	}

	/**
	 * List of shows. Filters: newsroom, active, search.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function index( Actor $actor, \WP_REST_Request $request ) {
		$newsroom = (int) self::filter( $request, 'newsroom' );
		if ( $newsroom && ! isset( self::newsrooms( $actor )[ $newsroom ] ) ) {
			return self::forbidden();
		}
		$active = self::filter( $request, 'active' );
		$search = self::filter( $request, 'search' );
		$shows  = array_filter(
			self::shows( $actor ),
			static fn( array $show ): bool => ( ! $newsroom || (int) $show['newsroom_id'] === $newsroom )
				&& ( '' === $active || rest_sanitize_boolean( $active ) === $show['active'] )
				&& ( '' === $search || false !== mb_stripos( $show['title'], $search ) )
		);
		return self::slice( $request, $shows, static fn( array $show ): array => self::data( $actor, $show ) );
	}

	/**
	 * Formats a show can have, with the lengths and numbers of presenters they allow. `focus`:
	 * the show needs a focus topic; `focus_optional`: it can have one; `positions`: how many
	 * positions media have to take on a claim; `roles`: the blocks a story is told in;
	 * `commentary`: whether the show can switch on a commentary section; `source` and `section`:
	 * where the material comes from and which block a script has for it; `hidden`: the fields of a
	 * show this format does not need, such as the minimum rating of a show type without news.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function formats(): array {
		return array_map(
			static fn( array $format ): array => array(
				'id'             => $format['id'],
				'label'          => Formats::label( $format ),
				'duration'       => $format['duration'],
				'max_items'      => $format['max_items'],
				'presenters'     => Formats::presenters( $format ),
				'focus'          => Formats::has_focus( $format, '' ),
				'focus_optional' => 'optional' === ( $format['focus'] ?? false ),
				'positions'      => (int) ( $format['positions'] ?? 0 ),
				'roles'          => Formats::roles( $format ),
				'commentary'     => null !== Formats::commentary( $format ),
				'source'         => Formats::source( $format ),
				'section'        => Formats::section( $format ),
				'hidden'         => Formats::hidden( $format ),
			),
			array_values( Formats::load() )
		);
	}

	/**
	 * Where messages go if the show has no chat of its own.
	 *
	 * @param int $newsroom Newsroom of the show.
	 * @return string newsroom, general (the chat for all) or empty if there is none.
	 */
	private static function default_chat( int $newsroom ): string {
		if ( '' !== (string) ( Telegram::all()['newsroom_chats'][ $newsroom ] ?? '' ) ) {
			return 'newsroom';
		}
		// The chat for all only belongs to the bot for all.
		$shared = null === Telegram::connection( $newsroom )?->newsrooms;
		return '' === Telegram::chat( 0, $newsroom, $shared ) ? '' : 'general';
	}

	/**
	 * Focus topics a show can be about.
	 *
	 * @return array<int,array{slug:string,name:string}>
	 */
	public static function topics(): array {
		$list = array();
		foreach ( Focus::all() as $slug => $name ) {
			$list[] = array(
				'slug' => (string) $slug,
				'name' => $name,
			);
		}
		return $list;
	}

	/**
	 * Visual styles a show can have, besides none and an own one.
	 *
	 * @return array<int,array{id:string,name:string,image:string,alt:string,note:string}>
	 */
	public static function styles(): array {
		return Styles::choices();
	}

	/**
	 * One show.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ) );
		return is_wp_error( $show ) ? $show : self::full( $actor, $show );
	}

	/**
	 * Who writes the text of the next episode and who makes its video, so that nobody is
	 * surprised. `settings` is the address of the switches, for administrators only.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $show  Show.
	 * @return array{texts:string[],video:string,settings:string}
	 */
	private static function makes( Actor $actor, array $show ): array {
		$video = '';
		foreach ( Renderers::all( $show ) as $id => $renderer ) {
			if ( $renderer->available()->ok ) {
				$video = (string) $id;
				break;
			}
		}
		return array(
			'texts'    => Writing::state( (int) $show['newsroom_id'] )['services'],
			'video'    => $video,
			'settings' => Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, null ) ? Backend::url( Backend::CONNECTIONS ) : '',
		);
	}

	/**
	 * Data of one show.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $show  Template plus `active`.
	 * @return array<string,mixed>
	 */
	private static function data( Actor $actor, array $show ): array {
		$id       = (int) $show['id'];
		$newsroom = (int) $show['newsroom_id'];
		$rules    = Policy::show( $id );
		$costs    = Matrix::allowed( $actor, Capabilities::VIEW_COSTS, $newsroom );
		// The stored field holds the id of the editor only; the page needs the editor and its choices.
		$editor = self::special_editor( $actor, $show );
		unset( $show['special_editor'] );
		return $show + array(
			'presenters'     => Presenters::of_show( $id ),
			'special_editor' => $editor,
			'station_name'   => Station::name( $show ),
			// Who speaks the announcement, empty if the style has no voice the service offers.
			'station_voice'  => Voiceover::station_voice_name(),
			'release'        => $rules,
			'level'          => Policy::level( $show, false ),
			'next'           => $show['active'] ? self::next( (int) $show['schedule_id'] ) : 0,
			'limits'         => $costs ? array(
				'max_cost_usd'      => (float) $rules['max_cost_usd'],
				'max_month_usd'     => Budget::monthly( $id ),
				'spent_day_micro'   => Budget::spent( $id, Budget::day_start() ),
				'spent_month_micro' => Budget::spent( $id, Budget::month_start() ),
				'reached'           => ! Budget::check( $id )->ok,
			) : null,
			'telegram'       => Matrix::allowed( $actor, Capabilities::MANAGE_DISTRIBUTION, $newsroom ) ? array(
				'chat'    => (string) ( Telegram::all()['show_chats'][ $id ] ?? '' ),
				'default' => self::default_chat( $newsroom ),
			) : null,
			'feeds'          => Rss::show( $id ) ? array(
				'podcast' => Rss::url( $id, Rss::PODCAST ),
				'video'   => Rss::url( $id, Rss::VIDEO ),
			) : null,
			'can'            => array(
				'release' => PreviewActions::may_release( $actor, Capabilities::MANAGE_SHOWS, $newsroom ),
				'limit'   => CostsActions::may_limit( $actor, $newsroom ),
			) + self::can(
				$actor,
				$newsroom,
				array(
					'edit'     => Capabilities::MANAGE_SHOWS,
					'schedule' => Capabilities::MANAGE_SCHEDULE,
					'studio'   => Capabilities::MANAGE_STUDIO,
					'produce'  => Capabilities::RUN_JOBS,
				)
			),
		);
	}

	/**
	 * The specialist editor of a show of a type without news: the one it names, the editors of
	 * the newsroom that bring the material of that type, and whether the person may change it.
	 * Null for a show that tells stories of the newsdesk.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $show  Show.
	 * @return array<string,mixed>|null
	 */
	private static function special_editor( Actor $actor, array $show ): ?array {
		$logic = Link::logic( $show );
		if ( '' === $logic ) {
			return null;
		}
		$choices = array();
		foreach ( Repository::all( (int) $show['newsroom_id'], true ) as $editor ) {
			if ( $editor['logic'] === $logic ) {
				$choices[] = array(
					'id'   => (int) $editor['id'],
					'name' => (string) $editor['name'],
				);
			}
		}
		return array(
			'logic'   => $logic,
			'label'   => Logics::label( $logic ),
			'id'      => (int) ( $show[ Template::FIELD_EDITOR ] ?? 0 ),
			'choices' => $choices,
			'can'     => Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, (int) $show['newsroom_id'] ),
		);
	}

	/**
	 * Next time of a schedule within a week, 0 for none.
	 *
	 * @param int $schedule Schedule id.
	 */
	public static function next( int $schedule ): int {
		$plan = Schedules::get( $schedule );
		return $plan ? (int) ( Plan::slots( $plan, wp_timezone(), time() + 1, time() + WEEK_IN_SECONDS )[0] ?? 0 ) : 0;
	}

	/**
	 * Creates a show: fields of Template::defaults() without studio and schedule. What is left
	 * out is as the format has it. `startbilder`: switch start pictures on.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create( Actor $actor, \WP_REST_Request $request ) {
		$input    = self::input( $request );
		$defaults = Template::defaults_for( sanitize_key( NewsroomGuard::text( $input['format'] ?? '' ) ) );
		$id       = ShowActions::save( $actor, self::form( $input, $defaults ) );
		if ( ! is_wp_error( $id ) && ! empty( self::switches( $input, array( 'startbilder' ) )['startbilder'] ) ) {
			StartSettings::save( (int) $id, array( 'on' => true ) );
		}
		return self::done( $actor, $id );
	}

	/**
	 * Changes a show; fields that are left out stay.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function update( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		return is_wp_error( $show ) ? $show : self::done( $actor, ShowActions::save( $actor, self::form( self::input( $request ), $show ), (int) $show['id'] ) );
	}

	/**
	 * The complete form ShowActions::save() expects.
	 *
	 * @param array<string,mixed> $input Fields sent.
	 * @param array<string,mixed> $show  Fields as stored.
	 * @return array<string,mixed>
	 */
	private static function form( array $input, array $show ): array {
		$form = self::switches( $input, array( 'include_contradictory', 'include_unverifiable', 'announcement', 'commentary_section' ) ) + $show;
		if ( is_array( $form['sections'] ) ) {
			// The form has one line "section:weight" per section.
			$form['sections'] = array_map(
				static fn( $row ) => is_array( $row ) ? ( $row['section'] ?? '' ) . ':' . ( $row['weight'] ?? 1 ) : $row,
				array_filter( $form['sections'], static fn( $row ): bool => ! is_array( $row ) || ! array_filter( $row, 'is_array' ) )
			);
		}
		return $form;
	}

	/**
	 * Activates or deactivates a show: `active`.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function status( Actor $actor, \WP_REST_Request $request ) {
		$show   = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		$active = is_wp_error( $show ) ? $show : self::active( $request );
		return is_wp_error( $active ) ? $active : self::done( $actor, ShowActions::set_active( $actor, (int) $show['id'], $active ) );
	}

	/**
	 * Presenters of a show: `presenters` (staff ids, empty for all), `mode` and `count`
	 * (how many speak in one episode).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function presenters( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$stored = Presenters::of_show( (int) $show['id'] );
		$input  = self::input( $request ) + array(
			'presenters' => $stored['ids'],
			'mode'       => $stored['mode'],
		);
		return self::done( $actor, StaffActions::save_show( $actor, (int) $show['id'], $input ) );
	}

	/**
	 * Where the moderation stands in the picture: `picture` (embedded or scene), see
	 * Startbild\InPicture. Nothing is ordered.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function in_picture( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		return is_wp_error( $show ) ? $show : self::done( $actor, StartActions::in_picture( $actor, $show, self::input( $request ) ) );
	}

	/**
	 * Breaking news: `on` (whether the show stays ready), `minutes` until the text is published,
	 * `person` and `deputy` (staff ids, 0 for none). What is left out stays.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function breaking( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		if ( ! Breaking::is_kind( $show ) ) {
			return NewsroomGuard::invalid( array( __( 'Only shows with a format for breaking news can stay ready.', 'autonewshost' ) ) );
		}
		$id      = (int) $show['id'];
		$people  = Readiness::people( $show );
		$input   = self::switches( self::input( $request ), array( 'on' ) ) + Breaking::get( $id ) + array(
			'person' => $people[0] ?? 0,
			'deputy' => $people[1] ?? 0,
		);
		$minutes = NewsroomGuard::text( $input['minutes'] );
		if ( ! ctype_digit( $minutes ) || (int) $minutes < 1 || (int) $minutes > Breaking::LONGEST ) {
			/* translators: %d: highest number of minutes. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The deadline is a number of minutes from 1 to %d.', 'autonewshost' ), Breaking::LONGEST ) ) );
		}
		$chosen = array_map( static fn( string $key ): int => absint( NewsroomGuard::text( $input[ $key ] ) ), array( 'person', 'deputy' ) );
		if ( $input['on'] && ! $chosen[0] ) {
			return NewsroomGuard::invalid( array( __( 'Choose who presents breaking news.', 'autonewshost' ) ) );
		}
		if ( $chosen[0] === $chosen[1] && $chosen[0] ) {
			return NewsroomGuard::invalid( array( __( 'The deputy has to be somebody else.', 'autonewshost' ) ) );
		}
		$chosen = array_values( array_filter( $chosen ) );
		if ( $chosen !== $people ) {
			$saved = StaffActions::save_show(
				$actor,
				$id,
				array(
					'presenters' => $chosen,
					'mode'       => Rotation::FIXED,
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		Breaking::save( $id, (bool) $input['on'], (int) $minutes );
		NewsroomGuard::log( $actor, 'show', $id, 'breaking_updated' );
		return self::done( $actor, $id );
	}

	/**
	 * Own videos in every episode: `videos`, the whole list in order, each with `id`, `place`, `start`, `end`
	 * (0 for the end of the video), `sound`, `volume`, `fit` (pad, crop) and `missing` (wait, skip).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function videos( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$id    = (int) $show['id'];
		$input = self::input( $request )['videos'] ?? null;
		if ( ! is_array( $input ) || count( $input ) > ShowVideos::MOST ) {
			/* translators: %d: number of videos. */
			return NewsroomGuard::invalid( array( sprintf( __( 'At most %d own videos are possible.', 'autonewshost' ), ShowVideos::MOST ) ) );
		}
		$list = array();
		foreach ( $input as $entry ) {
			$entry = is_array( $entry ) ? $entry : array();
			// Imported videos have no id here, only their title.
			$old     = current( array_filter( ShowVideos::get( $id ), static fn( array $known ): bool => ( $entry['id'] ?? null ) === $known['id'] && ( $known['id'] || ( $entry['title'] ?? '' ) === $known['title'] ) ) );
			$checked = ShowVideos::check( array( 'title' => $old ? $old['title'] : '' ) + $entry, $show, $old ? $old : null );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$list[] = $checked;
		}
		ShowVideos::save( $id, $list );
		NewsroomGuard::log( $actor, 'show', $id, 'videos_updated' );
		// An episode may have waited for a video that is not in the show any more.
		OwnVideos::wake();
		return self::done( $actor, $id );
	}

	/**
	 * Whether a breaking news show could go on air now, null for all other shows.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $show  Show.
	 * @return array<string,mixed>|null Settings, person, deputy, Readiness::of() and the address of the avatar service
	 *                                  for those who may set it up.
	 */
	private static function readiness( Actor $actor, array $show ): ?array {
		if ( ! Breaking::is_kind( $show ) ) {
			return null;
		}
		$people = Readiness::people( $show );
		$state  = Readiness::of( $show );
		if ( ! Matrix::allowed( $actor, Capabilities::VIEW_COSTS, (int) $show['newsroom_id'] ) ) {
			// Whether it is enough may be seen by everybody, amounts and limits not.
			$state['checks'] = array_map( static fn( array $check ): array => 'costs' === $check['key'] ? array_intersect_key( $check, array_flip( array( 'key', 'ok' ) ) ) : $check, $state['checks'] );
		}
		return array_intersect_key( Breaking::get( (int) $show['id'] ), array_flip( array( 'on', 'minutes' ) ) ) + $state + array(
			'person'  => $people[0] ?? 0,
			'deputy'  => $people[1] ?? 0,
			'service' => Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, null ) ? Backend::url( Backend::CONNECTIONS, 'avatar-service' ) : '',
		);
	}

	/**
	 * Rules for the release: fields of Policy::SHOW_DEFAULTS.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function release_rules( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$input = self::switches( self::input( $request ), array( 'second_review' ) ) + Policy::show( (int) $show['id'] );
		return self::done( $actor, PreviewActions::run( $actor, 'anh_show_release', (int) $show['id'], $input ) );
	}

	/**
	 * Where the model of this show's texts comes from, for the line at its card: itself, its
	 * newsroom, or the page "Connections".
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array{own:bool,model:string,source:string,text:string,member:int}
	 */
	private static function writing_state( array $show ): array {
		$choice = WritingModel::chosen( $show );
		$own    = (bool) WritingModel::of_show( (int) $show['id'] );
		$model  = (string) ( $choice['model'] ?? '' );
		if ( '' === $model ) {
			$source = 'site';
			$text   = __( 'What "Connections" sets', 'autonewshost' );
		} elseif ( $own ) {
			$source = 'show';
			$text   = $model;
		} else {
			$source = 'newsroom';
			$text   = $model . ' ' . __( '(from the newsroom)', 'autonewshost' );
		}
		return array(
			'own'    => $own,
			'model'  => $model,
			'source' => $source,
			'text'   => $text,
			// Where the model is chosen now: at the member "Script editor" of this newsroom (issue #590).
			'member' => WritingModel::member_id( (int) ( $show['newsroom_id'] ?? 0 ) ),
		);
	}

	/**
	 * Which ways this show goes, for the line at its card.
	 *
	 * @param array<string,mixed> $show Show.
	 * @return array{own:bool,text:string,member:int}
	 */
	private static function ways_state( array $show ): array {
		$own = Ways::of_show( (int) $show['id'] );
		// Where the ways are chosen now: at the member "Producer" of this newsroom (issue #589).
		$member = Ways::member_id( (int) ( $show['newsroom_id'] ?? 0 ) );
		if ( ! $own ) {
			return array(
				'own'    => false,
				'text'   => __( 'As in the newsroom', 'autonewshost' ),
				'member' => $member,
			);
		}
		return array(
			'own'    => true,
			'text'   => implode( ', ', array_map( array( self::class, 'way_label' ), $own ) ),
			'member' => $member,
		);
	}

	/**
	 * What the texts of this show are written with: its own choice, and when it has none, the
	 * choice of its newsroom and of the website. `refresh=1` reads the lists of models again.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function writing( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ) );
		return is_wp_error( $show ) ? $show : self::writing_data( $actor, $show, rest_sanitize_boolean( $request->get_param( 'refresh' ) ) );
	}

	/**
	 * Stores the writing model of one show; an empty `model` removes it, so that the choice of the
	 * newsroom counts again.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from writing().
	 */
	public static function writing_save( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$saved = WritingModel::save_show( (int) $show['id'], self::input( $request ), current_user_can( 'manage_options' ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		NewsroomGuard::log( $actor, 'show', (int) $show['id'], 'writing_model', $saved );
		return self::writing_data( $actor, $show );
	}

	/**
	 * The choice of the show, the choice of its newsroom that applies without one, and the models
	 * of all switched-on connections.
	 *
	 * @param Actor               $actor   Who asks.
	 * @param array<string,mixed> $show    Show.
	 * @param bool                $refresh Whether the lists are read again.
	 * @return array<string,mixed>
	 */
	private static function writing_data( Actor $actor, array $show, bool $refresh = false ): array {
		$newsroom = (int) $show['newsroom_id'];
		$choice   = WritingModel::of_show( (int) $show['id'] );
		return array(
			'show'            => (int) $show['id'],
			'newsroom'        => $newsroom,
			'newsroom_choice' => WritingModel::of_newsroom( $newsroom ),
			'effective'       => WritingModel::chosen( $show ),
			'hint'            => WritingModel::hint( $newsroom, (int) $show['id'] ),
		) + WritingModel::card( $choice, $newsroom, current_user_can( 'manage_options' ), Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, $newsroom ), $refresh );
	}

	/**
	 * The ways of this show: its own choice, and when it has none, the choice of its newsroom and
	 * of the website, in that order.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function ways( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ) );
		return is_wp_error( $show ) ? $show : self::ways_data( $actor, $show );
	}

	/**
	 * Stores the ways of one show; an empty `ways` removes the choice, so that the newsroom's and
	 * the website's count again. Switching on a way that costs money needs an administrator (Ways).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from ways().
	 */
	public static function ways_save( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SHOWS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$input = self::input( $request );
		if ( ! isset( $input['ways'] ) || ! is_array( $input['ways'] ) ) {
			return NewsroomGuard::invalid( array( __( 'The field "ways" must be a list of ways to a video.', 'autonewshost' ) ) );
		}
		$saved = Ways::save_show( (int) $show['id'], $input['ways'], current_user_can( 'manage_options' ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		NewsroomGuard::log( $actor, 'show', (int) $show['id'], 'show_ways', array( 'ways' => Ways::of_show( (int) $show['id'] ) ) );
		return self::ways_data( $actor, $show );
	}

	/**
	 * The choice of the show, the choice of its newsroom, every way with its state, and what the
	 * actor may do with it.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $show  Show.
	 * @return array<string,mixed>
	 */
	private static function ways_data( Actor $actor, array $show ): array {
		$newsroom = (int) $show['newsroom_id'];
		$chosen   = Ways::of_show( (int) $show['id'] );
		$all      = Renderers::all();
		$listed   = Ways::only( $all, $chosen );
		foreach ( $all as $id => $renderer ) {
			if ( ! isset( $listed[ $id ] ) ) {
				$listed[ $id ] = $renderer;
			}
		}
		$ways = array();
		foreach ( $listed as $id => $renderer ) {
			$available = $renderer->available();
			$ways[]    = array(
				'id'        => $id,
				'label'     => self::way_label( (string) $id ),
				'cost'      => Ways::cost( (string) $id ),
				'clips'     => ClipWay::AVATAR === $id || in_array( $id, ClipWay::clip_ids(), true ),
				'chosen'    => in_array( $id, $chosen, true ),
				'available' => $available->ok,
				'reason'    => $available->reason,
			);
		}
		return array(
			'show'            => (int) $show['id'],
			'newsroom'        => $newsroom,
			'chosen'          => $chosen,
			'newsroom_choice' => Ways::of_newsroom( $newsroom ),
			'effective'       => Ways::chosen( $show ),
			'hint'            => Ways::hint( $newsroom, (int) $show['id'] ),
			'ways'            => $ways,
			'can_edit'        => Matrix::allowed( $actor, Capabilities::MANAGE_SHOWS, $newsroom ),
			'can_pay'         => current_user_can( 'manage_options' ),
		);
	}

	/**
	 * Name of a way, as the page "Connections" and the card at the "Producer" name it.
	 *
	 * @param string $id Renderer id.
	 */
	public static function way_label( string $id ): string {
		$names = array(
			AvatarRenderer::ID    => __( 'Avatar service', 'autonewshost' ),
			OpenHandsRenderer::ID => 'OpenHands',
			LocalRenderer::ID     => __( 'This server', 'autonewshost' ),
			'sandbox-anthropic'   => __( 'Anthropic sandbox (untested)', 'autonewshost' ),
			'sandbox-openai'      => __( 'OpenAI sandbox (untested)', 'autonewshost' ),
		);
		return (string) ( $names[ $id ] ?? $id );
	}

	/**
	 * Budget of a show: `max_cost_usd` per day and `max_month_usd`, null for no monthly limit.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function limits( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::VIEW_COSTS );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$id    = (int) $show['id'];
		$input = self::input( $request ) + array(
			'max_cost_usd'  => Policy::show( $id )['max_cost_usd'],
			'max_month_usd' => Budget::monthly( $id ),
		);
		$saved = CostsActions::save_limits( $actor, $id, $input );
		return self::done( $actor, is_wp_error( $saved ) ? $saved : $id );
	}

	/**
	 * Schedule of a show: `schedule_id`, 0 for none.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function schedule( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_SCHEDULE );
		$id   = is_wp_error( $show ) ? $show : self::chosen( $request, 'schedule_id' );
		return is_wp_error( $id ) ? $id : self::done( $actor, ScheduleActions::follow( $actor, (int) $show['id'], $id ) );
	}

	/**
	 * Studio of a show: `studio_id`, 0 for the standard studio.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function studio( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_STUDIO );
		$id   = is_wp_error( $show ) ? $show : self::chosen( $request, 'studio_id' );
		return is_wp_error( $id ) ? $id : self::done( $actor, StudioActions::assign( $actor, (int) $show['id'], $id ) );
	}

	/**
	 * Telegram chat of a show: `chat`, empty for the general one.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function telegram( Actor $actor, \WP_REST_Request $request ) {
		$show = self::show_for( $actor, self::id( $request ), Capabilities::MANAGE_DISTRIBUTION );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$chat = self::input( $request )['chat'] ?? null;
		if ( ! is_string( $chat ) ) {
			/* translators: %s: name of a field. */
			return NewsroomGuard::invalid( array( sprintf( __( 'The field "%s" is missing.', 'autonewshost' ), 'chat' ) ) );
		}
		$id    = (int) $show['id'];
		$saved = TelegramActions::save( $actor, array( 'show_chats' => array( $id => $chat ) ) );
		return self::done( $actor, is_wp_error( $saved ) ? $saved : $id );
	}

	/**
	 * Asks for an episode now; the answer has its id.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{episode_id:int}|\WP_Error
	 */
	public static function produce( Actor $actor, \WP_REST_Request $request ) {
		$show    = self::show_for( $actor, self::id( $request ), Capabilities::RUN_JOBS );
		$episode = is_wp_error( $show ) ? $show : EpisodeActions::produce( $actor, (int) $show['id'] );
		return is_wp_error( $episode ) ? $episode : array( 'episode_id' => $episode );
	}

	/**
	 * An id in the body that must be there, so that an empty request removes nothing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $name    Field.
	 * @return int|\WP_Error
	 */
	private static function chosen( \WP_REST_Request $request, string $name ) {
		$value = self::input( $request )[ $name ] ?? null;
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			return absint( $value );
		}
		/* translators: %s: name of a field. */
		return NewsroomGuard::invalid( array( sprintf( __( 'The field "%s" must be an id or 0.', 'autonewshost' ), $name ) ) );
	}

	/**
	 * The show after a change, or the error.
	 *
	 * @param Actor         $actor  Who asks.
	 * @param int|\WP_Error $result Show id.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function done( Actor $actor, $result ) {
		$show = is_wp_error( $result ) ? $result : self::show_for( $actor, (int) $result );
		return is_wp_error( $show ) ? $show : self::full( $actor, $show );
	}

	/**
	 * Data of one show with what the list of shows leaves out.
	 *
	 * @param Actor               $actor Who asks.
	 * @param array<string,mixed> $show  Template plus `active`.
	 * @return array<string,mixed>
	 */
	private static function full( Actor $actor, array $show ): array {
		return self::data( $actor, $show ) + array(
			'makes'       => self::makes( $actor, $show ),
			'writing'     => self::writing_state( $show ),
			'ways_state'  => self::ways_state( $show ),
			'startbilder' => StartActions::summary( $show ) + array(
				// Where to set up the avatar service, without which nobody can be in the scene.
				'service' => Matrix::allowed( $actor, Capabilities::MANAGE_SETTINGS, null ) ? Backend::url( Backend::CONNECTIONS, 'avatar-service' ) : '',
			),
			'eilmeldung'  => self::readiness( $actor, $show ),
			'videos'      => array(
				'list'     => ShowVideos::get( (int) $show['id'] ),
				'problems' => OwnVideos::before( $show ),
			) + ShowVideos::options( $show ),
		);
	}
}
