<?php
/**
 * What the text about one event may draw on.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Script;

use Autonewshost\Source\Claim;
use Autonewshost\Source\Event;
use Autonewshost\Source\EventSource;

defined( 'ABSPATH' ) || exit;

/**
 * Headings, summary, usable claims and their quotes, without what the editors judged false
 * and without blocked reports.
 */
final class Material {

	public const DISPUTED = array( 'contradictory', 'unverifiable', 'held' );

	/**
	 * Constructor.
	 *
	 * @param Event   $event    Event.
	 * @param Claim[] $claims   Usable claims.
	 * @param Claim[] $disputed Disputed claims of an event that is not disputed as a whole: only to be named as such.
	 * @param bool    $rejected Whether the editors judged a claim of the event false.
	 * @param string  $summary  Summary, empty if a claim was judged false: it may repeat that.
	 * @param int[]   $blocked  Ids of blocked reports.
	 */
	private function __construct(
		public readonly Event $event,
		public readonly array $claims,
		public readonly array $disputed,
		public readonly bool $rejected,
		public readonly string $summary,
		private readonly array $blocked
	) {}

	/**
	 * Current material of an event.
	 *
	 * @param EventSource $source  Claims.
	 * @param Event       $event   Event.
	 * @param int[]       $blocked Ids of blocked reports.
	 */
	public static function of( EventSource $source, Event $event, array $blocked ): self {
		$all      = $source->claims( $event->id );
		$rejected = (bool) array_filter( $all, self::is_false( ... ) );
		$disputed = in_array( $event->rating, self::DISPUTED, true );
		// None the editors judged false, none that rest on blocked reports only, and
		// disputed ones only if the whole event is disputed.
		$claims = array_filter(
			$all,
			static fn( Claim $c ): bool => ! self::is_false( $c )
				&& ( ! $c->evidence || array_diff( array_column( $c->evidence, 'source_id' ), $blocked ) )
		);
		$usable = array_filter( $claims, static fn( Claim $c ): bool => $disputed || ! in_array( $c->rating, self::DISPUTED, true ) );
		return new self( $event, array_values( $usable ), array_values( array_diff_key( $claims, $usable ) ), $rejected, $rejected ? '' : $event->summary, $blocked );
	}

	/**
	 * Everything in one text, for Guard::check().
	 */
	public function text(): string {
		return implode( "\n", array( $this->event->heading(), $this->event->headline, $this->summary, $this->text_of( $this->claims ) ) );
	}

	/**
	 * Some claims with their quotes, without blocked reports.
	 *
	 * @param Claim[] $claims Claims of the event.
	 */
	public function text_of( array $claims ): string {
		$parts = array();
		foreach ( $claims as $claim ) {
			$parts[] = $claim->text;
			foreach ( $claim->evidence as $evidence ) {
				if ( ! in_array( $evidence['source_id'], $this->blocked, true ) ) {
					$parts[] = $evidence['quote'];
				}
			}
		}
		return implode( "\n", $parts );
	}

	/**
	 * Whether the editors judged the claim false. Such a claim is never read out.
	 *
	 * @param Claim $claim Claim.
	 */
	private static function is_false( Claim $claim ): bool {
		return 'falsch' === $claim->editorial_verdict;
	}
}
