<?php
/**
 * REST API v2 tests (WPS-8642).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Server that records headers instead of sending them.
 */
class PGFW_Test_REST_Server extends WP_REST_Server {

	/**
	 * Sent headers.
	 *
	 * @var array
	 */
	public $sent = array();

	/**
	 * Record a header.
	 *
	 * @param string $key   Header.
	 * @param string $value Value.
	 */
	public function send_header( $key, $value ) {
		$this->sent[ $key ] = $value;
	}
}

/**
 * REST API v2.
 */
class Test_PGFW_REST_V2 extends WP_UnitTestCase {

	/**
	 * Users.
	 *
	 * @var int[]
	 */
	private static $users = array();

	/**
	 * Create users.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$users = array(
			'admin'      => $factory->user->create( array( 'role' => 'administrator' ) ),
			'author'     => $factory->user->create( array( 'role' => 'author' ) ),
			'author2'    => $factory->user->create( array( 'role' => 'author' ) ),
			'subscriber' => $factory->user->create( array( 'role' => 'subscriber' ) ),
		);
	}

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new PGFW_Test_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
		PGFW_Generated_Files::install();
		if ( is_multisite() ) {
			grant_super_admin( self::$users['admin'] );
		}
	}

	/**
	 * Tear down: remove stored files.
	 */
	public function tear_down() {
		$dir = wp_upload_dir()['basedir'] . '/' . PGFW_Pdf_Service::DIR;
		foreach ( (array) glob( $dir . '/*.pdf' ) as $file ) {
			wp_delete_file( $file );
		}
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	/**
	 * Run a request.
	 *
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $params Params.
	 * @return WP_REST_Response
	 */
	private function call( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/pgfw/v2' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Routes exist; anonymous and subscriber are refused.
	 */
	public function test_routes_and_auth() {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/pgfw/v2/generate', $routes );
		$this->assertArrayHasKey( '/pgfw/v2/documents', $routes );
		$this->assertArrayHasKey( '/pgfw/v2/documents/(?P<id>\d+)/download', $routes );

		$this->assertSame( 401, $this->call( 'GET', '/documents' )->get_status() );
		wp_set_current_user( self::$users['subscriber'] );
		$this->assertSame( 403, $this->call( 'POST', '/generate', array( 'post_id' => 1 ) )->get_status() );
	}

	/**
	 * Generate from a post: stored, listed, downloadable, deletable.
	 */
	public function test_generate_post_lifecycle() {
		wp_set_current_user( self::$users['author'] );
		$post     = self::factory()->post->create(
			array(
				'post_title'   => 'API Report',
				'post_content' => '<p>Hello from the API</p>',
			)
		);
		$response = $this->call(
			'POST',
			'/generate',
			array(
				'post_id' => $post,
				'expires' => 30,
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$doc = $response->get_data();
		$this->assertSame( 'post', $doc['source'] );
		$this->assertSame( $post, $doc['source_id'] );
		$this->assertSame( 'api-report.pdf', $doc['filename'] );
		$this->assertGreaterThan( 500, $doc['size'] );
		$this->assertNotNull( $doc['expires_at'] );
		$this->assertTrue( $doc['exists'] );
		$this->assertStringEndsWith( '/pgfw/v2/documents/' . $doc['id'] . '/download', $doc['download_url'] );
		$row = PGFW_Generated_Files::get( $doc['id'] );
		$this->assertStringStartsWith( '%PDF', (string) file_get_contents( $row['path'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringContainsString( '/pgfw-api/', $row['path'] );

		// List and filter.
		$list = $this->call( 'GET', '/documents', array( 'post_id' => $post ) );
		$this->assertSame( array( $doc['id'] ), wp_list_pluck( $list->get_data(), 'id' ) );
		$this->assertSame( '1', $list->get_headers()['X-WP-Total'] );

		// Download serves the PDF.
		$request  = new WP_REST_Request( 'GET', '/pgfw/v2/documents/' . $doc['id'] . '/download' );
		$result   = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $result->get_status() );
		ob_start();
		$served = PGFW_REST_V2_Controller::serve_download( false, $result, $request, rest_get_server() );
		$body   = ob_get_clean();
		$this->assertTrue( $served );
		$this->assertStringStartsWith( '%PDF', $body );
		$this->assertSame( 'application/pdf', rest_get_server()->sent['Content-Type'] );
		$this->assertStringContainsString( 'api-report.pdf', rest_get_server()->sent['Content-Disposition'] );

		// Delete.
		$deleted = $this->call( 'DELETE', '/documents/' . $doc['id'] );
		$this->assertTrue( $deleted->get_data()['deleted'] );
		$this->assertNull( PGFW_Generated_Files::get( $doc['id'] ) );
		$this->assertFileDoesNotExist( $row['path'] );
		$this->assertSame( 404, $this->call( 'GET', '/documents/' . $doc['id'] )->get_status() );
	}

	/**
	 * Others' documents are invisible; admins see all.
	 */
	public function test_ownership() {
		wp_set_current_user( self::$users['author'] );
		$id = PGFW_Pdf_Service::store( '%PDF-1.4 test', 'html', 0, array( 'filename' => 'mine' ) );

		wp_set_current_user( self::$users['author2'] );
		$this->assertSame( 404, $this->call( 'GET', '/documents/' . $id )->get_status() );
		$this->assertSame( 404, $this->call( 'DELETE', '/documents/' . $id )->get_status() );
		$this->assertSame( array(), $this->call( 'GET', '/documents' )->get_data() );

		wp_set_current_user( self::$users['admin'] );
		$this->assertSame( 200, $this->call( 'GET', '/documents/' . $id )->get_status() );
		$this->assertContains( $id, wp_list_pluck( $this->call( 'GET', '/documents' )->get_data(), 'id' ) );
		$this->assertSame( array( $id ), wp_list_pluck( $this->call( 'GET', '/documents', array( 'author' => self::$users['author'] ) )->get_data(), 'id' ) );
	}

	/**
	 * Unreadable posts and PDF access rules are enforced.
	 */
	public function test_post_permissions() {
		wp_set_current_user( self::$users['author'] );
		$private = self::factory()->post->create(
			array(
				'post_status' => 'private',
				'post_author' => self::$users['admin'],
			)
		);
		$this->assertSame( 403, $this->call( 'POST', '/generate', array( 'post_id' => $private ) )->get_status() );
		$this->assertSame( 404, $this->call( 'POST', '/generate', array( 'post_id' => 999999 ) )->get_status() );
		$this->assertSame( 400, $this->call( 'POST', '/generate', array() )->get_status() );

		$members = self::factory()->post->create( array( 'post_author' => self::$users['admin'] ) );
		PGFW_Access::save(
			array(
				'enabled' => 1,
				'default' => array(
					'mode'  => 'restricted',
					'roles' => array( 'editor' ),
				),
			)
		);
		$this->assertSame( 403, $this->call( 'POST', '/generate', array( 'post_id' => $members ) )->get_status() );
		delete_option( PGFW_Access::OPTION );
	}

	/**
	 * HTML generation: needs unfiltered_html; base64 and share link.
	 */
	public function test_generate_html() {
		wp_set_current_user( self::$users['author'] );
		$this->assertSame( 403, $this->call( 'POST', '/generate', array( 'html' => '<p>x</p>' ) )->get_status() );

		wp_set_current_user( self::$users['admin'] );
		$response = $this->call(
			'POST',
			'/generate',
			array(
				'html'        => '<h1>Invoice 42</h1><p>Total: 10 €</p>',
				'title'       => 'Invoice 42',
				'orientation' => 'landscape',
				'return'      => 'base64',
				'share'       => true,
				'share_ttl'   => 5,
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$doc = $response->get_data();
		$this->assertSame( 'html', $doc['source'] );
		$this->assertSame( 'invoice-42.pdf', $doc['filename'] );
		$this->assertStringStartsWith( '%PDF', base64_decode( $doc['content'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->assertStringContainsString( 'pgfw_secure=', $doc['share_url'] );
		parse_str( (string) wp_parse_url( $doc['share_url'], PHP_URL_QUERY ), $query );
		$payload = PGFW_Signed_Links::verify( $query['pgfw_secure'] );
		$this->assertNotWPError( $payload );
		$this->assertSame( $doc['id'], (int) $payload['id'] );
		$this->assertStringContainsString( 'pgfw/v2/documents/' . $doc['id'], $response->get_headers()['Location'] );
	}

	/**
	 * Expiry is honoured by the existing purge.
	 */
	public function test_expired_documents_are_purged() {
		wp_set_current_user( self::$users['author'] );
		$id  = PGFW_Pdf_Service::store( '%PDF-1.4 test', 'html', 0, array( 'expires' => 1 ) );
		$row = PGFW_Generated_Files::get( $id );
		global $wpdb;
		$wpdb->update( PGFW_Generated_Files::table(), array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		PGFW_Generated_Files::purge_expired();
		$this->assertNull( PGFW_Generated_Files::get( $id ) );
		$this->assertFileDoesNotExist( $row['path'] );
	}
}
