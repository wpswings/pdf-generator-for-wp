<?php
/**
 * Base test case for WooCommerce order documents.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * WooCommerce test case: skips when WooCommerce is not loaded; order helper.
 */
abstract class PGFW_Woo_TestCase extends WP_UnitTestCase {

	/**
	 * Generated files to remove.
	 *
	 * @var string[]
	 */
	protected $files = array();

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not available.' );
		}
		update_option( 'wpg_enable_plugin', 'yes' );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		foreach ( $this->files as $file ) {
			if ( is_string( $file ) && file_exists( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		parent::tear_down();
	}

	/**
	 * Create an order with one product line.
	 *
	 * @param string $status Order status.
	 * @param array  $args   name, price, qty, email.
	 * @return WC_Order
	 */
	protected function create_order( $status = 'processing', array $args = array() ) {
		$args    = wp_parse_args(
			$args,
			array(
				'name'  => 'Test Mug',
				'price' => 12.5,
				'qty'   => 2,
				'email' => 'buyer@example.com',
				'sku'   => 'MUG-1',
			)
		);
		$product = new WC_Product_Simple();
		$product->set_name( $args['name'] );
		$product->set_regular_price( (string) $args['price'] );
		$product->set_sku( $args['sku'] . '-' . wp_generate_password( 4, false ) );
		$product->save();

		$order = wc_create_order();
		$order->add_product( $product, $args['qty'] );
		$order->set_billing_first_name( 'Jane' );
		$order->set_billing_last_name( 'Doe' );
		$order->set_billing_email( $args['email'] );
		$order->set_billing_address_1( '1 Main St' );
		$order->set_billing_city( 'Springfield' );
		$order->set_billing_country( 'US' );
		$order->set_shipping_first_name( 'Jane' );
		$order->set_shipping_last_name( 'Doe' );
		$order->set_shipping_address_1( '2 Side St' );
		$order->set_shipping_city( 'Shelbyville' );
		$order->set_shipping_country( 'US' );
		$order->set_payment_method_title( 'Cash on delivery' );
		$order->calculate_totals();
		$order->set_status( $status );
		$order->save();
		return $order;
	}

	/**
	 * Assert a file is a PDF.
	 *
	 * @param string $path File path.
	 */
	protected function assertIsPdfFile( $path ) {
		$this->assertIsString( $path );
		$this->assertFileExists( $path );
		$this->files[] = $path;
		$this->assertSame( '%PDF', substr( (string) file_get_contents( $path ), 0, 4 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
