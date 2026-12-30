<?php
/**
 * Tools of the MCP server of fal as the doubles describe them.
 *
 * @package Autonewshost
 */

/**
 * In the form the server describes them, shortened to what matters, and some that must never be
 * called.
 */
final class McpTools {

	/**
	 * All tools.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		$form  = static fn( string $operation, array $fields, array $required ): array => array(
			'type'       => 'object',
			'properties' => array_fill_keys( $fields, array( 'type' => 'string' ) ) + array( 'operation' => array( 'const' => $operation ) ),
			'required'   => array( ...$required, 'operation' ),
		);
		$tool  = static fn( string $name, array ...$forms ): array => array(
			'name'        => $name,
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'request'     => array( 'anyOf' => $forms ),
					'user_intent' => array( 'type' => 'string' ),
				),
				'required'   => array( 'request' ),
			),
		);
		$types = array( 'enum' => array( 'character', 'prop', 'environment', 'style', 'scene' ) );
		$list  = $form( 'list_entities', array( 'limit', 'offset' ), array() );

		$list['properties']['types'] = array( 'items' => $types );

		$create = $form( 'create_entity', array( 'name', 'description', 'handle', 'referenceImages', 'coverImageUrl', 'metadata' ), array( 'type', 'name', 'referenceImages' ) );

		$create['properties']['type'] = $types;

		$save = $form( 'save_asset', array( 'url' ), array( 'url' ) );

		$save['properties']['type'] = array( 'enum' => array( 'image', 'video', 'audio', '3d' ) );
		return array(
			$tool( 'run_model', $form( 'run', array( 'input' ), array( 'input' ) ) ),
			$tool(
				'library_search',
				$form( 'search_assets', array( 'q', 'collectionId', 'mediaTypes', 'limit', 'cursor' ), array() ),
				$list,
				$form( 'get_entity', array( 'id' ), array( 'id' ) ),
				$form( 'list_collections', array( 'limit', 'offset' ), array() )
			),
			$tool(
				'library_create',
				$save,
				$create,
				$form( 'create_collection', array( 'name', 'description', 'parentCollectionId' ), array( 'name' ) ),
				$form( 'set_collection_asset', array( 'collectionId', 'assetRecordId', 'included' ), array( 'collectionId', 'assetRecordId', 'included' ) )
			),
			$tool(
				'library_update',
				$form( 'update_entity', array( 'id', 'name', 'description', 'handle', 'referenceImages', 'coverImageUrl', 'metadata' ), array( 'id' ) ),
				$form( 'update_collection', array( 'id', 'name', 'description' ), array( 'id' ) ),
				$form( 'delete_entity', array( 'id' ), array( 'id' ) )
			),
		);
	}
}
