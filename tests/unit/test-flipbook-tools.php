<?php
/**
 * Flipbook tools tests (WPS-8659): text search, lead gate, view tracking.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * PGFW_Flipbook_Tools.
 */
class Test_PGFW_Flipbook_Tools extends WP_UnitTestCase {

	/**
	 * Flipbook ID.
	 *
	 * @var int
	 */
	private $book;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		$this->book = self::factory()->post->create(
			array(
				'post_type'   => 'flipbook',
				'post_status' => 'publish',
				'post_title'  => 'Bee guide',
			)
		);
		update_post_meta( $this->book, '_fb_image_urls', wp_json_encode( array( 'https://example.com/1.png', 'https://example.com/2.png', 'https://example.com/3.png' ) ) );
		update_post_meta(
			$this->book,
			PGFW_Flipbook_Tools::TEXT_META,
			array( 'Honeybees live with one queen.', 'Water and shelter for bees.', 'Swarms happen in spring. A swarm needs space.' )
		);
		delete_option( PGFW_Lead_Settings::OPTION );
		PGFW_Lead_Gate::reset();
		if ( ! shortcode_exists( 'flipbook' ) ) {
			add_shortcode( 'flipbook', array( new Pdf_Generator_For_Wp_Public( 'pdf-generator-for-wp', '1.7.0' ), 'wps_pgfw_flipbook_shortcode_html' ) );
		}
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		PGFW_Lead_Gate::reset();
		parent::tear_down();
	}

	/**
	 * Search: case-insensitive, page numbers with the cover offset, snippet, count.
	 */
	public function test_search() {
		$results = PGFW_Flipbook_Tools::search( $this->book, 'SWARM' );
		$this->assertCount( 1, $results );
		$this->assertSame( 3, $results[0]['page'] );
		$this->assertSame( 2, $results[0]['count'] );
		$this->assertStringContainsString( 'Swarms happen', $results[0]['snippet'] );
		$this->assertSame( array( 1, 2 ), wp_list_pluck( PGFW_Flipbook_Tools::search( $this->book, 'bee' ), 'page' ) );
		$this->assertSame( array(), PGFW_Flipbook_Tools::search( $this->book, 'x' ), 'two characters at least' );
		$this->assertSame( array(), PGFW_Flipbook_Tools::search( $this->book, 'nothing here' ) );

		update_post_meta( $this->book, '_fb_show_cover', 1 );
		update_post_meta( $this->book, '_fb_cover_image', 'https://example.com/cover.png' );
		$this->assertSame( 4, PGFW_Flipbook_Tools::search( $this->book, 'swarm' )[0]['page'], 'front cover comes first' );
		$this->assertSame( 4, PGFW_Flipbook_Tools::page_count( $this->book ) );
	}

	/**
	 * Text comes from the flipbook's PDF and is cleared when there is none.
	 */
	public function test_build_text() {
		$engine = new PGFW_Engine_Dompdf();
		$engine->load_html( '<p>Alpha page about hives.</p><div style="page-break-after:always"></div><p>Beta page about honey.</p>' );
		$engine->render();
		$file = wp_upload_dir()['basedir'] . '/pgfw-flip-test.pdf';
		file_put_contents( $file, $engine->output() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$attachment = self::factory()->attachment->create_object(
			$file,
			0,
			array(
				'post_mime_type' => 'application/pdf',
				'post_type'      => 'attachment',
			)
		);
		update_post_meta( $this->book, '_fb_pdf_url', wp_get_attachment_url( $attachment ) );
		$this->assertSame( 2, PGFW_Flipbook_Tools::build_text( $this->book, true ) );
		$this->assertSame( 2, PGFW_Flipbook_Tools::search( $this->book, 'honey' )[0]['page'] );
		$this->assertTrue( PGFW_Flipbook_Tools::search_enabled( $this->book ) );

		update_post_meta( $this->book, '_fb_pdf_url', '' );
		$this->assertSame( 0, PGFW_Flipbook_Tools::build_text( $this->book ) );
		$this->assertFalse( PGFW_Flipbook_Tools::search_enabled( $this->book ), 'image-only flipbooks have no search' );
		unlink( $file );
	}

	/**
	 * Shortcode: search box and tracking attributes are added; images stay.
	 */
	public function test_shortcode_adds_search() {
		$html = do_shortcode( '[flipbook id="' . $this->book . '"]' );
		$this->assertStringContainsString( 'class="pgfw-fb-search', $html );
		$this->assertStringContainsString( 'data-pgfw-id="' . $this->book . '"', $html );
		$this->assertStringContainsString( '1.png', $html );
		$this->assertSame( 1, substr_count( $html, 'pgfw-fb-search wps' ) );
	}

	/**
	 * Lead gate: off by default for flipbooks; on hides the images until a lead is left.
	 */
	public function test_lead_gate() {
		PGFW_Lead_Settings::set( array( 'enabled' => true ) );
		$this->assertFalse( PGFW_Flipbook_Tools::gated( $this->book ), 'flipbooks are not gated by default' );

		PGFW_Lead_Settings::set(
			array(
				'enabled'       => true,
				'gate_flipbook' => true,
			)
		);
		$this->assertTrue( PGFW_Flipbook_Tools::gated( $this->book ) );
		$html = do_shortcode( '[flipbook id="' . $this->book . '"]' );
		$this->assertStringContainsString( 'pgfw-fb-gate', $html );
		$this->assertStringContainsString( 'name="pgfw_lead_flipbook" value="' . $this->book . '"', $html );
		$this->assertStringNotContainsString( '1.png', $html, 'page images are not sent before the lead' );

		$request = new WP_REST_Request( 'GET', '/pgfw/v1/flipbook/' . $this->book . '/search' );
		$request->set_param( 'q', 'queen' );
		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );

		define( 'PGFW_FLIPBOOK_NO_REDIRECT', true );
		$_POST = array(
			'pgfw_lead_flipbook' => (string) $this->book,
			'pgfw_lead_nonce'    => wp_create_nonce( PGFW_Lead_Gate::ACTION ),
			'email'              => 'reader@example.com',
			'consent'            => '1',
		);
		PGFW_Flipbook_Tools::handle_lead_form();
		$_POST = array();
		$this->assertFalse( PGFW_Flipbook_Tools::gated( $this->book ) );
		$lead = PGFW_Leads::latest( 1 )[0];
		$this->assertSame( 'flipbook', $lead['source'] );
		$this->assertSame( $this->book, (int) $lead['object_id'] );
		$this->assertStringContainsString( '1.png', do_shortcode( '[flipbook id="' . $this->book . '"]' ) );
		$this->assertSame( 200, rest_get_server()->dispatch( $request )->get_status() );
	}

	/**
	 * REST: search results, unknown or draft flipbooks.
	 */
	public function test_rest_search() {
		$request = new WP_REST_Request( 'GET', '/pgfw/v1/flipbook/' . $this->book . '/search' );
		$request->set_param( 'q', 'water' );
		$data = rest_get_server()->dispatch( $request )->get_data();
		$this->assertSame( 2, $data['results'][0]['page'] );

		wp_update_post(
			array(
				'ID'          => $this->book,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( 404, rest_get_server()->dispatch( $request )->get_status() );
		$missing = new WP_REST_Request( 'GET', '/pgfw/v1/flipbook/999999/search' );
		$missing->set_param( 'q', 'water' );
		$this->assertSame( 404, rest_get_server()->dispatch( $missing )->get_status() );
	}

	/**
	 * Tracking: views, unique visitors, daily counts, pages read (capped), filter off.
	 */
	public function test_tracking() {
		$track = function ( array $params ) {
			$request = new WP_REST_Request( 'POST', '/pgfw/v1/flipbook/' . $this->book . '/track' );
			$request->set_body_params( $params );
			return rest_get_server()->dispatch( $request );
		};
		$this->assertSame( 200, $track( array( 'event' => 'view', 'unique' => '1' ) )->get_status() );
		$track( array( 'event' => 'view', 'unique' => '0' ) );
		$track( array( 'event' => 'read', 'pages' => '2' ) );
		$track( array( 'event' => 'read', 'pages' => '99' ) );
		$track( array( 'event' => 'read', 'pages' => '0' ) );

		$stats = PGFW_Flipbook_Tools::stats( $this->book );
		$this->assertSame( 2, $stats['views'] );
		$this->assertSame( 1, $stats['unique'] );
		$this->assertSame( 2, $stats['reads'], 'zero pages ignored' );
		$this->assertSame( 5, $stats['pages'], '99 capped at the 3 pages' );
		$this->assertSame( 2, $stats['daily'][ gmdate( 'Y-m-d' ) ] );
		$this->assertSame( 2, PGFW_Flipbook_Tools::recent_views( $stats ) );

		$stats['daily'] = array( '2000-01-01' => 7 ) + $stats['daily'];
		$this->assertSame( 2, PGFW_Flipbook_Tools::recent_views( $stats ), 'old days are not recent' );

		add_filter( 'pgfw_flipbook_track', '__return_false' );
		$this->assertFalse( $track( array( 'event' => 'view' ) )->get_data()['tracked'] );
		remove_filter( 'pgfw_flipbook_track', '__return_false' );
		$this->assertSame( 2, PGFW_Flipbook_Tools::stats( $this->book )['views'] );
	}
}
