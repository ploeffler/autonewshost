<?php
/**
 * REST routes of the wardrobe and of the outfit assistant.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsroom\Actor;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Rest\Controller;
use Autonewshost\Roles\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Everything belongs to one presenter and needs the right to manage the staff of their newsroom.
 * The routes sit next to those of the assistant "Create anchor"; a draft is a UUID and can never
 * be taken for the number of a person.
 */
final class WardrobeApi extends Controller {

	/**
	 * Where the wardrobe lives under the namespace of the plugin.
	 */
	public const PATH = '/redaktion/anchor/garderobe';

	/**
	 * Pictures a template may be.
	 */
	private const IMAGES = array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'webp'     => 'image/webp',
	);

	/**
	 * Routes: method, path, right, method of this class.
	 *
	 * @return array<int,array{0:string,1:string,2:string,3:string}>
	 */
	public static function routes(): array {
		$one = self::PATH . '/(?P<member>\d+)';
		return array(
			array( 'GET', $one, Capabilities::MANAGE_STAFF, 'show' ),
			array( 'POST', $one . '/hochladen', Capabilities::MANAGE_STAFF, 'upload' ),
			array( 'DELETE', $one . '/vorlage/(?P<file>\d+)', Capabilities::MANAGE_STAFF, 'remove_template' ),
			array( 'POST', $one . '/beschreiben', Capabilities::MANAGE_STAFF, 'describe' ),
			array( 'POST', $one . '/preis', Capabilities::MANAGE_STAFF, 'price' ),
			array( 'POST', $one . '/bild', Capabilities::MANAGE_STAFF, 'order' ),
			array( 'POST', $one . '/bild/(?P<job>[0-9a-f-]{36})', Capabilities::MANAGE_STAFF, 'fetch' ),
			array( 'POST', $one . '/speichern', Capabilities::MANAGE_STAFF, 'save' ),
			array( 'POST', $one . '/regeln', Capabilities::MANAGE_STAFF, 'rules' ),
			array( 'DELETE', $one . '/eintrag/(?P<entry>[0-9a-f-]{36})', Capabilities::MANAGE_STAFF, 'remove' ),
		);
	}

	/**
	 * The wardrobe of a presenter.
	 *
	 * @param Actor|null       $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function show( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		return is_wp_error( $member ) ? $member : OutfitAssistant::state( $actor, $member );
	}

	/**
	 * Takes pictures of clothes, form field "file" each, with the confirmation in "confirmed".
	 *
	 * @param Actor|null       $actor   Who uploads.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function upload( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		if ( ! rest_sanitize_boolean( NewsroomGuard::text( self::input( $request )['confirmed'] ?? '' ) ) ) {
			return NewsroomGuard::invalid( array( __( 'Confirm that you have the rights to the picture of the clothes and that it shows no real person without their consent.', 'autonewshost' ) ) );
		}
		$files = self::pictures( $request );
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		$state = OutfitAssistant::state( $actor, $member );
		foreach ( $files as $file ) {
			$state = OutfitAssistant::upload( $actor, $member, $file );
			if ( is_wp_error( $state ) ) {
				return $state;
			}
		}
		return $state;
	}

	/**
	 * Deletes a picture of clothes.
	 *
	 * @param Actor|null       $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function remove_template( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		return is_wp_error( $member ) ? $member : OutfitAssistant::remove_template( $actor, $member, (int) ( $request->get_url_params()['file'] ?? 0 ) );
	}

	/**
	 * Lets the text AI describe the clothes: "template".
	 *
	 * @param Actor|null       $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function describe( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		return is_wp_error( $member ) ? $member : OutfitAssistant::describe( $actor, $member, absint( NewsroomGuard::text( self::input( $request )['template'] ?? 0 ) ) );
	}

	/**
	 * Price of an outfit: template, description and logos.
	 *
	 * @param Actor|null       $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function price( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		return is_wp_error( $member ) ? $member : OutfitAssistant::price( $member, self::input( $request ) );
	}

	/**
	 * Orders the outfit.
	 *
	 * @param Actor|null       $actor   Who orders.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function order( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		return is_wp_error( $member ) ? $member : OutfitAssistant::order( $actor, $member, self::input( $request ) );
	}

	/**
	 * Fetches the picture of a failed order again, free of charge.
	 *
	 * @param Actor|null       $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function fetch( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		return is_wp_error( $member ) ? $member : OutfitAssistant::again( $actor, $member, (string) ( $request->get_url_params()['job'] ?? '' ) );
	}

	/**
	 * Puts an outfit into the wardrobe: name, description, occasion, shows, image and source.
	 *
	 * @param Actor|null       $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		return is_wp_error( $member ) ? $member : OutfitAssistant::save( $actor, $member, self::input( $request ) );
	}

	/**
	 * Rules of the wardrobe and how the next outfit is chosen: "rules" and "way".
	 *
	 * @param Actor|null       $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function rules( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		return is_wp_error( $member ) ? $member : OutfitAssistant::rules( $actor, $member, self::input( $request ) );
	}

	/**
	 * Takes an outfit out of the wardrobe.
	 *
	 * @param Actor|null       $actor   Who acts.
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function remove( ?Actor $actor, \WP_REST_Request $request ) {
		$member = self::person( $actor, $request );
		return is_wp_error( $member ) ? $member : OutfitAssistant::remove( $actor, $member, (string) ( $request->get_url_params()['entry'] ?? '' ) );
	}

	/**
	 * The presenter of the path, if the actor manages their newsroom.
	 *
	 * @param Actor|null       $actor   Who asks.
	 * @param \WP_REST_Request $request Request.
	 * @return StaffMember|\WP_Error
	 */
	private static function person( ?Actor $actor, \WP_REST_Request $request ) {
		if ( ! $actor ) {
			return self::missing();
		}
		$member = Repository::member( (int) ( $request->get_url_params()['member'] ?? 0 ) );
		if ( ! $member ) {
			return self::missing();
		}
		$denied = NewsroomGuard::deny( $actor, Capabilities::MANAGE_STAFF, $member->newsroom_id );
		return $denied ? $denied : $member;
	}

	/**
	 * The checked pictures of clothes of a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<int,array{name:string,tmp_name:string}>|\WP_Error
	 */
	private static function pictures( \WP_REST_Request $request ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$files = $request->get_file_params();
		$list  = array();
		foreach ( array( 'file', 'files' ) as $name ) {
			if ( ! isset( $files[ $name ] ) ) {
				continue;
			}
			foreach ( self::entries( $files[ $name ] ) as $entry ) {
				$checked = self::picture( $entry );
				if ( is_wp_error( $checked ) ) {
					return $checked;
				}
				$list[] = $checked;
			}
		}
		return $list ? $list : NewsroomGuard::invalid( array( __( 'The picture did not arrive. It may be too large.', 'autonewshost' ) ) );
	}

	/**
	 * One entry or a list of entries of $_FILES.
	 *
	 * @param mixed $file Entry.
	 * @return array<int,array<string,mixed>>
	 */
	private static function entries( mixed $file ): array {
		if ( ! is_array( $file ) ) {
			return array();
		}
		// A list of pictures arrives with arrays in every field.
		return is_array( $file['name'] ?? null ) ? self::listed( $file ) : array( $file );
	}

	/**
	 * A list of pictures from the arrays of $_FILES.
	 *
	 * @param array<string,mixed> $file Entry.
	 * @return array<int,array<string,mixed>>
	 */
	private static function listed( array $file ): array {
		$list = array();
		foreach ( array_keys( (array) $file['name'] ) as $index ) {
			$list[] = array(
				'name'     => $file['name'][ $index ] ?? '',
				'type'     => $file['type'][ $index ] ?? '',
				'tmp_name' => $file['tmp_name'][ $index ] ?? '',
				'error'    => $file['error'][ $index ] ?? UPLOAD_ERR_NO_FILE,
				'size'     => $file['size'][ $index ] ?? 0,
			);
		}
		return $list;
	}

	/**
	 * Checks one uploaded picture.
	 *
	 * @param array<string,mixed> $file Entry of $_FILES.
	 * @return array{name:string,tmp_name:string}|\WP_Error
	 */
	private static function picture( array $file ) {
		if ( ! is_string( $file['tmp_name'] ?? null ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return NewsroomGuard::invalid( array( __( 'The picture did not arrive. It may be too large.', 'autonewshost' ) ) );
		}
		$name = sanitize_file_name( NewsroomGuard::text( $file['name'] ?? '' ) );
		$type = wp_check_filetype_and_ext( $file['tmp_name'], $name, self::IMAGES );
		if ( ! $type['type'] || ! wp_getimagesize( $file['tmp_name'] ) ) {
			return NewsroomGuard::invalid( array( __( 'Choose a picture in the format JPEG, PNG or WebP.', 'autonewshost' ) ) );
		}
		return array(
			'name'     => $type['proper_filename'] ? $type['proper_filename'] : $name,
			'tmp_name' => $file['tmp_name'],
		);
	}
}
