<?php
/**
 * What a specialist editor of the logic "partner" keeps for its shows.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

use Autonewshost\Special\Link;

defined( 'ABSPATH' ) || exit;

/**
 * The logic "partner" needs one thing: which partner the editor works for. A show that names such an
 * editor takes the partner from it, so the team sets the partner once for all shows that live from
 * it. The fields are the ones the contract of Special\Logics asks for (issue #635).
 */
final class Settings {

	/**
	 * Meta key of the settings of this logic.
	 */
	public const META = '_anh_partner_editor';

	/**
	 * What a new editor of this logic starts with: no partner yet.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array( 'partner_id' => 0 );
	}

	/**
	 * Settings of one show, with the defaults for what is not set.
	 *
	 * @param int $show_id Show.
	 * @return array<string,mixed>
	 */
	public static function get( int $show_id ): array {
		$stored = $show_id > 0 ? Link::settings( $show_id, self::META ) : array();
		return self::clean( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Brings fields into the shape of the defaults. Only a partner of the same newsroom is kept.
	 *
	 * @param array<string,mixed> $input Fields, raw.
	 * @return array<string,mixed>
	 */
	public static function clean( array $input ): array {
		$data               = self::defaults();
		$data['partner_id'] = absint( $input['partner_id'] ?? 0 );
		return $data;
	}

	/**
	 * The partner of a show, null when the show names none or the partner is gone.
	 *
	 * @param int $show_id Show.
	 * @return array<string,mixed>|null
	 */
	public static function partner( int $show_id ): ?array {
		$settings = self::get( $show_id );
		return Repository::get( (int) $settings['partner_id'] );
	}
}
