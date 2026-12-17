<?php
/**
 * {{totals.*}} smart tags (formatted order totals).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Totals resolver.
 */
class PGFW_Smart_Tag_Resolver_Totals extends PGFW_Smart_Tag_Resolver_Order_Base {

	/**
	 * HTML keys.
	 *
	 * @var string[]
	 */
	protected $html_keys = array( 'table' );

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'totals';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'table'    => __( 'Totals table as on the order (HTML)', 'pdf-generator-for-wp' ),
			'subtotal' => __( 'Subtotal', 'pdf-generator-for-wp' ),
			'discount' => __( 'Discount', 'pdf-generator-for-wp' ),
			'shipping' => __( 'Shipping', 'pdf-generator-for-wp' ),
			'fees'     => __( 'Fees', 'pdf-generator-for-wp' ),
			'tax'      => __( 'Tax', 'pdf-generator-for-wp' ),
			'total'    => __( 'Total', 'pdf-generator-for-wp' ),
			'refunded' => __( 'Refunded', 'pdf-generator-for-wp' ),
			'net'      => __( 'Total after refunds', 'pdf-generator-for-wp' ),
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
		switch ( $key ) {
			case 'subtotal':
				return $this->price( $order->get_subtotal(), $order );
			case 'discount':
				return $this->price( $order->get_total_discount(), $order );
			case 'shipping':
				return $this->price( $order->get_shipping_total(), $order );
			case 'fees':
				$fees = 0.0;
				foreach ( $order->get_fees() as $fee ) {
					$fees += (float) $fee->get_total();
				}
				return $this->price( $fees, $order );
			case 'tax':
				return $this->price( $order->get_total_tax(), $order );
			case 'total':
				return $this->price( $order->get_total(), $order );
			case 'refunded':
				return $this->price( $order->get_total_refunded(), $order );
			case 'net':
				return $this->price( (float) $order->get_total() - (float) $order->get_total_refunded(), $order );
			case 'table':
				$rows = array();
				foreach ( $order->get_order_item_totals() as $total ) {
					$rows[] = array( wp_strip_all_tags( $total['label'] ), $total['value'] );
				}
				return $this->table( array(), $rows, 'pgfw-totals', array( 1 ) );
		}
		return null;
	}
}
