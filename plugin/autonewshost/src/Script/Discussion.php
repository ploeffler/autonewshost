<?php
/**
 * Writes the discussion of one story.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\Source\Claim;
use Autonewshost\Source\SourceRef;

defined( 'ABSPATH' ) || exit;

/**
 * The host tells what is established, asks about each disputed claim and sums up; every
 * participant reports a position that media take (Positions) and names them. Facts, claims, who
 * says what and the summary are fixed sentences around the claims. The AI only words the
 * questions and what the quotes of a position say. Every block keeps the claims it rests on and
 * has at least two sentences, because some voices swallow a single short one.
 */
final class Discussion {

	/**
	 * Roles of the blocks (Segment::ROLES).
	 */
	public const ROLES = array( 'facts', 'round', 'position', 'summary' );

	/**
	 * Host and two participants.
	 */
	public const LEAST = 1 + Positions::LEAST;

	private const ROUNDS     = 3;
	private const MAX_CLAIMS = 3;
	private const MAX_MEDIA  = 3;

	/**
	 * Longest quote that is read out word for word, in characters.
	 */
	private const MAX_QUOTE = 400;

	/**
	 * Nobody in a discussion speaks for themselves or as a real person. "US" and "Us" are no
	 * pronouns in English.
	 */
	private const FIRST_PERSON = array(
		'de' => '/(?<!\p{L})(?:ich|mich|mir|mein(?:e[mnrs]?)?|wir|uns|unser(?:e[mnrs]?)?)(?!\p{L})/iu',
		'en' => '/(?<!\p{L})(?:I|[Mm]e|[Mm]y|[Mm]yself|[Ww]e|us|[Oo]urs?|[Oo]urselves)(?!\p{L})/u',
		'fr' => '/(?<!\p{L})(?:j[\'’]|(?:je|moi|mon|ma|mes|nous|notre|nos)(?!\p{L}))/iu',
		'es' => '/(?<!\p{L})(?:yo|mí|mi|mis|nosotr[oa]s|nuestr[oa]s?)(?!\p{L})/iu',
		'it' => '/(?<!\p{L})(?:io|mi[oae]|miei|noi|nostr[oaie])(?!\p{L})/iu',
	);

	/**
	 * Constructor.
	 *
	 * @param Material    $material Material of the story.
	 * @param SourceRef[] $sources  Reports without blocked ones.
	 * @param string      $language Result of Language::of(), one with Phrases.
	 * @param callable    $ask      Asks the AI: task, data, schema, check.
	 */
	public function __construct(
		private readonly Material $material,
		private readonly array $sources,
		private readonly string $language,
		private $ask
	) {}

	/**
	 * The blocks in order.
	 *
	 * @param int $participants How many people can take part besides the host.
	 * @return array<int,array{0:string,1:string,2:string,3:int,4:string[]}>|string Role, text, origin,
	 *         place of the speaker (0 is the host) and claims of each block; the reason if the
	 *         story has to be left out.
	 */
	public function blocks( int $participants ): array|string {
		$claims = array_merge( $this->material->claims, $this->material->disputed );
		$topics = array_slice( Positions::of( $claims, $this->sources ), 0, self::ROUNDS );
		if ( ! $topics ) {
			return 'no_positions';
		}
		if ( $participants < Positions::LEAST ) {
			return 'too_few_speakers';
		}
		$known  = array_slice( $this->known( $claims ), 0, self::MAX_CLAIMS );
		$blocks = array( $this->facts( $known ) );
		$places = $this->places( $topics, $participants );
		$count  = count( $topics );
		foreach ( $topics as $i => $topic ) {
			$round = $this->round( $topic, $places[ $i ], 0 === $i, 1 === $count );
			if ( ! $round ) {
				return 'no_text_in_language';
			}
			array_push( $blocks, ...$round );
		}
		$blocks[] = $this->summary( $known, $topics, $claims );
		return $blocks;
	}

	/**
	 * First words of the text in which somebody speaks in the first person.
	 *
	 * @param string $text     Text.
	 * @param string $language Language.
	 * @return string[] Empty if nobody does.
	 */
	public static function first_person( string $text, string $language ): array {
		preg_match_all( self::FIRST_PERSON[ $language ] ?? '/(?!)/', $text, $found );
		return array_values( array_unique( $found[0] ) );
	}

	/**
	 * The sentence a position begins with: whose it is and how it stands to the claim.
	 *
	 * @param string $text     Text of the block.
	 * @param string $language Language.
	 * @return string Empty if there is none.
	 */
	public static function opening( string $text, string $language ): string {
		$phrases = Phrases::texts( $language );
		foreach ( array( 'for', 'against', 'partly', 'evidence' ) as $key ) {
			$phrase = $phrases[ 'according_' . $key ] ?? '';
			if ( '' !== $phrase && preg_match( '/^' . str_replace( '%s', '.+?', preg_quote( $phrase, '/' ) ) . '/u', $text, $found ) ) {
				return $found[0];
			}
		}
		return '';
	}

	/**
	 * What nobody disputes and is officially confirmed or reported by several media.
	 *
	 * @param Claim[] $claims Claims.
	 * @return Claim[]
	 */
	private function known( array $claims ): array {
		$differ = array_column( Comparison::of( $claims, $this->sources )->differ, 'claim' );
		return array_values(
			array_filter(
				$claims,
				static fn( Claim $c ): bool => in_array( $c->rating, array( 'official', 'multiple' ), true ) && ! in_array( $c, $differ, true )
			)
		);
	}

	/**
	 * Where the facts stand.
	 *
	 * @param Claim[] $known Claims.
	 * @return array{0:string,1:string,2:string,3:int,4:string[]}
	 */
	private function facts( array $known ): array {
		$phrases = Phrases::texts( $this->language );
		$text    = Writer::join(
			$phrases['facts'],
			sprintf( $phrases['about'], $this->spoken( $this->material->event->heading() ) ),
			$this->established( $known )
		);
		return array( 'facts', $text, Segment::ORIGIN_SOURCE, 0, self::keys( $known ) );
	}

	/**
	 * Established claims as they are, or that there are none.
	 *
	 * @param Claim[] $known Claims.
	 */
	private function established( array $known ): string {
		$phrases = Phrases::texts( $this->language );
		return $known
			? sprintf( $phrases['established'], Writer::join( ...array_map( fn( Claim $c ): string => $this->spoken( $c->text ), $known ) ) )
			: $phrases['no_agreement'];
	}

	/**
	 * Who takes which side in each round. The same media keep the same voice where they can.
	 *
	 * @param array<int,array{claim:Claim,sides:array<string,array{media:string[],quotes:array<int,array<string,string>>}>}> $topics       Topics.
	 * @param int                                                                                                            $participants Participants there are.
	 * @return array<int,array<string,int>> Side => place, from 1. Sides beyond the number of
	 *                                      participants are only part of the summary.
	 */
	private function places( array $topics, int $participants ): array {
		$voices = array();
		$places = array();
		foreach ( $topics as $i => $topic ) {
			$sides = array_slice( $topic['sides'], 0, $participants );
			$free  = range( 1, count( $sides ) );
			$place = array();
			foreach ( $sides as $side => $position ) {
				foreach ( $position['media'] as $medium ) {
					$wanted = $voices[ $medium ] ?? 0;
					if ( in_array( $wanted, $free, true ) ) {
						$place[ $side ] = $wanted;
						$free           = array_diff( $free, array( $wanted ) );
						break;
					}
				}
			}
			foreach ( $sides as $side => $position ) {
				$place[ $side ] ??= array_shift( $free );
				foreach ( $position['media'] as $medium ) {
					$voices[ $medium ] ??= $place[ $side ];
				}
			}
			$places[ $i ] = $place;
		}
		return $places;
	}

	/**
	 * Question and positions about one claim. If it is the only one, a second round is about
	 * the evidence.
	 *
	 * @param array{claim:Claim,sides:array<string,array{media:string[],quotes:array<int,array<string,string>>}>} $topic  Topic.
	 * @param array<string,int>                                                                                   $places Side => place of the speaker.
	 * @param bool                                                                                                $first  Whether it is the first round.
	 * @param bool                                                                                                $only   Whether it is the only topic.
	 * @return array<int,array{0:string,1:string,2:string,3:int,4:string[]}> Empty if there are no words for the evidence.
	 */
	private function round( array $topic, array $places, bool $first, bool $only ): array {
		$phrases = Phrases::texts( $this->language );
		$claim   = $topic['claim'];
		$sides   = array_intersect_key( $topic['sides'], $places );
		$keys    = self::keys( array( $claim ) );
		$worded  = $this->worded( $claim, $sides );

		$text   = Writer::join(
			$phrases[ $first ? 'round_first' : 'round_next' ],
			sprintf( $phrases[ isset( $topic['sides']['against'] ) ? 'disputed' : 'partly' ], $this->spoken( $claim->text ) ),
			$worded['question'] ?? $phrases['round_ask']
		);
		$blocks = array( array( 'round', $text, isset( $worded['question'] ) ? Segment::ORIGIN_AI : Segment::ORIGIN_SOURCE, 0, $keys ) );
		$proof  = array( array( 'round', Writer::join( $phrases['round_evidence'], $phrases['ask_evidence'] ), Segment::ORIGIN_SOURCE, 0, $keys ) );

		foreach ( $sides as $side => $position ) {
			$names  = Writer::listed( $this->names( $position['media'] ), $this->language );
			$plain  = $phrases[ 'plain_' . $side ];
			$quote  = $this->quote( $position['quotes'] );
			$origin = isset( $worded[ $side ] ) ? Segment::ORIGIN_AI : Segment::ORIGIN_SOURCE;
			$proven = $worded[ $side ] ?? $quote;
			if ( $only ) {
				if ( '' === $proven ) {
					return array();
				}
				$proof[] = array( 'position', Writer::join( sprintf( $phrases['according_evidence'], $names ), $proven ), $origin, $places[ $side ], $keys );
				$proven  = $plain;
				$origin  = Segment::ORIGIN_SOURCE;
			}
			$blocks[] = array( 'position', Writer::join( sprintf( $phrases[ 'according_' . $side ], $names ), '' === $proven ? $plain : $proven ), $origin, $places[ $side ], $keys );
		}
		return $only ? array_merge( $blocks, $proof ) : $blocks;
	}

	/**
	 * Question and positions in the words of the AI. Each part is checked against the claim
	 * and, for a position, its own quotes; parts that never pass are missing.
	 *
	 * @param Claim                                                                         $claim Claim.
	 * @param array<string,array{media:string[],quotes:array<int,array<string,string>>}> $sides Positions.
	 * @return array<string,string> "question" and sides.
	 */
	private function worded( Claim $claim, array $sides ): array {
		$good   = array();
		$words  = Phrases::texts( $this->language );
		$bases  = array( 'question' => $this->material->text_of( array( $claim ) ) . "\n" . ( $words['asking'] ?? '' ) );
		$data   = array();
		foreach ( $sides as $side => $position ) {
			$quotes         = array_column( $position['quotes'], 'text' );
			$bases[ $side ] = $claim->text . "\n" . ( $words['reporting'] ?? '' ) . "\n" . implode( "\n", array_merge( $quotes, $position['media'], $this->names( $position['media'] ) ) );
			$data[]         = array(
				'side'   => $side,
				'media'  => $position['media'],
				'quotes' => $quotes,
			);
		}
		$check = function ( array $answer ) use ( &$good, $bases ): array {
			$found = array();
			foreach ( $bases as $part => $basis ) {
				$text  = $answer[ $part ] ?? '';
				$text  = is_string( $text ) ? trim( $text ) : '';
				$wrong = array_merge( RoleWriter::check( $text, $basis, $this->language ), self::first_person( $text, $this->language ) );
				if ( 'question' === $part && ! str_ends_with( $text, '?' ) ) {
					$wrong[] = 'question without question mark';
				}
				if ( ! $wrong ) {
					$good[ $part ] = $this->spoken( $text );
				}
				array_push( $found, ...$wrong );
			}
			foreach ( array_diff( array_keys( $answer ), array_keys( $bases ) ) as $extra ) {
				$found[] = 'unknown position ' . $extra;
			}
			return array_values( array_unique( $found ) );
		};
		( $this->ask )(
			"You write one round of a discussion about a disputed claim. A presenter asks; then each participant reports one position that media take. The participants have no opinion of their own.\n"
				. '"question": one or two short sentences that ask what the sources say about the claim, without taking a side; it ends with a question mark. '
				. 'For each side ("for": the media confirm the claim, "against": they contradict it, "partly": they confirm only a part): one to three short sentences that tell in indirect speech what the quotes of this side say, nothing else. '
				. 'Use only the quotes of that side. Never use the first person, never argue, judge or answer another side. Do not name the media and do not say whether the claim is true; both is said before your text.',
			array(
				'claim'     => $claim->text,
				'positions' => $data,
			),
			array(
				'type'                 => 'object',
				'properties'           => array_map( static fn(): array => array( 'type' => 'string' ), $bases ),
				'required'             => array_keys( $bases ),
				'additionalProperties' => false,
			),
			$check
		);
		return $good;
	}

	/**
	 * The first quote that can be read out as it is.
	 *
	 * @param array<int,array{text:string,language:string}> $quotes Quotes of a position.
	 * @return string Empty if there is none.
	 */
	private function quote( array $quotes ): string {
		foreach ( $quotes as $quote ) {
			$text = $this->spoken( $quote['text'] );
			if ( in_array( $quote['language'], array( '', $this->language ), true ) && '' !== $text
				&& mb_strlen( $text ) <= self::MAX_QUOTE && ! self::first_person( $text, $this->language ) ) {
				return sprintf( Phrases::texts( $this->language )['quoted'], $text );
			}
		}
		return '';
	}

	/**
	 * What is established, disputed and open, all from the claims.
	 *
	 * @param Claim[]                                                                                                        $known  Established claims.
	 * @param array<int,array{claim:Claim,sides:array<string,array{media:string[],quotes:array<int,array<string,string>>}>}> $topics Topics of the rounds.
	 * @param Claim[]                                                                                                        $claims All claims.
	 * @return array{0:string,1:string,2:string,3:int,4:string[]}
	 */
	private function summary( array $known, array $topics, array $claims ): array {
		$phrases = Phrases::texts( $this->language );
		$parts   = array( $phrases['summary'], $this->established( $known ) );
		$used    = array_column( $topics, 'claim' );
		foreach ( $topics as $topic ) {
			$parts[] = sprintf( $phrases[ isset( $topic['sides']['against'] ) ? 'disputed' : 'partly' ], $this->spoken( $topic['claim']->text ) );
			foreach ( array( 'for' => 'confirmed_by', 'against' => 'denied_by', 'partly' => 'partly_by' ) as $side => $phrase ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				if ( isset( $topic['sides'][ $side ] ) ) {
					$parts[] = sprintf( $phrases[ $phrase ], Writer::listed( $this->names( $topic['sides'][ $side ]['media'] ), $this->language ) );
				}
			}
		}
		$open    = array_filter( $claims, static fn( Claim $c ): bool => isset( RoleWriter::OPEN[ $c->rating ] ) && ! in_array( $c, $used, true ) && 'richtig' !== $c->editorial_verdict );
		$open    = array_slice( array_values( $open ), 0, self::MAX_CLAIMS );
		$parts[] = $open ? RoleWriter::open( $open, $this->language ) : $phrases['no_open'];
		return array( 'summary', Writer::join( ...$parts ), Segment::ORIGIN_SOURCE, 0, self::keys( array_merge( $known, $used, $open ) ) );
	}

	/**
	 * Media as they are said.
	 *
	 * @param string[] $media Names.
	 * @return string[]
	 */
	private function names( array $media ): array {
		return array_map(
			fn( string $name ): string => Normalizer::publisher( $name, $this->language ) ?: $name,
			array_slice( $media, 0, self::MAX_MEDIA )
		);
	}

	/**
	 * Keys of claims, as a block stores them.
	 *
	 * @param Claim[] $claims Claims.
	 * @return string[]
	 */
	private static function keys( array $claims ): array {
		return array_map( array( Segment::class, 'claim_key' ), $claims );
	}

	/**
	 * A text as it is said, ending like a sentence.
	 *
	 * @param string $text Text.
	 */
	private function spoken( string $text ): string {
		return RoleWriter::spoken( $text, $this->language );
	}
}
