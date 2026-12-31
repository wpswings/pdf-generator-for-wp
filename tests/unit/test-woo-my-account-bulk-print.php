<?php
/**
 * My Account downloads and admin bulk print tests (WPS-8625).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * My Account + bulk print.
 */
class Test_PGFW_Woo_My_Account_Bulk_Print extends PGFW_Woo_TestCase {

	/**
	 * Customer ID.
	 *
	 * @var int
	 */
	private $customer;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'wpg_my_account_documents', array( 'invoice', 'credit_note' ) );
		delete_option( 'wpg_allow_invoice_generation_for_orders' );
		$this->customer = self::factory()->user->create( array( 'role' => 'customer' ) );
	}

	/**
	 * Order owned by the test customer.
	 *
	 * @param string $status Status.
	 * @return WC_Order
	 */
	private function customer_order( $status = 'completed' ) {
		$order = $this->create_order( $status );
		$order->set_customer_id( $this->customer );
		$order->save();
		return $order;
	}

	/**
	 * Hooks register only when documents are selected.
	 */
	public function test_hooks() {
		remove_all_filters( 'woocommerce_my_account_my_orders_actions' );
		PGFW_Woo_My_Account::init();
		$this->assertNotFalse( has_filter( 'woocommerce_my_account_my_orders_actions', array( 'PGFW_Woo_My_Account', 'order_actions' ) ) );

		remove_all_filters( 'woocommerce_my_account_my_orders_actions' );
		update_option( 'wpg_my_account_documents', '' );
		PGFW_Woo_My_Account::init();
		$this->assertFalse( has_filter( 'woocommerce_my_account_my_orders_actions', array( 'PGFW_Woo_My_Account', 'order_actions' ) ) );
	}

	/**
	 * Orders list actions: invoice + one credit note per refund.
	 */
	public function test_order_actions() {
		wp_set_current_user( $this->customer );
		$order  = $this->customer_order();
		$refund = wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => 2 ) );

		$actions = PGFW_Woo_My_Account::order_actions( array( 'view' => array() ), wc_get_order( $order->get_id() ) );
		$this->assertArrayHasKey( 'view', $actions );
		$this->assertArrayHasKey( 'pgfw_invoice', $actions );
		$this->assertArrayHasKey( 'pgfw_credit_note_' . $refund->get_id(), $actions );
		$this->assertStringContainsString( 'pgfw_document=invoice', $actions['pgfw_invoice']['url'] );
		$this->assertStringContainsString( '_wpnonce=', $actions['pgfw_invoice']['url'] );
		$this->assertSame( 'Invoice', $actions['pgfw_invoice']['name'] );
	}

	/**
	 * Status restriction uses the existing setting.
	 */
	public function test_status_restriction() {
		update_option( 'wpg_allow_invoice_generation_for_orders', array( 'wc-completed' ) );
		$this->assertSame( array(), PGFW_Woo_My_Account::get_links( $this->customer_order( 'processing' ) ) );
		$this->assertNotEmpty( PGFW_Woo_My_Account::get_links( $this->customer_order( 'completed' ) ) );
	}

	/**
	 * Owner can download; another customer cannot; nonce required.
	 */
	public function test_customer_access() {
		$order = $this->customer_order();
		wp_set_current_user( $this->customer );
		$nonce = wp_create_nonce( 'pgfw_document_' . $order->get_id() );

		$this->assertIsPdfFile( PGFW_Woo_My_Account::get_download( $order, 'invoice', '', $nonce ) );
		$this->assertWPError( PGFW_Woo_My_Account::get_download( $order, 'invoice', '', 'bad' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$other = PGFW_Woo_My_Account::get_download( $order, 'invoice', '', wp_create_nonce( 'pgfw_document_' . $order->get_id() ) );
		$this->assertWPError( $other );
		$this->assertSame( 403, $other->get_error_data() );
	}

	/**
	 * Guests need the order key.
	 */
	public function test_guest_access() {
		wp_set_current_user( 0 );
		$order = $this->create_order( 'completed' );
		$url   = PGFW_Woo_My_Account::get_url( $order, 'invoice' );
		$this->assertStringContainsString( 'key=' . $order->get_order_key(), $url );

		$this->assertIsPdfFile( PGFW_Woo_My_Account::get_download( $order, 'invoice', $order->get_order_key(), '' ) );
		$this->assertWPError( PGFW_Woo_My_Account::get_download( $order, 'invoice', 'wc_order_wrong', '' ) );
	}

	/**
	 * Types not enabled for customers are refused.
	 */
	public function test_type_not_enabled() {
		$order = $this->create_order( 'completed' );
		$error = PGFW_Woo_My_Account::get_download( $order, 'packing_slip', $order->get_order_key(), '' );
		$this->assertWPError( $error );
		$this->assertSame( 404, $error->get_error_data() );
	}

	/**
	 * View order page buttons.
	 */
	public function test_order_details_buttons() {
		wp_set_current_user( $this->customer );
		$order = $this->customer_order();
		ob_start();
		PGFW_Woo_My_Account::order_details_buttons( $order );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'pgfw-order-documents', $html );
		$this->assertStringContainsString( '>Invoice</a>', $html );
	}

	/**
	 * Bulk actions list printable types (no credit notes).
	 */
	public function test_bulk_actions() {
		$actions = PGFW_Woo_Bulk_Print::add_actions( array() );
		$this->assertArrayHasKey( 'pgfw_print_invoice', $actions );
		$this->assertArrayHasKey( 'pgfw_print_packing_slip', $actions );
		$this->assertArrayHasKey( 'pgfw_print_proforma', $actions );
		$this->assertArrayNotHasKey( 'pgfw_print_credit_note', $actions );
	}

	/**
	 * Handler stores the job for the current manager and returns a nonce URL.
	 */
	public function test_bulk_handle() {
		$ids = array( $this->create_order()->get_id(), $this->create_order()->get_id() );

		$this->assertSame( 'http://x', PGFW_Woo_Bulk_Print::handle( 'http://x', 'pgfw_print_packing_slip', $ids ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertSame( 'http://x', PGFW_Woo_Bulk_Print::handle( 'http://x', 'mark_completed', $ids ) );

		$url = PGFW_Woo_Bulk_Print::handle( 'http://x', 'pgfw_print_packing_slip', $ids );
		$this->assertStringContainsString( 'action=pgfw_woo_bulk_print', $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$job = get_transient( 'pgfw_woo_bulk_print_' . $query['token'] );
		$this->assertSame( 'packing_slip', $job['type'] );
		$this->assertSame( $ids, $job['ids'] );
	}

	/**
	 * The print URL works: the endpoint finds the job of the token in the URL (#223).
	 */
	public function test_bulk_url_opens_job() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$die = function () {
			return function ( $message, $title, $args ) {
				throw new Exception( $args['response'] . '|' . $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			};
		};
		add_filter( 'wp_die_handler', $die );
		$get     = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$request = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		for ( $i = 0; $i < 5; $i++ ) {
			// Unknown order: a found job ends with "no documents" (500), a lost job with "expired" (403).
			$url = PGFW_Woo_Bulk_Print::handle( 'http://x', 'pgfw_print_invoice', array( 999999 ) );
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $_GET );
			$_REQUEST = $_GET;
			try {
				PGFW_Woo_Bulk_Print::output();
				$this->fail( 'Expected wp_die.' );
			} catch ( Exception $e ) {
				$this->assertStringStartsWith( '500|', $e->getMessage() );
			}
		}
		// The link works once.
		try {
			PGFW_Woo_Bulk_Print::output();
			$this->fail( 'Expected wp_die.' );
		} catch ( Exception $e ) {
			$this->assertStringStartsWith( '403|', $e->getMessage() );
		}
		$_GET     = $get;
		$_REQUEST = $request;
		remove_filter( 'wp_die_handler', $die );
	}

	/**
	 * Merged PDF has one page per order.
	 */
	public function test_bulk_create_merged_pdf() {
		$ids  = array( $this->create_order()->get_id(), $this->create_order()->get_id(), $this->create_order()->get_id() );
		$path = PGFW_Woo_Bulk_Print::create( $ids, 'packing_slip' );
		$this->assertIsPdfFile( $path );
		$this->assertSame( 3, preg_match_all( '#/Type\s*/Page[^s]#', (string) file_get_contents( $path ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertIsPdfFile( PGFW_Woo_Bulk_Print::create( $ids, 'invoice' ) );
		$this->assertWPError( PGFW_Woo_Bulk_Print::create( array( 999999 ), 'invoice' ) );
	}
}
