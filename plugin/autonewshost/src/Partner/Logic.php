<?php
/**
 * The logic "partner" of a specialist editor, and how a partner counts in a rating.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

use Autonewshost\Newsdesk\Module;

defined( 'ABSPATH' ) || exit;

/**
 * A partner is a logic of the role "specialist editor" (issue #639): the editor keeps what the
 * partners of the newsroom deliver. It adds itself with the filter `anh_specialist_logics`, so this
 * part needs no change in Special\Logics (issue #635).
 *
 * A partner that summarises other reports never confirms a claim and never lifts a rating: its
 * reports count as weak sources, like a teaser. A partner that does its own reporting may count,
 * and the newsroom says so in the partner entry.
 */
final class Logic {

	/**
	 * Id of the logic; it is stored with the editor and never changes.
	 */
	public const ID = 'partner';

	/**
	 * Id of the source of the material of this logic, see Selection\Sources.
	 */
	public const SOURCE = 'partner';

	/**
	 * Hooks the logic and its part in the rating.
	 */
	public static function register(): void {
		add_filter( 'anh_specialist_logics', array( self::class, 'logics' ) );
		// While Cross-Source Fact Check runs, the newsdesk takes no hook at all (W8-A).
		if ( ! Module::blocked() ) {
			add_filter( 'anh_nd_source_weak', array( self::class, 'weak' ), 10, 2 );
		}
	}

	/**
	 * Adds the logic to the logics of the specialist editors.
	 *
	 * @param mixed $logics Logics by id.
	 * @return array<string,array{label:string,source:string,settings:string}>
	 */
	public static function logics( $logics ): array {
		$logics = (array) $logics;

		$logics[ self::ID ] = array(
			'label'    => __( 'Partner newsroom', 'autonewshost' ),
			'source'   => self::SOURCE,
			'settings' => Settings::class,
		);

		return $logics;
	}

	/**
	 * Marks a report of a partner as weak for the rating unless the newsroom wrote down that this
	 * partner does its own reporting. A summarising partner therefore never confirms a claim.
	 *
	 * @param mixed $weak   Whether the source counts as weak.
	 * @param mixed $source The source, see Checker::check().
	 */
	public static function weak( $weak, $source ): bool {
		if ( ! is_array( $source ) ) {
			return (bool) $weak;
		}
		$partner = Repository::of_source( (int) ( $source['id'] ?? 0 ) );
		if ( ! $partner ) {
			return (bool) $weak;
		}
		return (bool) $weak || ! $partner['confirms'];
	}
}
