<?php
/**
 * Flipbook tools: text search, lead gate before viewing, view tracking.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/flipbook
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-flipbook-tools.php';
PGFW_Flipbook_Tools::init();
