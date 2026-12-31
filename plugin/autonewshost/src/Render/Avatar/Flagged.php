<?php
/**
 * The answer of a service that its content check has refused a request.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

defined( 'ABSPATH' ) || exit;

/**
 * Final: the same request is refused again. The message is the plain one of the HTTP error, as
 * after every other refusal; class Refused makes the text for people.
 */
final class Flagged extends \RuntimeException {

	/**
	 * The type fal gives such a refusal, see docs/moderation.md.
	 */
	public const TYPE = 'content_policy_violation';

	/**
	 * Constructor.
	 *
	 * @param string   $message    "HTTP 422: …".
	 * @param string[] $categories Labels of the refusal, may be empty.
	 */
	public function __construct( string $message, public readonly array $categories ) {
		parent::__construct( $message );
	}

	/**
	 * The labels of an answer, null if it is no such refusal.
	 *
	 * @param mixed $detail Field "detail" of the answer.
	 * @return string[]|null
	 */
	public static function categories_of( $detail ): ?array {
		$found = null;
		foreach ( is_array( $detail ) ? $detail : array() as $entry ) {
			if ( is_array( $entry ) && self::TYPE === ( $entry['type'] ?? '' ) ) {
				$labels = is_array( $entry['categories'] ?? null ) ? array_filter( $entry['categories'], 'is_string' ) : array();
				$found  = array_values( array_unique( array_merge( $found ?? array(), $labels ) ) );
			}
		}
		return $found;
	}
}
