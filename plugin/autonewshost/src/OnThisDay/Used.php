<?php
/**
 * What the last episode of a show told.
 *
 * @package Autonewshost
 */

namespace Autonewshost\OnThisDay;

defined( 'ABSPATH' ) || exit;

/**
 * The event that went into the last script of a show, with the block as spoken. The approval reads it
 * back, so it can tell which event of the collection stands in the script, whether the number of
 * years is the calculated one and whether a model worded the text.
 */
final class Used {

        public const OPTION = 'anh_on_this_day_used';

        /**
         * Notes the event of the last script of a show.
         *
         * @param int    $show_id Show.
         * @param Event  $event   Event.
         * @param string $text    Its block as it stands in the script.
         * @param int    $years   Years the block announces.
         * @param bool   $ai      Whether a model worded the text.
         * @param int    $when    Timestamp.
         */
        public static function remember( int $show_id, Event $event, string $text, int $years, bool $ai, int $when ): void {
                if ( $show_id <= 0 ) {
                        return;
                }
                $all             = self::all();
                $all[ $show_id ] = array(
                        'id'    => $event->id,
                        'text'  => $text,
                        'years' => $years,
                        'ai'    => $ai,
                        'at'    => $when,
                );
                update_option( self::OPTION, $all, false );
        }

        /**
         * The event of the last script of a show, empty if there is none.
         *
         * @param int $show_id Show.
         * @return array{id:int,text:string,years:int,ai:bool,at:int}
         */
        public static function last( int $show_id ): array {
                $all = self::all();
                $one = $all[ $show_id ] ?? array();
                return array(
                        'id'    => (int) ( $one['id'] ?? 0 ),
                        'text'  => (string) ( $one['text'] ?? '' ),
                        'years' => (int) ( $one['years'] ?? 0 ),
                        'ai'    => ! empty( $one['ai'] ),
                        'at'    => (int) ( $one['at'] ?? 0 ),
                );
        }

        /**
         * All notes.
         *
         * @return array<int,array<string,mixed>>
         */
        private static function all(): array {
                $all = get_option( self::OPTION, array() );
                return is_array( $all ) ? $all : array();
        }
}
