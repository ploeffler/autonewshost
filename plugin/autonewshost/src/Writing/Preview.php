<?php
/**
 * Shows what a style does to a text.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Writing;

use Autonewshost\Ai\Gateway;
use Autonewshost\I18n\Language;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Script\Writer;
use Autonewshost\Selection\Item;
use Autonewshost\Selection\Selection;
use Autonewshost\Source\ArrayEventSource;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\SourceRef;

defined( 'ABSPATH' ) || exit;

/**
 * Writes one invented story, always the same, with the writer and the fact guard of the real
 * shows. Nothing is stored.
 */
final class Preview {

	private const SPEAKER = 1;

	/**
	 * The invented story; every language but German gets the English one as material.
	 */
	private const STORY = array(
		'de' => array(
			'title'   => 'Neue Radbrücke in Musterstadt ist offen',
			'claims'  => array(
				'In Musterstadt ist die neue Radbrücke über die Muster offen.',
				'Der Bau hat 14 Monate gedauert und 2 Millionen Euro gekostet.',
				'Die Stadt rechnet mit 3000 Radfahrern am Tag.',
			),
			'sources' => array( 'Stadt Musterstadt', 'Musterstädter Zeitung' ),
		),
		'en' => array(
			'title'   => 'New cycle bridge in Sampletown is open',
			'claims'  => array(
				'The new cycle bridge over the river Sample is open in Sampletown.',
				'Construction took 14 months and cost 2 million euros.',
				'The city expects 3000 cyclists a day.',
			),
			'sources' => array( 'City of Sampletown', 'Sampletown Gazette' ),
		),
	);

	/**
	 * The story in one style.
	 *
	 * @param Gateway              $gateway  AI access.
	 * @param array<string,string> $style    Style of the newsroom, see Repository::STYLE_FIELDS.
	 * @param string               $speaking Way of speaking of the presenter, may be empty.
	 * @param string               $language Language of the newsroom.
	 * @return array{text:string,rejected:string[],source:bool}|\WP_Error `rejected`: what the fact
	 *         guard found in drafts; `source`: the text is the wording of the material.
	 */
	public static function write( Gateway $gateway, array $style, string $speaking, string $language ) {
		$language = Language::of( $language );
		$story    = self::STORY[ $language ] ?? self::STORY['en'];
		$summary  = implode( ' ', $story['claims'] );
		$event    = new Event( 1, title: $story['title'], summary: $summary, status: 'checked', rating: 'multiple', publisher_count: 2, language: isset( self::STORY[ $language ] ) ? $language : 'en' );
		$claims   = array();
		foreach ( $story['claims'] as $i => $text ) {
			$claims[] = new Claim( $i + 1, 1, position: $i, text: $text, rating: 'multiple' );
		}
		$sources = array();
		foreach ( $story['sources'] as $i => $name ) {
			$sources[] = new SourceRef( $i + 1, publisher: $name, secured: 0 === $i );
		}
		$writer = new Writer(
			new ArrayEventSource( array( $event ), array( 1 => $claims ), array( 1 => $sources ) ),
			$gateway,
			static fn(): array => $style,
			static fn(): string => $speaking
		);
		$script = $writer->write(
			new Selection( array( new Item( $event, '', 30 ) ) ),
			array(
				'format'   => 'short',
				'language' => $language,
				'speakers' => array( self::SPEAKER ),
			)
		);
		if ( Script::WAITING === $script->status ) {
			return Service::failed();
		}
		foreach ( $script->segments as $segment ) {
			if ( 'story' === $segment->type ) {
				return array(
					'text'     => $segment->text,
					'rejected' => self::rejected( $script ),
					'source'   => Segment::ORIGIN_AI !== $segment->origin,
				);
			}
		}
		return Service::error( __( 'The AI did not write a usable text for the preview.', 'autonewshost' ) );
	}

	/**
	 * What the fact guard found in the drafts.
	 *
	 * @param Script $script Script.
	 * @return string[]
	 */
	private static function rejected( Script $script ): array {
		$found = array();
		foreach ( array_column( $script->notes, 'note' ) as $note ) {
			// Other notes are failures of the service and may name connections.
			if ( str_starts_with( $note, 'rejected: ' ) ) {
				$found = array_merge( $found, explode( ', ', substr( $note, 10 ) ) );
			}
		}
		return array_values( array_unique( $found ) );
	}
}
