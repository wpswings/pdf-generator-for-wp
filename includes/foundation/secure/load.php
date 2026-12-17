<?php
/**
 * Secure delivery module: signed expiring links, PDF.js secure viewer and dynamic watermark.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/secure
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-secure-settings.php';
require_once __DIR__ . '/class-pgfw-watermark.php';
require_once __DIR__ . '/class-pgfw-signed-links.php';
require_once __DIR__ . '/class-pgfw-secure-viewer.php';
require_once __DIR__ . '/class-pgfw-secure-admin.php';

PGFW_Watermark::init();
PGFW_Secure_Viewer::init();
PGFW_Secure_Admin::init();

if ( ! function_exists( 'pgfw_signed_url' ) ) {
	/**
	 * Signed, expiring URL to a PDF.
	 *
	 * @since 1.7.0
	 * @param string $type file (generated-file row ID) or post (the post's PDF).
	 * @param int    $id   Target ID.
	 * @param array  $args mode (download|inline|viewer), ttl (seconds), user (bound user ID, 0 = anyone), ip (bind to IP).
	 * @return string
	 */
	function pgfw_signed_url( $type, $id, array $args = array() ) {
		return PGFW_Signed_Links::url( $type, $id, $args );
	}
}
