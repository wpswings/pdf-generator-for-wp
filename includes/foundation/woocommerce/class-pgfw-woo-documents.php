<?php
/**
 * WooCommerce document registry and generator.
 *
 * Document types (invoice, packing slip, ...) are registered here and rendered
 * through the active render engine into uploads/invoices/.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce documents.
 */
class PGFW_Woo_Documents {

	/**
	 * Registered document types.
	 *
	 * Each type: label (string), render (callable( WC_Order $order, string $type, array $args ): string HTML,
	 * or null to use the invoice layout selected under Invoice page settings).
	 * Optional: prepare (callable( WC_Order $order, array $args ): array|WP_Error) fills $args
	 * before rendering, e.g. the refund for a credit note.
	 *
	 * Filter: pgfw_woo_document_types.
	 *
	 * @return array
	 */
	public static function get_types() {
		$types = array(
			'invoice'      => array(
				'label'  => __( 'Invoice', 'pdf-generator-for-wp' ),
				'render' => null,
			),
			'packing_slip' => array(
				'label'  => __( 'Packing slip', 'pdf-generator-for-wp' ),
				'render' => null,
			),
		);
		return (array) apply_filters( 'pgfw_woo_document_types', $types );
	}

	/**
	 * Whether a document type is registered.
	 *
	 * @param string $type Document type.
	 * @return bool
	 */
	public static function exists( $type ) {
		return array_key_exists( $type, self::get_types() );
	}

	/**
	 * Document label.
	 *
	 * @param string $type Document type.
	 * @return string
	 */
	public static function get_label( $type ) {
		$types = self::get_types();
		return isset( $types[ $type ]['label'] ) ? (string) $types[ $type ]['label'] : (string) $type;
	}

	/**
	 * File name (without extension) for an order document.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  Document type.
	 * @param array    $args  Document args (refund for credit notes).
	 * @return string
	 */
	public static function get_file_name( $order, $type, array $args = array() ) {
		if ( 'invoice' === $type || 'packing_slip' === $type ) {
			$name = self::common()->wpg_invoice_name_for_file( $type, $order->get_id() );
		} else {
			$name = $type . '_' . $order->get_id();
		}
		if ( isset( $args['refund'] ) && $args['refund'] instanceof WC_Order_Refund ) {
			$name .= '_' . $args['refund']->get_id();
		}
		return sanitize_file_name( (string) apply_filters( 'pgfw_woo_document_file_name', $name, $order, $type, $args ) );
	}

	/**
	 * Generate a document for an order and save it on the server.
	 *
	 * Re-uses the saved file when "Generate Invoice From Cache" is on.
	 *
	 * @param WC_Order|int $order Order or order ID.
	 * @param string       $type  Document type.
	 * @param array        $args  Document args, e.g. array( 'refund' => WC_Order_Refund ).
	 * @return string|WP_Error Absolute file path.
	 */
	public static function generate( $order, $type, array $args = array() ) {
		$order = is_numeric( $order ) ? wc_get_order( (int) $order ) : $order;
		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'pgfw_invalid_order', __( 'Invalid order.', 'pdf-generator-for-wp' ) );
		}
		if ( ! self::exists( $type ) ) {
			return new WP_Error( 'pgfw_invalid_document', __( 'Unknown document type.', 'pdf-generator-for-wp' ) );
		}
		$types = self::get_types();
		if ( isset( $types[ $type ]['prepare'] ) && is_callable( $types[ $type ]['prepare'] ) ) {
			$args = call_user_func( $types[ $type ]['prepare'], $order, $args );
			if ( is_wp_error( $args ) ) {
				return $args;
			}
		}

		$path = self::file_path( self::get_file_name( $order, $type, $args ) );

		if ( 'yes' === get_option( 'wpg_generate_invoice_from_cache' ) && self::is_own_file( $order, $type, $path ) ) {
			return $path;
		}

		$html = self::get_html( $order, $type, $args );
		if ( is_wp_error( $html ) ) {
			return $html;
		}

		try {
			$engine = pgfw_get_engine( array( 'remote' => true ) );
			$engine->load_html( $html );
			$engine->set_paper( (string) apply_filters( 'pgfw_woo_document_paper', 'A4', $order, $type ) );
			$engine->render();
			if ( function_exists( 'wps_pgfw_apply_pdf_security' ) ) {
				wps_pgfw_apply_pdf_security( $engine );
			}
			$output = $engine->output();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'pgfw_render_failed', $e->getMessage() );
		}

		self::make_dir( $path );
		if ( false === file_put_contents( $path, $output ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'pgfw_write_failed', __( 'Could not save the PDF file.', 'pdf-generator-for-wp' ) );
		}
		self::remember_file( $order, $type, $path );

		if ( 'invoice' === $type ) {
			do_action( 'mwb_wpg_upload_invoice_in_storage', $path, self::file_url( $path ), $order->get_id(), basename( $path, '.pdf' ) );
		}

		/**
		 * Fires after an order document is generated.
		 *
		 * @param string   $path  File path.
		 * @param WC_Order $order Order.
		 * @param string   $type  Document type.
		 * @param array    $args  Document args.
		 */
		do_action( 'pgfw_woo_document_generated', $path, $order, $type, $args );

		return $path;
	}

	/**
	 * Order meta: hashes of the files made for an order, per document type.
	 */
	const META_FILES = '_pgfw_document_files';

	/**
	 * Remember that a saved file was made for an order.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  Document type.
	 * @param string   $path  File path.
	 * @return void
	 */
	public static function remember_file( $order, $type, $path ) {
		$files = $order->get_meta( self::META_FILES, true );
		$files = is_array( $files ) ? $files : array();

		$files[ $type . '/' . basename( $path ) ] = (string) hash_file( 'sha256', $path );
		$order->update_meta_data( self::META_FILES, $files );
		$order->save_meta_data();
	}

	/**
	 * Whether a saved file exists and was made for this order. File names can repeat (invoice name
	 * "Invoice ID" with yearly numbering), and a cached invoice must never go to another customer.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  Document type.
	 * @param string   $path  File path.
	 * @return bool
	 */
	public static function is_own_file( $order, $type, $path ) {
		if ( ! $order instanceof WC_Order || ! is_file( $path ) ) {
			return false;
		}
		$files = $order->get_meta( self::META_FILES, true );
		$key   = $type . '/' . basename( $path );
		return is_array( $files ) && ! empty( $files[ $key ] ) && hash_equals( (string) $files[ $key ], (string) hash_file( 'sha256', $path ) );
	}

	/**
	 * Path of a saved order document: uploads/invoices/{secret}/{name}.pdf. Names such as invoice_12.pdf are
	 * easy to guess, so each file has its own secret folder.
	 *
	 * @since 1.7.0
	 * @param string $name File name without extension.
	 * @return string
	 */
	public static function file_path( $name ) {
		return trailingslashit( wp_upload_dir()['basedir'] ) . 'invoices/' . pgfw_secret_folder( 'invoices/' . $name ) . '/' . $name . '.pdf';
	}

	/**
	 * URL of a saved order document.
	 *
	 * @since 1.7.0
	 * @param string $path Path from file_path().
	 * @return string
	 */
	public static function file_url( $path ) {
		return trailingslashit( wp_upload_dir()['baseurl'] ) . 'invoices/' . basename( dirname( $path ) ) . '/' . rawurlencode( basename( $path ) );
	}

	/**
	 * Create the folder of a saved document, without directory listing.
	 *
	 * @since 1.7.0
	 * @param string $path Path from file_path().
	 * @return void
	 */
	public static function make_dir( $path ) {
		$dir = dirname( $path );
		wp_mkdir_p( $dir );
		foreach ( array( $dir, dirname( $dir ) ) as $folder ) {
			if ( is_dir( $folder ) && ! file_exists( $folder . '/index.php' ) ) {
				file_put_contents( $folder . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}

	/**
	 * Move documents saved by earlier versions (uploads/invoices/invoice_12.pdf) into their secret folders.
	 * Runs in small steps on admin pages until no file is left.
	 *
	 * @since 1.7.0
	 * @return void
	 */
	public static function move_old_files() {
		if ( get_option( 'pgfw_invoices_moved' ) ) {
			return;
		}
		$files = (array) glob( trailingslashit( wp_upload_dir()['basedir'] ) . 'invoices/*.pdf' );
		foreach ( array_slice( $files, 0, 200 ) as $file ) {
			$path = self::file_path( basename( $file, '.pdf' ) );
			self::make_dir( $path );
			if ( file_exists( $path ) ) {
				wp_delete_file( $file ); // A newer copy is already in place.
			} elseif ( ! rename( $file, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- own file in uploads.
				return; // Try again on a later page.
			}
		}
		if ( count( $files ) <= 200 ) {
			update_option( 'pgfw_invoices_moved', 1 );
		}
	}

	/**
	 * Document HTML.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  Document type.
	 * @param array    $args  Document args.
	 * @return string|WP_Error
	 */
	public static function get_html( $order, $type, array $args = array() ) {
		$types  = self::get_types();
		$render = isset( $types[ $type ]['render'] ) ? $types[ $type ]['render'] : null;

		if ( is_callable( $render ) ) {
			$html = call_user_func( $render, $order, $type, $args );
		} else {
			$html = self::get_layout_html( $order, $type );
		}
		$html = apply_filters( 'pgfw_woo_document_html', $html, $order, $type, $args );
		if ( ! is_string( $html ) || '' === $html ) {
			return new WP_Error( 'pgfw_empty_document', __( 'The document template returned no content.', 'pdf-generator-for-wp' ) );
		}
		return $html;
	}

	/**
	 * HTML from the invoice layout chosen under Invoice page settings.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  invoice or packing_slip.
	 * @return string
	 */
	private static function get_layout_html( $order, $type ) {
		$layouts  = array(
			'one'   => 'pdf-generator-for-wp-invoice-pdflayout1.php',
			'two'   => 'pdf-generator-for-wp-invoice-pdflayout2.php',
			'three' => 'pdf-generator-for-wp-invoice-pdflayout3.php',
		);
		$template = get_option( 'wpg_invoice_template', 'one' );
		$file     = isset( $layouts[ $template ] ) ? $layouts[ $template ] : $layouts['one'];
		$path     = apply_filters( 'wpg_load_template_for_invoice_generation', PDF_GENERATOR_FOR_WP_DIR_PATH . 'admin/partials/pdf_templates/' . $file );
		require_once $path;
		// The layouts read order data through this shortcode; it is only registered on page load when the invoice feature was already on.
		if ( ! shortcode_exists( 'WPG_FETCH_ORDER' ) ) {
			add_shortcode( 'WPG_FETCH_ORDER', array( self::common(), 'wpg_fetch_order_details' ) );
		}
		if ( ! function_exists( 'return_ob_value' ) ) {
			return '';
		}
		return return_ob_value( $order->get_id(), $type, PGFW_Woo_Document_Number::for_document( $order, $type ) );
	}

	/**
	 * Shared common-class instance (invoice numbering and file names).
	 *
	 * @return Pdf_Generator_For_Wp_Common
	 */
	private static function common() {
		static $common = null;
		if ( null === $common ) {
			if ( ! class_exists( 'Pdf_Generator_For_Wp_Common' ) ) {
				require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'common/class-pdf-generator-for-wp-common.php';
			}
			$common = new Pdf_Generator_For_Wp_Common( 'pdf-generator-for-wp', PDF_GENERATOR_FOR_WP_VERSION );
		}
		return $common;
	}
}
