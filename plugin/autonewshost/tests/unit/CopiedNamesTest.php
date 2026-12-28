<?php
/**
 * Names of the plugin Cross-Source Fact Check inside the newsdesk (W8-A).
 *
 * @package Autonewshost
 */

use PHPUnit\Framework\TestCase;

/**
 * The newsdesk uses its own names everywhere. What is left is on this list, because posts,
 * links, themes or other sites depend on it.
 */
class CopiedNamesTest extends TestCase {

	private const ALLOWED = array(
		'Comment on data that is never touched'   => '/\(`fc_`, `factchecker_`\)/',
		'Shortcodes in posts and widgets'         => '/factchecker_(breaking|events|focus|focus_home|focus_list|focus_running|home_feed|how|keywords|rating|related)?(?![a-z_])/',
		'Blocks in posts'                         => '#factchecker/(breaking|events|focus|focus-list|focus-running|home-feed|how|keywords|related)?(?![a-z-])#',
		'Address parts in links, also query vars' => '/fc_(country|days|focus|rating|region|ressort|source)(?![a-z_])/',
		'Header elements of the theme Blocksy'    => '/factchecker-(ampel|language-switcher|search)(?![a-z-])/',
		'Settings of these header elements'       => '/fc_(search_(button|focus|placeholder|ressort)|ticker_(label|meta|speed))(?![a-z_])/',
		'Stored choice of the post layout'        => '/([\'"])factchecker\1/',
		'Menu entry of the running focus'         => '/#factchecker-running-focus/',
		'CSS class of the rating markup'          => '/factchecker-claimreview/',
		'Export format, read by both plugins'     => '#factchecker-sources|github\.com/ploeffler/factchecker/ns#',
		'Key label, else copied mirror keys are unreadable' => '/factchecker-mirror\|/',
		'Question whether Cross-Source Fact Check is active' => '/\'FACTCHECKER_VERSION\'/',
	);

	public function test_only_listed_names_are_left(): void {
		$found = array();
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src/Newsdesk', FilesystemIterator::SKIP_DOTS ) );
		$used  = array();
		foreach ( $files as $file ) {
			$text = (string) file_get_contents( (string) $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
			foreach ( self::ALLOWED as $reason => $pattern ) {
				$text = preg_replace( $pattern, '', $text, -1, $count );
				if ( $count ) {
					$used[ $reason ] = true;
				}
			}
			if ( preg_match_all( '/^.*(?:\bfc_|_fc_|factchecker).*$/mi', $text, $lines ) ) {
				$found[ (string) $file ] = $lines[0];
			}
		}
		$this->assertSame( array(), $found );
		$this->assertCount( count( self::ALLOWED ), $used, 'An entry of the list is no longer needed.' );
	}

	/**
	 * Defining a FACTCHECKER constant would make Cross-Source Fact Check look active.
	 */
	public function test_the_plugin_defines_no_factchecker_constant(): void {
		$root  = dirname( __DIR__, 2 );
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/src', FilesystemIterator::SKIP_DOTS ) );
		foreach ( array_merge( array( $root . '/autonewshost.php', $root . '/uninstall.php' ), array_map( 'strval', iterator_to_array( $files, false ) ) ) as $file ) {
			$code = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
			$this->assertDoesNotMatchRegularExpression( '/define\(\s*[\'"]FACTCHECKER_/', $code, $file );
		}
	}
}
