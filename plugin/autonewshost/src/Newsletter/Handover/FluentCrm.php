<?php
/**
 * Hand-over to FluentCRM.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Newsletter\Handover;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the edition as a FluentCRM campaign for one list. FluentCRM adds its own footer with
 * the unsubscribe link; the campaign is a draft, and "send" hands it to the plugin's sending
 * path. Without a single contact in the list FluentCRM refuses to send and says so.
 */
final class FluentCrm implements Target {

	public const ID = 'fluentcrm';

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
		return 'FluentCRM';
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed(): bool {
		return class_exists( '\FluentCrm\App\Models\Campaign' ) && class_exists( '\FluentCrm\App\Models\Lists' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function lists(): array {
		if ( ! $this->installed() ) {
			return array();
		}
		$lists = array();
		foreach ( \FluentCrm\App\Models\Lists::orderBy( 'title', 'ASC' )->get() as $list ) {
			$lists[] = array(
				'id'   => (string) $list->id,
				'name' => (string) $list->title,
			);
		}
		return $lists;
	}

	/**
	 * {@inheritDoc}
	 */
	public function hand( array $edition, string $list_id, bool $send ): Outcome {
		if ( ! $this->installed() ) {
			return Outcome::failed( __( 'FluentCRM is not active.', 'autonewshost' ) );
		}
		$number = (int) $list_id;
		if ( $number < 1 ) {
			return Outcome::failed( __( 'Choose a list first.', 'autonewshost' ) );
		}
		$subject  = (string) $edition['subject'];
		$settings = array(
			'sending_filter' => 'list_tag',
			'subscribers'    => array(
				array(
					'list' => (string) $number,
					'tag'  => 'all',
				),
			),
		);
		$campaign = \FluentCrm\App\Models\Campaign::create(
			array(
				'title'  => mb_substr( $subject, 0, 180 ),
				'type'   => 'campaign',
				'status' => 'draft',
			)
		);
		$campaign->fill(
			array(
				'email_subject'   => $subject,
				'email_body'      => (string) $edition['html'],
				'design_template' => 'simple',
				'settings'        => $settings,
				'status'          => 'draft',
			)
		);
		$campaign->save();
		$remote = (string) $campaign->id;
		if ( ! $send ) {
			return Outcome::ok( $remote );
		}
		$count = (int) ( new \FluentCrm\App\Models\Campaign() )->getSubscriberIdsCountBySegmentSettings( $settings );
		if ( $count < 1 ) {
			return Outcome::failed( __( 'FluentCRM found no contacts in this list, so the draft stays unsent.', 'autonewshost' ) );
		}
		$settings['sending_type'] = 'instant';
		$campaign->fill(
			array(
				'recipients_count' => $count,
				'settings'         => $settings,
				'status'           => 'processing',
			)
		);
		$campaign->save();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- FluentCRM's own action, which its campaign controller fires to start the sending.
		do_action( 'fluent_crm/campaign_set_send_now', $campaign, $count );
		return Outcome::ok( $remote );
	}
}
