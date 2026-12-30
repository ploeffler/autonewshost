<?php
/**
 * What a library of people and pictures at a graphics service must be able to do.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Fal\Shelf;

use Autonewshost\Fal\RelayError;

defined( 'ABSPATH' ) || exit;

/**
 * Kept small, so that another service can stand in for fal later. Nothing here deletes and
 * nothing starts a model. Every method throws a RelayError with a text for people.
 *
 * An entry is an array with id, mark, name, description, cover and images (addresses); a
 * collection one with id, name, description and own (whether pictures can be put into it).
 */
interface Provider {

	/**
	 * Uploads a picture.
	 *
	 * @param int $attachment Attachment.
	 * @return string Address at the service.
	 * @throws RelayError If it fails.
	 */
	public function upload( int $attachment ): string;

	/**
	 * Uploads a picture in a form every video model takes: a smaller JPEG if need be.
	 *
	 * @param int $attachment Attachment.
	 * @return string Address at the service.
	 * @throws RelayError If it fails.
	 */
	public function upload_fitting( int $attachment ): string;

	/**
	 * One entry.
	 *
	 * @param string $id Id at the service.
	 * @return array{id:string,mark:string,name:string,description:string,cover:string,images:string[]}|null Null if it is gone.
	 * @throws RelayError If there is no usable answer.
	 */
	public function entry( string $id ): ?array;

	/**
	 * The entry that carries a mark.
	 *
	 * @param string $mark Mark given to create().
	 * @return array{entry:array<string,mixed>|null,complete:bool} `complete` is false if not all entries could be looked through.
	 * @throws RelayError If there is no usable answer.
	 */
	public function find( string $mark ): array;

	/**
	 * The collection whose description carries a mark.
	 *
	 * @param string $mark Mark in the description.
	 * @return array{collection:array{id:string,name:string,description:string,own:bool}|null,complete:bool} `complete` is false if not all could be looked through.
	 * @throws RelayError If there is no usable answer.
	 */
	public function find_collection( string $mark ): array;

	/**
	 * Makes an entry.
	 *
	 * @param string   $mark        Mark by which find() knows it again.
	 * @param string   $name        Name.
	 * @param string   $description Description.
	 * @param string[] $images      Addresses, the first one is the cover.
	 * @return array<string,mixed> The entry.
	 * @throws RelayError If it fails or the outcome is unclear.
	 */
	public function create( string $mark, string $name, string $description, array $images ): array;

	/**
	 * Changes an entry; what is left out stays.
	 *
	 * @param string              $id     Id at the service.
	 * @param array<string,mixed> $fields name, description, images, cover.
	 * @return array<string,mixed> The entry.
	 * @throws RelayError If it fails or the outcome is unclear.
	 */
	public function update( string $id, array $fields ): array;

	/**
	 * All collections.
	 *
	 * @return array{items:array<int,array{id:string,name:string,description:string,own:bool}>,complete:bool}
	 * @throws RelayError If there is no usable answer.
	 */
	public function collections(): array;

	/**
	 * One collection.
	 *
	 * @param string $id Id at the service.
	 * @return array{id:string,name:string,description:string,own:bool}|null Null if it is gone.
	 * @throws RelayError If there is no usable answer.
	 */
	public function collection( string $id ): ?array;

	/**
	 * Makes a collection.
	 *
	 * @param string $name        Name.
	 * @param string $description Description.
	 * @param string $within      Id of the collection it lies in, empty for none.
	 * @return array{id:string,name:string,description:string,own:bool}
	 * @throws RelayError If it fails or the outcome is unclear.
	 */
	public function create_collection( string $name, string $description, string $within = '' ): array;

	/**
	 * Changes the description of a collection.
	 *
	 * @param string $id          Id at the service.
	 * @param string $description Description.
	 * @return array{id:string,name:string,description:string,own:bool}
	 * @throws RelayError If it fails or the outcome is unclear.
	 */
	public function describe_collection( string $id, string $description ): array;

	/**
	 * Makes an uploaded picture a picture of the library, in a collection. Asked twice, it stays one.
	 *
	 * @param string        $url        Address at the service.
	 * @param string        $collection Id of the collection.
	 * @param callable|null $saved      Called with the reference if the picture is in the library
	 *                                  before it is in the collection.
	 * @return string Reference for add().
	 * @throws RelayError If it fails or the outcome is unclear.
	 */
	public function register( string $url, string $collection, ?callable $saved = null ): string;

	/**
	 * Puts a picture of the library into a further collection.
	 *
	 * @param string $picture    Reference from register().
	 * @param string $collection Id of the collection.
	 * @throws RelayError If it fails or the outcome is unclear.
	 */
	public function add( string $picture, string $collection ): void;
}
