<?php
/**
 * Rules of the show type "saying".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

use Autonewshost\Approval\Check;
use Autonewshost\Approval\Episode;

defined( 'ABSPATH' ) || exit;

/**
 * The rules of a show without news, which OM-A leaves to the show type: a show type without stories
 * has no `guard` and no second review, so the origin of its text, the rights on it and the release
 * by a person are checked here. Every rule here is `hard`: an episode never passes them without a
 * person, and no person can overrule them.
 */
final class Checks {

	/**
	 * The rules of one episode of this type.
	 *
	 * @param Episode             $episode Episode with script.
	 * @param array<string,mixed> $show    Show.
	 * @param string              $source  Id of the source.
	 * @return Check[]
	 */
	public static function of( Episode $episode, array $show, string $source ): array {
		if ( 'saying' !== $source ) {
			return array();
		}
		$blocks = array_values( array_filter( (array) ( $episode->script?->segments ?? array() ), static fn( $segment ): bool => 'saying' === $segment->type ) );
		$again  = array( new Check( 'say_saying', array() === $blocks ? false : true, true, array() === $blocks ? __( 'no saying in the script', 'autonewshost' ) : '' ) );
		if ( ! $blocks ) {
			return array_merge( $again, self::unreleased( __( 'no saying to check', 'autonewshost' ) ) );
		}
		$text    = implode( ' ', array_column( $blocks, 'text' ) );
		$kind    = self::kind( $text );
		$again[] = new Check(
			'say_origin',
			'' !== $kind,
			true,
			'' === $kind ? __( 'the announcement does not name what the saying is', 'autonewshost' ) : ''
		);
		$used    = Used::last( (int) ( $show['id'] ?? 0 ) );
		$saying  = $used['id'] > 0 ? Store::find( $used['id'] ) : null;
		if ( ! $saying || $used['text'] !== $text ) {
			return array_merge( $again, self::unreleased( __( 'this saying is not one of the release collection, or its words were changed by hand', 'autonewshost' ) ) );
		}
		$agree   = Saying::KIND_AI === $saying->kind || '' !== trim( $saying->rights );
		$again[] = new Check( 'say_rights', $agree, true, $agree ? '' : __( 'the rights of use are not noted', 'autonewshost' ) );
		$again[] = new Check( 'say_release', $saying->approved && ! $saying->blocked, true, $saying->approved ? '' : __( 'a person has not released it', 'autonewshost' ) );
		$names   = Names::found( $saying->text );
		$again[] = new Check(
			'say_names',
			array() === $names,
			true,
			implode( ', ', $names )
		);
		$again[] = new Check(
			'say_ai',
			Saying::KIND_AI !== $saying->kind || ( Saying::KIND_AI === $kind && $saying->approved ),
			true,
			Saying::KIND_AI === $saying->kind ? __( 'a text of a model names no person and is released by a person', 'autonewshost' ) : ''
		);
		return $again;
	}

	/**
	 * The rules of the rights and the release, all failed: what an episode without a saying of the
	 * collection never passes.
	 *
	 * @param string $detail Reason.
	 * @return Check[]
	 */
	private static function unreleased( string $detail ): array {
		return array(
			new Check( 'say_rights', false, true, $detail ),
			new Check( 'say_release', false, true, $detail ),
			new Check( 'say_names', false, true, $detail ),
			new Check( 'say_ai', false, true, $detail ),
		);
	}

	/**
	 * Which kind a block announces, empty if none is named.
	 *
	 * @param string $text Spoken text of the block.
	 */
	public static function kind( string $text ): string {
		foreach ( Speech::ANNOUNCEMENT as $kind => $words ) {
			if ( str_starts_with( trim( $text ), $words . ':' ) ) {
				return $kind;
			}
		}
		return '';
	}
}
