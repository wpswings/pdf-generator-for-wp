<?php
/**
 * Product catalog module (WooCommerce): catalog PDF generator, "Catalog" settings tab and
 * [pgfw_catalog_link] shortcode.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/catalog
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-catalog-settings.php';
require_once __DIR__ . '/class-pgfw-catalog.php';
require_once __DIR__ . '/class-pgfw-catalog-admin.php';

PGFW_Catalog::init();

add_action( 'woocommerce_loaded', array( 'PGFW_Catalog_Admin', 'init' ) );
if ( did_action( 'woocommerce_loaded' ) ) {
	PGFW_Catalog_Admin::init();
}
