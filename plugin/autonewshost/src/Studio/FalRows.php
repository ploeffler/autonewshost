<?php
/**
 * What is known about the entries of a studio in the fal library, and what they should be.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Studio;

use Autonewshost\Newsdesk\Connections\Connection;
use Autonewshost\Newsdesk\Mirror\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * One meta entry per studio and entry, with a row for each fal connection, because ids of one
 * account mean nothing in another. Up to version 1.2 there was one row without a connection.
 */
final class FalRows {

	/**
	 * Key of the entry for the room, next to the keys of the scenes.
	 */
	public const ENVIRONMENT = 'environment';

	public const NONE    = 'none';
	public const UNCLEAR = 'unclear';
	public const LINKED  = 'linked';
	public const GONE    = 'gone';
	public const FOREIGN = 'foreign';

	private const META = '_anh_studio_fal_';

	private const MAX_NAME = 255;
	private const MAX_TEXT = 2000;

	/**
	 * Names of the scenes at fal. Like the viewpoints they are not translated, because the
	 * entry must not change with the language of the person who clicks.
	 */
	private const NAMES = array(
		'total'    => 'Wide view',
		'desk'     => 'Desk',
		'screen'   => 'Desk with screen',
		'pair'     => 'Desk for two',
		'talk'     => 'Conversation',
		'round'    => 'Discussion round',
		'close'    => 'Close view',
		'breaking' => 'Breaking news',
	);

	/**
	 * Keys of all possible entries.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array( self::ENVIRONMENT, ...Repository::SCENES );
	}

	/**
	 * What follows the name of the studio in the name of an entry.
	 *
	 * @param string $key Entry.
	 */
	public static function suffix( string $key ): string {
		return self::ENVIRONMENT === $key ? '' : ' – ' . self::NAMES[ $key ];
	}

	/**
	 * Scene whose picture an entry shows. The room is shown by the wide view, else by the desk.
	 *
	 * @param array<string,mixed> $studio Studio.
	 * @param string              $key    Entry.
	 */
	public static function scene( array $studio, string $key ): string {
		if ( self::ENVIRONMENT !== $key ) {
			return $key;
		}
		return empty( $studio['scenes']['total']['id'] ) ? 'desk' : 'total';
	}

	/**
	 * What an entry should be.
	 *
	 * @param array<string,mixed> $studio Studio.
	 * @param string              $key    Entry.
	 * @return array{name:string,description:string,attachment:int,picture:string,text:string}|null Null without a picture.
	 */
	public static function wanted( array $studio, string $key ): ?array {
		$scenes     = $studio['scenes'] ?? array();
		$attachment = (int) ( $scenes[ self::scene( $studio, $key ) ]['id'] ?? 0 );
		$file       = $attachment ? (string) get_attached_file( $attachment ) : '';
		if ( ! is_file( $file ) ) {
			return null;
		}
		$texts = array( $studio['environment'], $studio['style_text'] );
		if ( self::ENVIRONMENT !== $key ) {
			array_unshift( $texts, '' === $scenes[ $key ]['prompt'] ? Scenes::VIEWPOINTS[ $key ] : $scenes[ $key ]['prompt'] );
		}
		$name        = mb_substr( $studio['title'] . self::suffix( $key ), 0, self::MAX_NAME );
		$description = mb_substr( implode( "\n", array_filter( $texts, static fn( string $text ): bool => '' !== $text ) ), 0, self::MAX_TEXT );
		return array(
			'name'        => $name,
			'description' => $description,
			'attachment'  => $attachment,
			'picture'     => $attachment . ':' . filesize( $file ),
			'text'        => self::text( $name, $description ),
		);
	}

	/**
	 * Fingerprint of name and description.
	 *
	 * @param string $name        Name.
	 * @param string $description Description.
	 */
	public static function text( string $name, string $description ): string {
		return md5( $name . "\n" . $description );
	}

	/**
	 * Whether the entry at fal has the present name, description and picture.
	 *
	 * @param array<string,mixed> $stored What is known.
	 * @param array<string,mixed> $wanted What it should be.
	 */
	public static function same( array $stored, array $wanted ): bool {
		return $stored['text'] === $wanted['text'] && $stored['picture'] === $wanted['picture'];
	}

	/**
	 * Names of the entries that are at fal, as far as known, for the question what happens to them.
	 *
	 * @param array<string,mixed> $studio Studio.
	 * @return array<string,string> By key.
	 */
	public static function kept( array $studio ): array {
		$names = array();
		foreach ( self::keys() as $key ) {
			foreach ( self::all( $studio['id'], $key ) as $row ) {
				if ( in_array( $row['state'], array( self::LINKED, self::UNCLEAR ), true ) ) {
					$names[ $key ] = $studio['title'] . self::suffix( $key );
				}
			}
		}
		return $names;
	}

	/**
	 * What is known about an entry.
	 *
	 * @param int        $id  Studio.
	 * @param string     $key Entry.
	 * @param Connection $c   Connection.
	 * @return array<string,mixed> As from blank().
	 */
	public static function read( int $id, string $key, Connection $c ): array {
		$rows = self::all( $id, $key );
		return $rows[ $c->id ] ?? $rows[''] ?? self::blank();
	}

	/**
	 * What is known about the same entry with other connections. They may lead to the same account.
	 *
	 * @param int        $id  Studio.
	 * @param string     $key Entry.
	 * @param Connection $c   Connection.
	 * @return array<string,array<string,mixed>> By connection.
	 */
	public static function others( int $id, string $key, Connection $c ): array {
		return array_diff_key( self::all( $id, $key ), array( $c->id => true ) );
	}

	/**
	 * Notes what is known about an entry.
	 *
	 * @param int                 $id  Studio.
	 * @param string              $key Entry.
	 * @param Connection          $c   Connection.
	 * @param array<string,mixed> $row As from read().
	 */
	public static function write( int $id, string $key, Connection $c, array $row ): void {
		$rows = self::all( $id, $key );
		unset( $rows[''] ); // The connection it is read for has it now.
		$rows[ $c->id ] = $row;
		update_post_meta( $id, self::META . $key, wp_slash( $rows ) );
	}

	/**
	 * All rows of an entry.
	 *
	 * @param int    $id  Studio.
	 * @param string $key Entry.
	 * @return array<string,array<string,mixed>> By connection; an old row whose connection is unknown has the key ''.
	 */
	private static function all( int $id, string $key ): array {
		$rows = get_post_meta( $id, self::META . $key, true );
		$rows = is_array( $rows ) ? $rows : array();
		if ( is_string( $rows['state'] ?? null ) ) {
			$upload       = json_decode( Vault::reveal( (string) ( $rows['upload'] ?? '' ) ), true );
			$upload       = is_array( $upload ) ? $upload : array();
			$rows['file'] = isset( $upload['url'] ) ? md5( (string) $upload['url'] ) : '';
			$rows         = array( (string) ( $upload['connection'] ?? '' ) => array_intersect_key( $rows, self::blank() ) );
		}
		return array_map( static fn( array $row ): array => $row + self::blank(), array_filter( $rows, 'is_array' ) );
	}

	/**
	 * Nothing known.
	 *
	 * @return array<string,mixed>
	 */
	private static function blank(): array {
		return array(
			'state'   => self::NONE,
			'id'      => '',      // Id at fal.
			'mark'    => '',      // In its metadata, to know it again.
			'text'    => '',      // Name and description sent the last time, from text().
			'picture' => '',      // Attachment and size of the picture sent the last time.
			'asset'   => '',      // That picture at fal.
			'file'    => '',      // Hash of its address.
			'at'      => 0,       // When making the entry was sent.
			'remote'  => '',      // Fingerprint of the entry as left the last time; empty for one of version 1.2.
			'trying'  => array(), // A change whose outcome is unclear.
			'theirs'  => array(), // What fal has instead, if it was changed there.
			'fault'   => '',      // Why the last transfer of this entry failed.
		);
	}
}
