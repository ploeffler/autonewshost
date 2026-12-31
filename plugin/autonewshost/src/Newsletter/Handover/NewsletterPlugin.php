<?php
/**
 * Hand-over to The Newsletter Plugin ("Newsletter").
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter\Handover;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the edition into the newsletter table of the plugin as a draft for one list; "send"
 * puts it into the sending state, from which the plugin's own cron delivers it. Lists are the
 * numbered lists of the plugin, their names live in its options. The unsubscribe link is the
 * plugin's placeholder.
 */
final class NewsletterPlugin implements Target {

	public const ID = 'newsletter';

	/**
	 * Highest number of lists the plugin has.
	 */
	private const MOST_LISTS = 40;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Newsletter';
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed(): bool {
		return class_exists( '\Newsletter' ) && class_exists( '\TNP_Email' ) && defined( 'NEWSLETTER_USERS_TABLE' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function lists(): array {
		if ( ! $this->installed() ) {
			return array();
		}
		$stored = get_option( 'newsletter_lists' );
		$stored = is_array( $stored ) ? $stored : array();
		$lists  = array();
		for ( $number = 1; $number <= self::MOST_LISTS; $number++ ) {
			$name = isset( $stored[ 'list_' . $number ] ) && is_scalar( $stored[ 'list_' . $number ] ) ? trim( (string) $stored[ 'list_' . $number ] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$lists[] = array(
				'id'   => (string) $number,
				'name' => $name,
			);
		}
		return $lists;
	}

	/**
	 * {@inheritDoc}
	 */
	public function hand( array $edition, string $list_id, bool $send ): Outcome {
		if ( ! $this->installed() ) {
			return Outcome::failed( __( 'Newsletter is not active.', 'autonewshost' ) );
		}
		global $wpdb;
		$number = (int) $list_id;
		if ( $number < 1 || $number > self::MOST_LISTS ) {
			return Outcome::failed( __( 'Choose a list first.', 'autonewshost' ) );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the column is a constant and an int, the status comes from prepare().
		$where = $wpdb->prepare( 'WHERE status = %s AND list_' . $number . ' = 1', 'C' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table, read like the plugin reads it.
		$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . NEWSLETTER_USERS_TABLE . ' ' . $where );
		$saved = \Newsletter::instance()->save_email(
			array(
				'subject'      => (string) $edition['subject'],
				'message'      => (string) $edition['html'] . $this->unsubscribe(),
				'message_text' => '',
				'type'         => 'message',
				'status'       => $send ? \TNP_Email::STATUS_SENDING : \TNP_Email::STATUS_DRAFT,
				'editor'       => \TNP_Email::EDITOR_HTML,
				'track'        => 1,
				'send_on'      => time(),
				'total'        => $total,
				'query'        => 'SELECT * FROM ' . NEWSLETTER_USERS_TABLE . ' ' . $where,
				'options'      => array(
					'lists'  => array( $number ),
					'status' => 'C',
				),
			)
		);
		if ( ! is_object( $saved ) || empty( $saved->id ) ) {
			return Outcome::failed( __( 'Newsletter did not take the edition.', 'autonewshost' ) );
		}
		return Outcome::ok( (string) $saved->id );
	}

	/**
	 * The plugin's own unsubscribe link, which it fills in when sending.
	 */
	private function unsubscribe(): string {
		return '<p><a href="{unsubscription_url}">' . esc_html__( 'Unsubscribe from this newsletter', 'autonewshost' ) . '</a></p>';
	}
}
