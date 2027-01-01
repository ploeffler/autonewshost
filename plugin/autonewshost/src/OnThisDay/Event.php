<?php
/**
 * One event that happened on this day in an earlier year.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * An event as the collection keeps it: the day it belongs to, the year it happened, the wording of
 * the clip (never the wording of Wikipedia), the article it stands in, the note on the rights and
 * whether a person has released it.
 */
final class Event {

        /**
         * How an event is handled when it tells of war, an attack or a disaster.
         */
        public const TONE_SOBER = 'sober';
        public const TONE_SKIP  = 'skip';

        /**
         * Constructor.
         *
         * @param int    $id        Post id in the collection, 0 for one not stored yet.
         * @param string $day       Day as MM-DD.
         * @param int    $year      Year the event happened, positive for AD and for BC.
         * @param bool   $bc        Whether the year counts before Christ.
         * @param string $headline  The event in one line, as the day article lists it.
         * @param string $text      The wording of the clip, empty until a person or the model wrote it.
         * @param string $article   Title of the article the event stands in.
         * @param string $url       Address of that article.
         * @param string $section   Section of the day article it was listed in.
         * @param bool   $sensitive Whether it tells of war, an attack or a disaster.
         * @param bool   $approved  Whether a person has released it.
         * @param bool   $blocked   Whether it is out of use.
         * @param int    $used_at   When it last went on air, 0 for never.
         * @param string $language  Language of the day article and of the wording.
         * @param string $origin    Where it comes from, for people and for the rights.
         * @param string $rights    What the rights on it are, as a note.
         */
        public function __construct(
                public readonly int $id,
                public readonly string $day,
                public readonly int $year,
                public readonly bool $bc = false,
                public readonly string $headline = '',
                public readonly string $text = '',
                public readonly string $article = '',
                public readonly string $url = '',
                public readonly string $section = '',
                public readonly bool $sensitive = false,
                public readonly bool $approved = false,
                public readonly bool $blocked = false,
                public readonly int $used_at = 0,
                public readonly string $language = 'de',
                public readonly string $origin = '',
                public readonly string $rights = '',
        ) {}

        /**
         * Whether the event may go on air: released, not blocked, with a wording of its own, a link
         * to its article and the note on the rights.
         *
         * @param string $language Language of the episode.
         * @param string $tone     One of TONE_SOBER, TONE_SKIP.
         */
        public function usable( string $language, string $tone = self::TONE_SOBER ): bool {
                return $this->approved && ! $this->blocked
                && '' !== trim( $this->text )
                && '' !== trim( $this->url )
                && '' !== trim( $this->rights )
                && $this->language === $language
                && ! ( $this->sensitive && self::TONE_SKIP === $tone );
        }

        /**
         * The event as stored data.
         *
         * @return array<string,mixed>
         */
        public function to_array(): array {
                return array(
                        'id'        => $this->id,
                        'day'       => $this->day,
                        'year'      => $this->year,
                        'bc'        => $this->bc,
                        'headline'  => $this->headline,
                        'text'      => $this->text,
                        'article'   => $this->article,
                        'url'       => $this->url,
                        'section'   => $this->section,
                        'sensitive' => $this->sensitive,
                        'approved'  => $this->approved,
                        'blocked'   => $this->blocked,
                        'used_at'   => $this->used_at,
                        'language'  => $this->language,
                        'origin'    => $this->origin,
                        'rights'    => $this->rights,
                );
        }

        /**
         * An event from stored data.
         *
         * @param array<string,mixed> $data Stored fields.
         */
        public static function from_array( array $data ): self {
                return new self(
                        (int) ( $data['id'] ?? 0 ),
                        (string) ( $data['day'] ?? '' ),
                        (int) ( $data['year'] ?? 0 ),
                        ! empty( $data['bc'] ),
                        trim( (string) ( $data['headline'] ?? '' ) ),
                        trim( (string) ( $data['text'] ?? '' ) ),
                        trim( (string) ( $data['article'] ?? '' ) ),
                        (string) ( $data['url'] ?? '' ),
                        (string) ( $data['section'] ?? '' ),
                        ! empty( $data['sensitive'] ),
                        ! empty( $data['approved'] ),
                        ! empty( $data['blocked'] ),
                        (int) ( $data['used_at'] ?? 0 ),
                        (string) ( $data['language'] ?? 'de' ),
                        (string) ( $data['origin'] ?? '' ),
                        (string) ( $data['rights'] ?? '' )
                );
        }

        /**
         * Fingerprint of the event, so that the same entry of a day stays one entry: the day, the
         * year and the headline.
         */
        public function hash(): string {
                return hash( 'sha256', $this->day . '|' . ( $this->bc ? 'bc' : 'ad' ) . '|' . $this->year . '|' . Similarity::normal( $this->headline ) );
        }
}
