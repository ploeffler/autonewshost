<?php
/**
 * A content check has refused an order: what people are told.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

/**
 * Final: nothing is fetched or ordered again by itself, and the check is never switched off.
 */
final class Refused extends RenderException {

	/**
	 * Label of a refusal by the model's own check, which fal does not control.
	 */
	private const BY_MODEL = 'model_moderated';

	/**
	 * Builds the text.
	 *
	 * @param Flagged $flagged Answer of the service.
	 * @param string  $model   Name of the model.
	 * @param string  $request Number of the order at fal, empty if it has none.
	 */
	public static function from( Flagged $flagged, string $model, string $request = '' ): self {
		$by    = in_array( self::BY_MODEL, $flagged->categories, true ) && '' !== $model ? $model : 'fal.ai';
		$names = array(
			'harassment' => __( 'harassment', 'autonewshost' ),
			'hate'       => __( 'hate', 'autonewshost' ),
			'illicit'    => __( 'illegal content', 'autonewshost' ),
			'self-harm'  => __( 'self-harm', 'autonewshost' ),
			'sexual'     => __( 'sexual content', 'autonewshost' ),
			'violence'   => __( 'violence', 'autonewshost' ),
		);
		$found = array();
		foreach ( array_diff( $flagged->categories, array( self::BY_MODEL ) ) as $category ) {
			$found[] = $names[ $category ] ?? $category;
		}
		/* translators: %s: name of the model or of the service. */
		$text = sprintf( __( '%s refused the order at its content check.', 'autonewshost' ), $by );
		/* translators: %s: list of reasons. */
		$text .= ' ' . ( $found ? sprintf( __( 'Reason given: %s.', 'autonewshost' ), implode( ', ', $found ) ) : __( 'It gives no reason.', 'autonewshost' ) );
		/* translators: %s: name of the model or of the service. */
		$text .= ' ' . sprintf( __( 'You can change the picture or the text, set another model, or ask %s to check it.', 'autonewshost' ), $by );
		if ( '' !== $request ) {
			/* translators: %s: number of the order. */
			$text .= ' ' . sprintf( __( 'Request number at fal: %s', 'autonewshost' ), $request );
		}
		return new self( $text, 0, $flagged );
	}

	/**
	 * What is known about the cost of an order that was taken and then refused.
	 */
	public static function cost(): string {
		return __( 'ANH counts the price to be safe. Whether fal charges it is shown in the billing at fal.', 'autonewshost' );
	}
}
