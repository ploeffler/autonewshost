<?php
// Start page stand-in for DedupeTest. Every definition is guarded.
if ( ! function_exists( 'is_front_page' ) ) {
	function is_front_page() {
		return (bool) ( $GLOBALS['anh_nd_dedupe_front_page'] ?? true );
	}
}
