<?php
/**
 * Changes a script by hand.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\Disclosure\Label;
use Autonewshost\I18n\Profile;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Selection\Blocklist;
use Autonewshost\Show\Focus;
use Autonewshost\Source\Claim;
use Autonewshost\Source\EventSource;
use Autonewshost\Source\SourceRef;
use Autonewshost\Studio\Station;

defined( 'ABSPATH' ) || exit;

/**
 * A person may reword every block. The AI disclosure stays wherever it is spoken, and so does
 * the end of a story: its sources and how well it is confirmed. In a discussion a position keeps
 * the sentence that says whose it is.
 */
final class Editor {

	/**
	 * Longest text of one block.
	 */
	public const MAX = 5000;

	/**
	 * Sentences of a block that must stay as they are.
	 *
	 * @param Script $script Script.
	 * @param int    $index  Position of the block.
	 * @return array{opening:string,disclosure:string,ending:string} Empty where there is none.
	 */
	public static function fixed( Script $script, int $index ): array {
		$segment = $script->segments[ $index ];
		if ( $segment->is_video() ) {
			return array(
				'opening'    => '',
				'disclosure' => '',
				'ending'     => '',
			);
		}
		$label = Label::for(
			Label::KIND_EPISODE,
			array(
				'language'      => $script->language,
				'auto_approved' => $script->auto_approved,
			)
		)['spoken'];
		// In a talk or discussion the sentence about its virtual people follows the disclosure.
		$virtual = Phrases::texts( $script->language )[ $script->is_discussion() ? 'all_virtual' : 'virtual' ] ?? '';
		if ( '' !== $virtual && str_contains( $segment->text, $label . ' ' . $virtual ) ) {
			$label .= ' ' . $virtual;
		}
		// An analysis or a commentary keeps the sentence that says so.
		$announced = Commentary::announced( $segment->text, $label, $script->language );
		if ( '' !== $announced ) {
			$label .= ' ' . $announced;
		}
		$opening = 'position' === $segment->role ? Discussion::opening( $segment->text, $script->language ) : '';
		if ( Commentary::COMMENT === $segment->role ) {
			$opening = Commentary::opening( $segment->text, $script->language );
		}
		// The section says what follows before it says anything else.
		if ( $segment->section ) {
			$opening = trim( Commentary::leading( $segment->text, $script->language ) . ' ' . $opening );
		}
		return array(
			'opening'    => $opening,
			'disclosure' => str_contains( $segment->text, $label ) ? $label : '',
			'ending'     => 'story' === $segment->type ? self::ending( $segment->text, $script->language ) : '',
		);
	}

	/**
	 * The script with another text in one block.
	 *
	 * @param Script $script Script.
	 * @param int    $index  Position of the block.
	 * @param string $text   New text, unslashed.
	 * @throws \InvalidArgumentException If the text cannot be taken; the message is for the person.
	 */
	public static function change( Script $script, int $index, string $text ): Script {
		$old = $script->segments[ $index ];
		if ( $old->is_video() ) {
			throw new \InvalidArgumentException( __( 'An own video has no text that could be changed.', 'autonewshost' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		$fixed = self::fixed( $script, $index );
		$text  = trim( (string) preg_replace( '/[\s\p{C}]+/u', ' ', $text ) );
		if ( $text === $old->text ) {
			return $script;
		}
		if ( mb_strlen( $text ) > self::MAX ) {
			/* translators: %d: number of characters. */
			throw new \InvalidArgumentException( sprintf( __( 'The text may have %d characters at most.', 'autonewshost' ), self::MAX ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$body = $text;
		if ( '' !== $fixed['opening'] ) {
			if ( ! str_starts_with( $text, $fixed['opening'] ) ) {
				/* translators: %s: sentence of a spoken text. */
				throw new \InvalidArgumentException( sprintf( __( 'The sentence that says whose position this is must stay at the start: "%s"', 'autonewshost' ), $fixed['opening'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
			$body = substr( $text, strlen( $fixed['opening'] ) );
		}
		if ( '' !== $fixed['ending'] ) {
			if ( ! str_ends_with( $text, $fixed['ending'] ) ) {
				/* translators: %s: sentences of a spoken text. */
				throw new \InvalidArgumentException( sprintf( __( 'The sources and the rating must stay at the end: "%s"', 'autonewshost' ), $fixed['ending'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
			$body = substr( $body, 0, -strlen( $fixed['ending'] ) );
		}
		$parts = array( $body );
		if ( '' !== $fixed['disclosure'] ) {
			$parts = explode( $fixed['disclosure'], $body );
			if ( count( $parts ) < 2 ) {
				/* translators: %s: sentence of a spoken text. */
				throw new \InvalidArgumentException( sprintf( __( 'The AI disclosure must stay: "%s"', 'autonewshost' ), $fixed['disclosure'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
		}
		// The fixed sentences are left alone, the rest is made speakable like any other text.
		$parts = array_map( static fn( string $part ): string => self::sentence( Normalizer::speakable( $part, $script->language ) ), $parts );
		if ( '' === implode( '', $parts ) && '' === $fixed['disclosure'] . $fixed['opening'] ) {
			throw new \InvalidArgumentException( __( 'The text must not be empty.', 'autonewshost' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		$body = implode( ' ' . $fixed['disclosure'] . ' ', $parts );
		$new  = trim( (string) preg_replace( '/ {2,}/', ' ', $fixed['opening'] . ' ' . $body . ' ' . $fixed['ending'] ) );
		if ( $new === $old->text ) {
			return $script;
		}

		$segments           = $script->segments;
		$segments[ $index ] = $old->reworded( $new, Segment::ORIGIN_PERSON );
		return $script->with_segments( $segments );
	}

	/**
	 * Numbers and names in the blocks changed by hand that the current material does not have. A
	 * block of a discussion only has the claims it was written from, a position only what the
	 * media it names say, and nobody in it speaks in the first person.
	 *
	 * @param Script              $script Script.
	 * @param array<string,mixed> $show   Result of Show\Template::get().
	 * @param EventSource         $source Events.
	 * @return string[]
	 */
	public static function unsupported( Script $script, array $show, EventSource $source ): array {
		$changed = array_filter( $script->spoken(), static fn( Segment $s ): bool => Segment::ORIGIN_PERSON === $s->origin );
		if ( ! $changed ) {
			return array();
		}
		$style    = Repository::find( (int) ( $show['newsroom_id'] ?? 0 ) )?->style ?? array();
		$phrases  = array( Station::name( $show ), (string) ( $style['greeting'] ?? '' ), (string) ( $style['sign_off'] ?? '' ) );
		$texts    = Profile::texts( $script->language );
		$label    = Label::for(
			Label::KIND_EPISODE,
			array(
				'language'      => $script->language,
				'auto_approved' => $script->auto_approved,
			)
		);
		$material = array();
		$disputed = array();
		$own      = array();
		array_walk_recursive(
			$texts,
			static function ( string $phrase ) use ( &$phrases ): void {
				$phrases[] = $phrase;
			}
		);
		$phrases[] = $label['spoken'];
		if ( array_filter( array_column( $script->segments, 'role' ) ) ) {
			array_push( $phrases, Focus::name( (string) ( $show['focus'] ?? '' ) ), ...array_values( Phrases::texts( $script->language ) ) );
		}
		foreach ( $script->segments as $segment ) {
			if ( ! $segment->event_id || isset( $material[ $segment->event_id ] ) ) {
				continue;
			}
			$event   = $source->event( $segment->event_id );
			$reports = $event ? $source->sources( $event->id ) : array();
			$blocked = array_map( static fn( SourceRef $s ): int => $s->id, Blocklist::blocked( (array) ( $show['blocked_sources'] ?? array() ), $reports ) );
			$names   = array();
			foreach ( $reports as $report ) {
				if ( ! in_array( $report->id, $blocked, true ) ) {
					$own[ $segment->event_id ][ $report->id ] = Normalizer::publisher( $report->publisher, $script->language );
					array_push( $names, $report->publisher, Normalizer::publisher( $report->publisher, $script->language ) );
				}
			}
			$found                          = $event ? Material::of( $source, $event, $blocked ) : null;
			$material[ $segment->event_id ] = $found ? $found->text() . "\n" . implode( "\n", $names ) : '';
			$disputed[ $segment->event_id ] = $found ? $found->text_of( $found->disputed ) : '';
		}

		$found = array();
		foreach ( $changed as $segment ) {
			if ( in_array( $segment->role, Discussion::ROLES, true ) ) {
				$media = $own[ $segment->event_id ] ?? array();
				$basis = self::discussed( $segment, $source->claims( $segment->event_id ), $media, $script->language );
				if ( 'facts' === $segment->role ) {
					$basis[] = (string) $source->event( $segment->event_id )?->heading();
				}
				array_push( $found, ...Guard::check( $segment->text, implode( "\n", array_merge( $phrases, $basis ) ), $script->language ) );
				if ( 'position' === $segment->role ) {
					array_push( $found, ...Discussion::first_person( $segment->text, $script->language ) );
				}
				continue;
			}
			// Headlines and the like speak about all stories.
			$basis = $segment->event_id ? array( $material[ $segment->event_id ] ) : $material;
			if ( Commentary::COUNTER === $segment->role ) {
				foreach ( $source->claims( $segment->event_id ) as $claim ) {
					array_push( $basis, ...array_column( $claim->evidence, 'quote' ) );
				}
			}
			if ( in_array( $segment->role, array( 'open', 'difference', Commentary::ANALYSIS, Commentary::COMMENT, Commentary::COUNTER ), true ) ) {
				$basis[] = $disputed[ $segment->event_id ];
			}
			array_push( $found, ...Guard::check( $segment->text, implode( "\n", array_merge( $phrases, $basis ) ), $script->language ) );
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * What a block of a discussion may draw on.
	 *
	 * @param Segment           $segment  Block.
	 * @param Claim[]           $claims   Claims of the event.
	 * @param array<int,string> $media    Media as they are said, by report, without blocked ones.
	 * @param string            $language Language code.
	 * @return string[]
	 */
	private static function discussed( Segment $segment, array $claims, array $media, string $language ): array {
		if ( 'position' === $segment->role ) {
			$opening = Discussion::opening( $segment->text, $language );
			$media   = array_filter( $media, static fn( string $name ): bool => '' !== $name && str_contains( $opening, $name ) );
		}
		$basis = array_values( $media );
		foreach ( $claims as $claim ) {
			if ( ! in_array( Segment::claim_key( $claim ), $segment->claims, true ) || 'falsch' === $claim->editorial_verdict ) {
				continue;
			}
			$basis[] = $claim->text;
			foreach ( $claim->evidence as $evidence ) {
				if ( isset( $media[ $evidence['source_id'] ] ) ) {
					$basis[] = $evidence['quote'];
				}
			}
		}
		return $basis;
	}

	/**
	 * Attribution and rating at the end of a story, as Writer puts them there.
	 *
	 * @param string $text     Text of the story.
	 * @param string $language Language code.
	 */
	private static function ending( string $text, string $language ): string {
		$texts = Profile::texts( $language );
		$at    = strrpos( $text, (string) strstr( $texts['attribution'], '%s', true ) );
		if ( false !== $at ) {
			return substr( $text, $at );
		}
		foreach ( $texts['ratings'] as $phrase ) {
			if ( str_ends_with( $text, $phrase ) ) {
				return $phrase;
			}
		}
		return '';
	}

	/**
	 * A text that ends like a sentence, so that the next one can follow.
	 *
	 * @param string $text Text.
	 */
	private static function sentence( string $text ): string {
		$text = trim( $text );
		return '' === $text || preg_match( '/[.!?:]["“”»]?$/u', $text ) ? $text : $text . '.';
	}
}
