<?php
/**
 * Unit test bootstrap (Brain Monkey, no WordPress).
 *
 * @package Autonewshost
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'ANH_FILE', dirname( __DIR__ ) . '/autonewshost.php' );
define( 'ANH_DIR', dirname( __DIR__ ) . '/' );
define( 'ANH_MIN_FACTCHECKER_VERSION', '2.1.0' );
require dirname( __DIR__ ) . '/vendor/autoload.php';
