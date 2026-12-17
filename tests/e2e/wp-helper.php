<?php
/**
 * E2E helper, run with the site's PHP CLI: php wp-helper.php <command> [args]
 *
 * Commands (print JSON):
 *   setup           Back up the options it changes, enable invoices + email attachment,
 *                   allow guest COD checkout, create the test product.
 *   order <id>      Invoice number / sequence of an order.
 *   teardown        Delete test orders and product, restore the backed-up options.
 *
 * WP is located from PGFW_E2E_WP_LOAD or ../../../../../wp-load.php.
 *
 * @package Pdf_Generator_For_Wp
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$pgfw_wp_load = getenv( 'PGFW_E2E_WP_LOAD' ) ? getenv( 'PGFW_E2E_WP_LOAD' ) : dirname( __DIR__, 5 ) . '/wp-load.php';
if ( ! file_exists( $pgfw_wp_load ) ) {
	fwrite( STDERR, "wp-load.php not found: $pgfw_wp_load\n" );
	exit( 1 );
}
require $pgfw_wp_load;

const PGFW_E2E_EMAIL   = 'pgfw-e2e@example.com';
const PGFW_E2E_SKU     = 'PGFW-E2E-1';
const PGFW_E2E_BACKUP  = 'pgfw_e2e_options_backup';
const PGFW_E2E_OPTIONS = array(
	'wpg_enable_plugin',
	'wpg_attach_invoice_emails',
	'wpg_attach_invoice_statuses',
	'wpg_generate_invoice_from_cache',
	'wpg_current_invoice_id',
	'woocommerce_enable_guest_checkout',
	'woocommerce_cod_settings',
	'woocommerce_allowed_countries',
	'woocommerce_specific_allowed_countries',
	'woocommerce_default_country',
	'woocommerce_coming_soon',
);

/**
 * Print JSON and exit.
 *
 * @param mixed $data Data.
 */
function pgfw_e2e_out( $data ) {
	echo wp_json_encode( $data ) . "\n";
	exit( 0 );
}

/**
 * Test orders.
 *
 * @return WC_Order[]
 */
function pgfw_e2e_orders() {
	return wc_get_orders(
		array(
			'billing_email' => PGFW_E2E_EMAIL,
			'limit'         => -1,
			'type'          => 'shop_order',
		)
	);
}

$pgfw_command = isset( $argv[1] ) ? $argv[1] : '';

// The order spec needs WooCommerce; without it, report a skip instead of failing the whole run.
if ( ! class_exists( 'WooCommerce' ) && in_array( $pgfw_command, array( 'setup', 'order', 'teardown' ), true ) ) {
	pgfw_e2e_out( array( 'skip' => 'WooCommerce is not active' ) );
}

switch ( $pgfw_command ) {
	case 'setup':
		if ( false === get_option( PGFW_E2E_BACKUP ) ) {
			$pgfw_backup = array();
			foreach ( PGFW_E2E_OPTIONS as $pgfw_option ) {
				$pgfw_backup[ $pgfw_option ] = get_option( $pgfw_option, null );
			}
			add_option( PGFW_E2E_BACKUP, $pgfw_backup, '', false );
		}
		update_option( 'wpg_enable_plugin', 'yes' );
		update_option( 'wpg_attach_invoice_emails', array( 'customer_processing_order', 'customer_on_hold_order' ) );
		update_option( 'wpg_attach_invoice_statuses', '' );
		update_option( 'wpg_generate_invoice_from_cache', '' );
		update_option( 'woocommerce_enable_guest_checkout', 'yes' );
		update_option( 'woocommerce_coming_soon', 'no' );
		update_option( 'woocommerce_default_country', 'GB' );
		update_option( 'woocommerce_allowed_countries', 'specific' );
		update_option( 'woocommerce_specific_allowed_countries', array( 'GB' ) );
		$pgfw_cod                       = (array) get_option( 'woocommerce_cod_settings', array() );
		$pgfw_cod['enabled']            = 'yes';
		$pgfw_cod['enable_for_virtual'] = 'yes';
		$pgfw_cod['enable_for_methods'] = array();
		update_option( 'woocommerce_cod_settings', $pgfw_cod );

		$pgfw_product_id = wc_get_product_id_by_sku( PGFW_E2E_SKU );
		if ( ! $pgfw_product_id ) {
			$pgfw_product = new WC_Product_Simple();
			$pgfw_product->set_name( 'PGFW E2E Product' );
			$pgfw_product->set_sku( PGFW_E2E_SKU );
			$pgfw_product->set_regular_price( '15' );
			$pgfw_product->set_virtual( true );
			$pgfw_product->set_status( 'publish' );
			$pgfw_product_id = $pgfw_product->save();
		}
		pgfw_e2e_out(
			array(
				'product_id' => $pgfw_product_id,
				'email'      => PGFW_E2E_EMAIL,
				'home'       => home_url( '/' ),
				'checkout'   => wc_get_checkout_url(),
			)
		);
		break;

	case 'order':
		$pgfw_order = wc_get_order( isset( $argv[2] ) ? absint( $argv[2] ) : 0 );
		if ( ! $pgfw_order ) {
			pgfw_e2e_out( array( 'error' => 'order not found' ) );
		}
		pgfw_e2e_out(
			array(
				'id'             => $pgfw_order->get_id(),
				'status'         => $pgfw_order->get_status(),
				'invoice_number' => (string) $pgfw_order->get_meta( 'wpg_order_invoice_id' ),
				'sequence'       => (int) $pgfw_order->get_meta( '_wpg_invoice_sequence' ),
			)
		);
		break;

	case 'teardown':
		$pgfw_deleted = 0;
		foreach ( pgfw_e2e_orders() as $pgfw_order ) {
			$pgfw_order->delete( true );
			++$pgfw_deleted;
		}
		$pgfw_product_id = wc_get_product_id_by_sku( PGFW_E2E_SKU );
		if ( $pgfw_product_id ) {
			wc_get_product( $pgfw_product_id )->delete( true );
		}
		$pgfw_backup = get_option( PGFW_E2E_BACKUP );
		if ( is_array( $pgfw_backup ) ) {
			foreach ( $pgfw_backup as $pgfw_option => $pgfw_value ) {
				if ( null === $pgfw_value ) {
					delete_option( $pgfw_option );
				} else {
					update_option( $pgfw_option, $pgfw_value );
				}
			}
			delete_option( PGFW_E2E_BACKUP );
		}
		pgfw_e2e_out( array( 'deleted_orders' => $pgfw_deleted ) );
		break;

	default:
		fwrite( STDERR, "Usage: php wp-helper.php setup|order <id>|teardown\n" );
		exit( 1 );
}
