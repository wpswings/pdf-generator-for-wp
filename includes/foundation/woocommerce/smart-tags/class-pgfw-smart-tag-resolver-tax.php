<?php
/**
 * {{tax.*}} smart tags.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tax resolver.
 */
class PGFW_Smart_Tag_Resolver_Tax extends PGFW_Smart_Tag_Resolver_Order_Base {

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
		return 'tax';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'total'    => __( 'Total tax', 'pdf-generator-for-wp' ),
			'shipping' => __( 'Shipping tax', 'pdf-generator-for-wp' ),
			'labels'   => __( 'Tax rate names', 'pdf-generator-for-wp' ),
			'table'    => __( 'Tax breakdown by rate (HTML)', 'pdf-generator-for-wp' ),
			'vat'      => __( 'Customer VAT / tax number (from common order meta keys)', 'pdf-generator-for-wp' ),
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
			case 'total':
				return $this->price( $order->get_total_tax(), $order );
			case 'shipping':
				return $this->price( $order->get_shipping_tax(), $order );
			case 'labels':
				return implode( ', ', wp_list_pluck( $order->get_tax_totals(), 'label' ) );
			case 'table':
				$rows = array();
				foreach ( $order->get_tax_totals() as $tax ) {
					$rows[] = array( $tax->label, $this->price( $tax->amount, $order ) );
				}
				return $rows ? $this->table( array( __( 'Tax', 'pdf-generator-for-wp' ), __( 'Amount', 'pdf-generator-for-wp' ) ), $rows, 'pgfw-tax' ) : '';
			case 'vat':
				$keys = (array) apply_filters( 'pgfw_smart_tag_vat_meta_keys', array( '_billing_vat', '_billing_vat_number', '_vat_number', 'billing_vat', 'vat_number', '_billing_eu_vat_number' ) );
				foreach ( $keys as $meta_key ) {
					$value = $order->get_meta( $meta_key, true );
					if ( is_scalar( $value ) && '' !== (string) $value ) {
						return $value;
					}
				}
				return '';
		}
		return null;
	}
}
