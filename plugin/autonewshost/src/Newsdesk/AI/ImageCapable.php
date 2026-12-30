<?php
/**
 * Optional ability of a provider: look at pictures while it answers.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsdesk\AI;

/**
 * Providers without this interface get the text only.
 */
interface ImageCapable {

	/**
	 * Like Provider::complete(), with pictures.
	 *
	 * @param string                                    $system System prompt.
	 * @param string                                    $user   User prompt.
	 * @param array<string,mixed>                       $schema JSON schema.
	 * @param array<int,array{type:string,data:string}> $images MIME type and base64 content.
	 * @return array<mixed>
	 * @throws AiException On failure; "HTTP 400" also when the chosen model takes no pictures.
	 */
	public function complete_with_images( string $system, string $user, array $schema, array $images ): array;
}
