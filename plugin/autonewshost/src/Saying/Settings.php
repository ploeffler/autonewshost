<?php
/**
 * What a show says about its sayings.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Saying;

use Autonewshost\Special\Link;

defined( 'ABSPATH' ) || exit;

/**
 * The settings of one show of the type "saying": where the sayings may come from and in what order,
 * how one is chosen, how long it stays out of use, whether one sentence of explanation is wanted,
 * and the dialect and style of the dialect source. They belong to the specialist editor of the
 * show, so two shows that name the same editor live from the same sources.
 */
final class Settings {

	public const META = '_anh_saying';

	/**
	 * The sources a show may name, in the order of the offer.
	 */
	public const SOURCES = array( 'bauernregeln', 'list', 'fortune', 'insult', 'ai' );

	/**
	 * Dialects of the dialect source.
	 */
	public const DIALECTS = array( 'at', 'de', 'ch' );

	/**
	 * Styles of the dialect source. "derb" has to be switched on about the dialect.
	 */
	public const STYLES = array( 'humorvoll', 'derb' );

	/**
	 * What a show of this type starts with: the farm rules of the day, then its own collection,
	 * nothing from the model.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'sources'     => array( 'bauernregeln', 'list' ),
			'selection'   => Pick::BY_DATE,
			'repeat_days' => 365,
			'explanation' => false,
			'dialect'     => 'at',
			'style'       => 'humorvoll',
			'ai'          => false,
		);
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
	 * Stores what was sent, and hands back the settings as they now stand. A source that is not
	 * offered and a value that is not allowed is left out instead of refused: the offer of the
	 * page is the truth.
	 *
	 * @param int                 $show_id Show.
	 * @param array<string,mixed> $input   Sent fields.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function save( int $show_id, array $input ) {
		if ( $show_id <= 0 || ! get_post( $show_id ) ) {
			return new \WP_Error( 'anh_saying_show', __( 'This show does not exist.', 'autonewshost' ) );
		}
		$settings = self::clean( array_merge( self::get( $show_id ), $input ) );
		if ( in_array( 'insult', $settings['sources'], true ) && 'derb' === $settings['style'] && empty( $input['derb_confirmed'] ) ) {
			return new \WP_Error( 'anh_saying_derb', __( 'The rough style has to be switched on about the dialect.', 'autonewshost' ) );
		}
		Link::store( $show_id, self::META, $settings );
		return $settings;
	}

	/**
	 * The sources in the order the show wants them tried.
	 *
	 * @param int $show_id Show.
	 * @return string[]
	 */
	public static function order( int $show_id ): array {
		$settings = self::get( $show_id );
		return array_values( array_intersect( $settings['sources'], self::SOURCES ) );
	}

	/**
	 * Brings fields into the shape of the defaults.
	 *
	 * @param array<string,mixed> $input Fields, raw.
	 * @return array<string,mixed>
	 */
	public static function clean( array $input ): array {
		$data    = self::defaults();
		$sources = array();
		foreach ( (array) ( $input['sources'] ?? $data['sources'] ) as $source ) {
			$source = is_string( $source ) ? sanitize_key( $source ) : '';
			if ( in_array( $source, self::SOURCES, true ) && ! in_array( $source, $sources, true ) ) {
				$sources[] = $source;
			}
		}
		$data['sources']     = $sources;
		$selection           = is_string( $input['selection'] ?? null ) ? sanitize_key( (string) $input['selection'] ) : '';
		$data['selection']   = in_array( $selection, Pick::SELECTIONS, true ) ? $selection : $data['selection'];
		$data['repeat_days'] = max( 1, min( 3650, (int) ( $input['repeat_days'] ?? $data['repeat_days'] ) ) );
		$data['explanation'] = (bool) ( $input['explanation'] ?? $data['explanation'] );
		$dialect             = is_string( $input['dialect'] ?? null ) ? sanitize_key( (string) $input['dialect'] ) : '';
		$data['dialect']     = in_array( $dialect, self::DIALECTS, true ) ? $dialect : $data['dialect'];
		$style               = is_string( $input['style'] ?? null ) ? sanitize_key( (string) $input['style'] ) : '';
		$data['style']       = in_array( $style, self::STYLES, true ) ? $style : $data['style'];
		$data['ai']          = (bool) ( $input['ai'] ?? $data['ai'] );
		return $data;
	}
}
