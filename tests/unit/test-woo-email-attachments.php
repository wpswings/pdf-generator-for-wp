<?php
/**
 * WooCommerce email attachment tests (WPS-8621).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Email attachments.
 */
class Test_PGFW_Woo_Email_Attachments extends PGFW_Woo_TestCase {

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		remove_all_filters( 'woocommerce_email_attachments' );
		PGFW_Woo_Email_Attachments::init();
	}

	/**
	 * Hook registers only when the invoice feature is on.
	 */
	public function test_hook_needs_invoice_feature() {
		$this->assertNotFalse( has_filter( 'woocommerce_email_attachments', array( 'PGFW_Woo_Email_Attachments', 'attach' ) ) );

		remove_all_filters( 'woocommerce_email_attachments' );
		update_option( 'wpg_enable_plugin', '' );
		PGFW_Woo_Email_Attachments::init();
		$this->assertFalse( has_filter( 'woocommerce_email_attachments', array( 'PGFW_Woo_Email_Attachments', 'attach' ) ) );
	}

	/**
	 * Default types.
	 */
	public function test_default_document_types() {
		$types = PGFW_Woo_Documents::get_types();
		$this->assertArrayHasKey( 'invoice', $types );
		$this->assertArrayHasKey( 'packing_slip', $types );
	}

	/**
	 * Mapped email gets the invoice.
	 */
	public function test_invoice_attached_to_mapped_email() {
		update_option( 'wpg_attach_invoice_emails', array( 'customer_completed_order' ) );
		$order = $this->create_order( 'completed' );

		$attachments = PGFW_Woo_Email_Attachments::attach( array(), 'customer_completed_order', $order );
		$this->assertCount( 1, $attachments );
		$this->assertIsPdfFile( $attachments[0] );
	}

	/**
	 * Unmapped email gets nothing.
	 */
	public function test_unmapped_email_not_attached() {
		update_option( 'wpg_attach_invoice_emails', array( 'customer_completed_order' ) );
		$order = $this->create_order( 'processing' );
		$this->assertSame( array(), PGFW_Woo_Email_Attachments::attach( array(), 'customer_processing_order', $order ) );
	}

	/**
	 * Status filter.
	 */
	public function test_status_filter() {
		update_option( 'wpg_attach_invoice_emails', array( 'customer_invoice' ) );
		update_option( 'wpg_attach_invoice_statuses', array( 'wc-completed' ) );

		$this->assertSame( array(), PGFW_Woo_Email_Attachments::get_documents_for( 'customer_invoice', $this->create_order( 'processing' ) ) );
		$this->assertSame( array( 'invoice' ), PGFW_Woo_Email_Attachments::get_documents_for( 'customer_invoice', $this->create_order( 'completed' ) ) );
	}

	/**
	 * Two documents on one email; existing attachments are kept.
	 */
	public function test_multiple_documents() {
		update_option( 'wpg_attach_invoice_emails', array( 'new_order' ) );
		update_option( 'wpg_attach_packing_slip_emails', array( 'new_order' ) );
		$order = $this->create_order( 'processing' );

		$attachments = PGFW_Woo_Email_Attachments::attach( array( '/tmp/existing.pdf' ), 'new_order', $order );
		$this->assertCount( 3, $attachments );
		$this->assertSame( '/tmp/existing.pdf', $attachments[0] );
		$this->assertIsPdfFile( $attachments[1] );
		$this->assertIsPdfFile( $attachments[2] );
		$this->assertStringContainsString( 'packing_slip_' . $order->get_id(), $attachments[2] );
	}

	/**
	 * Non-order objects are ignored.
	 */
	public function test_non_order_object_ignored() {
		update_option( 'wpg_attach_invoice_emails', array( 'customer_new_account' ) );
		$this->assertSame( array(), PGFW_Woo_Email_Attachments::attach( array(), 'customer_new_account', new WP_User( 1 ) ) );
	}

	/**
	 * Real WooCommerce email carries the attachment.
	 */
	public function test_real_email_has_attachment() {
		update_option( 'wpg_attach_invoice_emails', array( 'customer_completed_order' ) );
		$order = $this->create_order( 'processing' );

		reset_phpmailer_instance();
		WC()->mailer()->emails['WC_Email_Customer_Completed_Order']->trigger( $order->get_id(), $order );

		$mailer      = tests_retrieve_phpmailer_instance();
		$attachments = $mailer->getAttachments();
		$this->assertNotEmpty( $attachments );
		$this->assertIsPdfFile( $attachments[0][0] );
	}
}
