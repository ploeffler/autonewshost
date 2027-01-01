<?php
/**
 * A saying written by a model.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

use Autonewshost\Ai\Gateway;
use Autonewshost\Ai\GatewayException;
use Autonewshost\Ai\LimitReached;
use Autonewshost\Ai\Request;
use Autonewshost\Ai\Unavailable;

defined( 'ABSPATH' ) || exit;

/**
 * Models invent quotations and hang them on people who never said them, so a model only ever writes
 * a new saying: no name of a person, no "old proverb", no farm rule as if it were handed down. A
 * written saying waits for a person before it goes on air, and its block says that a model wrote it.
 */
final class Model {

	public const PURPOSE = 'saying_writing';

	/**
	 * What the model is told. The rules are the ones of the issue: a new saying, no person, no
	 * claim of being old, and nothing that judges or attacks a person or a group.
	 */
	public const SYSTEM = 'You write one short saying for a daily clip. It must be new wording of your own, at most 25 words. Never name a person, never quote anybody, and never present the text as an old proverb, a farm rule or something handed down. No jokes about a real person and nothing that disparages a group of people. Answer with JSON: {"saying": "..."}';

	/**
	 * Constructor.
	 *
	 * @param Gateway $gateway AI access.
	 */
	public function __construct( private readonly Gateway $gateway ) {}

	/**
	 * Writes one saying and keeps it in the collection, where it waits for a person.
	 *
	 * @param int    $newsroom_id Newsroom, 0 for none.
	 * @param string $language    Language of the episode.
	 * @return Saying|\WP_Error
	 */
	public function write( int $newsroom_id, string $language ) {
		try {
			$answer = $this->gateway->complete(
				new Request(
					self::PURPOSE,
					sprintf(
						/* translators: %s: language of the episode. */
						__( 'Write one saying of the day in the language %s.', 'autonewshost' ),
						$language
					),
					self::SYSTEM,
					array(
						'type'       => 'object',
						'properties' => array( 'saying' => array( 'type' => 'string' ) ),
						'required'   => array( 'saying' ),
					),
					'write',
					0,
					0,
					$newsroom_id
				)
			);
		} catch ( LimitReached | Unavailable $error ) {
			throw $error;
		} catch ( GatewayException $error ) {
			return new \WP_Error( 'anh_saying_ai', __( 'The model did not answer.', 'autonewshost' ) );
		}
		$text = trim( (string) ( $answer->data['saying'] ?? $answer->text ?? '' ) );
		$text = (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) );
		$text = trim( $text, " \t\n\r\0\x0B\"„“”'»«" );
		if ( mb_strlen( $text ) < 10 || mb_strlen( $text ) > Import::MAX_TEXT ) {
			return new \WP_Error( 'anh_saying_ai_length', __( 'The model did not write a saying of the right length.', 'autonewshost' ) );
		}
		$names = Names::found( $text );
		if ( $names ) {
			return new \WP_Error(
				'anh_saying_ai_name',
				sprintf(
					/* translators: %s: names found in the text. */
					__( 'The model named a person (%s). Such a saying is not taken over.', 'autonewshost' ),
					implode( ', ', $names )
				)
			);
		}
		$saying = new Saying(
			0,
			$text,
			Saying::KIND_AI,
			'de',
			__( 'Written by a model of this plugin', 'autonewshost' ),
			__( 'New wording, no foreign source; the model is named in the episode', 'autonewshost' ),
			'ai'
		);
		if ( Store::by_text( $text ) ) {
			return new \WP_Error( 'anh_saying_ai_known', __( 'The model wrote a saying that the collection already has.', 'autonewshost' ) );
		}
		$id = Store::add( $saying, false );
		if ( ! $id ) {
			return new \WP_Error( 'anh_saying_ai_store', __( 'The saying could not be kept.', 'autonewshost' ) );
		}
		return Store::find( $id ) ?? $saying;
	}

	/**
	 * Whether a written saying may go on air.
	 *
	 * @param Saying $saying Saying.
	 */
	public static function released( Saying $saying ): bool {
		return Saying::KIND_AI !== $saying->kind || $saying->approved;
	}
}
