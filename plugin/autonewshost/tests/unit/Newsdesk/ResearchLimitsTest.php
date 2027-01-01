<?php
use Autonewshost\Newsdesk\Admin\ConnectionsPage;
use Autonewshost\Newsdesk\Check\ResearchLimits;
use Autonewshost\Newsdesk\Connectors\Budget;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/AdminWpStubs.php';

/**
 * The four limits of the counter research are named apart, and the waiting message of a story can
 * point at the field of the limit that holds it back.
 */
final class ResearchLimitsTest extends TestCase {

	protected function setUp(): void {
		anh_nd_test_reset();
		$GLOBALS['anh_nd_wp']['can'] = true;
	}

	public function test_each_limit_has_a_name_of_its_own(): void {
		$names = array();
		foreach ( array( Budget::BLOCK_STORY_SEARCHES, Budget::BLOCK_STORY_COST, Budget::BLOCK_NEWSROOM_COST, Budget::BLOCK_SITE_COST, ResearchLimits::LEGACY ) as $code ) {
			$names[ $code ] = ResearchLimits::name( $code );
			$this->assertNotSame( '', $names[ $code ], $code . ' has a name' );
		}
		$this->assertCount( 5, array_unique( $names ), 'no two limits read the same' );
		$this->assertSame( '', ResearchLimits::name( 'search' ), 'a failure is no limit' );
		$this->assertSame( '', ResearchLimits::name( '' ) );
	}

	public function test_the_backend_limits_point_at_their_own_field(): void {
		$fields = array();
		foreach ( ResearchLimits::codes() as $code ) {
			$this->assertTrue( ResearchLimits::in_backend( $code ), $code . ' is changed in the backend' );
			$field          = ResearchLimits::field( $code );
			$fields[ $code ] = $field;
			$this->assertNotSame( '', $field );
			$this->assertStringContainsString( $field, ConnectionsPage::limit_url( $code ), 'the link goes to the field itself' );
			$this->assertStringContainsString( 'tab=connections', ConnectionsPage::limit_url( $code ) );
			$this->assertStringContainsString( 'section=connectors', ConnectionsPage::limit_url( $code ) );
		}
		$this->assertCount( 3, array_unique( $fields ), 'every field is its own' );
		$this->assertStringContainsString( 'anh-evidence-limits', ResearchLimits::field( ResearchLimits::LEGACY ), 'old records point at the whole panel' );
	}

	public function test_the_newsroom_limit_is_not_a_field_of_the_backend(): void {
		$this->assertFalse( ResearchLimits::in_backend( Budget::BLOCK_NEWSROOM_COST ) );
		$this->assertSame( '', ResearchLimits::field( Budget::BLOCK_NEWSROOM_COST ) );
		$this->assertSame( '', ConnectionsPage::limit_url( Budget::BLOCK_NEWSROOM_COST ), 'no backend link for the newsroom' );
		$this->assertSame( 'redaktion/profil/grenze', ResearchLimits::WORKSPACE );
	}

	public function test_the_posted_limits_keep_the_limit_when_a_number_is_wrong(): void {
		$good = ConnectionsPage::evidence_limits_input( array( 'evidence_searches' => '6', 'evidence_cost' => '0,25', 'evidence_daily_cost' => '2' ) );
		$this->assertSame( array( true, '', 6, '0.25', '2' ), array( $good['ok'], $good['error'], $good['searches'], $good['cost'], $good['daily'] ) );

		$nothing = ConnectionsPage::evidence_limits_input( array( 'evidence_searches' => '0', 'evidence_cost' => '0', 'evidence_daily_cost' => '' ) );
		$this->assertSame( array( true, 0, '', '' ), array( $nothing['ok'], $nothing['searches'], $nothing['cost'], $nothing['daily'] ), '0 and empty mean no limit' );

		$this->assertSame( 500, ConnectionsPage::evidence_limits_input( array( 'evidence_searches' => '99999' ) )['searches'], 'the field keeps a sane ceiling' );
		$this->assertSame( 0, ConnectionsPage::evidence_limits_input( array( 'evidence_searches' => '-3' ) )['searches'] );

		foreach ( array( 'viel', '-1', '2000', '0.5.2' ) as $wrong ) {
			$input = ConnectionsPage::evidence_limits_input( array( 'evidence_searches' => '5', 'evidence_cost' => '1', 'evidence_daily_cost' => $wrong ) );
			$this->assertFalse( $input['ok'], $wrong . ' is no amount' );
			$this->assertNotSame( '', $input['error'] );
			$this->assertSame( array( 0, '', '' ), array( $input['searches'], $input['cost'], $input['daily'] ), 'a wrong field saves nothing at all' );
		}
	}
}
