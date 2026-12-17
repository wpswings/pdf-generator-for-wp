<?php
/**
 * {{order.*}} smart tags.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order resolver.
 */
class PGFW_Smart_Tag_Resolver_Order extends PGFW_Smart_Tag_Resolver_Order_Base {

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'order';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'id'              => __( 'Order ID', 'pdf-generator-for-wp' ),
			'number'          => __( 'Order number', 'pdf-generator-for-wp' ),
			'date'            => __( 'Order date', 'pdf-generator-for-wp' ),
			'date_paid'       => __( 'Payment date', 'pdf-generator-for-wp' ),
			'date_completed'  => __( 'Completed date', 'pdf-generator-for-wp' ),
			'status'          => __( 'Order status', 'pdf-generator-for-wp' ),
			'payment_method'  => __( 'Payment method', 'pdf-generator-for-wp' ),
			'transaction_id'  => __( 'Transaction ID', 'pdf-generator-for-wp' ),
			'shipping_method' => __( 'Shipping method', 'pdf-generator-for-wp' ),
			'currency'        => __( 'Currency code', 'pdf-generator-for-wp' ),
			'total'           => __( 'Order total (number, use |number:2)', 'pdf-generator-for-wp' ),
			'customer_note'   => __( 'Customer note', 'pdf-generator-for-wp' ),
			'invoice_number'  => __( 'Invoice number (once the invoice was generated)', 'pdf-generator-for-wp' ),
			'invoice_date'    => __( 'Invoice date', 'pdf-generator-for-wp' ),
			'url'             => __( 'Order URL (My Account)', 'pdf-generator-for-wp' ),
			'meta.KEY'        => __( 'Order meta value (public keys only)', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Resolve.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return mixed
	 */
	public function resolve( $key, array $context ) {
		$order = $this->get_order( $context );
		if ( ! $order ) {
			return $this->empty_value( $key );
		}
		if ( 0 === strpos( $key, 'meta.' ) ) {
			return $this->meta( $order, substr( $key, 5 ) );
		}
		switch ( $key ) {
			case 'id':
				return $order->get_id();
			case 'number':
				return $order->get_order_number();
			case 'date':
				return $this->date( $order->get_date_created() );
			case 'date_paid':
				return $this->date( $order->get_date_paid() );
			case 'date_completed':
				return $this->date( $order->get_date_completed() );
			case 'status':
				return wc_get_order_status_name( $order->get_status() );
			case 'payment_method':
				return $order->get_payment_method_title();
			case 'transaction_id':
				return $order->get_transaction_id();
			case 'shipping_method':
				return $order->get_shipping_method();
			case 'currency':
				return $order->get_currency();
			case 'total':
				return (float) $order->get_total();
			case 'customer_note':
				return $order->get_customer_note();
			case 'invoice_number':
				// Read-only: a tag never assigns a new number (e.g. on a proforma).
				return (string) $order->get_meta( 'wpg_order_invoice_id', true );
			case 'invoice_date':
				$timestamp = class_exists( 'PGFW_Woo_Document_Number' ) ? PGFW_Woo_Document_Number::get_date( $order ) : 0;
				return $timestamp ? wp_date( wc_date_format(), $timestamp ) : '';
			case 'url':
				return $order->get_view_order_url();
		}
		return null;
	}
}
