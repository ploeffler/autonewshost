<?php
// Stand-in for dbDelta() in unit tests: records the schema statements.
if ( ! function_exists( 'dbDelta' ) ) {
	function dbDelta( $queries = '' ) {
		$GLOBALS['anh_nd_dbdelta'][] = $queries;
		return array();
	}
}
