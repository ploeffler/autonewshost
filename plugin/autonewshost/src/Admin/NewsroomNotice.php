<?php
/**
 * Result of a form, shown after the redirect.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps messages, and after an error the entered values, for the current user
 * until the next screen.
 */
final class NewsroomNotice {

	/**
	 * Stores the result of a form.
	 *
	 * @param string[]            $errors Messages; empty means success.
	 * @param string              $form   Form key, "<action>_<id>".
	 * @param array<string,mixed> $input  Entered values to show again.
	 */
	public static function keep( array $errors, string $form = '', array $input = array() ): void {
		set_transient(
			self::key(),
			array(
				'errors' => $errors,
				'form'   => $form,
				'input'  => $input,
			),
			MINUTE_IN_SECONDS * 5
		);
	}

	/**
	 * Returns and forgets the stored result.
	 *
	 * @return array{errors:string[],form:string,input:array<string,mixed>}|null
	 */
	public static function take(): ?array {
		$notice = get_transient( self::key() );
		if ( ! is_array( $notice ) ) {
			return null;
		}
		delete_transient( self::key() );
		return $notice;
	}

	/**
	 * Transient name of the current user.
	 */
	private static function key(): string {
		return 'anh_notice_' . get_current_user_id();
	}
}
