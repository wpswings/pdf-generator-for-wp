<?php
/**
 * Customer document downloads: My Account > Orders buttons, View order / thank-you
 * page buttons and the front-end download endpoint.
 *
 * Settings (Pro, Invoice settings):
 * - wpg_my_account_documents: document types customers may download (empty = off).
 * - wpg_allow_invoice_generation_for_orders: order statuses (empty = any).
 *
 * Access: the order's customer (view_order capability + nonce), shop managers, or a
 * guest holding the order key (thank-you page / guest order links).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * My Account documents.
 */
class PGFW_Woo_My_Account {

	const QUERY_VAR = 'pgfw_document';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( 'yes' !== get_option( 'wpg_enable_plugin' ) ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'maybe_download' ), 5 );
		if ( ! self::get_document_types() ) {
			return;
		}
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'order_actions' ), 20, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'order_details_buttons' ), 15 );
	}

	/**
	 * Document types customers may download.
	 *
	 * @return string[]
	 */
	public static function get_document_types() {
		$types = array_filter( array_map( 'strval', (array) get_option( 'wpg_my_account_documents', array() ) ) );
		return array_values( array_filter( $types, array( 'PGFW_Woo_Documents', 'exists' ) ) );
	}

	/**
	 * Whether documents are offered for this order's status.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function status_allowed( $order ) {
		$statuses = array_filter( array_map( 'strval', (array) get_option( 'wpg_allow_invoice_generation_for_orders', array() ) ) );
		if ( ! $statuses ) {
			return true;
		}
		$statuses = array_map( array( 'PGFW_Woo_Email_Attachments', 'strip_status_prefix' ), $statuses );
		return in_array( $order->get_status(), $statuses, true );
	}

	/**
	 * Download links for an order: key => array( url, name ).
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function get_links( $order ) {
		$links = array();
		if ( ! $order instanceof WC_Order || ! self::status_allowed( $order ) ) {
			return $links;
		}
		foreach ( self::get_document_types() as $type ) {
			if ( 'credit_note' === $type ) {
				foreach ( $order->get_refunds() as $refund ) {
					$number = PGFW_Woo_Templates::get_credit_note_number( $refund );
					$links[ 'pgfw_credit_note_' . $refund->get_id() ] = array(
						'url'  => self::get_url( $order, $type, $refund->get_id() ),
						/* translators: %s: credit note number. */
						'name' => sprintf( __( 'Credit note %s', 'pdf-generator-for-wp' ), $number ),
					);
				}
				continue;
			}
			$links[ 'pgfw_' . $type ] = array(
				'url'  => self::get_url( $order, $type ),
				'name' => PGFW_Woo_Documents::get_label( $type ),
			);
		}
		return (array) apply_filters( 'pgfw_my_account_document_links', $links, $order );
	}

	/**
	 * Front-end download URL.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $type   Type.
	 * @param int      $refund Refund ID.
	 * @return string
	 */
	public static function get_url( $order, $type, $refund = 0 ) {
		$args = array(
			self::QUERY_VAR => $type,
			'order_id'      => $order->get_id(),
		);
		if ( $refund ) {
			$args['refund_id'] = (int) $refund;
		}
		if ( is_user_logged_in() ) {
			$args['_wpnonce'] = wp_create_nonce( self::QUERY_VAR . '_' . $order->get_id() );
		} else {
			$args['key'] = $order->get_order_key();
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Filter: woocommerce_my_account_my_orders_actions.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function order_actions( $actions, $order ) {
		return array_merge( (array) $actions, self::get_links( $order ) );
	}

	/**
	 * Buttons below the order table (View order and thank-you pages).
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function order_details_buttons( $order ) {
		$links = self::get_links( $order );
		if ( ! $links ) {
			return;
		}
		echo '<p class="pgfw-order-documents">';
		foreach ( $links as $key => $link ) {
			printf( '<a href="%1$s" class="woocommerce-button button %2$s"%3$s>%4$s</a> ', esc_url( $link['url'] ), esc_attr( $key ), 'view' === get_option( 'wpg_view_pdf' ) ? ' target="_blank"' : '', esc_html( $link['name'] ) );
		}
		echo '</p>';
	}

	/**
	 * Whether the current visitor may download a document of this order.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $key   Order key from the URL ('' if none).
	 * @param string   $nonce Nonce from the URL ('' if none).
	 * @return bool
	 */
	public static function can_download( $order, $key = '', $nonce = '' ) {
		if ( '' !== $key && hash_equals( (string) $order->get_order_key(), $key ) ) {
			return true;
		}
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, self::QUERY_VAR . '_' . $order->get_id() ) ) {
			return false;
		}
		return current_user_can( 'view_order', $order->get_id() ) || PGFW_Woo_Admin::current_user_can( $order );
	}

	/**
	 * Endpoint on template_redirect: ?pgfw_document=TYPE&order_id=ID.
	 *
	 * @return void
	 */
	public static function maybe_download() {
		if ( empty( $_GET[ self::QUERY_VAR ] ) || empty( $_GET['order_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in can_download().
			return;
		}
		$type  = sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order = wc_get_order( absint( $_GET['order_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		$path = self::get_download( $order, $type, $key, $nonce, isset( $_GET['refund_id'] ) ? absint( $_GET['refund_id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_wp_error( $path ) ) {
			$response = absint( $path->get_error_data() );
			wp_die( esc_html( $path->get_error_message() ), '', array( 'response' => $response ? $response : 403 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTTP status code, not output.
		}
		$disposition = ( 'view' === get_option( 'wpg_view_pdf' ) ) ? 'inline' : 'attachment';
		PGFW_Woo_Admin::send( $path, $disposition );
	}

	/**
	 * Validate a customer request and generate the file.
	 *
	 * @param WC_Order|false $order  Order.
	 * @param string         $type   Type.
	 * @param string         $key    Order key.
	 * @param string         $nonce  Nonce.
	 * @param int            $refund Refund ID.
	 * @return string|WP_Error
	 */
	public static function get_download( $order, $type, $key, $nonce, $refund = 0 ) {
		if ( ! $order instanceof WC_Order || ! in_array( $type, self::get_document_types(), true ) ) {
			return new WP_Error( 'pgfw_not_found', __( 'Document not found.', 'pdf-generator-for-wp' ), 404 );
		}
		if ( ! self::can_download( $order, $key, $nonce ) ) {
			return new WP_Error( 'pgfw_forbidden', __( 'You are not allowed to download this document.', 'pdf-generator-for-wp' ), 403 );
		}
		if ( ! self::status_allowed( $order ) ) {
			return new WP_Error( 'pgfw_not_available', __( 'This document is not available for this order yet.', 'pdf-generator-for-wp' ), 403 );
		}
		$args = $refund ? array( 'refund' => $refund ) : array();
		return PGFW_Woo_Documents::generate( $order, $type, $args );
	}
}
