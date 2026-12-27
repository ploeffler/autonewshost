<?php
/**
 * Renderer for tests that may deliver by upload.
 *
 * @package Autonewshost
 */

use Autonewshost\Render\Core\UploadRenderer;

require_once __DIR__ . '/MockRenderer.php';

/**
 * Mock with upload address and token.
 */
class MockUploadRenderer extends MockRenderer implements UploadRenderer {
}
