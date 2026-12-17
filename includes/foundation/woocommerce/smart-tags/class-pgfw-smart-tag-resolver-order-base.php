<?php
/**
 * Shared helpers for WooCommerce order smart-tag resolvers.
 *
 * Context: array( 'order' => WC_Order|int ). A refund resolves to its parent order.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce/smart-tags
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base order resolver.
 */
abstract class PGFW_Smart_Tag_Resolver_Order_Base implements PGFW_Smart_Tag_Resolver {

	/**
	 * Keys that return HTML.
	 *
	 * @var string[]
	 */
	protected $html_keys = array();

	/**
	 * Order from the context.
	 *
	 * @param array $context Context.
	 * @return WC_Order|null
	 */
	protected function get_order( array $context ) {
		$order = isset( $context['order'] ) ? $context['order'] : null;
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( (int) $order );
		}
		if ( $order instanceof WC_Order_Refund ) {
			$order = wc_get_order( $order->get_parent_id() );
		}
		return $order instanceof WC_Order ? $order : null;
	}

	/**
	 * Value for a known key when there is no order: '' (so the tag disappears), else null.
	 *
	 * @param string $key Key.
	 * @return string|null
	 */
	protected function empty_value( $key ) {
		$tags = $this->get_tags();
		if ( isset( $tags[ $key ] ) ) {
			return '';
		}
		foreach ( array_keys( $tags ) as $tag ) {
			$pos = strpos( $tag, '.' );
			if ( false !== $pos && 0 === strpos( $key, substr( $tag, 0, $pos + 1 ) ) ) {
				return '';
			}
		}
		return null;
	}

	/**
	 * Formatted price as plain text (e.g. "$12.50").
	 *
	 * @param float    $amount Amount.
	 * @param WC_Order $order  Order (currency).
	 * @return string
	 */
	protected function price( $amount, WC_Order $order ) {
		$html = wc_price( (float) $amount, array( 'currency' => $order->get_currency() ) );
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Date in the site date format.
	 *
	 * @param WC_DateTime|null $date Date.
	 * @return string
	 */
	protected function date( $date ) {
		return $date ? wc_format_datetime( $date ) : '';
	}

	/**
	 * Public order meta (protected "_" keys are blocked).
	 *
	 * @param WC_Order $order    Order.
	 * @param string   $meta_key Meta key.
	 * @return mixed|null
	 */
	protected function meta( WC_Order $order, $meta_key ) {
		if ( '' === $meta_key || is_protected_meta( $meta_key, 'post' ) ) {
			return null;
		}
		$value = $order->get_meta( $meta_key, true );
		return is_scalar( $value ) ? $value : null;
	}

	/**
	 * HTML table.
	 *
	 * @param string[] $head  Header cells (plain text).
	 * @param array[]  $rows  Rows of cells (plain text unless $html_cols).
	 * @param string   $class CSS class.
	 * @param int[]    $html_cols Column indexes that already contain safe HTML.
	 * @return string
	 */
	protected function table( array $head, array $rows, $class, array $html_cols = array() ) {
		$html = '<table class="' . esc_attr( $class ) . '" style="width:100%;border-collapse:collapse;">';
		if ( $head ) {
			$html .= '<thead><tr>';
			foreach ( $head as $i => $cell ) {
				$html .= '<th style="text-align:' . ( $i ? 'right' : 'left' ) . ';padding:6px;border-bottom:1px solid #ccc;">' . esc_html( $cell ) . '</th>';
			}
			$html .= '</tr></thead>';
		}
		$html .= '<tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr>';
			foreach ( array_values( $row ) as $i => $cell ) {
				$html .= '<td style="text-align:' . ( $i ? 'right' : 'left' ) . ';padding:6px;border-bottom:1px solid #eee;">' . ( in_array( $i, $html_cols, true ) ? wp_kses_post( $cell ) : esc_html( $cell ) ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * Whether a key returns HTML.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is_html( $key ) {
		return in_array( $key, $this->html_keys, true );
	}
}
