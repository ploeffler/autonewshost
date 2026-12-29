<?php
namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Admin\SettingsPage;
use PHPUnit\Framework\TestCase;

final class CheckLimitNoticeTest extends TestCase {
	public function test_daily_limit_names_numbers_and_links_to_setting(): void {
		$html = SettingsPage::limit_html( array( 'used' => 20, 'daily' => 20 ) );
		$this->assertStringContainsString( '20 of 20', $html );
		$this->assertStringContainsString( 'tab=run&section=check', $html );
		$this->assertStringContainsString( 'anh_nd_anh_nd_check_daily_limit', $html );
	}

	public function test_per_run_limit_is_named_apart(): void {
		$html = SettingsPage::limit_html( array( 'used' => 3, 'daily' => 200 ) );
		$this->assertStringContainsString( 'per run', $html );
		$this->assertStringContainsString( 'anh_nd_anh_nd_check_per_run', $html );
	}
}
