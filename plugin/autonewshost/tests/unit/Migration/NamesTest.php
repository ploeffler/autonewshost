<?php
/**
 * Unit test: names of Cross-Source Fact Check.
 *
 * @package Autonewshost
 */

use Autonewshost\Migration\Names;
use PHPUnit\Framework\TestCase;

/**
 * Settings, fields and widgets get the names the newsdesk reads.
 */
class NamesTest extends TestCase {

	public function test_fields(): void {
		$this->assertSame( 'anh_nd_feed_url', Names::meta( 'fc_feed_url' ) );
		$this->assertSame( '_anh_nd_event_id', Names::meta( '_fc_event_id' ) );
		$this->assertNull( Names::meta( '_edit_lock' ) );
		$this->assertNull( Names::meta( 'my_fc_field' ) );
	}

	/**
	 * Name there => name here.
	 *
	 * @return array<int,array{0:string,1:string|null}>
	 */
	public static function options(): array {
		return array(
			array( 'factchecker_ressorts', 'anh_nd_ressorts' ),
			array( 'factchecker_cron_key', 'anh_nd_cron_key' ),
			array( 'factchecker_ai_tokens', 'anh_nd_ai_tokens' ),
			array( 'factchecker_job_ab12', 'anh_nd_job_ab12' ),
			array( 'widget_factchecker_rating', 'widget_anh_nd_rating' ),
			array( 'factchecker_job_ab12_lock', null ),
			array( 'factchecker_run_lock', null ),
			array( 'factchecker_db_version', null ),
			array( 'factchecker_connections', null ),
			array( 'factchecker_oauth', null ),
			array( 'factchecker_yep_key', null ),
			array( 'factchecker_ai_openai_api_key', null ),
			array( 'factchecker_update_result_1', null ),
			array( 'blogname', null ),
		);
	}

	/**
	 * Keys in clear text, locks and the state of the other plugin stay where they are.
	 *
	 * @dataProvider options
	 * @param string      $theirs Name there.
	 * @param string|null $ours   Name here.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'options' )]
	public function test_options( string $theirs, ?string $ours ): void {
		$this->assertSame( $ours, Names::option( $theirs ) );
	}

	public function test_widgets(): void {
		$this->assertSame( 'anh_nd_rating-2', Names::widget( 'factchecker_rating-2' ) );
		$this->assertSame( 'block-7', Names::widget( 'block-7' ) );
	}
}
