<?php
/**
 * The block a show gets from a partner newsroom.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

use Autonewshost\Script\Segment;

defined( 'ABSPATH' ) || exit;

/**
 * A show that names a specialist editor of the logic "partner" tells what the newsroom took over
 * from that partner: only texts a person decided on, each with the partner named as its origin. The
 * newsroom of the show decides what it sees: a partner of another newsroom never reaches this show.
 */
final class Material {

	/**
	 * How many texts one block takes.
	 */
	public const LIMIT = 5;

	/**
	 * The block of this episode.
	 *
	 * @param array<string,mixed> $show   Show.
	 * @param array<string,mixed> $format Format.
	 * @return Segment[]|\WP_Error
	 */
	public function __invoke( array $show, array $format ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- signature of the material callable.
		$show_id  = (int) ( $show['id'] ?? 0 );
		$newsroom = (int) ( $show['newsroom_id'] ?? 0 );
		$partner  = Settings::partner( $show_id );
		if ( ! $partner ) {
			return new \WP_Error( 'anh_partner_none', __( 'This show names no partner newsroom.', 'autonewshost' ) );
		}
		if ( (int) $partner['newsroom_id'] !== $newsroom ) {
			return new \WP_Error( 'anh_partner_newsroom', __( 'This partner belongs to another newsroom.', 'autonewshost' ) );
		}

		$segments = array();
		foreach ( Inbox::items( $newsroom, Inbox::ACCEPTED ) as $item ) {
			if ( (int) $item['partner_id'] !== (int) $partner['id'] ) {
				continue;
			}
			$segments[] = new Segment(
				Logic::SOURCE,
				self::text( $partner, $item ),
				0,
				Segment::ORIGIN_SOURCE,
				0,
				'',
				array(),
				array(),
				false,
				array(
					'partner' => (string) $partner['name'],
					'site'    => (string) ( $partner['site'] ?? '' ),
					'title'   => trim( wp_strip_all_tags( (string) ( $item['title'] ?? '' ) ) ),
					'url'     => (string) ( $item['url'] ?? '' ),
				)
			);
			if ( count( $segments ) >= self::LIMIT ) {
				break;
			}
		}
		if ( ! $segments ) {
			return new \WP_Error( 'anh_partner_empty', __( 'This partner delivered nothing that the newsroom took over.', 'autonewshost' ) );
		}
		return $segments;
	}

	/**
	 * What is said about one text: its title, the name of the partner and the first sentences.
	 *
	 * @param array<string,mixed> $partner Partner.
	 * @param array<string,mixed> $item    Text of the partner.
	 */
	public static function text( array $partner, array $item ): string {
		$title = trim( wp_strip_all_tags( (string) ( $item['title'] ?? '' ) ) );
		$body  = trim( wp_strip_all_tags( (string) ( $item['text'] ?? '' ) ) );
		$body  = mb_substr( $body, 0, 400 );
		$name  = (string) ( $partner['name'] ?? '' );

		$text = '' === $title ? $name : $title . '.';
		/* translators: %s: name of the partner newsroom. */
		$text .= ' ' . sprintf( __( 'A text of our partner %s.', 'autonewshost' ), $name );
		return '' === $body ? $text : $text . ' ' . $body;
	}
}
