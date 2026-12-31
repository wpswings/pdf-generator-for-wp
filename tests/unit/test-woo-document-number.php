<?php
/**
 * Sequential invoice numbering tests (WPS-8622).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Invoice numbers.
 */
class Test_PGFW_Woo_Document_Number extends PGFW_Woo_TestCase {

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		foreach ( array( 'wpg_current_invoice_id', 'wpg_invoice_number_period', 'wpg_invoice_number_prefix', 'wpg_invoice_number_suffix', 'wpg_invoice_number_digit', 'wpg_invoice_number_renew_month', 'wpg_invoice_number_renew_date' ) as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Numbers increase by one and are padded.
	 */
	public function test_sequential_and_padded() {
		$this->assertSame( '0001', PGFW_Woo_Document_Number::get( $this->create_order() ) );
		$this->assertSame( '0002', PGFW_Woo_Document_Number::get( $this->create_order() ) );
		$this->assertSame( '0003', PGFW_Woo_Document_Number::get( $this->create_order() ) );
	}

	/**
	 * An order keeps its number.
	 */
	public function test_number_is_stable() {
		$order  = $this->create_order();
		$number = PGFW_Woo_Document_Number::get( $order );
		$this->assertSame( $number, PGFW_Woo_Document_Number::get( $order->get_id() ) );
		$this->assertSame( $number, PGFW_Woo_Document_Number::get( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( 1, (int) get_option( 'wpg_current_invoice_id' ) );
		$this->assertTrue( PGFW_Woo_Document_Number::has( wc_get_order( $order->get_id() ) ) );
		$this->assertGreaterThan( 0, PGFW_Woo_Document_Number::get_date( wc_get_order( $order->get_id() ) ) );
	}

	/**
	 * Prefix, suffix, digits and date placeholders.
	 */
	public function test_prefix_suffix_placeholders() {
		update_option( 'wpg_invoice_number_prefix', 'INV-{Y}-' );
		update_option( 'wpg_invoice_number_suffix', '/{m}' );
		update_option( 'wpg_invoice_number_digit', 6 );
		$expected = 'INV-' . wp_date( 'Y' ) . '-000001/' . wp_date( 'm' );
		$this->assertSame( $expected, PGFW_Woo_Document_Number::get( $this->create_order() ) );
	}

	/**
	 * Continues from an existing counter (upgrade from older versions).
	 */
	public function test_continues_legacy_counter() {
		update_option( 'wpg_current_invoice_id', 41 );
		$this->assertSame( '0042', PGFW_Woo_Document_Number::get( $this->create_order() ) );
	}

	/**
	 * Legacy method delegates.
	 */
	public function test_legacy_method_delegates() {
		$common = new Pdf_Generator_For_Wp_Common( 'pdf-generator-for-wp', PDF_GENERATOR_FOR_WP_VERSION );
		$order  = $this->create_order();
		$this->assertSame( PGFW_Woo_Document_Number::get( $order ), $common->wpg_invoice_number( $order->get_id() ) );
	}

	/**
	 * Period start from the renew month/date.
	 */
	public function test_period_start() {
		$this->assertSame( '', PGFW_Woo_Document_Number::get_period_start( time() ) );

		update_option( 'wpg_invoice_number_renew_month', 'never' );
		$this->assertSame( '', PGFW_Woo_Document_Number::get_period_start( time() ) );

		update_option( 'wpg_invoice_number_renew_month', '4' );
		update_option( 'wpg_invoice_number_renew_date', '1' );
		$this->assertSame( '2026-04-01', PGFW_Woo_Document_Number::get_period_start( strtotime( '2026-12-17 12:00:00' ) ) );
		$this->assertSame( '2025-04-01', PGFW_Woo_Document_Number::get_period_start( strtotime( '2026-03-31 12:00:00' ) ) );
		$this->assertSame( '2026-04-01', PGFW_Woo_Document_Number::get_period_start( strtotime( '2026-04-01 12:00:00' ) ) );

		update_option( 'wpg_invoice_number_renew_month', '2' );
		update_option( 'wpg_invoice_number_renew_date', '31' );
		$this->assertSame( '2026-02-28', PGFW_Woo_Document_Number::get_period_start( strtotime( '2026-03-01 12:00:00' ) ) );
	}

	/**
	 * Yearly reset: the first number of a new period is 1.
	 */
	public function test_yearly_reset() {
		update_option( 'wpg_invoice_number_renew_month', '1' );
		update_option( 'wpg_invoice_number_renew_date', '1' );

		$this->assertSame( 1, PGFW_Woo_Document_Number::next_sequence( strtotime( '2026-06-01 12:00:00' ) ) );
		$this->assertSame( 2, PGFW_Woo_Document_Number::next_sequence( strtotime( '2026-12-31 12:00:00' ) ) );
		$this->assertSame( 1, PGFW_Woo_Document_Number::next_sequence( strtotime( '2027-01-01 12:00:00' ) ) );
		$this->assertSame( 2, PGFW_Woo_Document_Number::next_sequence( strtotime( '2027-01-02 12:00:00' ) ) );
	}

	/**
	 * Switching from "never" to a renew date does not reset immediately.
	 */
	public function test_enabling_reset_keeps_counter() {
		$this->assertSame( 1, PGFW_Woo_Document_Number::next_sequence( time() ) );
		$this->assertSame( 2, PGFW_Woo_Document_Number::next_sequence( time() ) );
		update_option( 'wpg_invoice_number_renew_month', '1' );
		update_option( 'wpg_invoice_number_renew_date', '1' );
		$this->assertSame( 3, PGFW_Woo_Document_Number::next_sequence( time() ) );
	}

	/**
	 * Stale object cache does not cause duplicate numbers.
	 */
	public function test_counter_ignores_stale_cache() {
		PGFW_Woo_Document_Number::next_sequence( time() );
		$stale = get_option( 'wpg_current_invoice_id' );
		PGFW_Woo_Document_Number::next_sequence( time() );
		wp_cache_set( 'wpg_current_invoice_id', $stale, 'options' );
		$this->assertSame( 3, PGFW_Woo_Document_Number::next_sequence( time() ) );
	}

	/**
	 * Only invoices take a number: packing slips, proformas and credit notes do not (#233).
	 */
	public function test_only_invoices_take_numbers() {
		$common = new Pdf_Generator_For_Wp_Common( 'pdf-generator-for-wp', PDF_GENERATOR_FOR_WP_VERSION );
		$order  = $this->create_order();
		foreach ( array( 'one', 'two', 'three' ) as $layout ) {
			update_option( 'wpg_invoice_template', $layout );
			$this->assertIsPdfFile( PGFW_Woo_Documents::generate( $order, 'packing_slip' ) );
		}
		delete_option( 'wpg_invoice_template' );
		$this->assertSame( 'packing_slip_' . $order->get_id(), $common->wpg_invoice_name_for_file( 'packing_slip', $order->get_id() ) );
		$this->assertIsPdfFile( PGFW_Woo_Documents::generate( $order, 'proforma' ) );
		$this->assertFalse( PGFW_Woo_Document_Number::has( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( '', PGFW_Woo_Document_Number::for_document( $order->get_id(), 'packing_slip' ) );

		$this->assertIsPdfFile( PGFW_Woo_Documents::generate( $this->create_order(), 'invoice' ) );
		$this->assertSame( 1, (int) get_option( 'wpg_current_invoice_id' ), 'the first invoice gets number 1' );
		$invoiced = $this->create_order();
		$this->assertSame( '0002', PGFW_Woo_Document_Number::get( $invoiced ) );
		$this->assertSame( '0002', PGFW_Woo_Document_Number::for_document( $invoiced, 'packing_slip' ), 'shows an existing number' );
	}

	/**
	 * Number stored through the order CRUD (works for HPOS and posts storage).
	 */
	public function test_stored_on_order_meta() {
		$order  = $this->create_order();
		$number = PGFW_Woo_Document_Number::get( $order );
		$fresh  = wc_get_order( $order->get_id() );
		$this->assertSame( $number, $fresh->get_meta( 'wpg_order_invoice_id' ) );
		$this->assertSame( 1, (int) $fresh->get_meta( '_wpg_invoice_sequence' ) );
	}
}
