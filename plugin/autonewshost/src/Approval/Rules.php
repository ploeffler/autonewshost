<?php
/**
 * Check rules of the virtual approval.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Approval;

use Autonewshost\Disclosure\Gate;
use Autonewshost\Disclosure\Label;
use Autonewshost\Disclosure\MissingDisclosure;
use Autonewshost\Newsroom\Repository;
use Autonewshost\Script\Commentary;
use Autonewshost\Script\Editor;
use Autonewshost\Script\Phrases;
use Autonewshost\Script\Script;
use Autonewshost\Script\Segment;
use Autonewshost\Selection\Blocklist;
use Autonewshost\Selection\Sources;
use Autonewshost\Show\Formats;
use Autonewshost\Show\Template;
use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\EventSource;
use Autonewshost\Usage\Budget;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the current state of the events, so a later verdict of the editors counts.
 */
final class Rules {

	/**
	 * Rules a person cannot overrule.
	 */
	public const BINDING = array( 'script', 'disclosure', 'active', 'editorial', 'commentary' );

	/**
	 * How much longer than the longest length of the format a script may be.
	 */
	private const TOLERANCE = 1.25;

	private const WORDS_PER_MINUTE = 150;

	/**
	 * Constructor.
	 *
	 * @param EventSource $source Events.
	 */
	public function __construct( private readonly EventSource $source ) {}

	/**
	 * Translated rule names.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			'script'        => __( 'Script complete and unchanged', 'autonewshost' ),
			'disclosure'    => __( 'AI disclosure present', 'autonewshost' ),
			'active'        => __( 'Show and newsroom active', 'autonewshost' ),
			'commentary'    => __( 'Commentary written by the named person', 'autonewshost' ),
			'guard'         => __( 'Stories worded from the material', 'autonewshost' ),
			'editorial'     => __( 'No claim judged false', 'autonewshost' ),
			'material'      => __( 'Material unchanged since writing', 'autonewshost' ),
			'disputed'      => __( 'No disputed or unverifiable story', 'autonewshost' ),
			'rating'        => __( 'Rating high enough', 'autonewshost' ),
			'evidence'      => __( 'Sources and evidence present', 'autonewshost' ),
			'blocked_terms' => __( 'No blocked term', 'autonewshost' ),
			'blocked'       => __( 'Supported without blocked sources', 'autonewshost' ),
			'length'        => __( 'Length within the format', 'autonewshost' ),
			'volume'        => __( 'Daily number of episodes', 'autonewshost' ),
			'cost'          => __( 'Cost limits', 'autonewshost' ),
			'review'        => __( 'Second virtual review', 'autonewshost' ),
			'approver'      => __( 'Virtual approver available', 'autonewshost' ),
		);
	}

	/**
	 * Fingerprint of everything a story was written from.
	 *
	 * @param Event   $event  Event.
	 * @param Claim[] $claims Its claims.
	 */
	public static function fingerprint( Event $event, array $claims ): string {
		$parts = array( $event->heading(), $event->summary, $event->rating );
		foreach ( $claims as $claim ) {
			array_push( $parts, $claim->text, $claim->rating, $claim->editorial_verdict );
		}
		return hash( 'sha256', implode( "\n", $parts ) );
	}

	/**
	 * Limits of the show for today and, for costs, this month (site time zone).
	 *
	 * @param int $show_id Show.
	 * @return Check[] Rules "volume" and "cost".
	 */
	public static function limits( int $show_id ): array {
		$policy = Policy::show( $show_id );
		$today  = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp();
		$count  = Store::approved_since( $show_id, $today );
		return array(
			new Check( 'volume', $count < (int) $policy['max_per_day'], true, $count . ' / ' . (int) $policy['max_per_day'] ),
			Budget::check( $show_id ),
		);
	}

	/**
	 * All rules that need no AI.
	 *
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Result of Show\Template::get().
	 * @return Check[]
	 */
	public function check( Episode $episode, array $show ): array {
		$script = $episode->script;
		$ready  = $script && Script::READY === $script->status && $script->hash() === $episode->script_hash;
		$format = Formats::load()[ $show['format'] ?? '' ] ?? array();
		$id     = Formats::source( $format );
		// A show type without news tells its own block instead of stories and has its own rules.
		$outside = Sources::outside( $id ) && null !== Sources::get( $id );
		$type    = $outside ? Formats::section( $format ) : 'story';
		$blocks  = $script ? array_values( array_filter( $script->segments, static fn( Segment $s ): bool => $type === $s->type ) ) : array();

		$checks = array(
			new Check( 'script', $ready && array() !== $blocks, true ),
			new Check( 'disclosure', $script && self::disclosed( $script ), true ),
			new Check( 'active', self::is_active( $show ), true ),
		);
		if ( Commentary::COMMENT === Commentary::kind( $script ) ) {
			$checks[] = new Check( 'commentary', Commentary::written( $script ), true );
		}
		if ( $outside ) {
			/**
			 * Filters the rules of a show type without news: its own in place of the rules for stories.
			 *
			 * @param Check[]             $checks Checks of this source, empty without any.
			 * @param Episode             $episode Episode with script.
			 * @param array<string,mixed> $show    Result of Show\Template::get().
			 * @param string              $source  Id of the source of the material.
			 */
			$own      = (array) apply_filters( 'anh_approval_checks', array(), $episode, $show, $id );
			$checks   = array_merge( $checks, array_values( array_filter( $own, static fn( $check ): bool => $check instanceof Check ) ) );
			$term     = self::blocked_term( $script, $show );
			$checks[] = new Check( 'blocked_terms', '' === $term, true, $term );
			$checks[] = $this->length( $episode, $show );
			return array_merge( $checks, self::limits( (int) ( $show['id'] ?? 0 ) ) );
		}

		$stories = $blocks;
		$origins = array( Segment::ORIGIN_AI, Segment::ORIGIN_SOURCE, Segment::ORIGIN_PERSON );
		$worded  = array() === array_filter( $stories, static fn( Segment $s ): bool => ! in_array( $s->origin, $origins, true ) );
		// The other texts have been compared with the material when they were written.
		$unsupported = $script ? Editor::unsupported( $script, $show, $this->source ) : array();
		$checks[]    = new Check( 'guard', $worded && ! $unsupported, true, implode( ', ', $unsupported ) );

		$failed  = array(
			'editorial' => array(),
			'material'  => array(),
			'disputed'  => array(),
			'rating'    => array(),
			'evidence'  => array(),
			'blocked'   => array(),
		);
		$minimum = Template::MIN_RATINGS[ $show['min_rating'] ?? '' ] ?? PHP_INT_MAX;
		// A story may have several blocks.
		foreach ( array_unique( array_column( $stories, 'event_id' ) ) as $id ) {
			$event = $this->source->event( $id );
			if ( ! $event ) {
				$failed['material'][] = $id;
				continue;
			}
			$claims  = $this->source->claims( $id );
			$sources = $this->source->sources( $id );
			$blocked = Blocklist::blocked( (array) ( $show['blocked_sources'] ?? array() ), $sources );
			if ( array_filter( $claims, static fn( Claim $c ): bool => 'falsch' === $c->editorial_verdict ) ) {
				$failed['editorial'][] = $id;
			}
			if ( self::fingerprint( $event, $claims ) !== ( $episode->material[ $id ] ?? '' ) ) {
				$failed['material'][] = $id;
			}
			if ( 'held' === $event->status || 'held' === $event->rating
				|| ( 'contradictory' === $event->rating && empty( $show['include_contradictory'] ) )
				|| ( 'unverifiable' === $event->rating && empty( $show['include_unverifiable'] ) ) ) {
				$failed['disputed'][] = $id;
			} elseif ( ! in_array( $event->rating, array( 'contradictory', 'unverifiable' ), true )
				&& ( Template::MIN_RATINGS[ $event->rating ] ?? 0 ) < $minimum ) {
				$failed['rating'][] = $id;
			}
			$evidence = array_filter( $claims, static fn( Claim $c ): bool => array() !== $c->evidence );
			$secured  = 'official' === $event->rating && array_filter( $sources, static fn( $s ): bool => $s->secured );
			if ( ! array_filter( $sources, static fn( $s ): bool => '' !== $s->url ) || ( ! $evidence && ! $secured ) ) {
				$failed['evidence'][] = $id;
			}
			if ( ! Blocklist::still_supported( $event->rating, $sources, $blocked ) ) {
				$failed['blocked'][] = $id;
			}
		}
		foreach ( $failed as $rule => $ids ) {
			$checks[] = new Check(
				$rule,
				array() === $ids,
				in_array( $rule, array( 'editorial', 'material', 'disputed', 'blocked' ), true ),
				$ids ? implode( ', ', $ids ) : ''
			);
		}

		$term     = self::blocked_term( $script, $show );
		$checks[] = new Check( 'blocked_terms', '' === $term, true, $term );
		$checks[] = $this->length( $episode, $show );

		return array_merge( $checks, self::limits( (int) ( $show['id'] ?? 0 ) ) );
	}

	/**
	 * A blocked term in the spoken text, empty if there is none.
	 *
	 * @param Script|null         $script Script.
	 * @param array<string,mixed> $show   Template.
	 */
	private static function blocked_term( ?Script $script, array $show ): string {
		if ( ! $script || empty( $show['blocked_terms'] ) ) {
			return '';
		}
		return Blocklist::term( (array) $show['blocked_terms'], new Event( 0, summary: $script->text() ), array() );
	}

	/**
	 * Whether the show and its newsroom are published; deactivated ones are drafts.
	 *
	 * @param array<string,mixed> $show Template.
	 */
	public static function is_active( array $show ): bool {
		return ! empty( $show['id'] )
			&& 'publish' === get_post_status( (int) $show['id'] )
			&& null !== Repository::find( (int) ( $show['newsroom_id'] ?? 0 ) );
	}

	/**
	 * Estimated length from the words of the script and the own videos.
	 *
	 * @param Episode             $episode Episode.
	 * @param array<string,mixed> $show    Template.
	 */
	private function length( Episode $episode, array $show ): Check {
		$format = Formats::load()[ $show['format'] ?? '' ] ?? null;
		if ( ! $format || ! $episode->script ) {
			return new Check( 'length', false );
		}
		$words  = preg_split( '/\s+/u', $episode->script->text(), -1, PREG_SPLIT_NO_EMPTY );
		$spoken = (int) ceil( count( $words ? $words : array() ) * 60 / self::WORDS_PER_MINUTE );
		// An own video runs exactly as long as its excerpt.
		$videos  = (int) ceil( $episode->script->video_seconds() );
		$seconds = max( $spoken, $episode->seconds ) + $videos;
		$min     = (int) $format['duration']['min'];
		$max     = (int) $format['duration']['max'];
		return new Check( 'length', $seconds >= $min && $spoken + $videos <= $max * self::TOLERANCE, false, sprintf( '%d s (%d–%d s)', $seconds, $min, $max ) );
	}

	/**
	 * Whether the script passes the disclosure gate and says it where the speaking starts, also
	 * after an own video, and a talk that nobody in it is real.
	 *
	 * @param Script $script Script.
	 */
	private static function disclosed( Script $script ): bool {
		try {
			Gate::assert( $script->payload() );
		} catch ( MissingDisclosure $e ) {
			return false;
		}
		$label  = Label::for(
			Label::KIND_EPISODE,
			array(
				'language'      => $script->language,
				'auto_approved' => $script->auto_approved,
			)
		);
		$spoken = array_values( $script->spoken() );
		if ( ! $spoken || ! str_contains( $spoken[0]->text, $label['spoken'] ) ) {
			return false;
		}
		// An analysis or a commentary also says so at both ends.
		$kind = Commentary::kind( $script );
		if ( '' !== $kind ) {
			$last = $spoken[ array_key_last( $spoken ) ]->text;
			return '' !== Commentary::announced( $spoken[0]->text, $label['spoken'], $script->language )
				&& '' !== Commentary::announced( $last, $label['spoken'], $script->language );
		}
		if ( ! $script->is_talk() ) {
			return true;
		}
		// A talk also says at both ends that its people are virtual.
		$virtual = Phrases::texts( $script->language )[ $script->is_discussion() ? 'all_virtual' : 'virtual' ] ?? '';
		return '' !== $virtual
			&& str_contains( $spoken[0]->text, $virtual )
			&& str_contains( $spoken[ array_key_last( $spoken ) ]->text, $virtual );
	}
}
