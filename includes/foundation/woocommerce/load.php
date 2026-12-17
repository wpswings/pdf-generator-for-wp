<?php
/**
 * WooCommerce documents module: document registry, generation and email attachments.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-woo-document-number.php';
require_once __DIR__ . '/class-pgfw-woo-documents.php';
require_once __DIR__ . '/class-pgfw-woo-email-attachments.php';

add_action( 'woocommerce_loaded', array( 'PGFW_Woo_Email_Attachments', 'init' ) );
if ( did_action( 'woocommerce_loaded' ) ) {
	PGFW_Woo_Email_Attachments::init();
}
