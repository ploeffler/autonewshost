<?php

namespace Autonewshost\Newsdesk\Tests;

use Autonewshost\Newsdesk\Sources\SourceList;
use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_post_meta' ) ) {
        /**
         * Post meta of the other unit tests, in memory.
         *
         * @param int    $post   Post id.
         * @param string $key    Meta key.
         * @param bool   $single Single value.
         */
        function get_post_meta( $post, $key = '', $single = false ) {
                return $GLOBALS['anh_nd_test_meta'][ $post ][ $key ] ?? '';
        }
}

/**
 * Domain that names a source without a title.
 */
final class SourceListTest extends TestCase {

        public function test_the_domain_comes_from_the_feed_and_falls_back_to_the_website(): void {
                $GLOBALS['anh_nd_test_meta'] = array(
                        7 => array( 'anh_nd_feed_url' => 'https://www.bmi.gov.at/rss/feed.xml' ),
                        8 => array( 'anh_nd_site_url' => 'https://Polizei.Brandenburg.de/' ),
                        9 => array(),
                );

                $this->assertSame( 'bmi.gov.at', SourceList::domain( 7 ) );
                $this->assertSame( 'polizei.brandenburg.de', SourceList::domain( 8 ) );
                $this->assertSame( '', SourceList::domain( 9 ) );
        }
}
