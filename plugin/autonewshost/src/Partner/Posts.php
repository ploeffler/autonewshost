<?php
/**
 * What a decision about a text of a partner leaves behind: a draft with its origin.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Partner;

defined( 'ABSPATH' ) || exit;

/**
 * Every text of a partner that the newsroom takes over, works in or links to becomes a draft and
 * never a published post: the approval of a draft stays with a person (issue #635). The draft names
 * the partner at the text, in the stored meta and in the credit of a picture, so that the origin
 * stays with the text wherever it goes.
 */
final class Posts {

	/**
	 * Partner the post came from.
	 */
	public const META_PARTNER = '_anh_partner_post';

	/**
	 * Article the post came from.
	 */
	public const META_ARTICLE = '_anh_partner_article';

	/**
	 * Newsroom the post belongs to.
	 */
	public const META_NEWSROOM = '_anh_partner_newsroom';

	/**
	 * How the text was used, see Partner::USES.
	 */
	public const META_USE = '_anh_partner_use';

	/**
	 * Address of the original text.
	 */
	public const META_URL = '_anh_partner_url';

	/**
	 * How the partner is named at the text.
	 */
	public const META_ORIGIN = '_anh_partner_origin';

	/**
	 * Address of a picture of the partner.
	 */
	public const META_IMAGE_URL = '_anh_partner_image_url';

	/**
	 * Who made the picture.
	 */
	public const META_IMAGE_AUTHOR = '_anh_partner_image_author';

	/**
	 * Under which licence the picture stands.
	 */
	public const META_IMAGE_LICENSE = '_anh_partner_image_license';

	/**
	 * The text that stands below the picture.
	 */
	public const META_IMAGE_CREDIT = '_anh_partner_image_credit';

	/**
	 * How the draft came about: written by the AI of the newsroom, or the material as it came.
	 */
	public const META_REWRITE = '_anh_partner_rewrite';

	/**
	 * The AI of the newsroom wrote the draft in the own structure.
	 */
	public const REWRITE_AI = 'ai';

	/**
	 * The draft is the material of the partner, as it came.
	 */
	public const REWRITE_MATERIAL = 'material';

	/**
	 * Creates the draft of a decision. The status is always draft: nothing of a partner appears
	 * without the approval of a person.
	 *
	 * @param array<string,mixed> $partner Partner.
	 * @param array<string,mixed> $item    Text of the partner, see Inbox::items().
	 * @param string              $action  accept, work_in or link.
	 * @param array<string,mixed> $data    Further fields: author, license, image_url, and for a text
	 *                                     worked in `written` (title and body of the AI, see Rewrite).
	 * @param int                 $user_id Who decides.
	 * @return int|\WP_Error Post id.
	 */
	public static function draft( array $partner, array $item, string $action, array $data, int $user_id ) {
		$use = Partner::USE_LINK;
		if ( 'accept' === $action ) {
			$use = Partner::USE_ACCEPT;
		} elseif ( 'work_in' === $action ) {
			$use = Partner::USE_MATERIAL;
		}

		$written = is_array( $data['written'] ?? null ) ? $data['written'] : array();
		$title   = (string) ( $item['title'] ?? '' );
		if ( '' === $title ) {
			$title = __( 'Text of a partner', 'autonewshost' );
		}
		if ( Partner::USE_LINK === $use ) {
			/* translators: %s: title of the text of the partner. */
			$title = sprintf( __( 'Link: %s', 'autonewshost' ), $title );
		}
		if ( '' !== trim( (string) ( $written['title'] ?? '' ) ) ) {
			$title = (string) $written['title'];
		}

		$credit = self::credit( $partner, $data );
		$post   = array(
			'post_type'    => 'post',
			'post_status'  => 'draft',
			'post_title'   => wp_strip_all_tags( $title ),
			'post_content' => self::content( $partner, $item, $use, $credit, (string) ( $written['body'] ?? '' ) ),
			'post_author'  => $user_id > 0 ? $user_id : 0,
		);
		$id     = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$id = (int) $id;

		update_post_meta( $id, self::META_PARTNER, (int) $partner['id'] );
		update_post_meta( $id, self::META_ARTICLE, (int) ( $item['id'] ?? 0 ) );
		update_post_meta( $id, self::META_NEWSROOM, (int) ( $item['newsroom_id'] ?? 0 ) );
		update_post_meta( $id, self::META_USE, $use );
		update_post_meta( $id, self::META_URL, esc_url_raw( (string) ( $item['url'] ?? '' ) ) );
		update_post_meta( $id, self::META_ORIGIN, Partner::attribution( $partner ) );
		if ( 'work_in' === $action ) {
			$rewritten = '' !== trim( (string) ( $written['body'] ?? '' ) );
			update_post_meta( $id, self::META_REWRITE, $rewritten ? self::REWRITE_AI : self::REWRITE_MATERIAL );
		}
		if ( '' !== $credit ) {
			update_post_meta( $id, self::META_IMAGE_URL, esc_url_raw( (string) ( $data['image_url'] ?? '' ) ) );
			update_post_meta( $id, self::META_IMAGE_AUTHOR, sanitize_text_field( (string) ( $data['author'] ?? '' ) ) );
			update_post_meta( $id, self::META_IMAGE_LICENSE, sanitize_text_field( (string) ( $data['license'] ?? '' ) ) );
			update_post_meta( $id, self::META_IMAGE_CREDIT, $credit );
		}

		return $id;
	}

	/**
	 * The content of the draft: the text of the partner as it stands, as material, or as a link,
	 * always with the origin below it. The text of the partner is foreign input: it is cleaned here
	 * and never trusted further.
	 *
	 * @param array<string,mixed> $partner Partner.
	 * @param array<string,mixed> $item    Text of the partner.
	 * @param string              $kind    One of Partner::USES.
	 * @param string              $credit  Credit of a picture, empty for none.
	 * @param string              $written Body the AI wrote, empty when the draft is the material.
	 */
	public static function content( array $partner, array $item, string $kind, string $credit = '', string $written = '' ): string {
		$text  = wp_kses_post( (string) ( $item['text'] ?? '' ) );
		$url   = esc_url( (string) ( $item['url'] ?? '' ) );
		$name  = esc_html( (string) ( $partner['name'] ?? '' ) );
		$title = (string) ( $item['title'] ?? '' );

		if ( Partner::USE_LINK === $kind ) {
			$link = '' === $url
				? esc_html( $title )
				: '<a href="' . $url . '" rel="nofollow noopener" target="_blank">' . esc_html( $title ) . '</a>';
			$body = '<p>' . sprintf(
				/* translators: 1: name of the partner, 2: title of the text as a link. */
				esc_html__( 'A text of %1$s: %2$s', 'autonewshost' ),
				$name,
				$link
			) . '</p>';
		} elseif ( Partner::USE_MATERIAL === $kind ) {
			// The material stays in the draft, so a person sees what the draft was written from.
			if ( '' === trim( $written ) ) {
				/* translators: %s: name of the partner. */
				$label = __( 'Material of %s: not checked, not worked in yet.', 'autonewshost' );
			} else {
				/* translators: %s: name of the partner. */
				$label = __( 'Material of %s: not checked, as the partner delivered it.', 'autonewshost' );
			}
			$block = '<blockquote class="anh-partner-material"><p><strong>' . sprintf( esc_html( $label ), $name ) . '</strong></p>' . $text . '</blockquote>';
			$body  = '' === trim( $written ) ? $block : wp_kses_post( $written ) . $block;
		} else {
			$body = $text;
		}

		return $body . self::origin_line( $partner, $item, $credit );
	}

	/**
	 * The origin of a text of a partner: who delivered it, where the original stands, and the credit
	 * of a picture when one is used.
	 *
	 * @param array<string,mixed> $partner Partner.
	 * @param array<string,mixed> $item    Text of the partner.
	 * @param string              $credit  Credit of a picture, empty for none.
	 */
	public static function origin_line( array $partner, array $item, string $credit = '' ): string {
		$name = esc_html( (string) ( $partner['name'] ?? '' ) );
		$site = esc_url( (string) ( $partner['site'] ?? '' ) );
		$url  = esc_url( (string) ( $item['url'] ?? '' ) );

		$line = '' === $site
			? $name
			: '<a href="' . $site . '" rel="nofollow noopener" target="_blank">' . $name . '</a>';
		$out  = '<p class="anh-partner-origin">' . sprintf(
			/* translators: %s: name of the partner with its address. */
			esc_html__( 'Source: %s', 'autonewshost' ),
			$line
		);
		if ( '' !== $url ) {
			$out .= ' &middot; <a href="' . $url . '" rel="nofollow noopener" target="_blank">' . esc_html__( 'Original', 'autonewshost' ) . '</a>';
		}
		if ( '' !== $credit ) {
			$out .= ' &middot; ' . esc_html( $credit );
		}
		return $out . '</p>';
	}

	/**
	 * The credit of a picture: only when the partner allows pictures, the newsroom agreed a text for
	 * the credit, and both the author and the licence are known. Otherwise no picture is used.
	 *
	 * @param array<string,mixed> $partner Partner.
	 * @param array<string,mixed> $data    Fields: author, license.
	 */
	public static function credit( array $partner, array $data ): string {
		$author  = trim( sanitize_text_field( (string) ( $data['author'] ?? '' ) ) );
		$license = trim( sanitize_text_field( (string) ( $data['license'] ?? '' ) ) );
		$text    = trim( (string) ( $partner['image_credit'] ?? '' ) );

		if ( empty( $partner['images'] ) || '' === $text || '' === $author || '' === $license ) {
			return '';
		}
		return str_replace(
			array( '%author%', '%license%', '%partner%' ),
			array( $author, $license, (string) ( $partner['name'] ?? '' ) ),
			$text
		);
	}
}
