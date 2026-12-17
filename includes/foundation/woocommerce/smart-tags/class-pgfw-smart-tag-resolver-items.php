<?php
/**
 * {{items.*}} smart tags (order line items).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Items resolver.
 */
class PGFW_Smart_Tag_Resolver_Items extends PGFW_Smart_Tag_Resolver_Order_Base {

	/**
	 * HTML keys.
	 *
	 * @var string[]
	 */
	protected $html_keys = array( 'table', 'table_no_prices' );

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'items';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'table'           => __( 'Items table: product, SKU, quantity, price, total (HTML)', 'pdf-generator-for-wp' ),
			'table_no_prices' => __( 'Items table without prices, for packing slips (HTML)', 'pdf-generator-for-wp' ),
			'count'           => __( 'Number of line items', 'pdf-generator-for-wp' ),
			'quantity'        => __( 'Total quantity', 'pdf-generator-for-wp' ),
			'list'            => __( 'Comma-separated product names', 'pdf-generator-for-wp' ),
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
		$items = $order->get_items();
		switch ( $key ) {
			case 'count':
				return count( $items );
			case 'quantity':
				return $order->get_item_count();
			case 'list':
				$names = array();
				foreach ( $items as $item ) {
					$names[] = $item->get_name();
				}
				return implode( ', ', $names );
			case 'table':
				return $this->items_table( $order, true );
			case 'table_no_prices':
				return $this->items_table( $order, false );
		}
		return null;
	}

	/**
	 * Items table.
	 *
	 * @param WC_Order $order  Order.
	 * @param bool     $prices Include prices.
	 * @return string
	 */
	private function items_table( WC_Order $order, $prices ) {
		$head = array( __( 'Product', 'pdf-generator-for-wp' ), __( 'SKU', 'pdf-generator-for-wp' ), __( 'Qty', 'pdf-generator-for-wp' ) );
		if ( $prices ) {
			$head[] = __( 'Price', 'pdf-generator-for-wp' );
			$head[] = __( 'Total', 'pdf-generator-for-wp' );
		}
		$rows = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			$name    = esc_html( $item->get_name() );
			$meta    = wc_display_item_meta(
				$item,
				array(
					'echo'         => false,
					'before'       => '<br><small>',
					'after'        => '</small>',
					'separator'    => ', ',
					'label_before' => '',
					'label_after'  => ': ',
				)
			);
			$row     = array( $name . $meta, $product ? $product->get_sku() : '', $item->get_quantity() );
			if ( $prices ) {
				$qty   = max( 1, (int) $item->get_quantity() );
				$row[] = $this->price( (float) $item->get_subtotal() / $qty, $order );
				$row[] = $this->price( $item->get_total(), $order );
			}
			$rows[] = (array) apply_filters( 'pgfw_smart_tag_items_row', $row, $item, $order, $prices );
		}
		return $this->table( $head, $rows, 'pgfw-items', array( 0 ) );
	}
}
