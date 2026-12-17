<?php
/**
 * Order screen "PDF documents" box and the secure document download endpoint.
 *
 * Box: WooCommerce > Orders > Edit order (HPOS and posts screens), when the invoice
 * feature is on. Endpoint: admin-post.php?action=pgfw_woo_document.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order screen documents.
 */
class PGFW_Woo_Admin {

	const ACTION = 'pgfw_woo_document';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( 'yes' !== get_option( 'wpg_enable_plugin' ) ) {
			return;
		}
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ), 30 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_download' ) );
	}

	/**
	 * Download URL for an order document (admin, nonce protected).
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $type   Document type.
	 * @param int      $refund Refund ID (credit notes).
	 * @return string
	 */
	public static function get_url( $order, $type, $refund = 0 ) {
		$args = array(
			'action'   => self::ACTION,
			'order_id' => $order->get_id(),
			'type'     => $type,
		);
		if ( $refund ) {
			$args['refund_id'] = (int) $refund;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::ACTION . '_' . $order->get_id() );
	}

	/**
	 * Add the box.
	 *
	 * @return void
	 */
	public static function add_meta_box() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'pgfw-woo-documents', __( 'PDF documents', 'pdf-generator-for-wp' ), array( __CLASS__, 'render_meta_box' ), $screen, 'side', 'default' );
		}
	}

	/**
	 * Box content.
	 *
	 * @param WP_Post|WC_Order $object Post (legacy screen) or order (HPOS screen).
	 * @return void
	 */
	public static function render_meta_box( $object ) {
		$order = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! $order ) {
			return;
		}
		echo '<ul class="pgfw-woo-documents">';
		foreach ( PGFW_Woo_Documents::get_types() as $type => $document ) {
			if ( 'credit_note' === $type ) {
				foreach ( $order->get_refunds() as $refund ) {
					/* translators: %s: refund ID. */
					$label = sprintf( __( 'Credit note (refund #%s)', 'pdf-generator-for-wp' ), $refund->get_id() );
					printf( '<li><a href="%s" target="_blank">%s</a></li>', esc_url( self::get_url( $order, $type, $refund->get_id() ) ), esc_html( $label ) );
				}
				continue;
			}
			printf( '<li><a href="%s" target="_blank">%s</a></li>', esc_url( self::get_url( $order, $type ) ), esc_html( PGFW_Woo_Documents::get_label( $type ) ) );
		}
		echo '</ul>';
	}

	/**
	 * Whether the current user may download documents of an order in the admin.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function current_user_can( $order ) {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_shop_order', $order->get_id() );
	}

	/**
	 * Endpoint: generate and open the document.
	 *
	 * @return void
	 */
	public static function handle_download() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		check_admin_referer( self::ACTION . '_' . $order_id );

		$order = wc_get_order( $order_id );
		$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		if ( ! $order instanceof WC_Order || ! PGFW_Woo_Documents::exists( $type ) ) {
			wp_die( esc_html__( 'Document not found.', 'pdf-generator-for-wp' ), '', array( 'response' => 404 ) );
		}
		if ( ! self::current_user_can( $order ) ) {
			wp_die( esc_html__( 'You are not allowed to view this document.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
		$args = array();
		if ( ! empty( $_GET['refund_id'] ) ) {
			$args['refund'] = absint( $_GET['refund_id'] );
		}
		self::send( PGFW_Woo_Documents::generate( $order, $type, $args ), 'inline' );
	}

	/**
	 * Send a generated file to the browser and exit.
	 *
	 * @param string|WP_Error $path        File path.
	 * @param string          $disposition inline or attachment.
	 * @return void
	 */
	public static function send( $path, $disposition = 'inline' ) {
		if ( is_wp_error( $path ) ) {
			wp_die( esc_html( $path->get_error_message() ), '', array( 'response' => 500 ) );
		}
		if ( ! is_string( $path ) || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'Document not found.', 'pdf-generator-for-wp' ), '', array( 'response' => 404 ) );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( 'attachment' === $disposition ? 'attachment' : 'inline' ) . '; filename="' . basename( $path ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
