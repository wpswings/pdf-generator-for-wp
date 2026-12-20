<?php
/**
 * PDF layout tools: table of contents, bookmarks, page numbers, page break and hide shortcodes/blocks.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/layout
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-pdf-outline.php';
require_once __DIR__ . '/class-pgfw-layout.php';
PGFW_Layout::init();
