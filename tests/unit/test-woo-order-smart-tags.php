<?php
/**
 * Order smart-tag resolver tests (WPS-8623).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Order smart tags.
 */
class Test_PGFW_Woo_Order_Smart_Tags extends PGFW_Woo_TestCase {

	/**
	 * Order under test.
	 *
	 * @var WC_Order
	 */
	private $order;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		PGFW_Smart_Tags::reset();
		$this->order = $this->create_order( 'completed', array( 'name' => 'Blue <Mug>', 'price' => 10, 'qty' => 3 ) );
	}

	/**
	 * Parse with the order context.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function parse( $text ) {
		return pgfw_parse_smart_tags( $text, array( 'order' => $this->order ) );
	}

	/**
	 * Groups are registered.
	 */
	public function test_groups_registered() {
		$resolvers = PGFW_Smart_Tags::get_resolvers();
		foreach ( array( 'order', 'customer', 'items', 'totals', 'tax' ) as $group ) {
			$this->assertArrayHasKey( $group, $resolvers );
		}
		$this->assertArrayHasKey( '{{items.table}}', PGFW_Smart_Tags::get_available_tags() );
	}

	/**
	 * Order tags.
	 */
	public function test_order_tags() {
		$this->assertSame( (string) $this->order->get_id(), $this->parse( '{{order.id}}' ) );
		$this->assertSame( $this->order->get_order_number(), $this->parse( '{{order.number}}' ) );
		$this->assertSame( 'Completed', $this->parse( '{{order.status}}' ) );
		$this->assertSame( 'Cash on delivery', $this->parse( '{{order.payment_method}}' ) );
		$this->assertSame( '30.00', $this->parse( '{{order.total|number:2}}' ) );
		$this->assertSame( wc_format_datetime( $this->order->get_date_created() ), $this->parse( '{{order.date}}' ) );
	}

	/**
	 * Order ID in context works too; refunds resolve to the parent.
	 */
	public function test_context_id_and_refund() {
		$this->assertSame( 'Jane Doe', pgfw_parse_smart_tags( '{{customer.name}}', array( 'order' => $this->order->get_id() ) ) );
		$refund = wc_create_refund( array( 'order_id' => $this->order->get_id(), 'amount' => 5 ) );
		$this->assertSame( 'Jane Doe', pgfw_parse_smart_tags( '{{customer.name}}', array( 'order' => $refund ) ) );
	}

	/**
	 * Invoice number tag is read-only.
	 */
	public function test_invoice_number_read_only() {
		$this->assertSame( '', $this->parse( '{{order.invoice_number}}' ) );
		$number = PGFW_Woo_Document_Number::get( $this->order );
		$this->assertSame( $number, pgfw_parse_smart_tags( '{{order.invoice_number}}', array( 'order' => wc_get_order( $this->order->get_id() ) ) ) );
	}

	/**
	 * Order meta; protected keys blocked.
	 */
	public function test_order_meta() {
		$this->order->update_meta_data( 'gift_message', 'Happy <b>day</b>' );
		$this->order->update_meta_data( '_secret', 'x' );
		$this->order->save();
		$this->assertSame( 'Happy &lt;b&gt;day&lt;/b&gt;', $this->parse( '{{order.meta.gift_message}}' ) );
		$this->assertSame( '{{order.meta._secret}}', $this->parse( '{{order.meta._secret}}' ) );
	}

	/**
	 * Customer tags.
	 */
	public function test_customer_tags() {
		$this->assertSame( 'buyer@example.com', $this->parse( '{{customer.email}}' ) );
		$this->assertSame( 'Springfield', $this->parse( '{{customer.billing.city}}' ) );
		$this->assertSame( 'Shelbyville', $this->parse( '{{customer.shipping.city}}' ) );
		$this->assertSame( '{{customer.billing.password}}', $this->parse( '{{customer.billing.password}}' ) );
		$this->assertStringContainsString( '1 Main St', $this->parse( '{{customer.billing_address}}' ) );
		$this->assertStringContainsString( '<br', $this->parse( '{{customer.billing_address}}' ) );
	}

	/**
	 * Items tags; names are escaped inside the HTML table.
	 */
	public function test_items_tags() {
		$this->assertSame( '1', $this->parse( '{{items.count}}' ) );
		$this->assertSame( '3', $this->parse( '{{items.quantity}}' ) );
		$this->assertSame( 'Blue &lt;Mug&gt;', $this->parse( '{{items.list}}' ) );

		$table = $this->parse( '{{items.table}}' );
		$this->assertStringStartsWith( '<table class="pgfw-items"', $table );
		$this->assertStringContainsString( 'Blue &lt;Mug&gt;', $table );
		$this->assertStringNotContainsString( '<Mug>', $table );
		$this->assertStringContainsString( '30.00', $table );

		$slip = $this->parse( '{{items.table_no_prices}}' );
		$this->assertStringNotContainsString( '30.00', $slip );
		$this->assertStringContainsString( '>3<', $slip );
	}

	/**
	 * Totals and tax tags.
	 */
	public function test_totals_and_tax() {
		$this->assertStringContainsString( '30.00', $this->parse( '{{totals.total}}' ) );
		$this->assertStringContainsString( '30.00', $this->parse( '{{totals.subtotal}}' ) );
		$this->assertStringContainsString( '0.00', $this->parse( '{{tax.total}}' ) );
		$this->assertStringContainsString( '<table class="pgfw-totals"', $this->parse( '{{totals.table}}' ) );

		wc_create_refund( array( 'order_id' => $this->order->get_id(), 'amount' => 5 ) );
		$this->order = wc_get_order( $this->order->get_id() );
		$this->assertStringContainsString( '5.00', $this->parse( '{{totals.refunded}}' ) );
		$this->assertStringContainsString( '25.00', $this->parse( '{{totals.net}}' ) );
	}

	/**
	 * VAT number from common meta keys.
	 */
	public function test_vat() {
		$this->assertSame( '', $this->parse( '{{tax.vat}}' ) );
		$this->order->update_meta_data( '_billing_vat', 'DE123' );
		$this->order->save();
		$this->assertSame( 'DE123', $this->parse( '{{tax.vat}}' ) );
	}

	/**
	 * No order in context: known tags become empty, unknown keys stay.
	 */
	public function test_without_order() {
		$this->assertSame( '[]', pgfw_parse_smart_tags( '[{{order.number}}]', array() ) );
		$this->assertSame( '[]', pgfw_parse_smart_tags( '[{{customer.billing.city}}]', array() ) );
		$this->assertSame( '{{order.nope}}', pgfw_parse_smart_tags( '{{order.nope}}', array() ) );
		$this->assertSame( 'N/A', pgfw_parse_smart_tags( '{{order.number|default:N/A}}', array() ) );
	}
}
