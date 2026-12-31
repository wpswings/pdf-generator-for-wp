<?php
/**
 * Packing slip, credit note and proforma template tests (WPS-8624).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Document templates.
 */
class Test_PGFW_Woo_Document_Templates extends PGFW_Woo_TestCase {

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		PGFW_Smart_Tags::reset();
		update_option( 'wpg_company_name', 'Acme Store' );
		delete_option( 'wpg_credit_note_enable' );
		delete_option( 'wpg_credit_note_prefix' );
		delete_option( 'wpg_current_credit_note_id' );
	}

	/**
	 * Refund helper.
	 *
	 * @param WC_Order $order  Order.
	 * @param float    $amount Amount.
	 * @param bool     $items  Refund the first line item (1 unit).
	 * @return WC_Order_Refund
	 */
	private function refund( WC_Order $order, $amount, $items = false ) {
		$args = array(
			'order_id' => $order->get_id(),
			'amount'   => $amount,
			'reason'   => 'Damaged <box>',
		);
		if ( $items ) {
			$item               = current( $order->get_items() );
			$args['line_items'] = array(
				$item->get_id() => array(
					'qty'          => 1,
					'refund_total' => $amount,
				),
			);
		}
		return wc_create_refund( $args );
	}

	/**
	 * Types registered.
	 */
	public function test_types_registered() {
		$types = PGFW_Woo_Documents::get_types();
		foreach ( array( 'invoice', 'packing_slip', 'proforma', 'credit_note' ) as $type ) {
			$this->assertArrayHasKey( $type, $types );
		}
		$this->assertSame( 'Credit note', PGFW_Woo_Documents::get_label( 'credit_note' ) );
	}

	/**
	 * Packing slip: items without prices, no totals, smart tags replaced.
	 */
	public function test_packing_slip_html() {
		$order = $this->create_order( 'processing', array( 'price' => 19.99 ) );
		$order->set_customer_note( 'Leave at door' );
		$order->save();
		$html = PGFW_Woo_Documents::get_html( $order, 'packing_slip' );

		$this->assertStringContainsString( 'Packing slip', $html );
		$this->assertStringContainsString( 'Acme Store', $html );
		$this->assertStringContainsString( 'Test Mug', $html );
		$this->assertStringContainsString( 'Shelbyville', $html );
		$this->assertStringContainsString( 'Leave at door', $html );
		$this->assertStringNotContainsString( '19.99', $html );
		$this->assertStringNotContainsString( '{{', $html );
	}

	/**
	 * Proforma: prices and totals; does not use up an invoice number.
	 */
	public function test_proforma_html() {
		$order = $this->create_order( 'pending', array( 'price' => 19.99 ) );
		$html  = PGFW_Woo_Documents::get_html( $order, 'proforma' );

		$this->assertStringContainsString( 'Proforma invoice', $html );
		$this->assertStringContainsString( 'PRO-' . $order->get_order_number(), $html );
		$this->assertStringContainsString( '39.98', $html );
		$this->assertFalse( PGFW_Woo_Document_Number::has( wc_get_order( $order->get_id() ) ) );
		$this->assertStringNotContainsString( '{{', $html );
	}

	/**
	 * Credit note: refund details, number, escaped reason.
	 */
	public function test_credit_note_html() {
		$order = $this->create_order( 'completed', array( 'price' => 10, 'qty' => 2 ) );
		PGFW_Woo_Document_Number::get( $order );
		$refund = $this->refund( $order, 10, true );

		$html = PGFW_Woo_Documents::get_html( wc_get_order( $order->get_id() ), 'credit_note', array( 'refund' => $refund ) );
		$this->assertStringContainsString( 'Credit note', $html );
		$this->assertStringContainsString( 'CN-0001', $html );
		$this->assertStringContainsString( 'Damaged &lt;box&gt;', $html );
		$this->assertStringContainsString( 'Refers to invoice', $html );
		$this->assertStringContainsString( 'Total refunded', $html );
		$this->assertStringContainsString( '10.00', $html );
		$this->assertStringNotContainsString( '{{', $html );

		// Number is stable for the refund; the next refund gets the next number.
		$this->assertSame( 'CN-0001', PGFW_Woo_Templates::get_credit_note_number( wc_get_order( $refund->get_id() ) ) );
		$this->assertSame( 'CN-0002', PGFW_Woo_Templates::get_credit_note_number( $this->refund( $order, 1 ) ) );
	}

	/**
	 * Credit note prefix with placeholders.
	 */
	public function test_credit_note_prefix() {
		update_option( 'wpg_credit_note_prefix', 'CR-{Y}-' );
		$refund = $this->refund( $this->create_order( 'completed' ), 2 );
		$this->assertSame( 'CR-' . wp_date( 'Y' ) . '-0001', PGFW_Woo_Templates::get_credit_note_number( $refund ) );
	}

	/**
	 * Credit note without a refund is an error; default refund is the latest.
	 */
	public function test_credit_note_needs_refund() {
		$order = $this->create_order( 'completed' );
		$this->assertWPError( PGFW_Woo_Documents::generate( $order, 'credit_note' ) );

		$this->refund( $order, 1 );
		$latest = $this->refund( $order, 2 );
		$path   = PGFW_Woo_Documents::generate( wc_get_order( $order->get_id() ), 'credit_note' );
		$this->assertIsPdfFile( $path );
		$this->assertStringEndsWith( '_' . $latest->get_id() . '.pdf', $path );
	}

	/**
	 * A refund of another order is rejected.
	 */
	public function test_credit_note_other_order_refund_rejected() {
		$other  = $this->refund( $this->create_order( 'completed' ), 1 );
		$result = PGFW_Woo_Documents::generate( $this->create_order( 'completed' ), 'credit_note', array( 'refund' => $other ) );
		$this->assertWPError( $result );
	}

	/**
	 * Credit note generated on refund when enabled.
	 */
	public function test_generated_on_refund() {
		$order  = $this->create_order( 'completed' );
		$refund = $this->refund( $order, 3 );
		$this->assertSame( '', wc_get_order( $refund->get_id() )->get_meta( '_pgfw_credit_note_file' ) );

		update_option( 'wpg_credit_note_enable', 'yes' );
		$refund = $this->refund( $order, 4 );
		$path   = wc_get_order( $refund->get_id() )->get_meta( '_pgfw_credit_note_file' );
		$this->assertIsPdfFile( $path );
	}

	/**
	 * All new types render to real PDFs.
	 */
	public function test_pdf_files() {
		$order = $this->create_order( 'completed' );
		$this->assertIsPdfFile( PGFW_Woo_Documents::generate( $order, 'packing_slip' ) );
		$this->assertIsPdfFile( PGFW_Woo_Documents::generate( $order, 'proforma' ) );
	}

	/**
	 * Credit note attached to the refunded-order email.
	 */
	public function test_credit_note_email_attachment() {
		update_option( 'wpg_attach_credit_note_emails', array( 'customer_refunded_order' ) );
		$order = $this->create_order( 'completed' );
		$this->refund( $order, 5 );
		$attachments = PGFW_Woo_Email_Attachments::attach( array(), 'customer_refunded_order', wc_get_order( $order->get_id() ) );
		$this->assertCount( 1, $attachments );
		$this->assertIsPdfFile( $attachments[0] );
	}

	/**
	 * Template args filter and theme override.
	 */
	public function test_template_filters() {
		add_filter(
			'pgfw_woo_document_template_args',
			function ( $args ) {
				$args['title'] = 'Delivery note';
				return $args;
			}
		);
		$this->assertStringContainsString( 'Delivery note', PGFW_Woo_Documents::get_html( $this->create_order(), 'packing_slip' ) );

		$custom = get_temp_dir() . 'pgfw-custom-template.php';
		file_put_contents( $custom, 'CUSTOM {{order.id}}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->files[] = $custom;
		add_filter(
			'pgfw_woo_document_template',
			function () use ( $custom ) {
				return $custom;
			}
		);
		$order = $this->create_order();
		$this->assertSame( 'CUSTOM ' . $order->get_id(), PGFW_Woo_Documents::get_html( $order, 'proforma' ) );
	}

	/**
	 * Admin download URL is nonce protected; capability check.
	 */
	public function test_admin_url_and_capability() {
		$order = $this->create_order();
		$url   = PGFW_Woo_Admin::get_url( $order, 'packing_slip' );
		$this->assertStringContainsString( 'action=pgfw_woo_document', $url );
		$this->assertStringContainsString( '_wpnonce=', $url );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertFalse( PGFW_Woo_Admin::current_user_can( $order ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertTrue( PGFW_Woo_Admin::current_user_can( $order ) );
	}

	/**
	 * Smart tags and HTML typed in the order note stay plain text (#231).
	 */
	public function test_customer_note_is_plain_text() {
		$note  = 'Hi {{site.admin_email}} {{order.customer_note|raw}} &lt;img src="http://tracker.test/x.png"&gt; <img src="http://tracker.test/y.png">';
		$order = $this->create_order();
		$order->set_customer_note( $note );
		$order->save();
		$html = PGFW_Woo_Documents::get_html( $order, 'packing_slip' );
		$this->assertStringNotContainsString( (string) get_option( 'admin_email' ), $html );
		$this->assertDoesNotMatchRegularExpression( '#<img[^>]+tracker\.test#', $html );
		$this->assertStringContainsString( '{{site.admin_email}}', html_entity_decode( $html, ENT_QUOTES, 'UTF-8' ), 'printed as typed' );

		// |raw in an admin template does not unescape customer text; it still works for the site's own content.
		$context = array( 'order' => $order );
		foreach ( array( '{{order.customer_note|raw}}', '{{order.customer_note|upper|raw}}' ) as $tag ) {
			$this->assertStringNotContainsString( '<img', strtolower( pgfw_parse_smart_tags( $tag, $context ) ) );
		}
		$order->set_billing_first_name( '&lt;b&gt;Eve&lt;/b&gt;' );
		$this->assertStringNotContainsString( '<b>', pgfw_parse_smart_tags( '{{customer.first_name|raw}}', $context ) );
	}

	/**
	 * Saved documents have a secret address and a readable name; old files are moved (#224).
	 */
	public function test_saved_files_cannot_be_guessed() {
		$orders = array( $this->create_order(), $this->create_order() );
		$dirs   = array();
		foreach ( $orders as $order ) {
			$path = PGFW_Woo_Documents::generate( $order, 'packing_slip' );
			$this->assertFileExists( $path );
			$this->assertSame( 'packing_slip_' . $order->get_id() . '.pdf', basename( $path ) );
			$this->assertMatchesRegularExpression( '#/invoices/[a-f0-9]{32}/#', $path );
			$this->assertFileExists( dirname( $path ) . '/index.php' );
			$this->assertStringEndsWith( substr( $path, strpos( $path, '/invoices/' ) ), PGFW_Woo_Documents::file_url( $path ) );
			$this->assertSame( $path, PGFW_Woo_Documents::generate( $order, 'packing_slip' ), 'same place every time' );
			$dirs[] = dirname( $path );
		}
		$this->assertNotSame( $dirs[0], $dirs[1], 'one address does not reveal another' );

		$old = trailingslashit( wp_upload_dir()['basedir'] ) . 'invoices/invoice_987654.pdf';
		file_put_contents( $old, '%PDF-old' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		delete_option( 'pgfw_invoices_moved' );
		PGFW_Woo_Documents::move_old_files();
		$this->assertFileDoesNotExist( $old );
		$this->assertFileExists( PGFW_Woo_Documents::file_path( 'invoice_987654' ) );
		$this->assertNotEmpty( get_option( 'pgfw_invoices_moved' ) );
	}
}
