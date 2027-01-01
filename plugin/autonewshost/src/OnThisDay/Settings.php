<?php
/**
 * What a show says about its events of the day.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * The settings of one show of the type "on this day": how war, attacks and disasters are handled, how
 * long an event stays out of use after it ran, and whether a model may suggest events and word the
 * text. The second look at the article and the release by a person are no settings: they always hold.
 */
final class Settings {

        public const META = '_anh_on_this_day';

        /**
         * The tones an event of war, an attack or a disaster may be told in.
         */
        public const TONES = array( Event::TONE_SOBER, Event::TONE_SKIP );

        /**
         * What a show of this type starts with: a sober tone, ten years without a repeat, and a model
         * that suggests and words.
         *
         * @return array<string,mixed>
         */
        public static function defaults(): array {
                return array(
                        'tone'         => Event::TONE_SOBER,
                        'repeat_years' => 10,
                        'ai'           => true,
                );
        }

        /**
         * Settings of one show, with the defaults for what is not set.
         *
         * @param int $show_id Show.
         * @return array<string,mixed>
         */
        public static function get( int $show_id ): array {
                $stored = $show_id > 0 ? get_post_meta( $show_id, self::META, true ) : array();
                return self::clean( is_array( $stored ) ? $stored : array() );
        }

        /**
         * Stores what was sent and hands back the settings as they now stand.
         *
         * @param int                 $show_id Show.
         * @param array<string,mixed> $input   Sent fields.
         * @return array<string,mixed>|\WP_Error
         */
        public static function save( int $show_id, array $input ) {
                if ( $show_id <= 0 || ! get_post( $show_id ) ) {
                        return new \WP_Error( 'anh_otd_show', __( 'This show does not exist.', 'autonewshost' ) );
                }
                $settings = self::clean( array_merge( self::get( $show_id ), $input ) );
                update_post_meta( $show_id, self::META, $settings );
                return $settings;
        }

        /**
         * Brings fields into the shape of the defaults.
         *
         * @param array<string,mixed> $input Fields, raw.
         * @return array<string,mixed>
         */
        public static function clean( array $input ): array {
                $data         = self::defaults();
                $tone         = is_string( $input['tone'] ?? null ) ? sanitize_key( (string) $input['tone'] ) : '';
                $data['tone'] = in_array( $tone, self::TONES, true ) ? $tone : $data['tone'];

                $data['repeat_years'] = max( 1, min( 100, (int) ( $input['repeat_years'] ?? $data['repeat_years'] ) ) );
                $data['ai']           = (bool) ( $input['ai'] ?? $data['ai'] );
                return $data;
        }
}
