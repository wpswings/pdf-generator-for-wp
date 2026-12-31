<?php
/**
 * Orders list bulk action "Print {document}": merges the selected orders' documents
 * into one PDF (one order per page group) and opens it for printing.
 *
 * Works on the HPOS (woocommerce_page_wc-orders) and legacy (edit-shop_order) lists.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bulk print.
 */
class PGFW_Woo_Bulk_Print {

	const ACTION_PREFIX = 'pgfw_print_';
	const ENDPOINT      = 'pgfw_woo_bulk_print';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( 'yes' !== get_option( 'wpg_enable_plugin' ) ) {
			return;
		}
		foreach ( array( 'edit-shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
			add_filter( 'bulk_actions-' . $screen, array( __CLASS__, 'add_actions' ), 110 );
			add_filter( 'handle_bulk_actions-' . $screen, array( __CLASS__, 'handle' ), 10, 3 );
		}
		add_action( 'admin_post_' . self::ENDPOINT, array( __CLASS__, 'output' ) );
	}

	/**
	 * Printable types (credit notes are per refund, so not bulk printable).
	 *
	 * @return string[]
	 */
	public static function get_types() {
		$types = array_diff( array_keys( PGFW_Woo_Documents::get_types() ), array( 'credit_note' ) );
		return array_values( (array) apply_filters( 'pgfw_woo_bulk_print_types', $types ) );
	}

	/**
	 * Add bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function add_actions( $actions ) {
		foreach ( self::get_types() as $type ) {
			/* translators: %s: document name. */
			$actions[ self::ACTION_PREFIX . $type ] = sprintf( __( 'Print %s (PDF)', 'pdf-generator-for-wp' ), PGFW_Woo_Documents::get_label( $type ) );
		}
		return $actions;
	}

	/**
	 * Handle the bulk action: store the selection and redirect to the output endpoint.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Action.
	 * @param array  $ids         Order IDs.
	 * @return string
	 */
	public static function handle( $redirect_to, $action, $ids ) {
		if ( 0 !== strpos( (string) $action, self::ACTION_PREFIX ) ) {
			return $redirect_to;
		}
		$type = substr( $action, strlen( self::ACTION_PREFIX ) );
		if ( ! in_array( $type, self::get_types(), true ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return $redirect_to;
		}
		$ids   = array_slice( array_values( array_filter( array_map( 'absint', (array) $ids ) ) ), 0, self::get_limit() );
		// Lower case: output() reads the token with sanitize_key().
		$token = strtolower( wp_generate_password( 32, false ) );
		set_transient(
			self::ENDPOINT . '_' . $token,
			array(
				'type' => $type,
				'ids'  => $ids,
				'user' => get_current_user_id(),
			),
			10 * MINUTE_IN_SECONDS
		);

		// Used as a redirect Location, so build it without HTML-escaped ampersands.
		return add_query_arg(
			array(
				'action'   => self::ENDPOINT,
				'token'    => $token,
				'_wpnonce' => wp_create_nonce( self::ENDPOINT . '_' . $token ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Max orders per print.
	 *
	 * @return int
	 */
	public static function get_limit() {
		return max( 1, (int) apply_filters( 'pgfw_woo_bulk_print_limit', 100 ) );
	}

	/**
	 * Endpoint: render and open the merged PDF.
	 *
	 * @return void
	 */
	public static function output() {
		$token = isset( $_GET['token'] ) ? sanitize_key( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		check_admin_referer( self::ENDPOINT . '_' . $token );
		$job = get_transient( self::ENDPOINT . '_' . $token );
		if ( ! is_array( $job ) || get_current_user_id() !== (int) $job['user'] || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'This print link has expired. Please run the bulk action again.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
		delete_transient( self::ENDPOINT . '_' . $token );
		PGFW_Woo_Admin::send( self::create( $job['ids'], $job['type'] ), 'inline' );
	}

	/**
	 * Merge the documents of several orders into one PDF file.
	 *
	 * @param int[]  $ids  Order IDs.
	 * @param string $type Document type.
	 * @return string|WP_Error File path.
	 */
	public static function create( array $ids, $type ) {
		$styles = array();
		$pages  = array();
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$html = PGFW_Woo_Documents::get_html( $order, $type );
			if ( is_wp_error( $html ) ) {
				continue;
			}
			if ( preg_match_all( '#<style[^>]*>.*?</style>#is', $html, $matches ) ) {
				foreach ( $matches[0] as $style ) {
					$styles[ md5( $style ) ] = $style;
				}
			}
			$pages[] = preg_match( '#<body[^>]*>(.*)</body>#is', $html, $body ) ? $body[1] : $html;
		}
		if ( ! $pages ) {
			return new WP_Error( 'pgfw_nothing_to_print', __( 'No documents could be created for the selected orders.', 'pdf-generator-for-wp' ) );
		}

		$html = '<!DOCTYPE html><html><head><meta charset="UTF-8">' . implode( '', $styles ) . '</head><body>'
			. implode( '<div style="page-break-after:always;"></div>', $pages )
			. '</body></html>';

		try {
			$engine = pgfw_get_engine( array( 'remote' => true ) );
			$engine->load_html( $html );
			$engine->set_paper( 'A4' );
			$engine->render();
			$output = $engine->output();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'pgfw_render_failed', $e->getMessage() );
		}

		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . 'invoices/bulk/';
		wp_mkdir_p( $dir );
		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', '<?php // Silence is golden.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		// Old prints are temporary.
		foreach ( (array) glob( $dir . '*.pdf' ) as $old ) {
			if ( filemtime( $old ) < time() - HOUR_IN_SECONDS ) {
				wp_delete_file( $old );
			}
		}
		$path = $dir . sanitize_file_name( $type . '-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 24, false ) . '.pdf' );
		if ( false === file_put_contents( $path, $output ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'pgfw_write_failed', __( 'Could not save the PDF file.', 'pdf-generator-for-wp' ) );
		}
		return $path;
	}
}
