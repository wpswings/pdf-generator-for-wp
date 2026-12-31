<?php
/**
 * Secure viewer, dynamic watermark and signed links tests (WPS-8638).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Secure delivery.
 */
class Test_PGFW_Secure extends WP_UnitTestCase {

	/**
	 * Files to delete.
	 *
	 * @var string[]
	 */
	private $files = array();

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( PGFW_Secure_Settings::OPTION );
		PGFW_Signed_Links::$now = null;
		PGFW_Watermark::reset();
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		PGFW_Signed_Links::$now = null;
		PGFW_Watermark::reset();
		unset( $_GET['action'] );
		parent::tear_down();
	}

	/**
	 * A generated-file row with a small PDF.
	 *
	 * @param string $dir Folder (default: uploads/pgfw-secure-test).
	 * @return int Row ID.
	 */
	private function file_row( $dir = '' ) {
		$dir = $dir ? $dir : trailingslashit( wp_upload_dir()['basedir'] ) . 'pgfw-secure-test/';
		wp_mkdir_p( $dir );
		$path = $dir . 'doc-' . wp_generate_password( 6, false ) . '.pdf';
		file_put_contents( $path, "%PDF-1.4\n% test\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->files[] = $path;
		return PGFW_Generated_Files::add(
			array(
				'path'        => $path,
				'object_type' => 'test',
				'owner_id'    => get_current_user_id(),
			)
		);
	}

	/**
	 * Settings sanitizing.
	 */
	public function test_settings() {
		$set = PGFW_Secure_Settings::get();
		$this->assertSame( 60, $set['link_ttl'] );
		$this->assertTrue( $set['bind_user'] );
		$this->assertFalse( $set['watermark_enabled'] );

		$set = PGFW_Secure_Settings::sanitize(
			array(
				'link_ttl'          => 0,
				'watermark_opacity' => 5,
				'watermark_color'   => 'red',
				'watermark_angle'   => 200,
				'watermark_text'    => '  ',
			)
		);
		$this->assertSame( 1, $set['link_ttl'] );
		$this->assertSame( 1.0, $set['watermark_opacity'] );
		$this->assertSame( '#888888', $set['watermark_color'] );
		$this->assertSame( 90, $set['watermark_angle'] );
		$this->assertSame( '{user_email} · {ip} · {date}', $set['watermark_text'] );

		$form = PGFW_Secure_Settings::sanitize( array( '_form' => 1 ) );
		$this->assertFalse( $form['bind_user'] );
		$this->assertFalse( $form['viewer_no_print'] );
	}

	/**
	 * Tokens: round trip, tampering, expiry.
	 */
	public function test_token_round_trip_tamper_expiry() {
		PGFW_Signed_Links::$now = 1000000;
		$token                  = PGFW_Signed_Links::create_token(
			'post',
			42,
			array(
				'mode' => 'viewer',
				'ttl'  => 600,
				'user' => 0,
			)
		);
		$payload = PGFW_Signed_Links::verify( $token );
		$this->assertSame( 'post', $payload['type'] );
		$this->assertSame( 42, $payload['id'] );
		$this->assertSame( 'viewer', $payload['mode'] );
		$this->assertSame( 1000600, $payload['expires'] );

		list( $body, $sig ) = explode( '.', $token );
		$forged_body        = rtrim( strtr( base64_encode( wp_json_encode( array( 't' => 'p', 'i' => 43, 'm' => 'v', 'e' => 9999999999, 'u' => 0 ) ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertSame( 'pgfw_link_invalid', PGFW_Signed_Links::verify( $forged_body . '.' . $sig )->get_error_code(), 'changed payload' );
		$this->assertSame( 'pgfw_link_invalid', PGFW_Signed_Links::verify( $body . '.x' . $sig )->get_error_code(), 'changed signature' );
		$this->assertSame( 'pgfw_link_invalid', PGFW_Signed_Links::verify( 'garbage' )->get_error_code() );

		PGFW_Signed_Links::$now = 1000601;
		$expired                = PGFW_Signed_Links::verify( $token );
		$this->assertSame( 'pgfw_link_expired', $expired->get_error_code() );
		$this->assertSame( 410, $expired->get_error_data()['status'] );

		$this->assertStringContainsString( '?pgfw_secure=', PGFW_Signed_Links::url( 'file', 5 ) );
		$this->assertStringContainsString( '?pgfw_secure=', pgfw_signed_url( 'post', 5 ) );
	}

	/**
	 * Tokens bound to a user and to an IP address.
	 */
	public function test_user_and_ip_binding() {
		$alice = self::factory()->user->create();
		$bob   = self::factory()->user->create();

		wp_set_current_user( $alice );
		$token = PGFW_Signed_Links::create_token( 'post', 1 );
		$this->assertIsArray( PGFW_Signed_Links::verify( $token ), 'bound to the creator by default' );
		wp_set_current_user( $bob );
		$this->assertSame( 'pgfw_link_user', PGFW_Signed_Links::verify( $token )->get_error_code() );
		wp_set_current_user( 0 );
		$this->assertSame( 'pgfw_link_user', PGFW_Signed_Links::verify( $token )->get_error_code() );

		$anyone = PGFW_Signed_Links::create_token( 'post', 1, array( 'user' => 0 ) );
		$this->assertIsArray( PGFW_Signed_Links::verify( $anyone ) );

		$ip_bound = PGFW_Signed_Links::create_token(
			'post',
			1,
			array(
				'user' => 0,
				'ip'   => true,
			)
		);
		$this->assertTrue( PGFW_Signed_Links::verify( $ip_bound )['ip'] );
		$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
		$this->assertSame( 'pgfw_link_ip', PGFW_Signed_Links::verify( $ip_bound )->get_error_code() );
	}

	/**
	 * Watermark text placeholders and HTML injection.
	 */
	public function test_watermark_text_and_html() {
		$user = self::factory()->user->create(
			array(
				'user_email'   => 'reader@example.com',
				'display_name' => 'Rea Der',
			)
		);
		wp_set_current_user( $user );
		$text = PGFW_Watermark::text( '{user_email} | {user_name} | {ip} | {date} | {user_id}' );
		$this->assertSame( 'reader@example.com | Rea Der | 203.0.113.7 | ' . wp_date( get_option( 'date_format' ) ) . ' | ' . $user, $text );

		wp_set_current_user( 0 );
		$this->assertSame( 'Guest 203.0.113.7', PGFW_Watermark::text( '{user_email} {ip}' ) );

		$_SERVER['REMOTE_ADDR'] = 'not-an-ip';
		$this->assertSame( 'ip:', PGFW_Watermark::text( 'ip:{ip}' ) );

		$html = PGFW_Watermark::add_to_html( '<html><body class="x"><p>Hi</p></body></html>', 'a <b>', PGFW_Secure_Settings::get() );
		$this->assertSame( 3, substr_count( $html, 'class="pgfw-watermark"' ) );
		$this->assertStringContainsString( '<body class="x"><div class="pgfw-watermark"', $html );
		$this->assertStringContainsString( 'a &lt;b&gt;', $html );
		$this->assertStringContainsString( 'transform:rotate(-35deg)', $html );
		$this->assertStringContainsString( "font-family:'DejaVu Sans'", $html, 'no double quotes inside the style attribute' );
		$this->assertStringContainsString( 'a &#183; b', PGFW_Watermark::add_to_html( '<body>', 'a · b', PGFW_Secure_Settings::get() ) );
		$this->assertSame( $html, PGFW_Watermark::add_to_html( $html, 'again', PGFW_Secure_Settings::get() ), 'added once' );
		$this->assertStringStartsWith( '<div class="pgfw-watermark"', PGFW_Watermark::add_to_html( '<p>no body</p>', 'x', PGFW_Secure_Settings::get() ) );
	}

	/**
	 * Engine HTML filter: watermark only inside a context and when enabled.
	 */
	public function test_engine_filter_context() {
		$seen    = '';
		$capture = function ( $html ) use ( &$seen ) {
			$seen = $html;
			return $html;
		};
		add_filter( 'pgfw_engine_html', $capture, 99 );
		$render = function () {
			$engine = pgfw_get_engine( array(), 'dompdf' );
			$engine->load_html( '<html><body><p>Doc</p></body></html>' );
		};

		PGFW_Secure_Settings::set( array( 'watermark_enabled' => true ) );
		$render();
		$this->assertStringNotContainsString( 'pgfw-watermark', $seen, 'no context' );

		PGFW_Watermark::begin( 'signed_link' );
		$render();
		$this->assertStringContainsString( 'pgfw-watermark', $seen );
		PGFW_Watermark::end();

		PGFW_Secure_Settings::set( array( 'watermark_enabled' => false ) );
		PGFW_Watermark::begin( 'signed_link' );
		$render();
		$this->assertStringNotContainsString( 'pgfw-watermark', $seen, 'disabled' );
		PGFW_Watermark::end();

		// The "Download PDF" button request starts a context when enabled.
		PGFW_Secure_Settings::set( array( 'watermark_enabled' => true ) );
		$_GET['action'] = 'genpdf';
		PGFW_Watermark::maybe_begin_for_download_button();
		$this->assertSame( 'download_button', PGFW_Watermark::context() );
		PGFW_Watermark::reset();
		PGFW_Secure_Settings::set(
			array(
				'watermark_enabled'         => true,
				'watermark_download_button' => false,
			)
		);
		PGFW_Watermark::maybe_begin_for_download_button();
		$this->assertSame( '', PGFW_Watermark::context() );

		// Engines with a native watermark get the text instead of extra HTML.
		$native = new class() {
			/**
			 * Received text.
			 *
			 * @var string
			 */
			public $text = '';

			/**
			 * Native watermark.
			 *
			 * @param string $text  Text.
			 * @param array  $style Style.
			 */
			public function set_watermark_text( $text, array $style = array() ) {
				$this->text = $text;
			}
		};
		PGFW_Watermark::begin( 'signed_link' );
		$out = PGFW_Watermark::filter_html( '<body>x</body>', $native );
		PGFW_Watermark::end();
		$this->assertSame( '<body>x</body>', $out );
		$this->assertStringContainsString( '203.0.113.7', $native->text );

		remove_filter( 'pgfw_engine_html', $capture, 99 );
	}

	/**
	 * Files: served only from uploads; delivery streams the file.
	 */
	public function test_file_delivery() {
		$id   = $this->file_row();
		$path = PGFW_Signed_Links::file_path( $id );
		$this->assertFileExists( $path );

		$outside = $this->file_row( get_temp_dir() . 'pgfw-outside/' );
		$this->assertSame( '', PGFW_Signed_Links::file_path( $outside ), 'outside uploads' );
		$this->assertSame( '', PGFW_Signed_Links::file_path( 999999 ) );

		ob_start();
		$result = PGFW_Secure_Viewer::deliver(
			array(
				'type' => 'file',
				'id'   => $id,
				'mode' => 'download',
			)
		);
		$out = (string) ob_get_clean();
		$this->assertTrue( $result );
		$this->assertStringStartsWith( '%PDF', $out );

		$missing = PGFW_Secure_Viewer::deliver(
			array(
				'type' => 'file',
				'id'   => $outside,
				'mode' => 'raw',
			)
		);
		$this->assertSame( 404, $missing->get_error_data()['status'] );

		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->assertFalse( PGFW_Signed_Links::post_available( $draft ) );
		$this->assertTrue( PGFW_Signed_Links::post_available( self::factory()->post->create() ) );
	}

	/**
	 * Viewer page: no download/print, short data link, watermark overlay for files.
	 */
	public function test_viewer_page() {
		$user = self::factory()->user->create( array( 'user_email' => 'viewer@example.com' ) );
		wp_set_current_user( $user );
		PGFW_Secure_Settings::set( array( 'watermark_enabled' => true ) );
		$id      = $this->file_row();
		$payload = PGFW_Signed_Links::verify( PGFW_Signed_Links::create_token( 'file', $id, array( 'mode' => 'viewer' ) ) );

		$data = PGFW_Secure_Viewer::viewer_data( $payload );
		$raw  = PGFW_Signed_Links::verify( wp_parse_url( $data['raw_url'], PHP_URL_QUERY ) ? urldecode( explode( 'pgfw_secure=', $data['raw_url'] )[1] ) : '' );
		$this->assertSame( 'raw', $raw['mode'] );
		$this->assertSame( $user, $raw['user'] );
		$this->assertTrue( $raw['ip'] );
		$this->assertLessThanOrEqual( time() + PGFW_Secure_Viewer::RAW_TTL, $raw['expires'] );
		$this->assertSame( '', $data['download'] );
		$this->assertStringContainsString( 'viewer@example.com', $data['watermark'] );

		$html = PGFW_Secure_Viewer::viewer_html( $payload );
		$this->assertStringContainsString( 'pdfjs/pdf.min.js', $html );
		$this->assertStringContainsString( '@media print { body { display: none !important; } }', $html );
		$this->assertStringNotContainsString( 'class="pgfw-download"', $html );
		$this->assertStringContainsString( 'viewer@example.com', $html );

		// Download allowed, printing allowed, posts: watermark is in the PDF, not drawn over it.
		PGFW_Secure_Settings::set(
			array(
				'_form'              => 1,
				'watermark_enabled'  => 1,
				'watermark_secure'   => 1,
				'viewer_no_download' => 0,
			)
		);
		$post = self::factory()->post->create( array( 'post_title' => 'Handbook' ) );
		$html = PGFW_Secure_Viewer::viewer_html( PGFW_Signed_Links::verify( PGFW_Signed_Links::create_token( 'post', $post, array( 'mode' => 'viewer' ) ) ) );
		$this->assertStringContainsString( 'class="pgfw-download"', $html );
		$this->assertStringNotContainsString( '@media print', $html );
		$this->assertStringContainsString( '<title>Handbook</title>', $html );
		$this->assertStringContainsString( '"watermark":""', $html );
	}

	/**
	 * Shortcode: viewer iframe, links, file sharing permission.
	 */
	public function test_shortcode() {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $admin );
		$file = $this->file_row();

		$page = self::factory()->post->create( array( 'post_author' => $admin ) );
		$this->go_to( get_permalink( $page ) );
		setup_postdata( get_post( $page ) );

		$frame = do_shortcode( '[pgfw_secure_pdf]' );
		$this->assertStringContainsString( '<iframe class="pgfw-secure-viewer-frame', $frame );
		$this->assertStringContainsString( 'pgfw_secure=', $frame );
		$token = urldecode( explode( 'pgfw_secure=', html_entity_decode( $frame ) )[1] );
		$token = strtok( $token, '"' );
		$data  = PGFW_Signed_Links::verify( $token );
		$this->assertSame( 'post', $data['type'] );
		$this->assertSame( $page, $data['id'] );

		$link = do_shortcode( '[pgfw_secure_pdf mode="download" label="Get" expires="5"]' );
		$this->assertStringContainsString( '>Get</a>', $link );
		$this->assertStringContainsString( 'pgfw_secure=', do_shortcode( '[pgfw_secure_pdf file="' . $file . '"]' ), 'admin content can share files' );

		$their = self::factory()->post->create( array( 'post_author' => $author ) );
		$this->go_to( get_permalink( $their ) );
		setup_postdata( get_post( $their ) );
		$this->assertSame( '', do_shortcode( '[pgfw_secure_pdf file="' . $file . '"]' ), 'author cannot share another user\'s file' );
		wp_reset_postdata();
	}

	/**
	 * Admin tab, view and link generator.
	 */
	public function test_admin() {
		$tabs = apply_filters( 'wps_pgfw_plugin_standard_admin_settings_tabs', array() );
		$this->assertArrayHasKey( PGFW_Secure_Admin::TAB, $tabs );
		$view = apply_filters( 'wps_pgfw_setting_page_loading_filter_hook', 'x', 'admin/partials/' . PGFW_Secure_Admin::TAB . '.php' );
		$this->assertFileExists( $view );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertArrayHasKey( 'error', PGFW_Secure_Admin::make_link( 'post', 999999, 'viewer', 10, true ) );
		$post = self::factory()->post->create();
		$link = PGFW_Secure_Admin::make_link( 'post', $post, 'download', 10, true );
		$this->assertSame( 0, PGFW_Signed_Links::verify( urldecode( explode( 'pgfw_secure=', $link['url'] )[1] ) )['user'] );
		$mine = PGFW_Secure_Admin::make_link( 'post', $post, 'viewer', 10, false );
		$this->assertSame( get_current_user_id(), PGFW_Signed_Links::verify( urldecode( explode( 'pgfw_secure=', $mine['url'] )[1] ) )['user'] );

		set_transient( 'pgfw_secure_link_' . get_current_user_id(), $link, 60 );
		$_GET['link'] = '1';
		ob_start();
		include $view;
		$html = (string) ob_get_clean();
		unset( $_GET['link'] );
		$this->assertStringContainsString( 'name="pgfw_secure[watermark_text]"', $html );
		$this->assertStringContainsString( 'pgfw-secure-link-result', $html );
		$this->assertFalse( get_transient( 'pgfw_secure_link_' . get_current_user_id() ), 'shown once' );
	}

	/**
	 * Stored PDFs are delivered with the watermark inside the file (#228).
	 */
	public function test_stored_pdf_is_stamped() {
		require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'includes/foundation/secure/class-pgfw-pdf-stamp.php';
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'viewer@example.com' ) ) );
		PGFW_Secure_Settings::set(
			array(
				'watermark_enabled' => true,
				'watermark_text'    => '{user_email} (é)',
			)
		);
		$engine = pgfw_get_engine();
		$engine->load_html( '<h1>One</h1><div style="page-break-after:always"></div><p>Two (a) [b]</p>' );
		$engine->render();
		$pdf  = $engine->output();
		$path = trailingslashit( wp_upload_dir()['basedir'] ) . 'pgfw-stamp-test.pdf';
		file_put_contents( $path, $pdf ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$id = PGFW_Generated_Files::add( array( 'path' => $path ) );

		ob_start();
		$result = PGFW_Secure_Viewer::deliver(
			array(
				'type' => 'file',
				'id'   => $id,
				'mode' => 'download',
			)
		);
		$out = ob_get_clean();
		$this->assertTrue( $result );
		$this->assertSame( $pdf, file_get_contents( $path ), 'stored file unchanged' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringStartsWith( rtrim( $pdf, "\r\n" ), $out );
		$this->assertSame( 3, substr_count( $out, 'viewer@example.com' ), 'one form, three lines' );
		$this->assertSame( 2, substr_count( $out, '/PGFWmark Do' ), 'on both pages' );
		if ( getenv( 'PGFW_TESTS_KEEP_PDF' ) ) {
			file_put_contents( getenv( 'PGFW_TESTS_KEEP_PDF' ), $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		// Stamping twice works on the updated file; the viewer needs no overlay any more.
		$twice = PGFW_Pdf_Stamp::apply( $out, 'second', PGFW_Secure_Settings::get() );
		$this->assertSame( 3, substr_count( $twice, '(second) Tj' ) );
		$data = PGFW_Secure_Viewer::viewer_data(
			array(
				'type'    => 'file',
				'id'      => $id,
				'mode'    => 'viewer',
				'expires' => time() + 600,
				'user'    => 0,
			)
		);
		$this->assertSame( '', $data['watermark'] );

		// Encrypted and broken files are left alone.
		$engine = pgfw_get_engine();
		$engine->load_html( '<p>x</p>' );
		$engine->render();
		$engine->set_password( 'pw', 'pw' );
		$this->assertNull( PGFW_Pdf_Stamp::apply( $engine->output(), 'x', array() ) );
		$this->assertNull( PGFW_Pdf_Stamp::apply( '%PDF-1.4 dummy', 'x', array() ) );
		PGFW_Generated_Files::delete( $id );
	}

	/**
	 * The viewer's data link is refused when it is opened directly (#227).
	 */
	public function test_raw_link_only_for_the_viewer() {
		$keep = $_SERVER;
		unset( $_SERVER['HTTP_X_PGFW_VIEWER'], $_SERVER['HTTP_SEC_FETCH_DEST'] );
		$this->assertFalse( PGFW_Secure_Viewer::is_viewer_request(), 'opened in a tab (old browser)' );
		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'document';
		$this->assertFalse( PGFW_Secure_Viewer::is_viewer_request(), 'opened in a tab' );
		$_SERVER['HTTP_X_PGFW_VIEWER'] = '1';
		$this->assertFalse( PGFW_Secure_Viewer::is_viewer_request() );
		$_SERVER['HTTP_SEC_FETCH_DEST'] = 'empty';
		$this->assertTrue( PGFW_Secure_Viewer::is_viewer_request(), 'fetch from the viewer' );
		unset( $_SERVER['HTTP_SEC_FETCH_DEST'] );
		$this->assertTrue( PGFW_Secure_Viewer::is_viewer_request() );

		// The endpoint itself refuses the link.
		unset( $_SERVER['HTTP_X_PGFW_VIEWER'] );
		$url = PGFW_Signed_Links::url( 'post', self::factory()->post->create(), array( 'mode' => 'raw' ) );
		$_GET[ PGFW_Signed_Links::QUERY_VAR ] = urldecode( explode( PGFW_Signed_Links::QUERY_VAR . '=', $url )[1] );
		try {
			PGFW_Secure_Viewer::maybe_handle();
			$this->fail( 'The raw link was served.' );
		} catch ( WPDieException $e ) {
			$this->assertStringContainsString( 'only be opened in the viewer', $e->getMessage() );
		} finally {
			unset( $_GET[ PGFW_Signed_Links::QUERY_VAR ] );
			$_SERVER = $keep;
		}
	}
}
