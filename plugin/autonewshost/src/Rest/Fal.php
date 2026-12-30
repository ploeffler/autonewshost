<?php
/**
 * REST routes for the area "fal": characters and pictures of the fal account, and new pictures.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Rest;

use Autonewshost\Admin\Backend;
use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Fal\ImageMaker;
use Autonewshost\Fal\Importer;
use Autonewshost\Fal\Library;
use Autonewshost\Fal\Module as Area;
use Autonewshost\Fal\Shelf\People;
use Autonewshost\Fal\Shelf\Queue;
use Autonewshost\Fal\Shelf\Rooms;
use Autonewshost\Fal\Shelf\Shelf;
use Autonewshost\Fal\Takeover;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository as Newsrooms;
use Autonewshost\Roles\Capabilities;
use Autonewshost\Studio\FalEntries;
use Autonewshost\Studio\Files;
use Autonewshost\Studio\Repository as Studios;

defined( 'ABSPATH' ) || exit;

/**
 * Only for administrators, because one fal account serves several projects. The exception are
 * the entries of a studio in the fal library: whoever may change the studio may make them, and
 * sees nothing else of the account but its name. The key never leaves the server.
 */
final class Fal extends Controller {

	/**
	 * Routes.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$cap = Capabilities::MANAGE_SETTINGS;
		$id  = '/(?P<id>[A-Za-z0-9_-]{1,80})';
		return array(
			array( 'GET', '/fal', $cap, 'index' ),
			array( 'GET', '/fal/figuren', $cap, 'characters' ),
			array( 'GET', '/fal/figuren' . $id, $cap, 'character' ),
			array( 'POST', '/fal/figuren' . $id, $cap, 'import_character' ),
			array( 'GET', '/fal/sammlungen', $cap, 'collections' ),
			array( 'GET', '/fal/sammlungen' . $id, $cap, 'pictures' ),
			array( 'POST', '/fal/sammlungen' . $id, $cap, 'import_pictures' ),
			array( 'GET', '/fal/redaktionen/(?P<newsroom>\d+)/figuren', $cap, 'newsroom_characters' ),
			array( 'GET', '/fal/redaktionen/(?P<newsroom>\d+)/sammlung', $cap, 'newsroom_collection' ),
			array( 'POST', '/fal/studios/(?P<studio>\d+)', $cap, 'import_picture' ),
			array( 'POST', '/fal/bibliothek/(?P<studio>\d+)', Capabilities::MANAGE_STUDIO, 'check_library' ),
			array( 'POST', '/fal/bibliothek/(?P<studio>\d+)/(?P<entry>[a-z]{1,20})', Capabilities::MANAGE_STUDIO, 'put_entry' ),
			array( 'POST', '/fal/grenzen', $cap, 'limits' ),
			array( 'POST', '/fal/preis', $cap, 'price' ),
			array( 'POST', '/fal/bilder', $cap, 'create' ),
			array( 'GET', '/fal/bilder/(?P<job>[0-9a-f-]{36})', $cap, 'job' ),
			array( 'POST', '/fal/bilder/(?P<job>[0-9a-f-]{36})', $cap, 'fetch' ),
		);
	}

	/**
	 * What the area needs at the start: connection, whether people are kept at fal, people (each
	 * with `entry`, the character it is linked with), studios, limits, choices for new pictures.
	 *
	 * @param Actor $actor Who asks.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function index( Actor $actor ) {
		$denied = self::deny();
		if ( $denied ) {
			return $denied;
		}
		$shelf = Shelf::connection();
		return array(
			'shelf'     => null !== $shelf,
			'connected' => null !== Library::connection(),
			'setup'     => Backend::url( Backend::CONNECTIONS ),
			'people'    => array_map(
				static fn( array $person ): array => $person + array( 'entry' => $shelf ? People::entry( $person['id'], $shelf ) : '' ),
				Takeover::people( $actor )
			),
			'studios'   => array_values(
				array_map(
					static fn( array $studio ): array => array(
						'id'    => $studio['id'],
						'title' => $studio['title'],
						'used'  => array_values( array_filter( Takeover::SLOTS, static fn( string $slot ): bool => $studio['media'][ $slot ]['id'] > 0 ) ),
					),
					Studios::all()
				)
			),
			'recent'    => Importer::recent(),
			'jobs'      => ImageMaker::current(),
			'formats'   => array_keys( ImageMaker::FORMATS ),
			'models'    => array_map(
				static fn( string $id, array $model ): array => array(
					'id'        => $id,
					'label'     => $model['label'],
					'templates' => '' === $model['edit'] ? 0 : ImageMaker::MAX_TEMPLATES,
				),
				array_keys( ImageMaker::MODELS ),
				ImageMaker::MODELS
			),
		) + self::budget();
	}

	/**
	 * One page of the characters. Query: page, fresh.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function characters( Actor $actor, \WP_REST_Request $request ) {
		return self::library( $request, static fn( Library $library ): array => $library->characters( (int) self::filter( $request, 'page' ) ) );
	}

	/**
	 * One character and the members it was taken over for, with what has changed. Query: fresh.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function character( Actor $actor, \WP_REST_Request $request ) {
		$character = self::find( $request );
		return is_wp_error( $character ) ? $character : $character + array( 'members' => Takeover::members( $actor, $character ) );
	}

	/**
	 * Takes a character over into the team and links it; fields as in People::take().
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{member:int}|\WP_Error
	 */
	public static function import_character( Actor $actor, \WP_REST_Request $request ) {
		$character = self::find( $request );
		$saved     = is_wp_error( $character ) ? $character : People::take( $actor, $character, self::input( $request ) );
		return is_wp_error( $saved ) ? $saved : array( 'member' => $saved );
	}

	/**
	 * One page of the collections. Query: page, fresh.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function collections( Actor $actor, \WP_REST_Request $request ) {
		return self::library( $request, static fn( Library $library ): array => $library->collections( (int) self::filter( $request, 'page' ) ) );
	}

	/**
	 * The characters linked with people of a newsroom. Only an order, no limit of access: all
	 * others are in characters(). Query: fresh.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{items:array<int,array<string,mixed>>}|\WP_Error
	 */
	public static function newsroom_characters( Actor $actor, \WP_REST_Request $request ) {
		return self::library(
			$request,
			static function ( Library $library ) use ( $request ) {
				$newsroom = Newsrooms::find( self::id( $request, 'newsroom' ) );
				$c        = Shelf::connection();
				return $newsroom ? array( 'items' => $c ? $library->characters_of( People::entries( $newsroom->id, $c ) ) : array() ) : self::missing();
			}
		);
	}

	/**
	 * The collection of a newsroom, null if there is none; `gone` tells whether it was deleted at fal.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{collection:array<string,mixed>|null,gone:bool}|\WP_Error
	 */
	public static function newsroom_collection( Actor $actor, \WP_REST_Request $request ) {
		return self::library(
			$request,
			static function ( Library $library ) use ( $request ) {
				$newsroom = Newsrooms::find( self::id( $request, 'newsroom' ) );
				if ( ! $newsroom ) {
					return self::missing();
				}
				$c     = Shelf::connection();
				$id    = $c ? Rooms::collection( $newsroom->id, $c ) : '';
				$found = '' === $id ? null : $library->collection( $id );
				if ( '' !== $id && ! $found ) {
					Queue::add( $newsroom->id ); // The profile of the newsroom shows it, too.
				}
				return array(
					'collection' => $found,
					'gone'       => ! $found && $c && ( '' !== $id || Shelf::GONE === Rooms::state( $newsroom->id, $c ) ),
				);
			}
		);
	}

	/**
	 * Pictures of a collection. Query: cursor, fresh.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function pictures( Actor $actor, \WP_REST_Request $request ) {
		return self::library( $request, static fn( Library $library ): array => $library->pictures( (string) $request->get_url_params()['id'], self::filter( $request, 'cursor' ) ) );
	}

	/**
	 * Takes pictures of a collection over for a member; fields as in Takeover::pictures().
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{member:int}|\WP_Error
	 */
	public static function import_pictures( Actor $actor, \WP_REST_Request $request ) {
		$denied = self::deny();
		if ( $denied ) {
			return $denied;
		}
		$collection = (string) $request->get_url_params()['id'];
		$saved      = Takeover::pictures( $actor, $collection, self::input( $request ), static fn( array $wanted ) => self::pick( $request, $collection, $wanted ) );
		return is_wp_error( $saved ) ? $saved : array( 'member' => $saved );
	}

	/**
	 * Uses a picture in a studio: confirmed, slot, source, rights, and either collection, cursor
	 * (of the page it was on) and picture, or attachment (a picture from fal that is here already).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{studio:int,file:array<string,mixed>}|\WP_Error
	 */
	public static function import_picture( Actor $actor, \WP_REST_Request $request ) {
		$denied = self::deny();
		$id     = self::id( $request, 'studio' );
		if ( $denied || ! Studios::get( $id ) ) {
			return $denied ? $denied : self::missing();
		}
		$input = self::input( $request );
		$added = 0;
		$saved = Takeover::studio(
			$actor,
			$id,
			$input,
			static function () use ( $actor, $request, $id, $input, &$added ) {
				$here = absint( NewsroomGuard::text( $input['attachment'] ?? 0 ) );
				if ( $here ) {
					return get_post_meta( $here, Importer::META, true ) ? $here : self::missing();
				}
				$wanted     = NewsroomGuard::text( $input['picture'] ?? '' );
				$collection = NewsroomGuard::text( $input['collection'] ?? '' );
				$found      = self::pick( $request, $collection, array( $wanted => NewsroomGuard::text( $input['cursor'] ?? '' ) ) );
				if ( is_wp_error( $found ) ) {
					return $found;
				}
				$picture = $found[ $wanted ];
				$stored  = Takeover::stored( array_column( Studios::get( $id )['media'], 'id' ), $picture['url'] );
				if ( $stored ) {
					return $stored;
				}
				$added = Importer::add( $picture['url'], Takeover::collection_origin( $collection, $wanted ), Takeover::title( $picture ), $actor->user_id );
				return $added;
			}
		);
		if ( is_wp_error( $saved ) ) {
			if ( is_int( $added ) && $added ) {
				wp_delete_attachment( $added, true ); // Stored a moment ago in this request, nothing uses it.
			}
			return $saved;
		}
		return array(
			'studio' => $saved,
			'file'   => Files::describe( (int) Studios::get( $saved )['media'][ NewsroomGuard::text( $input['slot'] ) ]['id'] ),
		);
	}

	/**
	 * Checks the way into the fal library and compares the entries of a studio. Reads only.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from FalEntries::data().
	 */
	public static function check_library( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request, 'studio' );
		return Studios::get( $id ) ? FalEntries::check( $actor, $id ) : self::missing();
	}

	/**
	 * Makes or updates the entry of a studio or scene in the fal library: action (create or update).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error As from FalEntries::data().
	 */
	public static function put_entry( Actor $actor, \WP_REST_Request $request ) {
		$id = self::id( $request, 'studio' );
		return Studios::get( $id )
			? FalEntries::put( $actor, $id, (string) $request->get_url_params()['entry'], NewsroomGuard::text( self::input( $request )['action'] ?? '' ) )
			: self::missing();
	}

	/**
	 * Sets the limits for new pictures: day and month in US dollars.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function limits( Actor $actor, \WP_REST_Request $request ) {
		$denied = self::deny();
		if ( $denied ) {
			return $denied;
		}
		$input = self::input( $request );
		if ( ! ImageMaker::save_limits( NewsroomGuard::text( $input['day'] ?? '' ), NewsroomGuard::text( $input['month'] ?? '' ) ) ) {
			return NewsroomGuard::invalid( array( __( 'A limit must be an amount of 0 or more.', 'autonewshost' ) ) );
		}
		NewsroomGuard::log( $actor, 'fal', 0, 'limits_changed', ImageMaker::limits() );
		return self::budget();
	}

	/**
	 * Price of a picture: model, format, templates.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array{usd:float|null,refusal:string}|\WP_Error
	 */
	public static function price( Actor $actor, \WP_REST_Request $request ) {
		$denied = self::deny();
		return $denied ? $denied : ImageMaker::estimate( self::input( $request ) );
	}

	/**
	 * Orders a picture: id (UUID), prompt, model, format, templates, usd (the price that was shown).
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function create( Actor $actor, \WP_REST_Request $request ) {
		$denied = self::deny();
		$input  = self::input( $request );
		return $denied ? $denied : ImageMaker::submit( NewsroomGuard::text( $input['id'] ?? '' ), $input, (float) NewsroomGuard::text( $input['usd'] ?? 0 ), $actor->user_id );
	}

	/**
	 * State of an order.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function job( Actor $actor, \WP_REST_Request $request ) {
		$denied = self::deny();
		return $denied ? $denied : ( ImageMaker::poll( $request->get_url_params()['job'] ) ?? self::missing() );
	}

	/**
	 * Fetches the picture of a failed order again, without paying again.
	 *
	 * @param Actor            $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function fetch( Actor $actor, \WP_REST_Request $request ) {
		$denied = self::deny();
		return $denied ? $denied : ( ImageMaker::store( $request->get_url_params()['job'] ) ?? self::missing() );
	}

	/**
	 * Limits and what was spent.
	 *
	 * @return array{limits:array<string,float|null>,spent:array<string,float>}
	 */
	private static function budget(): array {
		return array(
			'limits' => ImageMaker::limits(),
			'spent'  => ImageMaker::spent(),
		);
	}

	/**
	 * The error for people who are not administrators, else null. The route only asks for the
	 * right to manage the settings, which newsroom roles can hold.
	 */
	private static function deny(): ?\WP_Error {
		return current_user_can( Area::CAPABILITY ) ? null : self::forbidden();
	}

	/**
	 * The character named in the path.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function find( \WP_REST_Request $request ) {
		return self::library( $request, static fn( Library $library ) => $library->character( (string) $request->get_url_params()['id'] ) ?? self::missing() );
	}

	/**
	 * Pictures of a collection by their ids. Asked at fal again, so that no address comes from the browser.
	 *
	 * @param \WP_REST_Request     $request    Request.
	 * @param string               $collection Id of the collection.
	 * @param array<string,string> $wanted     Id => cursor of the page it was on.
	 * @return array<string,array<string,mixed>>|\WP_Error In the order of $wanted.
	 */
	private static function pick( \WP_REST_Request $request, string $collection, array $wanted ) {
		$found = array();
		foreach ( array_unique( $wanted ) as $cursor ) {
			$page = self::library( $request, static fn( Library $library ): array => $library->pictures( $collection, $cursor ) );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			$found += array_column( $page['items'], null, 'id' );
		}
		unset( $found[''] );
		$picked = array();
		foreach ( array_keys( $wanted ) as $id ) {
			if ( ! isset( $found[ $id ] ) ) {
				return self::missing();
			}
			$picked[ $id ] = $found[ $id ];
		}
		return $picked;
	}

	/**
	 * Reads from the fal library and turns its errors into an answer.
	 *
	 * @param \WP_REST_Request $request Request; anything as `fresh` in the query leaves out the cache.
	 * @param callable         $read    Gets the library.
	 * @return mixed Answer of $read or an error.
	 */
	private static function library( \WP_REST_Request $request, callable $read ) {
		$denied = self::deny();
		if ( $denied ) {
			return $denied;
		}
		// Characters are linked in the account in which people are kept.
		$connection = Shelf::connection() ?? Library::connection();
		if ( ! $connection ) {
			return new \WP_Error( self::UNAVAILABLE, __( 'There is no fal connection with a key that is switched on.', 'autonewshost' ) );
		}
		try {
			return $read( new Library( $connection, (bool) self::filter( $request, 'fresh' ) ) );
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( self::UNAVAILABLE, $e->getMessage() );
		}
	}
}
