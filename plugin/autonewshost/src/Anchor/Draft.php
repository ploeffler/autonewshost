<?php
/**
 * Drafts of the assistant "Create anchor".
 *
 * @package Autonewshost
 */

namespace Autonewshost\Anchor;

use Autonewshost\Newsroom\StaffMember;
use Autonewshost\Render\Avatar\Figure;
use Autonewshost\Staff\Presenters;
use Autonewshost\Style\Styles;

defined( 'ABSPATH' ) || exit;

/**
 * One option per draft. A draft stays until it is adopted or discarded, so nothing that was paid
 * gets lost when the page is closed. Callers check the rights.
 */
final class Draft {

	public const PREFIX = 'anh_anchor_draft_';

	/**
	 * Most drafts of one newsroom.
	 */
	public const MAX = 20;

	/**
	 * Attempts to change a draft that other requests change as well.
	 */
	private const TRIES = 8;

	/**
	 * Starts a draft.
	 *
	 * @param int              $newsroom Newsroom.
	 * @param StaffMember|null $member   Person to change, null for a new one.
	 * @param int              $user     Who starts it.
	 * @param array<string,mixed> $values   Start values.
	 * @return array<string,mixed>
	 */
	public static function create( int $newsroom, ?StaffMember $member, int $user, array $values = array() ): array {
		$draft = $values + array(
			'id'          => wp_generate_uuid4(),
			'round'       => 0,
			'newsroom_id' => $newsroom,
			'member_id'   => $member ? $member->id : 0,
			'user'        => $user,
			'created'     => time(),
			'changed'     => time(),
			'adopting'    => 0,
			'fields'      => array(
				'name'   => $member ? $member->name : '',
				'format' => 'landscape',
				'panels' => '4',
			),
			'prompts'     => array(),
			'orders'      => array(), // Number => kind, kind, panels, template, image, images, usd, at.
			'pictures'    => array(), // Attachments that were not ordered: id => cut or upload.
			'picture'     => 0,
			'shows'       => array(), // Show => attachment.
			'voice'       => $member ? $member->voice : '',
			'service'     => '',
			'motion'      => '',
			'appearance'  => '',
			'text'        => '',
			'lora'        => '', // Of a new person; an existing one has their own.
		);
		add_option( self::PREFIX . $draft['id'], $draft, '', false );
		return $draft;
	}

	/**
	 * A stored draft.
	 *
	 * @param string $id Draft id.
	 * @return array<string,mixed>|null
	 */
	public static function get( string $id ): ?array {
		$draft = wp_is_uuid( $id ) ? get_option( self::PREFIX . $id ) : null;
		return is_array( $draft ) ? $draft : null;
	}

	/**
	 * Visual style of a draft. Until one is chosen here, the draft has no entry `look` and follows
	 * the person, so that an old draft does not take back what was changed there meanwhile.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array{style:string,style_text:string} Empty for none.
	 */
	public static function look( array $draft ): array {
		return isset( $draft['look'] ) ? Styles::sanitize( $draft['look']['style'], $draft['look']['style_text'] ) : Presenters::style( $draft['member_id'] );
	}

	/**
	 * Pictures of the digital figure. Until one is cut here, a draft follows the person.
	 *
	 * @param array<string,mixed> $draft Draft.
	 * @return array<string,int> Role => attachment.
	 */
	public static function figure( array $draft ): array {
		return isset( $draft['figure'] ) ? $draft['figure'] : Figure::of( $draft['member_id'] );
	}

	/**
	 * Drafts of a newsroom, the latest change first.
	 *
	 * @param int $newsroom Newsroom.
	 * @return array<int,array<string,mixed>>
	 */
	public static function of( int $newsroom ): array {
		global $wpdb;
		$rows   = $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
		$drafts = array_filter( array_map( 'maybe_unserialize', $rows ), static fn( $draft ): bool => is_array( $draft ) && $draft['newsroom_id'] === $newsroom );
		usort( $drafts, static fn( array $a, array $b ): int => $b['changed'] <=> $a['changed'] );
		return $drafts;
	}

	/**
	 * Changes a draft. Requests that come at the same time do not undo each other.
	 *
	 * @param string                      $id     Draft id.
	 * @param \Closure(array):(array|null) $change Gets the draft and returns the changed one, or null to leave it.
	 * @return array<string,mixed>|null Changed draft; null if it is gone, $change left it, or others were always faster.
	 */
	public static function change( string $id, \Closure $change ): ?array {
		global $wpdb;
		for ( $i = 0; $i < self::TRIES; $i++ ) {
			wp_cache_delete( self::PREFIX . $id, 'options' );
			$draft = self::get( $id );
			$next  = $draft ? $change( $draft ) : null;
			if ( ! $draft || ! is_array( $next ) ) {
				return null;
			}
			$next['round']   = $draft['round'] + 1;
			$next['changed'] = time();
			$done            = $wpdb->update(
				$wpdb->options,
				array( 'option_value' => maybe_serialize( $next ) ),
				array(
					'option_name'  => self::PREFIX . $id,
					'option_value' => maybe_serialize( $draft ),
				)
			);
			wp_cache_delete( self::PREFIX . $id, 'options' );
			if ( $done ) {
				return $next;
			}
		}
		return null;
	}

	/**
	 * Forgets a draft. Its pictures stay in the media library.
	 *
	 * @param string $id Draft id.
	 */
	public static function delete( string $id ): void {
		$draft = self::get( $id );
		if ( $draft ) {
			Lora::forget_draft( $draft );
		}
		delete_option( self::PREFIX . $id );
		TestVideo::forget( $id );
	}
}
