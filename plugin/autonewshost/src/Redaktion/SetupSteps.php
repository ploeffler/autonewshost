<?php
/**
 * What the steps of the setup need besides the data of their areas.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Redaktion;

use Autonewshost\Admin\Backend;
use Autonewshost\Design\Palette;
use Autonewshost\Design\Schemes;
use Autonewshost\Design\Settings as Design;
use Autonewshost\Fal\Library;
use Autonewshost\Newsdesk\AI\OpenHands;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Connections\Repository as Connections;
use Autonewshost\Newsdesk\Sources\Catalog;
use Autonewshost\Newsroom\Newsroom;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\Roles;
use Autonewshost\Newsroom\Seeder;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Render\Avatar\Config as Avatar;
use Autonewshost\Render\Avatar\Looks;
use Autonewshost\Render\Avatar\Module as AvatarModule;
use Autonewshost\Render\Core\Availability;
use Autonewshost\Render\Core\Renderers;
use Autonewshost\Show\Formats;
use Autonewshost\Staff\Presenters;
use Autonewshost\Webauftritt\Module as Webauftritt;
use Autonewshost\Webauftritt\Takeover;

defined( 'ABSPATH' ) || exit;

/**
 * Of a connection only its existence leaves this class. Nothing here calls a service.
 */
final class SetupSteps {

	/**
	 * Country a newsroom reports on, two letters. It only chooses the source lists beforehand.
	 */
	public const META_COUNTRY = 'anh_country';

	/**
	 * Lists that suit every orientation. Those with ministries, regulators and statistics bring
	 * many posts, so they are chosen only for topics they cover or where there is little else.
	 */
	private const LISTS  = array( 'official-core', 'agencies', 'broadcasters' );
	private const MORE   = 'official-more';
	private const FEW    = 5;
	private const TOPICS = '/politi|parliament|parlament|econom|wirtschaft|business|compan|unternehmen|financ|finanz|stock|börse|inflation|labour|arbeit|justi|recht|law|court|gericht|health|gesundheit|environment|umwelt|klima|climate/iu';

	/**
	 * Name, language and country of the newsroom, and whether somebody has described it.
	 *
	 * @param Newsroom $newsroom Newsroom.
	 * @return array{done:bool,country:string,countries:string[]}
	 */
	public static function newsroom( Newsroom $newsroom ): array {
		$stored = metadata_exists( 'post', $newsroom->id, self::META_COUNTRY );
		$style  = array_diff_key( array_filter( $newsroom->style ), array( 'tone_confirmed' => 1 ) );
		return array(
			'done'      => $stored || $style || Seeder::definition()['name'] !== $newsroom->name,
			'country'   => $stored ? self::country( $newsroom->id ) : self::guess(),
			'countries' => array_keys( self::regions() ),
		);
	}

	/**
	 * Stores the country of a newsroom.
	 *
	 * @param int    $newsroom Newsroom id.
	 * @param string $country  One of the countries with source lists, or empty for another one.
	 * @return bool False if the lists do not have it.
	 */
	public static function save_country( int $newsroom, string $country ): bool {
		if ( '' !== $country && ! isset( self::regions()[ $country ] ) ) {
			return false;
		}
		update_post_meta( $newsroom, self::META_COUNTRY, $country );
		return true;
	}

	/**
	 * Stored country of a newsroom.
	 *
	 * @param int $newsroom Newsroom id.
	 */
	private static function country( int $newsroom ): string {
		return (string) get_post_meta( $newsroom, self::META_COUNTRY, true );
	}

	/**
	 * Country of the website: by its time zone, else by its language.
	 */
	private static function guess(): string {
		$place     = wp_timezone()->getLocation();
		$countries = self::regions();
		foreach ( array( is_array( $place ) ? (string) $place['country_code'] : '', substr( get_locale(), 3, 2 ) ) as $code ) {
			if ( isset( $countries[ $code ] ) ) {
				return $code;
			}
		}
		return '';
	}

	/**
	 * Name each country has in the source lists. Institutions of the EU are no country.
	 *
	 * @return array<string,string> Code => region.
	 */
	private static function regions(): array {
		static $regions = null;
		if ( null === $regions ) {
			$regions = array();
			foreach ( array_keys( Catalog::files() ) as $list ) {
				foreach ( Catalog::entries( $list ) as $entry ) {
					$regions[ (string) ( $entry['settings']['country'] ?? '' ) ] = Catalog::region( $entry );
				}
			}
			unset( $regions[''], $regions['EU'] );
			ksort( $regions );
		}
		return $regions;
	}

	/**
	 * Source lists that suit country and orientation of a newsroom. They are only chosen
	 * beforehand; nothing is imported without a click.
	 *
	 * @param Newsroom $newsroom Newsroom.
	 * @return array{lists:string[],regions:string[]}
	 */
	public static function sources( Newsroom $newsroom ): array {
		$region = self::regions()[ self::newsroom( $newsroom )['country'] ] ?? '';
		$counts = array_map( static fn( string $id ): int => Catalog::regions( array( $id ) )[ $region ] ?? 0, array_combine( self::LISTS, self::LISTS ) );
		$topics = implode( ' ', $newsroom->ressorts ) . ' ' . ( $newsroom->style['topics_first'] ?? '' );
		$lists  = array_keys( array_filter( $counts ) );
		if ( isset( Catalog::regions( array( self::MORE ) )[ $region ] ) && ( array_sum( $counts ) < self::FEW || preg_match( self::TOPICS, $topics ) ) ) {
			$lists[] = self::MORE;
		}
		return array(
			'lists'   => $lists,
			'regions' => $lists ? array( $region ) : array(),
		);
	}

	/**
	 * The proposal to switch on the style "Autonewshost": only on a new site with Blocksy, as
	 * long as nobody has chosen a style.
	 *
	 * @return array{active:bool}|null Null where it is not made.
	 */
	public static function style(): ?array {
		if ( ! Setup::is_new() || ! Palette::available() || ! current_user_can( 'edit_theme_options' ) ) {
			return null;
		}
		$active = Design::AUTONEWSHOST === Design::get()['style'];
		return $active && ! Setup::former_style() ? null : array( 'active' => $active );
	}

	/**
	 * Switches the style on, or brings back the look from before. Colours somebody has chosen,
	 * for example those of the former website, stay.
	 *
	 * @param bool $active Whether to switch it on.
	 */
	public static function save_style( bool $active ): void {
		$style = self::style();
		if ( null === $style || $style['active'] === $active ) {
			return;
		}
		if ( $active ) {
			$values = array( 'style' => Design::AUTONEWSHOST );
			if ( Schemes::THEME === Design::get()['scheme'] ) {
				$values['scheme'] = Schemes::AUTONEWSHOST;
			}
			// Only what is changed here: the rest may be changed elsewhere until "undo".
			Setup::keep_style( array_intersect_key( Design::apply( $values ), $values ) );
			return;
		}
		Design::apply( Setup::former_style() );
		Setup::keep_style( array() );
	}

	/**
	 * The way to "Take over from a website", and what came from there last.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array{url:string,last:array{url:string,time:int,fields:string[]}|null} `url` is empty for
	 *         those who may not open it.
	 */
	public static function website( int $newsroom ): array {
		$allowed = isset( Backend::allowed()[ Backend::WEBSITE ][ Webauftritt::SECTION ] );
		$last    = $allowed ? Webauftritt::last() : null;
		return array(
			// The page preselects the newsroom the assistant is about.
			'url'  => $allowed ? add_query_arg( 'newsroom', $newsroom, Setup::away_url( Backend::WEBSITE, Webauftritt::SECTION, 'redaktion' ) ) : '',
			// What was taken over for the whole station applies to every newsroom.
			'last' => $last && in_array( $last['newsroom'], array( 0, $newsroom ), true ) ? array(
				'url'    => $last['url'],
				'time'   => $last['time'],
				'fields' => array_values( array_intersect_key( Takeover::labels(), array_flip( $last['fields'] ) ) ),
			) : null,
		);
	}

	/**
	 * The presenters a new show gets. The one a new site comes with steps back as soon as there
	 * is another one.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return StaffMember[]
	 */
	private static function cast( int $newsroom ): array {
		$staff = Repository::staff( $newsroom, Roles::PRESENTER );
		$own   = array_filter( $staff, array( self::class, 'own' ) );
		return array_values( $own ? $own : $staff );
	}

	/**
	 * Whether somebody has set up a presenter. The one a new site comes with has only the name of the role.
	 *
	 * @param StaffMember $member Presenter.
	 */
	public static function own( StaffMember $member ): bool {
		return (string) ( Seeder::definition()['staff'][ Roles::PRESENTER ]['name'] ?? '' ) !== $member->name || '' !== $member->voice;
	}

	/**
	 * Presenters for a new show: `choose` has the ids the show must name, empty if all of the
	 * newsroom are meant.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array{count:int,choose:int[]}
	 */
	public static function presenters( int $newsroom ): array {
		$cast = self::cast( $newsroom );
		return array(
			'count'  => count( $cast ),
			'choose' => count( $cast ) < count( Repository::staff( $newsroom, Roles::PRESENTER ) ) ? array_column( $cast, 'id' ) : array(),
		);
	}

	/**
	 * Show types for a daily show without a focus topic. `missing` says what the newsroom lacks
	 * for a type: presenters, voices or nothing.
	 *
	 * @param Newsroom $newsroom Newsroom.
	 * @return array<int,array{id:string,title:string,seconds:int,min:int,max:int,missing:string,approval:string}>
	 */
	public static function formats( Newsroom $newsroom ): array {
		$cast    = self::cast( $newsroom->id );
		$formats = array();
		foreach ( Formats::load() as $id => $format ) {
			if ( 'regular' !== $format['kind'] || 'weekly' === $id || true === ( $format['focus'] ?? false ) ) {
				continue;
			}
			$range     = Formats::presenters( $format );
			$show      = array(
				'format'      => $id,
				'newsroom_id' => $newsroom->id,
			);
			$formats[] = array(
				'id'       => (string) $id,
				'title'    => Formats::label( $format ),
				'seconds'  => (int) $format['duration']['target'],
				'min'      => $range['min'],
				'max'      => $range['max'],
				'missing'  => Presenters::missing( $show, array_slice( $cast, 0, $range['min'] ) ),
				'approval' => (string) ( $format['defaults']['approval'] ?? 'auto_rules' ),
			);
		}
		return $formats;
	}

	/**
	 * Whether fal can make pictures of a presenter.
	 */
	public static function has_fal(): bool {
		return null !== Library::connection();
	}

	/**
	 * What makes the videos and what is missing: `way` is openhands, local or empty, `audio`
	 * whether this server at least makes sound, `figure` whether a presenter moves in the picture,
	 * `avatar` whether the avatar service may be used. `urls` are empty for those who may not
	 * manage connections.
	 *
	 * @param int $newsroom Newsroom id.
	 * @return array{way:string,audio:bool,figure:bool,avatar:bool,lips:bool,urls:array{openhands:string,avatar:string}}
	 */
	public static function video( int $newsroom ): array {
		$renderers = Renderers::all();
		$answers   = array_map( static fn( $renderer ): Availability => $renderer->available(), array_intersect_key( $renderers, array_flip( array( 'openhands', 'local' ) ) ) );
		$connected = array_filter( Connections::all(), static fn( Connection $c ): bool => OpenHands::id() === $c->driver && $c->enabled );
		if ( ! $connected ) {
			unset( $answers['openhands'] );
		}
		$usable = array_filter( $answers, static fn( Availability $answer ): bool => $answer->ok );
		$videos = array_filter( $usable, static fn( Availability $answer ): bool => in_array( Availability::VIDEO, $answer->formats, true ) );
		$manage = Setup::manages_connections();
		return array(
			'way'    => (string) array_key_first( $videos ),
			'audio'  => array() !== $usable,
			'figure' => array() !== array_filter( self::cast( $newsroom ), static fn( StaffMember $member ): bool => '' !== Looks::get( $member->id )['look'] ),
			'avatar' => '' === Avatar::missing(),
			'lips'   => AvatarModule::ready(),
			'urls'   => array(
				'openhands' => $manage ? Setup::connections_url( 'ai', 'video' ) : '',
				'avatar'    => $manage && isset( Backend::allowed()[ Backend::CONNECTIONS ]['avatar-service'] ) ? Setup::connections_url( 'avatar-service', 'video' ) : '',
			),
		);
	}
}
