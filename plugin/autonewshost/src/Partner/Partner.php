<?php
/**
 * One partner newsroom and what the newsroom agreed with it.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

defined( 'ABSPATH' ) || exit;

/**
 * A partner is another newsroom, an association or a fact-checking service. The newsroom sets what
 * it may do with the partner's texts: take them over, use them as material, or only link to them.
 * Without an entry a partner is only linked, and nothing of it is used (issue #635).
 */
final class Partner {

	/**
	 * The text appears as a post of the newsroom, named after the partner.
	 */
	public const USE_ACCEPT = 'accept';

	/**
	 * The text is material for a text of the newsroom's own structure.
	 */
	public const USE_MATERIAL = 'material';

	/**
	 * Only title, a short hint and the link.
	 */
	public const USE_LINK = 'link';

	/**
	 * What a partner may be used for.
	 */
	public const USES = array( self::USE_ACCEPT, self::USE_MATERIAL, self::USE_LINK );

	/**
	 * What a new partner may be used for until somebody decides otherwise.
	 */
	public const DEFAULT_USE = self::USE_LINK;

	/**
	 * Longest name of a partner.
	 */
	public const MAX_NAME = 190;

	/**
	 * What a new partner starts with: only linked, not counted, no pictures, switched on.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'id'              => 0,
			'newsroom_id'     => 0,
			'name'            => '',
			'site'            => '',
			'contact'         => '',
			'use'             => self::DEFAULT_USE,
			'note'            => '',
			'active'          => true,
			'confirms'        => false,
			'images'          => false,
			'image_credit'    => '',
			'agreement_until' => 0,
		);
	}

	/**
	 * Names of the uses for people.
	 *
	 * @return array<string,string>
	 */
	public static function uses(): array {
		return array(
			self::USE_ACCEPT   => __( 'Take over', 'autonewshost' ),
			self::USE_MATERIAL => __( 'Use as material', 'autonewshost' ),
			self::USE_LINK     => __( 'Only link', 'autonewshost' ),
		);
	}

	/**
	 * Name of one use for people; its id when the use is unknown.
	 *
	 * @param string $kind Id of the use.
	 */
	public static function use_label( string $kind ): string {
		return self::uses()[ $kind ] ?? $kind;
	}

	/**
	 * Brings fields into the shape of the defaults. An unknown use becomes "only link" and a date
	 * that cannot be read becomes "no end", so that a mistake never widens what a partner allows.
	 *
	 * @param array<string,mixed> $input Fields, raw.
	 * @return array<string,mixed>
	 */
	public static function clean( array $input ): array {
		$data = self::defaults();

		$data['id']          = absint( $input['id'] ?? 0 );
		$data['newsroom_id'] = absint( $input['newsroom_id'] ?? 0 );
		$data['name']        = mb_substr( trim( sanitize_text_field( (string) ( $input['name'] ?? '' ) ) ), 0, self::MAX_NAME );
		$data['site']        = esc_url_raw( trim( (string) ( $input['site'] ?? '' ) ) );
		$data['contact']     = trim( sanitize_text_field( (string) ( $input['contact'] ?? '' ) ) );
		$data['note']        = trim( sanitize_textarea_field( (string) ( $input['note'] ?? '' ) ) );
		$data['active']      = (bool) ( $input['active'] ?? $data['active'] );
		$data['confirms']    = (bool) ( $input['confirms'] ?? $data['confirms'] );
		$data['images']      = (bool) ( $input['images'] ?? $data['images'] );

		$data['image_credit'] = trim( sanitize_text_field( (string) ( $input['image_credit'] ?? '' ) ) );
		if ( '' === $data['image_credit'] ) {
			// Without the text that has to stand below a picture, no picture of the partner is used.
			$data['images'] = false;
		}

		$use         = sanitize_key( (string) ( $input['use'] ?? '' ) );
		$data['use'] = in_array( $use, self::USES, true ) ? $use : self::DEFAULT_USE;

		$data['agreement_until'] = self::time( $input['agreement_until'] ?? 0 );

		return $data;
	}

	/**
	 * A date as a timestamp, 0 for "no end" and for anything that cannot be read.
	 *
	 * @param mixed $value Date as Y-m-d, as timestamp or empty.
	 */
	public static function time( mixed $value ): int {
		if ( is_numeric( $value ) ) {
			return max( 0, (int) $value );
		}
		$text = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $text ) {
			return 0;
		}
		$date = \DateTimeImmutable::createFromFormat( 'Y-m-d', $text, wp_timezone() );
		return $date instanceof \DateTimeImmutable ? $date->getTimestamp() : 0;
	}

	/**
	 * Whether the agreement still runs at a time.
	 *
	 * @param array<string,mixed> $partner Partner.
	 * @param int                 $now     Time to check, 0 for now.
	 */
	public static function agreed( array $partner, int $now = 0 ): bool {
		$until = (int) ( $partner['agreement_until'] ?? 0 );
		return 0 === $until || $until >= ( $now > 0 ? $now : time() );
	}

	/**
	 * How the partner is named at a text: its name, with its address when one is known.
	 *
	 * @param array<string,mixed> $partner Partner.
	 */
	public static function attribution( array $partner ): string {
		$name = (string) ( $partner['name'] ?? '' );
		$site = (string) ( $partner['site'] ?? '' );
		return '' === $site ? $name : $name . ' (' . $site . ')';
	}

	/**
	 * Whether the newsroom may use a text of this partner in this way, at a time.
	 *
	 * @param array<string,mixed> $partner Partner.
	 * @param string              $kind    What the newsroom wants to do with the text.
	 * @param int                 $now     Time to check, 0 for now.
	 */
	public static function allows( array $partner, string $kind, int $now = 0 ): bool {
		if ( empty( $partner['active'] ) || ! self::agreed( $partner, $now ) ) {
			return false;
		}
		if ( self::USE_LINK === $kind ) {
			return true;
		}
		return ( $partner['use'] ?? self::DEFAULT_USE ) === $kind;
	}
}
