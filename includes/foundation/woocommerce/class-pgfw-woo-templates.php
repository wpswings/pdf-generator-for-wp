<?php
/**
 * Packing slip, credit note and proforma invoice templates.
 *
 * - packing_slip: items without prices + shipping details.
 * - proforma:     items and totals, no invoice number.
 * - credit_note:  one per refund; generated when an order is refunded (if enabled) and
 *                 attachable to the "Refunded order" email.
 *
 * Templates: templates/woocommerce/document.php (overridable from the theme in
 * pdf-generator-for-wp/woocommerce/{type}.php or .../document.php). They are plain
 * HTML with smart tags; context = array( 'order' => $order, 'refund' => $refund ).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce document templates.
 */
class PGFW_Woo_Templates {

	const CREDIT_NOTE_COUNTER = 'wpg_current_credit_note_id';
	const META_CREDIT_NOTE    = '_pgfw_credit_note_number';
	const META_CREDIT_FILE    = '_pgfw_credit_note_file';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pgfw_woo_document_types', array( __CLASS__, 'register_types' ), 5 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_refund' ), 20, 2 );
	}

	/**
	 * Register / override document types.
	 *
	 * @param array $types Types.
	 * @return array
	 */
	public static function register_types( $types ) {
		$render                         = array( __CLASS__, 'render' );
		$types['packing_slip']          = array(
			'label'  => __( 'Packing slip', 'pdf-generator-for-wp' ),
			'render' => $render,
		);
		$types['proforma']              = array(
			'label'  => __( 'Proforma invoice', 'pdf-generator-for-wp' ),
			'render' => $render,
		);
		$types['credit_note']           = array(
			'label'   => __( 'Credit note', 'pdf-generator-for-wp' ),
			'render'  => $render,
			'prepare' => array( __CLASS__, 'prepare_credit_note' ),
		);
		return $types;
	}

	/**
	 * Credit notes need a refund: the given one, else the latest refund of the order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $args  Args.
	 * @return array|WP_Error
	 */
	public static function prepare_credit_note( $order, $args ) {
		$refund = isset( $args['refund'] ) ? $args['refund'] : null;
		if ( is_numeric( $refund ) ) {
			$refund = wc_get_order( (int) $refund );
		}
		if ( ! $refund instanceof WC_Order_Refund ) {
			// Latest refund = highest ID (refunds created in the same second share a date).
			$refund = null;
			foreach ( $order->get_refunds() as $candidate ) {
				if ( ! $refund || $candidate->get_id() > $refund->get_id() ) {
					$refund = $candidate;
				}
			}
		}
		if ( ! $refund instanceof WC_Order_Refund || (int) $refund->get_parent_id() !== (int) $order->get_id() ) {
			return new WP_Error( 'pgfw_no_refund', __( 'This order has no refund for a credit note.', 'pdf-generator-for-wp' ) );
		}
		$args['refund'] = $refund;
		return $args;
	}

	/**
	 * Whether credit notes are generated automatically on refund.
	 *
	 * @return bool
	 */
	public static function credit_notes_enabled() {
		return 'yes' === get_option( 'wpg_enable_plugin' ) && 'yes' === get_option( 'wpg_credit_note_enable' );
	}

	/**
	 * Action: woocommerce_order_refunded. Generates and stores the credit note.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 * @return void
	 */
	public static function on_refund( $order_id, $refund_id ) {
		if ( ! self::credit_notes_enabled() ) {
			return;
		}
		$refund = wc_get_order( $refund_id );
		if ( ! $refund instanceof WC_Order_Refund ) {
			return;
		}
		$path = PGFW_Woo_Documents::generate( $order_id, 'credit_note', array( 'refund' => $refund ) );
		if ( is_wp_error( $path ) ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( sprintf( 'Credit note for refund #%d failed: %s', $refund_id, $path->get_error_message() ), array( 'source' => 'pdf-generator-for-wp' ) );
			}
			return;
		}
		$refund->update_meta_data( self::META_CREDIT_FILE, $path );
		$refund->save_meta_data();
	}

	/**
	 * Credit note number of a refund (assigned on first use): prefix + padded counter.
	 *
	 * @param WC_Order_Refund $refund Refund.
	 * @return string
	 */
	public static function get_credit_note_number( WC_Order_Refund $refund ) {
		$number = (string) $refund->get_meta( self::META_CREDIT_NOTE, true );
		if ( '' !== $number ) {
			return $number;
		}
		$sequence = PGFW_Woo_Document_Number::increment( self::CREDIT_NOTE_COUNTER );
		$digits   = absint( get_option( 'wpg_invoice_number_digit' ) );
		$prefix   = (string) get_option( 'wpg_credit_note_prefix', '' );
		$prefix   = '' === $prefix ? 'CN-' : $prefix;
		$number   = PGFW_Woo_Document_Number::replace_placeholders( $prefix, time() ) . str_pad( (string) $sequence, $digits ? min( $digits, 11 ) : 4, '0', STR_PAD_LEFT );
		$number   = (string) apply_filters( 'pgfw_credit_note_number', $number, $sequence, $refund );

		$refund->update_meta_data( self::META_CREDIT_NOTE, $number );
		$refund->save_meta_data();
		return $number;
	}

	/**
	 * Render callback for the document types.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $type  Type.
	 * @param array    $args  Args.
	 * @return string
	 */
	public static function render( $order, $type, array $args = array() ) {
		$refund   = isset( $args['refund'] ) && $args['refund'] instanceof WC_Order_Refund ? $args['refund'] : null;
		$document = self::get_document_args( $order, $type, $refund );
		$template = self::locate_template( $type );
		if ( ! $template ) {
			return '';
		}

		ob_start();
		( static function ( $pgfw_template, $pgfw_document, $order, $refund ) {
			include $pgfw_template;
		} )( $template, $document, $order, $refund );
		$html = (string) ob_get_clean();

		return pgfw_parse_smart_tags(
			$html,
			array(
				'order'  => $order,
				'refund' => $refund,
				'post'   => null,
			)
		);
	}

	/**
	 * Values passed to the layout.
	 *
	 * @param WC_Order             $order  Order.
	 * @param string               $type   Type.
	 * @param WC_Order_Refund|null $refund Refund (credit notes).
	 * @return array
	 */
	public static function get_document_args( $order, $type, $refund = null ) {
		$today    = wp_date( wc_date_format() );
		$document = array(
			'type'         => $type,
			'title'        => PGFW_Woo_Documents::get_label( $type ),
			'number_label' => __( 'Invoice number', 'pdf-generator-for-wp' ),
			'number'       => (string) $order->get_meta( PGFW_Woo_Document_Number::META_NUMBER, true ),
			'date'         => $today,
			'items'        => '{{items.table}}',
			'totals'       => '{{totals.table}}',
			'note'         => '',
			'company'      => self::get_company(),
			'color'        => sanitize_hex_color( (string) get_option( 'wpg_invoice_color' ) ) ? sanitize_hex_color( (string) get_option( 'wpg_invoice_color' ) ) : '#2c3e50',
		);

		switch ( $type ) {
			case 'packing_slip':
				$document['items']  = '{{items.table_no_prices}}';
				$document['totals'] = '';
				$document['note']   = $order->get_customer_note() ? '<strong>' . esc_html__( 'Customer note', 'pdf-generator-for-wp' ) . ':</strong> ' . nl2br( PGFW_Smart_Tags::escape_text( $order->get_customer_note() ) ) : '';
				break;
			case 'proforma':
				$document['number_label'] = __( 'Proforma number', 'pdf-generator-for-wp' );
				$document['number']       = 'PRO-' . $order->get_order_number();
				$document['note']         = esc_html__( 'This proforma invoice is not a tax invoice. A final invoice will be issued once the order is paid.', 'pdf-generator-for-wp' );
				break;
			case 'credit_note':
				if ( $refund ) {
					$document['number_label'] = __( 'Credit note number', 'pdf-generator-for-wp' );
					$document['number']       = self::get_credit_note_number( $refund );
					$document['date']         = $refund->get_date_created() ? wc_format_datetime( $refund->get_date_created() ) : $today;
					$document['items']        = '{{refund.items_table}}';
					$document['totals']       = '{{refund.totals_table}}';
					$invoice                  = (string) $order->get_meta( PGFW_Woo_Document_Number::META_NUMBER, true );
					$notes                    = array();
					if ( '' !== $invoice ) {
						/* translators: %s: invoice number. */
						$notes[] = esc_html( sprintf( __( 'Refers to invoice %s.', 'pdf-generator-for-wp' ), $invoice ) );
					}
					if ( $refund->get_reason() ) {
						$notes[] = '<strong>' . esc_html__( 'Reason', 'pdf-generator-for-wp' ) . ':</strong> ' . PGFW_Smart_Tags::escape_text( $refund->get_reason() );
					}
					$document['note'] = implode( '<br>', $notes );
				}
				break;
		}

		/**
		 * Filter the values passed to a WooCommerce document template.
		 *
		 * @param array                $document Values.
		 * @param WC_Order             $order    Order.
		 * @param string               $type     Type.
		 * @param WC_Order_Refund|null $refund   Refund.
		 */
		return (array) apply_filters( 'pgfw_woo_document_template_args', $document, $order, $type, $refund );
	}

	/**
	 * Company details from Invoice page settings.
	 *
	 * @return array
	 */
	private static function get_company() {
		$logo = '';
		if ( 'yes' === get_option( 'wpg_is_add_logo_invoice' ) ) {
			$logo = (string) get_option( 'sub_wpg_upload_invoice_company_logo' );
		}
		$city_line = trim( implode( ' ', array_filter( array( get_option( 'wpg_company_city' ), get_option( 'wpg_company_state' ), get_option( 'wpg_company_pin' ) ) ) ) );
		return array(
			'name'    => (string) ( get_option( 'wpg_company_name' ) ? get_option( 'wpg_company_name' ) : get_bloginfo( 'name' ) ),
			'address' => array( (string) get_option( 'wpg_company_address' ), $city_line ),
			'phone'   => (string) get_option( 'wpg_company_phone' ),
			'email'   => (string) get_option( 'wpg_company_email' ),
			'logo'    => $logo,
		);
	}

	/**
	 * Template file for a type.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function locate_template( $type ) {
		$type     = sanitize_key( $type );
		$template = locate_template( array( 'pdf-generator-for-wp/woocommerce/' . $type . '.php', 'pdf-generator-for-wp/woocommerce/document.php' ) );
		if ( ! $template ) {
			$dir      = PDF_GENERATOR_FOR_WP_DIR_PATH . 'templates/woocommerce/';
			$template = file_exists( $dir . $type . '.php' ) ? $dir . $type . '.php' : $dir . 'document.php';
		}
		return (string) apply_filters( 'pgfw_woo_document_template', $template, $type );
	}
}
