<?php
/**
 * An episode lacks something in the settings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Avatar;

use Autonewshost\Render\Core\RenderException;

defined( 'ABSPATH' ) || exit;

/**
 * Found before anything is ordered, and somebody can add it: then the same episode can be made.
 */
final class Missing extends RenderException {

	public const VOICE   = 'voice';
	public const PICTURE = 'picture';
	public const PRICE   = 'price';

	/**
	 * Beginning of the reason a job waits with, see Startbild\Production::WAITS.
	 */
	public const WAITS = 'missing: avatar service';

	/**
	 * Constructor.
	 *
	 * @param string $what    One of the constants.
	 * @param string $name    Who lacks it, empty if it is nobody's.
	 * @param string $message Reason.
	 */
	public function __construct( public readonly string $what, public readonly string $name, string $message ) {
		parent::__construct( $message );
	}
}
