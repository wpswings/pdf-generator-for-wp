<?php
/**
 * {{refund.*}} smart tags (credit notes). Context: array( 'refund' => WC_Order_Refund|int ).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Refund resolver.
 */
class PGFW_Smart_Tag_Resolver_Refund extends PGFW_Smart_Tag_Resolver_Order_Base {

	/**
	 * HTML keys.
	 *
	 * @var string[]
	 */
	protected $html_keys = array( 'items_table', 'totals_table' );

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'refund';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'id'           => __( 'Refund ID', 'pdf-generator-for-wp' ),
			'number'       => __( 'Credit note number', 'pdf-generator-for-wp' ),
			'date'         => __( 'Refund date', 'pdf-generator-for-wp' ),
			'amount'       => __( 'Refund amount', 'pdf-generator-for-wp' ),
			'reason'       => __( 'Refund reason', 'pdf-generator-for-wp' ),
			'items_table'  => __( 'Refunded items (HTML); empty for amount-only refunds', 'pdf-generator-for-wp' ),
			'totals_table' => __( 'Refund totals (HTML)', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Refund from the context.
	 *
	 * @param array $context Context.
	 * @return WC_Order_Refund|null
	 */
	private function get_refund( array $context ) {
		$refund = isset( $context['refund'] ) ? $context['refund'] : null;
		if ( is_numeric( $refund ) ) {
			$refund = wc_get_order( (int) $refund );
		}
		return $refund instanceof WC_Order_Refund ? $refund : null;
	}

	/**
	 * Resolve.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return mixed
	 */
	public function resolve( $key, array $context ) {
		$refund = $this->get_refund( $context );
		$order  = $refund ? wc_get_order( $refund->get_parent_id() ) : null;
		if ( ! $refund || ! $order ) {
			return $this->empty_value( $key );
		}
		switch ( $key ) {
			case 'id':
				return $refund->get_id();
			case 'number':
				return PGFW_Woo_Templates::get_credit_note_number( $refund );
			case 'date':
				return $this->date( $refund->get_date_created() );
			case 'amount':
				return $this->price( $refund->get_amount(), $order );
			case 'reason':
				return $refund->get_reason();
			case 'items_table':
				return $this->items_table( $refund, $order );
			case 'totals_table':
				$rows = array();
				if ( (float) $refund->get_total_tax() ) {
					$rows[] = array( __( 'Tax', 'pdf-generator-for-wp' ), $this->price( abs( (float) $refund->get_total_tax() ), $order ) );
				}
				if ( (float) $refund->get_shipping_total() ) {
					$rows[] = array( __( 'Shipping', 'pdf-generator-for-wp' ), $this->price( abs( (float) $refund->get_shipping_total() ), $order ) );
				}
				$rows[] = array( __( 'Total refunded', 'pdf-generator-for-wp' ), $this->price( $refund->get_amount(), $order ) );
				return $this->table( array(), $rows, 'pgfw-totals' );
		}
		return null;
	}

	/**
	 * Refunded line items.
	 *
	 * @param WC_Order_Refund $refund Refund.
	 * @param WC_Order        $order  Parent order.
	 * @return string
	 */
	private function items_table( WC_Order_Refund $refund, WC_Order $order ) {
		$rows = array();
		foreach ( $refund->get_items() as $item ) {
			$qty    = abs( (int) $item->get_quantity() );
			$total  = abs( (float) $item->get_total() );
			$rows[] = array( $item->get_name(), $qty, $this->price( $qty ? $total / $qty : $total, $order ), $this->price( $total, $order ) );
		}
		if ( ! $rows ) {
			return '';
		}
		return $this->table(
			array( __( 'Product', 'pdf-generator-for-wp' ), __( 'Qty', 'pdf-generator-for-wp' ), __( 'Price', 'pdf-generator-for-wp' ), __( 'Total', 'pdf-generator-for-wp' ) ),
			$rows,
			'pgfw-items'
		);
	}
}
