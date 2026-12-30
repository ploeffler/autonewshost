<?php
/**
 * Imported LoRAs: small additions that teach an image model one invented person.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal;

use Autonewshost\Admin\NewsroomGuard;
use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Mirror\Vault;
use Autonewshost\Newsroom\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * One option per LoRA. Files elsewhere are checked but not copied; an uploaded file is kept here
 * and goes to fal with the first order. Callers check the rights.
 */
final class Loras {

	/**
	 * Base models with their endpoint at fal. The price always comes from fal; where fal does not
	 * tell it in advance, nothing is ordered.
	 */
	public const BASES = array(
		'flux-1'        => array(
			'label'    => 'FLUX.1 [dev]',
			'endpoint' => 'fal-ai/flux-lora',
			'licence'  => 'FLUX.1 [dev] Non-Commercial License',
		),
		'flux-2'        => array(
			'label'    => 'FLUX.2 [dev]',
			'endpoint' => 'fal-ai/flux-2/lora',
			'licence'  => 'FLUX [dev] Non-Commercial License',
		),
		'z-image-turbo' => array(
			'label'    => 'Z-Image Turbo',
			'endpoint' => 'fal-ai/z-image/turbo/lora',
			'licence'  => 'Apache 2.0',
		),
	);

	/**
	 * Any other base model: can be stored, but not used.
	 */
	public const OTHER = 'other';

	public const HUB  = 'hub';
	public const URL  = 'url';
	public const FILE = 'file';

	public const MAX_SCALE = 4;
	public const MAX_TEXT  = 100;

	private const PREFIX = 'anh_lora_';

	// Storing.

	/**
	 * Imports a LoRA.
	 *
	 * @param Actor               $actor Who imports.
	 * @param array<string,mixed> $input source (hub, url, file), address, base, base_name, trigger, scale, licence,
	 *                                   base_licence, confirmed.
	 * @param mixed               $file  Entry of $_FILES for the source "file".
	 * @return array<string,mixed>|\WP_Error Record.
	 */
	public static function import( Actor $actor, array $input, $file ) {
		$source  = NewsroomGuard::text( $input['source'] ?? '' );
		$details = self::details( $input, array() );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		if ( ! filter_var( NewsroomGuard::text( $input['confirmed'] ?? '' ), FILTER_VALIDATE_BOOLEAN ) ) {
			return self::error( __( 'Confirm that you may use this LoRA and that it shows no real person without their consent.', 'autonewshost' ) );
		}
		$address = trim( NewsroomGuard::text( $input['address'] ?? '' ) );
		$hub     = array();
		$name    = '';
		$url     = '';
		if ( self::FILE === $source ) {
			$found = LoraSource::uploaded( $file );
			$name  = is_wp_error( $found ) ? '' : $found['name'];
		} elseif ( self::HUB === $source || self::URL === $source ) {
			if ( self::HUB === $source ) {
				$hub = LoraSource::hub( $address );
				$url = is_wp_error( $hub ) ? $hub : $hub['url'];
			} else {
				$url = LoraSource::address( $address );
			}
			$found = is_wp_error( $url ) ? $url : LoraSource::look( $url );
			$name  = self::HUB === $source ? $address : ( is_wp_error( $found ) ? '' : LoraSource::label( $url ) );
		} else {
			return self::error( __( 'Choose where the LoRA comes from.', 'autonewshost' ) );
		}
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$sealed = Vault::protect( $url );
		if ( $sealed === $url && str_contains( $url, '?' ) ) {
			return self::error( __( 'This address has a part that can give access, and this server cannot store it encrypted. Use the file instead.', 'autonewshost' ) );
		}
		$details['licence'] = '' === $details['licence'] ? ( $hub['licence'] ?? '' ) : $details['licence'];
		if ( '' === $details['licence'] ) {
			return self::error( __( 'Enter the licence of the LoRA.', 'autonewshost' ) );
		}
		$stored = self::FILE === $source ? LoraSource::keep( $found['path'] ) : '';
		if ( self::FILE === $source && '' === $stored ) {
			return self::error( __( 'The file could not be stored on this server.', 'autonewshost' ) );
		}
		$record = array(
			'id'           => wp_generate_uuid4(),
			'source'       => $source,
			'name'         => $name,
			'address'      => $sealed,
			'file'         => $stored,
			'size'         => $found['size'],
			'print'        => $found['print'],
			'hint'         => '' === $found['hint'] ? ( $hub['base'] ?? '' ) : $found['hint'],
			'confirmed_by' => $actor->user_id,
			'confirmed_at' => time(),
		) + $details;
		add_option( self::PREFIX . $record['id'], $record, '', false );
		return $record;
	}

	/**
	 * Changes the details of a LoRA; the file and the confirmation stay.
	 *
	 * @param string              $id    LoRA.
	 * @param array<string,mixed> $input As for import(); what is left out stays.
	 * @return array<string,mixed>|\WP_Error Record.
	 */
	public static function change( string $id, array $input ) {
		$record  = self::get( $id );
		$details = $record ? self::details( $input, $record ) : self::gone();
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		if ( '' === $details['licence'] ) {
			return self::error( __( 'Enter the licence of the LoRA.', 'autonewshost' ) );
		}
		$record = $details + $record;
		update_option( self::PREFIX . $id, $record, false );
		return $record;
	}

	/**
	 * A stored LoRA.
	 *
	 * @param string $id LoRA.
	 * @return array<string,mixed>|null
	 */
	public static function get( string $id ): ?array {
		$record = wp_is_uuid( $id ) ? get_option( self::PREFIX . $id ) : null;
		return is_array( $record ) ? $record : null;
	}

	/**
	 * Removes a LoRA and its file here. A copy at fal stays there until it expires.
	 *
	 * @param string $id LoRA.
	 */
	public static function delete( string $id ): void {
		$record = self::get( $id );
		if ( ! $record ) {
			return;
		}
		$path = LoraSource::path( $record['file'] );
		if ( '' !== $path ) {
			wp_delete_file( $path );
		}
		LoraUpload::forget( $id );
		delete_option( self::PREFIX . $id );
	}

	/**
	 * Checked details.
	 *
	 * @param array<string,mixed> $input  Input.
	 * @param array<string,mixed> $stored Values so far.
	 * @return array{base:string,base_name:string,trigger:string,scale:float,licence:string,base_licence:string}|\WP_Error
	 */
	private static function details( array $input, array $stored ) {
		$text    = static fn( string $key, string $fallback = '' ): string => trim( sanitize_text_field( NewsroomGuard::text( $input[ $key ] ?? $stored[ $key ] ?? $fallback ) ) );
		$details = array();
		foreach ( array( 'base', 'base_name', 'trigger', 'licence', 'base_licence' ) as $key ) {
			$details[ $key ] = $text( $key );
			if ( mb_strlen( $details[ $key ] ) > self::MAX_TEXT ) {
				/* translators: %d: number of characters. */
				return self::error( sprintf( __( 'The details of the LoRA must not be longer than %d characters each.', 'autonewshost' ), self::MAX_TEXT ) );
			}
		}
		$known = self::BASES[ $details['base'] ] ?? null;
		if ( ! $known && ( self::OTHER !== $details['base'] || '' === $details['base_name'] ) ) {
			return self::error( __( 'Choose the base model of the LoRA, or enter its name.', 'autonewshost' ) );
		}
		if ( $known ) {
			$details['base_name'] = '';
		}
		if ( '' === $details['base_licence'] ) {
			$details['base_licence'] = $known['licence'] ?? '';
		}
		if ( '' === $details['base_licence'] ) {
			return self::error( __( 'Enter the licence of the base model.', 'autonewshost' ) );
		}
		$scale = str_replace( ',', '.', $text( 'scale', '1' ) );
		if ( ! is_numeric( $scale ) || $scale < 0 || $scale > self::MAX_SCALE ) {
			/* translators: %d: highest value. */
			return self::error( sprintf( __( 'The strength is a number from 0 to %d.', 'autonewshost' ), self::MAX_SCALE ) );
		}
		$details['scale'] = round( (float) $scale, 2 );
		return $details;
	}

	// Showing.

	/**
	 * A LoRA for the workspace, without its address and its place on this server.
	 *
	 * @param string $id LoRA.
	 * @return array<string,mixed>|null
	 */
	public static function describe( string $id ): ?array {
		$record = self::get( $id );
		if ( ! $record ) {
			return null;
		}
		$user   = get_userdata( $record['confirmed_by'] );
		$usable = self::usable( $id );
		return array(
			'source'       => $record['source'],
			'name'         => $record['name'],
			'size'         => $record['size'],
			'base'         => $record['base'],
			'base_name'    => self::BASES[ $record['base'] ]['label'] ?? $record['base_name'],
			'hint'         => $record['hint'],
			'suggestion'   => self::suggestion( $record['hint'] ),
			'trigger'      => $record['trigger'],
			'scale'        => $record['scale'],
			'licence'      => $record['licence'],
			'base_licence' => $record['base_licence'],
			'confirmed_by' => $user ? $user->display_name : '',
			'confirmed_at' => $record['confirmed_at'],
			'problem'      => is_wp_error( $usable ) ? $usable->get_error_message() : '',
		);
	}

	/**
	 * What the form needs to know.
	 *
	 * @return array{bases:array<string,array{label:string,licence:string}>,max_bytes:int,upload_bytes:int,hours:int}
	 */
	public static function form(): array {
		return array(
			'bases'        => array_map( static fn( array $base ): array => array_intersect_key( $base, array_flip( array( 'label', 'licence' ) ) ), self::BASES ),
			'max_bytes'    => Safetensors::MAX_BYTES,
			'upload_bytes' => LoraSource::upload_limit(),
			'hours'        => LoraUpload::HOURS,
		);
	}

	/**
	 * The base model that the head of the file probably means. Only shown, never chosen.
	 *
	 * @param string $hint Text from the head.
	 * @return string Key of BASES, or empty.
	 */
	private static function suggestion( string $hint ): string {
		$hint = strtolower( (string) preg_replace( '/[\s_-]+/', '', $hint ) );
		if ( str_contains( $hint, 'zimage' ) ) {
			return str_contains( $hint, 'turbo' ) ? 'z-image-turbo' : '';
		}
		if ( ! str_contains( $hint, 'flux' ) || str_contains( $hint, 'klein' ) || str_contains( $hint, 'kontext' ) || str_contains( $hint, 'schnell' ) ) {
			return '';
		}
		return preg_match( '/flux\.?2/', $hint ) ? 'flux-2' : 'flux-1';
	}

	// Using.

	/**
	 * A LoRA that can be used, else the reason why not.
	 *
	 * @param string $id LoRA.
	 * @return array<string,mixed>|\WP_Error Record.
	 */
	public static function usable( string $id ) {
		$record = self::get( $id );
		if ( ! $record || ( self::FILE === $record['source'] && '' === LoraSource::path( $record['file'] ) ) ) {
			return self::gone();
		}
		return isset( self::BASES[ $record['base'] ] ) ? $record : self::error( __( 'Not usable yet: ANH knows no endpoint at fal for this base model.', 'autonewshost' ) );
	}

	/**
	 * Address under which fal can load a LoRA. An uploaded file is brought to fal for that; a file
	 * elsewhere is looked at again, because it may have been replaced since it was checked.
	 *
	 * @param string     $id       LoRA.
	 * @param string     $endpoint Endpoint that was ordered.
	 * @param Connection $c        Connection.
	 * @return string|\WP_Error|null Null while the file is still on its way.
	 */
	public static function address( string $id, string $endpoint, Connection $c ) {
		$record = self::usable( $id );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( self::BASES[ $record['base'] ]['endpoint'] !== $endpoint ) {
			return self::error( __( 'The base model of the LoRA was changed after this order. Order again.', 'autonewshost' ) );
		}
		if ( self::FILE === $record['source'] ) {
			return LoraUpload::address( $id, LoraSource::path( $record['file'] ), $c );
		}
		$url   = Vault::reveal( $record['address'] );
		$found = '' === $url ? self::error( __( 'The address of the LoRA can no longer be read. Import it again.', 'autonewshost' ) ) : LoraSource::look( $url );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		return $found['print'] === $record['print'] ? $url : self::error( __( 'The file at this address has changed since it was checked. Import it again.', 'autonewshost' ) );
	}

	/**
	 * The LoRA or its file is missing.
	 */
	private static function gone(): \WP_Error {
		return self::error( __( 'This LoRA does not exist any more.', 'autonewshost' ) );
	}

	/**
	 * Error for people.
	 *
	 * @param string $text Message.
	 */
	private static function error( string $text ): \WP_Error {
		return NewsroomGuard::invalid( array( $text ) );
	}
}
