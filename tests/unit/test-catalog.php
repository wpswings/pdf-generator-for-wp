<?php
/**
 * Product catalog PDF tests (WPS-8637).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Product catalog.
 */
class Test_PGFW_Catalog extends PGFW_Woo_TestCase {

	/**
	 * Category IDs.
	 *
	 * @var int[]
	 */
	private $cats = array();

	/**
	 * Products by key.
	 *
	 * @var WC_Product[]
	 */
	private $products = array();

	/**
	 * Set up: two categories, four products.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( PGFW_Catalog_Settings::OPTION );
		PGFW_Catalog::reset();

		$this->cats = array(
			'mugs'   => (int) wp_insert_term( 'Mugs', 'product_cat' )['term_id'],
			'shirts' => (int) wp_insert_term( 'Shirts', 'product_cat' )['term_id'],
		);
		$this->products = array(
			'mug'    => $this->product( 'Blue Mug', 'MUG-B', 12, 'mugs' ),
			'mug2'   => $this->product( 'Red Mug', 'MUG-A', 9, 'mugs' ),
			'shirt'  => $this->product( 'Plain Shirt', 'SHI-1', 25, 'shirts' ),
			'sold'   => $this->product( 'Old Shirt', 'SHI-0', 15, 'shirts', 'outofstock' ),
			'hidden' => $this->product( 'Secret Mug', 'MUG-X', 99, 'mugs', 'instock', 'hidden' ),
		);
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		PGFW_Catalog::reset();
		parent::tear_down();
	}

	/**
	 * Product helper.
	 *
	 * @param string $name       Name.
	 * @param string $sku        SKU.
	 * @param float  $price      Price.
	 * @param string $cat        Category key.
	 * @param string $stock      Stock status.
	 * @param string $visibility Catalog visibility.
	 * @return WC_Product_Simple
	 */
	private function product( $name, $sku, $price, $cat, $stock = 'instock', $visibility = 'visible' ) {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_sku( $sku . '-' . wp_generate_password( 4, false ) );
		$product->set_regular_price( (string) $price );
		$product->set_short_description( 'About ' . $name );
		$product->set_category_ids( array( $this->cats[ $cat ] ) );
		$product->set_stock_status( $stock );
		$product->set_catalog_visibility( $visibility );
		$product->save();
		return $product;
	}

	/**
	 * Settings helper.
	 *
	 * @param array $args Overrides.
	 * @return array
	 */
	private function settings( array $args = array() ) {
		return PGFW_Catalog_Settings::sanitize( $args );
	}

	/**
	 * IDs of product keys.
	 *
	 * @param string[] $keys Keys.
	 * @return int[]
	 */
	private function ids( array $keys ) {
		$ids = array();
		foreach ( $keys as $key ) {
			$ids[] = $this->products[ $key ]->get_id();
		}
		return $ids;
	}

	/**
	 * Sanitizing: defaults, bad values, form checkboxes.
	 */
	public function test_settings_sanitize() {
		$defaults = PGFW_Catalog_Settings::get();
		$this->assertSame( 'shop', $defaults['source'] );
		$this->assertTrue( $defaults['show_price'] );
		$this->assertFalse( $defaults['public_link'] );

		$set = $this->settings(
			array(
				'source'     => 'nope',
				'layout'     => 'list',
				'columns'    => 9,
				'categories' => '3, 3,abc,5',
				'filename'   => 'My Catalog.pdf',
				'paper'      => '<b>',
			)
		);
		$this->assertSame( 'shop', $set['source'] );
		$this->assertSame( 'list', $set['layout'] );
		$this->assertSame( 4, $set['columns'] );
		$this->assertSame( array( 3, 5 ), $set['categories'] );
		$this->assertSame( 'My-Catalog', $set['filename'] );
		$this->assertSame( 'A4', $set['paper'] );

		// From the settings form, an unchecked box is off.
		$form = $this->settings(
			array(
				'_form'      => 1,
				'show_price' => '1',
			)
		);
		$this->assertTrue( $form['show_price'] );
		$this->assertFalse( $form['show_sku'] );
		$this->assertFalse( $form['cover'] );
	}

	/**
	 * Product sources, stock filter and sort orders.
	 */
	public function test_product_sources() {
		$shop = PGFW_Catalog::get_product_ids( $this->settings( array( 'orderby' => 'title' ) ) );
		$this->assertSame( $this->ids( array( 'mug', 'sold', 'shirt', 'mug2' ) ), $shop, 'shop: visible products by name, hidden excluded' );

		$in_stock = PGFW_Catalog::get_product_ids(
			$this->settings(
				array(
					'orderby'              => 'title',
					'include_out_of_stock' => false,
				)
			)
		);
		$this->assertNotContains( $this->products['sold']->get_id(), $in_stock );

		$cat = PGFW_Catalog::get_product_ids(
			$this->settings(
				array(
					'source'     => 'category',
					'categories' => array( $this->cats['mugs'] ),
					'orderby'    => 'price',
				)
			)
		);
		$this->assertSame( $this->ids( array( 'mug2', 'mug', 'hidden' ) ), $cat, 'category: all its products by price' );

		$picked = PGFW_Catalog::get_product_ids(
			$this->settings(
				array(
					'source'   => 'selected',
					'products' => $this->ids( array( 'shirt', 'mug' ) ),
				)
			)
		);
		$this->assertSame( $this->ids( array( 'shirt', 'mug' ) ), $picked, 'selected: picked order kept' );

		$sku = PGFW_Catalog::get_product_ids(
			$this->settings(
				array(
					'source'   => 'category',
					'categories' => array( $this->cats['mugs'] ),
					'orderby'  => 'sku',
				)
			)
		);
		$this->assertSame( $this->ids( array( 'mug2', 'mug', 'hidden' ) ), $sku, 'SKU order: MUG-A, MUG-B, MUG-X' );

		$this->assertSame( array(), PGFW_Catalog::get_product_ids( $this->settings( array( 'source' => 'category' ) ) ) );
		$this->assertSame( array(), PGFW_Catalog::get_product_ids( $this->settings( array( 'source' => 'selected' ) ) ) );
	}

	/**
	 * HTML: cover, TOC sections, field toggles and layouts.
	 */
	public function test_html_toggles_and_layouts() {
		$html = PGFW_Catalog::get_html(
			$this->settings(
				array(
					'cover_title'    => 'Spring Catalog',
					'cover_subtitle' => 'All new',
					'orderby'        => 'title',
				)
			)
		);
		$this->assertStringContainsString( 'class="pgfw-cover"', $html );
		$this->assertStringContainsString( 'Spring Catalog', $html );
		$this->assertStringContainsString( 'All new', $html );
		$this->assertStringContainsString( 'class="pgfw-toc"', $html );
		$this->assertStringContainsString( 'href="#pgfw-cat-' . $this->cats['mugs'] . '"', $html );
		$this->assertStringContainsString( 'id="pgfw-cat-' . $this->cats['shirts'] . '"', $html );
		$this->assertStringContainsString( $this->products['mug']->get_sku(), $html );
		$this->assertStringContainsString( 'About Blue Mug', $html );
		$this->assertStringContainsString( 'Out of stock', $html );
		$this->assertStringContainsString( 'class="pgfw-grid"', $html );
		$this->assertStringContainsString( 'woocommerce-Price-amount', $html );
		$this->assertStringNotContainsString( 'Secret Mug', $html );
		// Sections: Mugs before Shirts (alphabetical when not chosen).
		$this->assertLessThan( strpos( $html, 'id="pgfw-cat-' . $this->cats['shirts'] . '"' ), strpos( $html, 'id="pgfw-cat-' . $this->cats['mugs'] . '"' ) );

		$bare = PGFW_Catalog::get_html(
			$this->settings(
				array(
					'_form'  => 1,
					'layout' => 'list',
				)
			)
		);
		$this->assertStringContainsString( 'class="pgfw-list"', $bare );
		$this->assertStringNotContainsString( 'class="pgfw-cover"', $bare );
		$this->assertStringNotContainsString( 'class="pgfw-toc"', $bare );
		$this->assertStringNotContainsString( $this->products['mug']->get_sku(), $bare );
		$this->assertStringNotContainsString( 'woocommerce-Price-amount', $bare );
		$this->assertStringNotContainsString( 'About Blue Mug', $bare );
		$this->assertStringNotContainsString( 'class="pgfw-stock', $bare );
		$this->assertStringContainsString( 'Blue Mug', $bare );

		// Category source: sections follow the chosen category order.
		$ordered = PGFW_Catalog::get_html(
			$this->settings(
				array(
					'source'     => 'category',
					'categories' => array( $this->cats['shirts'], $this->cats['mugs'] ),
				)
			)
		);
		$this->assertLessThan( strpos( $ordered, 'id="pgfw-cat-' . $this->cats['mugs'] . '"' ), strpos( $ordered, 'id="pgfw-cat-' . $this->cats['shirts'] . '"' ) );
	}

	/**
	 * Sale price without screen-reader text; product image and placeholder as data URIs.
	 */
	public function test_sale_price_and_images() {
		$this->products['mug2']->set_sale_price( '7' );
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/a2-small.jpg', $this->products['mug2']->get_id() );
		$this->products['mug2']->set_image_id( $image );
		$this->products['mug2']->save();

		$settings = $this->settings();
		$item     = PGFW_Catalog::product_data( wc_get_product( $this->products['mug2']->get_id() ), $settings );
		$this->assertStringContainsString( '<del', $item['price'] );
		$this->assertStringNotContainsString( 'screen-reader-text', $item['price'] );
		$this->assertStringNotContainsString( 'Original price', $item['price'] );
		$this->assertStringStartsWith( 'data:image/jpeg;base64,', $item['image'] );

		// No image and no placeholder: no image block.
		update_option( 'woocommerce_placeholder_image', 0 );
		$plain = PGFW_Catalog::product_data( $this->products['mug'], $settings );
		$this->assertSame( '', $plain['image'] );
		update_option( 'woocommerce_placeholder_image', $image );
		$this->assertStringStartsWith( 'data:image/jpeg;base64,', PGFW_Catalog::product_data( $this->products['mug'], $settings )['image'] );

		$off = PGFW_Catalog::product_data( $this->products['mug2'], $this->settings( array( 'show_image' => false ) ) );
		$this->assertSame( '', $off['image'] );

		$path = PGFW_Catalog::generate();
		$this->assertFileExists( $path );
		update_option( 'woocommerce_placeholder_image', 0 );
	}

	/**
	 * Generate: PDF saved and recorded; cache reused until a product changes.
	 */
	public function test_generate_and_cache() {
		$renders = 0;
		$count   = function ( $html ) use ( &$renders ) {
			++$renders;
			return $html;
		};
		add_filter( 'pgfw_catalog_html', $count );

		$path = PGFW_Catalog::generate();
		$this->assertIsString( $path );
		$this->assertFileExists( $path );
		$this->assertSame( '%PDF', substr( (string) file_get_contents( $path ), 0, 4 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringContainsString( '/pgfw-catalogs/product-catalog-', $path );
		$this->assertFileExists( dirname( $path ) . '/.htaccess' );

		$state = PGFW_Catalog::get_state();
		$this->assertSame( 'done', $state['status'] );
		$this->assertSame( 4, $state['count'] );
		$row = PGFW_Generated_Files::get( $state['file_id'] );
		$this->assertSame( 'catalog', $row['object_type'] );
		$this->assertSame( $path, PGFW_Catalog::get_cached_file() );

		// Cached.
		$this->assertSame( $path, PGFW_Catalog::generate() );
		$this->assertSame( 'cached', PGFW_Catalog::queue() );
		$this->assertSame( 1, $renders );

		// A product change makes it stale; a rebuild replaces the old file.
		$this->products['mug']->set_regular_price( '13' );
		$this->products['mug']->save();
		$this->assertSame( '', PGFW_Catalog::get_cached_file() );
		$this->assertSame( $path, PGFW_Catalog::get_latest_file(), 'stale file still served' );

		$new = PGFW_Catalog::generate();
		$this->assertSame( 2, $renders );
		$this->assertNotSame( $path, $new );
		$this->assertFileDoesNotExist( $path );
		$this->assertNull( PGFW_Generated_Files::get( $state['file_id'] ) );

		// Stock change from an order also invalidates.
		wc_update_product_stock_status( $this->products['shirt']->get_id(), 'outofstock' );
		$this->assertSame( '', PGFW_Catalog::get_cached_file() );

		// Force rebuild.
		PGFW_Catalog::generate();
		PGFW_Catalog::generate( true );
		$this->assertSame( 4, $renders );

		remove_filter( 'pgfw_catalog_html', $count );
	}

	/**
	 * Queue: the job is queued, then the handler builds the file.
	 */
	public function test_queue_and_job() {
		if ( ! PGFW_Job::is_available() ) {
			$this->assertSame( 'done', PGFW_Catalog::queue() );
			return;
		}
		$this->assertTrue( PGFW_Job::has_handler( PGFW_Catalog::JOB ) );
		$this->assertSame( 'queued', PGFW_Catalog::queue( true ) );
		$this->assertSame( 'queued', PGFW_Catalog::get_state()['status'] );
		$this->assertSame( '', PGFW_Catalog::get_latest_file() );
		$this->assertSame( 'queued', PGFW_Catalog::queue( true ), 'no duplicate job' );

		PGFW_Job::run( PGFW_Catalog::JOB, array( 'force' => true ) );
		$this->assertSame( 'done', PGFW_Catalog::get_state()['status'] );
		$this->assertFileExists( PGFW_Catalog::get_latest_file() );
		PGFW_Job::cancel_all( PGFW_Catalog::JOB );
	}

	/**
	 * No products: error recorded.
	 */
	public function test_empty_catalog_fails() {
		PGFW_Catalog_Settings::set( array( 'source' => 'selected' ) );
		$result = PGFW_Catalog::generate();
		$this->assertWPError( $result );
		$this->assertSame( 'pgfw_catalog_empty', $result->get_error_code() );
		$state = PGFW_Catalog::get_state();
		$this->assertSame( 'failed', $state['status'] );
		$this->assertNotEmpty( $state['error'] );
	}

	/**
	 * Public link: shortcode and download permission.
	 */
	public function test_public_link_and_shortcode() {
		wp_set_current_user( 0 );
		$this->assertFalse( PGFW_Catalog_Admin::can_download() );
		$this->assertSame( '', do_shortcode( '[pgfw_catalog_link]' ) );

		PGFW_Catalog_Settings::set( array( 'public_link' => true ) );
		$this->assertTrue( PGFW_Catalog_Admin::can_download() );
		$this->assertSame( '', do_shortcode( '[pgfw_catalog_link]' ), 'hidden until generated' );

		PGFW_Catalog::generate();
		$link = do_shortcode( '[pgfw_catalog_link label="Get it" class="btn"]' );
		$this->assertStringContainsString( 'action=pgfw_catalog_download', $link );
		$this->assertStringContainsString( '>Get it</a>', $link );
		$this->assertStringContainsString( 'pgfw-catalog-link btn', $link );
	}

	/**
	 * Admin tab registered and mapped to the view; view renders.
	 */
	public function test_admin_tab_and_view() {
		$tabs = apply_filters( 'wps_pgfw_plugin_standard_admin_settings_tabs', array() );
		$this->assertArrayHasKey( PGFW_Catalog_Admin::TAB, $tabs );
		$view = apply_filters( 'wps_pgfw_setting_page_loading_filter_hook', 'x', 'admin/partials/' . PGFW_Catalog_Admin::TAB . '.php' );
		$this->assertFileExists( $view );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		PGFW_Catalog::generate();
		ob_start();
		include $view;
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'name="pgfw_catalog[source]"', $html );
		$this->assertStringContainsString( 'pgfw_catalog_generate', $html );
		$this->assertStringContainsString( 'class="pgfw-catalog-download"', $html );
		$this->assertStringContainsString( 'Mugs', $html );
	}
}
