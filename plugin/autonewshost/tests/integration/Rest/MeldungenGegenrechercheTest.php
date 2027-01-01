<?php
/**
 * The waiting message of a story names the limit that holds the counter research back and points at
 * the field of that limit (#576, row GR-A).
 *
 * @package Autonewshost
 */

use Autonewshost\Newsdesk\Check\CounterResearch;
use Autonewshost\Newsdesk\Connectors\Budget;
use Autonewshost\Newsdesk\Data\Store;

require_once __DIR__ . '/RestCase.php';

final class MeldungenGegenrechercheTest extends RestCase {

	/**
	 * Stores the record of a counter research that waits for the given reason.
	 *
	 * @param string $reason   Reason as CounterResearch stores it.
	 * @param int    $newsroom Newsroom that pays, 0 for the one of the fixtures.
	 */
	private function waiting( string $reason, int $newsroom = 0 ): void {
		Store::save_research(
			array(
				'event_id'    => $this->ids['story'],
				'newsroom_id' => $newsroom > 0 ? $newsroom : $this->ids['home'],
				'status'      => CounterResearch::WAITING,
				'reason'      => $reason,
				'fingerprint' => md5( 'geheim' ),
				'attempts'    => 0,
				'updated_at'  => time(),
				'details'     => '{}',
			)
		);
	}

	/**
	 * Reads the counter research part of the story.
	 *
	 * @return array<string,mixed>
	 */
	private function research(): array {
		$response = $this->call( 'GET', '/meldungen/{story}' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertArrayHasKey( 'research', $data );
		return (array) $data['research'];
	}

	public function test_the_hint_names_the_limit_and_links_its_field(): void {
		self::login( 'administrator', $this->ids['home'] );
		$this->waiting( Budget::BLOCK_SITE_COST );

		$limit = $this->research()['limit'];

		$this->assertStringContainsString( 'whole website', $limit['name'] );
		$this->assertStringContainsString( 'anh-evidence-daily-cost', $limit['url'], 'the link goes to the field itself' );
		$this->assertSame( '', $limit['who'], 'a link needs no note about who may change it' );
		$this->assertFalse( $limit['workspace'] );
	}

	public function test_the_newsroom_limit_links_into_the_workspace(): void {
		self::login( 'anh_editor_in_chief', $this->ids['home'] );
		$this->waiting( Budget::BLOCK_NEWSROOM_COST );

		$limit = $this->research()['limit'];

		$this->assertStringContainsString( 'newsroom', $limit['name'] );
		$this->assertStringContainsString( '#/redaktion/profil/grenze', $limit['url'] );
		$this->assertTrue( $limit['workspace'], 'the field is in the workspace itself' );
		$this->assertSame( '', $limit['who'] );
	}

	public function test_who_may_not_open_the_field_reads_who_can_change_it(): void {
		self::login( 'anh_editor', $this->ids['home'] );

		$this->waiting( Budget::BLOCK_STORY_SEARCHES );
		$backend = $this->research()['limit'];
		$this->assertStringContainsString( 'searches', $backend['name'] );
		$this->assertSame( '', $backend['url'], 'the backend field stays shut for an editor' );
		$this->assertStringContainsString( 'administrator', $backend['who'] );

		$this->waiting( Budget::BLOCK_NEWSROOM_COST );
		$own = $this->research()['limit'];
		$this->assertSame( '', $own['url'], 'the newsroom limit stays shut for an editor' );
		$this->assertStringContainsString( 'manages the newsroom', $own['who'] );
	}

	public function test_a_reason_stored_before_the_limits_were_named_stays_readable(): void {
		self::login( 'administrator', $this->ids['home'] );
		$this->waiting( 'limit' );

		$limit = $this->research()['limit'];

		$this->assertNotSame( '', $limit['name'] );
		$this->assertStringContainsString( 'anh-evidence-limits', $limit['url'], 'old records point at the whole panel' );
	}

	public function test_another_reason_has_no_hint(): void {
		self::login( 'administrator', $this->ids['home'] );
		$this->waiting( 'search' );

		$this->assertNull( $this->research()['limit'] );
	}
}
