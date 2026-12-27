<?php
/**
 * Renderer that may deliver by upload.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Render\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Only these renderers get an upload address and token with their job (RenderJob::$upload_url
 * and $upload_token). The upload takes a ZIP bundle, see Bundle. A renderer whose
 * environment cannot reach the site ignores both and delivers through fetch().
 */
interface UploadRenderer extends Renderer {
}
