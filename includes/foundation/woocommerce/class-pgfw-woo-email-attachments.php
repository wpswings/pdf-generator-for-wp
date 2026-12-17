<?php
/**
 * Attach order documents to WooCommerce emails.
 *
 * Per document type, two options decide when it is attached:
 * - wpg_attach_{type}_emails:   WooCommerce email IDs (e.g. customer_completed_order).
 * - wpg_attach_{type}_statuses: order statuses (wc-completed, ...); empty = any status.
 *
 * Settings UI: PDF Generator > Invoice settings (Pro). Active when the invoice
 * feature (wpg_enable_plugin) is on.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/woocommerce
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email attachments.
 */
class PGFW_Woo_Email_Attachments {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( 'yes' !== get_option( 'wpg_enable_plugin' ) ) {
			return;
		}
		add_filter( 'woocommerce_email_attachments', array( __CLASS__, 'attach' ), 10, 4 );
	}

	/**
	 * Emails a document is attached to.
	 *
	 * @param string $type Document type.
	 * @return string[]
	 */
	public static function get_emails( $type ) {
		return array_values( array_filter( array_map( 'strval', (array) get_option( 'wpg_attach_' . $type . '_emails', array() ) ) ) );
	}

	/**
	 * Order statuses a document is attached for (without "wc-"); empty = any.
	 *
	 * @param string $type Document type.
	 * @return string[]
	 */
	public static function get_statuses( $type ) {
		$statuses = array_filter( array_map( 'strval', (array) get_option( 'wpg_attach_' . $type . '_statuses', array() ) ) );
		return array_values( array_map( array( __CLASS__, 'strip_status_prefix' ), $statuses ) );
	}

	/**
	 * Documents to attach to one email for one order.
	 *
	 * @param string   $email_id WooCommerce email ID.
	 * @param WC_Order $order    Order.
	 * @return string[] Document types.
	 */
	public static function get_documents_for( $email_id, $order ) {
		$documents = array();
		foreach ( array_keys( PGFW_Woo_Documents::get_types() ) as $type ) {
			if ( ! in_array( $email_id, self::get_emails( $type ), true ) ) {
				continue;
			}
			$statuses = self::get_statuses( $type );
			if ( $statuses && ! in_array( $order->get_status(), $statuses, true ) ) {
				continue;
			}
			$documents[] = $type;
		}
		return (array) apply_filters( 'pgfw_woo_email_documents', $documents, $email_id, $order );
	}

	/**
	 * Filter: woocommerce_email_attachments.
	 *
	 * @param array         $attachments Attachments.
	 * @param string        $email_id    Email ID.
	 * @param mixed         $object      Email object (order, refund, user, ...).
	 * @param WC_Email|null $email       Email instance.
	 * @return array
	 */
	public static function attach( $attachments, $email_id, $object = null, $email = null ) {
		$order = self::get_order( $object );
		if ( ! $order ) {
			return $attachments;
		}
		$attachments = is_array( $attachments ) ? $attachments : array();

		foreach ( self::get_documents_for( (string) $email_id, $order ) as $type ) {
			$path = PGFW_Woo_Documents::generate( $order, $type );
			if ( is_wp_error( $path ) ) {
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->error(
						sprintf( 'Order #%d %s attachment failed: %s', $order->get_id(), $type, $path->get_error_message() ),
						array( 'source' => 'pdf-generator-for-wp' )
					);
				}
				continue;
			}
			if ( ! in_array( $path, $attachments, true ) ) {
				$attachments[] = $path;
			}
		}
		return $attachments;
	}

	/**
	 * Order from the email object; refunds resolve to their parent order.
	 *
	 * @param mixed $object Email object.
	 * @return WC_Order|null
	 */
	private static function get_order( $object ) {
		if ( $object instanceof WC_Order_Refund ) {
			$object = wc_get_order( $object->get_parent_id() );
		}
		return $object instanceof WC_Order ? $object : null;
	}

	/**
	 * Strip "wc-" from a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function strip_status_prefix( $status ) {
		return 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
	}
}
