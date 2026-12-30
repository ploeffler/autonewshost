<?php
/**
 * Invitations in the WordPress tools for exporting and erasing personal data.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Einladung;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the invitations to an address. The export has neither links nor codes.
 */
final class PersonalData {

	private const KEY = 'autonewshost-invitations';

	/**
	 * Filter `wp_privacy_personal_data_exporters`.
	 *
	 * @param mixed $exporters Exporters.
	 * @return array<string,mixed>
	 */
	public static function exporters( $exporters ): array {
		return array(
			self::KEY => array(
				'exporter_friendly_name' => __( 'Autonewshost: invitations', 'autonewshost' ),
				'callback'               => array( self::class, 'export' ),
			),
		) + (array) $exporters;
	}

	/**
	 * Filter `wp_privacy_personal_data_erasers`.
	 *
	 * @param mixed $erasers Erasers.
	 * @return array<string,mixed>
	 */
	public static function erasers( $erasers ): array {
		return array(
			self::KEY => array(
				'eraser_friendly_name' => __( 'Autonewshost: invitations', 'autonewshost' ),
				'callback'             => array( self::class, 'erase' ),
			),
		) + (array) $erasers;
	}

	/**
	 * Invitations to an address.
	 *
	 * @param mixed $email Address.
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public static function export( $email ): array {
		$data = array();
		foreach ( Store::to( (string) $email ) as $invitation ) {
			$fields = array(
				__( 'E-mail address', 'autonewshost' ) => $invitation->email,
				__( 'Newsroom', 'autonewshost' )       => Mail::newsroom( $invitation ),
				__( 'Role', 'autonewshost' )           => Mail::role( $invitation->role ),
				__( 'Message', 'autonewshost' )        => $invitation->message,
				__( 'Language', 'autonewshost' )       => $invitation->language,
				__( 'Sent', 'autonewshost' )           => gmdate( 'Y-m-d H:i:s', $invitation->sent ) . ' UTC',
				__( 'State', 'autonewshost' )          => $invitation->state,
			);
			$rows   = array();
			foreach ( $fields as $name => $value ) {
				$rows[] = array(
					'name'  => $name,
					'value' => esc_html( $value ),
				);
			}
			$data[] = array(
				'group_id'    => self::KEY,
				'group_label' => __( 'Invitations to a newsroom', 'autonewshost' ),
				'item_id'     => 'invitation-' . $invitation->id,
				'data'        => $rows,
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Deletes the invitations to an address, also those that wait.
	 *
	 * @param mixed $email Address.
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public static function erase( $email ): array {
		$removed  = false;
		$retained = false;
		foreach ( Store::to( (string) $email ) as $invitation ) {
			$deleted  = Store::delete( $invitation->id );
			$removed  = $removed || $deleted;
			$retained = $retained || ! $deleted;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
