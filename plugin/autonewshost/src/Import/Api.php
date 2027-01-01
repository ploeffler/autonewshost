<?php
/**
 * REST routes of the common picture import.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Import;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Rest\Controller;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Four steps, all of them with the right to manage the media of a newsroom; the group decides
 * whether the person may change a studio or the pictures of a person, and that is checked again
 * before a file is taken. The token of an import belongs to the person who started it.
 */
final class Api extends Controller {

	/**
	 * Where the import lives under the namespace of the plugin.
	 */
	public const PATH = '/bilder/import';

	/**
	 * Routes: method, path, right, method of this class.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$one = self::PATH . '/(?P<token>[a-f0-9]{32})';
		return array(
			array( 'POST', self::PATH, Capabilities::MANAGE_MEDIA, 'start' ),
			array( 'POST', $one . '/zuordnen', Capabilities::MANAGE_MEDIA, 'assign' ),
			array( 'POST', $one . '/uebernehmen', Capabilities::MANAGE_MEDIA, 'commit' ),
			array( 'POST', $one . '/verwerfen', Capabilities::MANAGE_MEDIA, 'discard' ),
		);
	}

	/**
	 * Takes pictures and, if one comes along, a ZIP: fields `group`, `source`, `rights`,
	 * files `files[]` and `archive`.
	 *
	 * @param Actor|null       $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function start( ?Actor $actor, \WP_REST_Request $request ) {
		if ( ! $actor ) {
			return self::missing();
		}
		$input = self::input( $request );
		$files = $request->get_file_params();
		$taken = Upload::take(
			$actor,
			sanitize_key( NewsroomGuard::text( $input['group'] ?? '' ) ),
			(array) ( $files['files'] ?? array() ),
			(array) ( $files['archive'] ?? array() ),
			NewsroomGuard::text( $input['source'] ?? '' ),
			NewsroomGuard::text( $input['rights'] ?? '' )
		);
		if ( is_wp_error( $taken ) ) {
			return $taken;
		}
		NewsroomGuard::log(
			$actor,
			'media',
			0,
			'import_started',
			array(
				'group' => $taken['group'],
				'files' => count( $taken['files'] ),
			)
		);
		return $taken;
	}

	/**
	 * Places the pictures: `files` by key, each with `target`, and where it differs `source`
	 * and `rights`.
	 *
	 * @param Actor|null       $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function assign( ?Actor $actor, \WP_REST_Request $request ) {
		if ( ! $actor ) {
			return self::missing();
		}
		$index = Stash::read( self::token( $request ) );
		if ( ! $index ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, Targets::capability( (string) $index['group'] ), null );
		if ( $denied ) {
			return $denied;
		}
		$changed = Assign::apply( $index, self::input( $request ) );
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		if ( ! Stash::save( $changed ) ) {
			return self::missing();
		}
		return Upload::answer( $changed );
	}

	/**
	 * Takes the placed pictures into the media library. The rest of the import stays. The body may
	 * name the place of each picture and its own source and rights, as `assign` does; what it says
	 * counts, so a picture can be placed while it is taken over.
	 *
	 * @param Actor|null       $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function commit( ?Actor $actor, \WP_REST_Request $request ) {
		if ( ! $actor ) {
			return self::missing();
		}
		$index = Stash::read( self::token( $request ) );
		if ( ! $index ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, Targets::capability( (string) $index['group'] ), null );
		if ( $denied ) {
			return $denied;
		}
		$changed = Assign::apply( $index, self::input( $request ) );
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		$index = $changed;
		$use   = self::without_use( $index );
		if ( $use ) {
			return NewsroomGuard::invalid( $use );
		}
		if ( ! Stash::save( $index ) ) {
			return self::missing();
		}
		$taken = Store::take( $actor, $index );
		if ( ! $taken['files'] && $taken['errors'] ) {
			return NewsroomGuard::invalid( $taken['errors'] );
		}
		if ( ! $taken['left'] ) {
			Stash::remove( (string) $index['token'] );
		} elseif ( ! Stash::save( $index ) ) {
			// The pictures are taken; the rest of the import cannot stay for a second round.
			Stash::remove( (string) $index['token'] );
			$taken['errors'][] = __( 'The rest of the import could not be kept. Take the remaining pictures again.', 'autonewshost' );
		}
		if ( $taken['files'] ) {
			NewsroomGuard::log(
				$actor,
				'media',
				0,
				'import_taken',
				array(
					'group'   => (string) $index['group'],
					'targets' => array_column( $taken['files'], 'target' ),
					'ids'     => array_column( $taken['files'], 'id' ),
				)
			);
		}
		return array(
			'group'   => (string) $index['group'],
			'files'   => $taken['files'],
			'left'    => array_values( array_map( array( self::class, 'file' ), $taken['left'] ) ),
			'errors'  => $taken['errors'],
			'targets' => Targets::catalogue()[ (string) $index['group'] ]['targets'] ?? array(),
		);
	}

	/**
	 * Drops an import with its pictures.
	 *
	 * @param Actor|null       $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function discard( ?Actor $actor, \WP_REST_Request $request ) {
		if ( ! $actor ) {
			return self::missing();
		}
		$index = Stash::read( self::token( $request ) );
		if ( ! $index ) {
			return self::missing();
		}
		Stash::remove( (string) $index['token'] );
		NewsroomGuard::log(
			$actor,
			'media',
			0,
			'import_dropped',
			array(
				'group' => (string) $index['group'],
				'files' => count( (array) $index['items'] ),
			)
		);
		return array( 'dropped' => true );
	}

	/**
	 * One picture as the browser reads it.
	 *
	 * @param array<string,mixed> $item Picture.
	 * @return array{key:string,name:string,size:int,target:string,note:string}
	 */
	public static function file( array $item ): array {
		return array(
			'key'    => (string) ( $item['key'] ?? '' ),
			'name'   => (string) ( $item['name'] ?? '' ),
			'size'   => (int) ( $item['size'] ?? 0 ),
			'target' => (string) ( $item['target'] ?? '' ),
			'note'   => (string) ( $item['note'] ?? '' ),
		);
	}

	/**
	 * The pictures that would go into the media library without a source or without the rights of
	 * use; empty when every picture brings both. A studio needs both at its scenes, so they are
	 * asked for before a file is stored, and nothing has to be taken again.
	 *
	 * @param array<string,mixed> $index Data of the import.
	 * @return string[]
	 */
	private static function without_use( array $index ): array {
		if ( Targets::STUDIO !== (string) ( $index['group'] ?? '' ) ) {
			return array();
		}
		$names = array();
		foreach ( (array) ( $index['items'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) || '' === (string) ( $item['target'] ?? '' ) ) {
				continue;
			}
			if ( '' === Assign::source( $index, $item ) || '' === Assign::rights( $index, $item ) ) {
				$names[] = (string) ( $item['name'] ?? $item['target'] );
			}
		}
		if ( ! $names ) {
			return array();
		}
		/* translators: %s: names of the pictures. */
		return array( sprintf( __( 'Enter the source and the rights of use: %s goes into the media library only with both.', 'autonewshost' ), implode( ', ', $names ) ) );
	}

	/**
	 * The token of the import in the path.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private static function token( \WP_REST_Request $request ): string {
		return (string) ( $request->get_url_params()['token'] ?? '' );
	}
}
