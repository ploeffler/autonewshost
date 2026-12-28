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
define( 'ANH_ND_VERSION', '1.0.0' );
define( 'ANH_ND_API_VERSION', '1.0.0' );
define( 'ANH_ND_FILE', ANH_FILE );
define( 'ANH_ND_DIR', ANH_DIR );
require dirname( __DIR__ ) . '/vendor/autoload.php';
