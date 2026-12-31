<?php
/**
 * One tool an MCP server offers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Name, description and input schema of a tool (read-only value).
 */
final class Tool {

	/**
	 * Tool name.
	 *
	 * @var string
	 */
	public string $name;

	/**
	 * Description for the model.
	 *
	 * @var string
	 */
	public string $description;

	/**
	 * JSON schema of the arguments.
	 *
	 * @var array<string,mixed>
	 */
	public array $schema;

	/**
	 * What the server says about reading only (annotation readOnlyHint), null without it. A hint only.
	 *
	 * @var bool|null
	 */
	public ?bool $read_only;

	/**
	 * What the server says about destroying data (annotation destructiveHint), null without it. A hint only.
	 *
	 * @var bool|null
	 */
	public ?bool $destructive;

	/**
	 * Constructor.
	 *
	 * @param string              $name        Name.
	 * @param string              $description Description.
	 * @param array<string,mixed> $schema      Input schema.
	 * @param bool|null           $read_only   Hint of the server.
	 * @param bool|null           $destructive Hint of the server.
	 */
	public function __construct( string $name, string $description = '', array $schema = array(), ?bool $read_only = null, ?bool $destructive = null ) {
		$this->read_only   = $read_only;
		$this->destructive = $destructive;
		$this->name        = $name;
		$this->description = $description;
		$this->schema      = $schema ? $schema : array(
			'type'       => 'object',
			'properties' => new \stdClass(),
		);
	}

	/**
	 * Builds a tool from an entry of a tools/list answer.
	 *
	 * @param mixed $entry Decoded entry.
	 */
	public static function from_array( $entry ): ?self {
		if ( ! is_array( $entry ) || '' === (string) ( $entry['name'] ?? '' ) ) {
			return null;
		}
		$schema = isset( $entry['inputSchema'] ) && is_array( $entry['inputSchema'] ) ? $entry['inputSchema'] : array();
		$hints  = isset( $entry['annotations'] ) && is_array( $entry['annotations'] ) ? $entry['annotations'] : array();
		return new self(
			(string) $entry['name'],
			(string) ( $entry['description'] ?? '' ),
			$schema,
			isset( $hints['readOnlyHint'] ) ? (bool) $hints['readOnlyHint'] : null,
			isset( $hints['destructiveHint'] ) ? (bool) $hints['destructiveHint'] : null
		);
	}
}
