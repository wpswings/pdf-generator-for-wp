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
require_once __DIR__ . '/class-pgfw-woo-templates.php';
require_once __DIR__ . '/class-pgfw-woo-admin.php';
require_once __DIR__ . '/class-pgfw-woo-my-account.php';
require_once __DIR__ . '/class-pgfw-woo-bulk-print.php';

PGFW_Woo_Templates::init();
add_action( 'admin_init', array( 'PGFW_Woo_Documents', 'move_old_files' ) );

/**
 * Order smart tags: {{order.*}}, {{customer.*}}, {{items.*}}, {{totals.*}}, {{tax.*}}, {{refund.*}}.
 * Context: pgfw_parse_smart_tags( $text, array( 'order' => $order ) ).
 */
add_filter(
	'pgfw_smart_tag_resolvers',
	function ( $resolvers ) {
		if ( ! class_exists( 'WC_Order' ) || ! interface_exists( 'PGFW_Smart_Tag_Resolver' ) ) {
			return $resolvers;
		}
		require_once __DIR__ . '/smart-tags/class-pgfw-smart-tag-resolver-order-base.php';
		foreach ( array( 'order', 'customer', 'items', 'totals', 'tax', 'refund' ) as $pgfw_group ) {
			require_once __DIR__ . '/smart-tags/class-pgfw-smart-tag-resolver-' . $pgfw_group . '.php';
			$pgfw_class  = 'PGFW_Smart_Tag_Resolver_' . ucfirst( $pgfw_group );
			$resolvers[] = new $pgfw_class();
		}
		return $resolvers;
	}
);

add_action( 'woocommerce_loaded', array( 'PGFW_Woo_Email_Attachments', 'init' ) );
add_action( 'woocommerce_loaded', array( 'PGFW_Woo_Admin', 'init' ) );
add_action( 'woocommerce_loaded', array( 'PGFW_Woo_My_Account', 'init' ) );
add_action( 'woocommerce_loaded', array( 'PGFW_Woo_Bulk_Print', 'init' ) );
if ( did_action( 'woocommerce_loaded' ) ) {
	PGFW_Woo_Email_Attachments::init();
	PGFW_Woo_Admin::init();
	PGFW_Woo_My_Account::init();
	PGFW_Woo_Bulk_Print::init();
}
