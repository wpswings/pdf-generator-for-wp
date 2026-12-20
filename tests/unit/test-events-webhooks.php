<?php
/**
 * Document events, developer hooks and webhooks tests (WPS-8644).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Events and webhooks.
 */
class Test_PGFW_Events_Webhooks extends WP_UnitTestCase {

	/**
	 * Captured events.
	 *
	 * @var array
	 */
	private $events = array();

	/**
	 * Captured HTTP requests.
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Mock status.
	 *
	 * @var int
	 */
	private $status = 200;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		PGFW_Events::reset();
		delete_option( PGFW_Webhooks::OPTION );
		delete_option( PGFW_Webhooks::LOG );
		PGFW_Generated_Files::install();
		$this->events   = array();
		$this->requests = array();
		$this->status   = 200;
		foreach ( array( 'generate', 'download', 'email' ) as $type ) {
			add_action(
				'pgfw_after_' . $type,
				function ( $event ) use ( $type ) {
					$this->events[] = array( $type, $event );
				}
			);
		}
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
		add_filter( 'pgfw_webhook_async', '__return_false' );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		remove_filter( 'pgfw_webhook_async', '__return_false' );
		foreach ( (array) glob( wp_upload_dir()['basedir'] . '/' . PGFW_Pdf_Service::DIR . '/*.pdf' ) as $file ) {
			wp_delete_file( $file );
		}
		parent::tear_down();
	}

	/**
	 * Fake HTTP.
	 *
	 * @param mixed  $pre  Pre.
	 * @param array  $args Args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function mock_http( $pre, $args, $url ) {
		$this->requests[] = array(
			'url'  => $url,
			'args' => $args,
		);
		return array(
			'headers'  => array(),
			'body'     => 'ok',
			'response' => array(
				'code'    => $this->status,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Types of captured events.
	 *
	 * @return array
	 */
	private function types() {
		return array_map(
			function ( $e ) {
				return $e[0] . ':' . $e[1]['source'];
			},
			$this->events
		);
	}

	/**
	 * pgfw_document_html gets the generation context; render hooks fire.
	 */
	public function test_document_html_and_render_hooks() {
		$seen = array();
		add_filter(
			'pgfw_document_html',
			function ( $html, $context ) use ( &$seen ) {
				$seen['context'] = $context;
				return str_replace( 'Hello', 'Changed', $html );
			},
			10,
			2
		);
		add_action(
			'pgfw_before_render',
			function ( $engine, $context ) use ( &$seen ) {
				$seen['before'] = $engine->get_native()->getDom()->textContent;
			},
			10,
			2
		);
		add_action(
			'pgfw_after_render',
			function () use ( &$seen ) {
				$seen['after'] = true;
			}
		);
		PGFW_Events::push(
			array(
				'source'    => 'post',
				'object_id' => 5,
			)
		);
		$engine = pgfw_get_engine();
		$engine->load_html( '<html><body><p>Hello</p></body></html>' );
		$engine->render();
		PGFW_Events::pop();
		$this->assertSame( 5, $seen['context']['object_id'] );
		$this->assertStringContainsString( 'Changed', $seen['before'] );
		$this->assertTrue( $seen['after'] );
		$this->assertSame( array(), PGFW_Events::context() );
	}

	/**
	 * The REST/CLI service fires one api event, not the legacy one too.
	 */
	public function test_api_generation_fires_once() {
		$post = self::factory()->post->create();
		$id   = PGFW_Pdf_Service::generate_post( $post );
		$this->assertIsInt( $id );
		$this->assertSame( array( 'generate:api' ), $this->types() );
		$this->assertSame( $post, $this->events[0][1]['object_id'] );
		$this->assertSame( $id, $this->events[0][1]['extra']['document_id'] );
		$this->assertSame( PGFW_Pdf_Service::download_name( PGFW_Generated_Files::get( $id )['path'] ), $this->events[0][1]['filename'] );
		$this->assertDoesNotMatchRegularExpression( '/-[a-z0-9]{12}\.pdf$/', $this->events[0][1]['filename'] );
		$this->assertGreaterThan( 0, $this->events[0][1]['size'] );
	}

	/**
	 * Legacy generator: download modes report generate + download; bulk reports generate.
	 */
	public function test_legacy_events() {
		PGFW_Events::legacy_generated( 7, 'download_locally', '', 1000 );
		PGFW_Events::legacy_generated( array( 7, 8 ), 'bulk', '', 2000 );
		PGFW_Events::legacy_generated( 7, 'preview', '', 1 );
		PGFW_Events::quietly(
			function () {
				PGFW_Events::legacy_generated( 7, 'bulk', '', 1 );
			}
		);
		$this->assertSame( array( 'generate:post', 'download:post', 'generate:post' ), $this->types() );
		$this->assertSame( array( 7, 8 ), $this->events[2][1]['extra']['post_ids'] );
		$this->assertSame( 'download_locally', $this->events[0][1]['mode'] );
	}

	/**
	 * Module actions map to standard events.
	 */
	public function test_module_actions_mapped() {
		$order = new class() {
			/**
			 * ID.
			 *
			 * @return int
			 */
			public function get_id() {
				return 55;
			}
		};
		do_action( 'pgfw_woo_document_generated', '/tmp/x.pdf', $order, 'invoice', array() );
		do_action( 'pgfw_catalog_generated', '/tmp/c.pdf', array( 1, 2 ), array() );
		do_action(
			'pgfw_form_pdf_generated',
			'/tmp/f.pdf',
			array(
				'form_id'  => 3,
				'source'   => 'cf7',
				'entry_id' => 'e1',
			),
			array()
		);
		do_action(
			'pgfw_signed_link_deliver',
			array(
				'type' => 'post',
				'id'   => 9,
				'mode' => 'download',
			)
		);
		do_action(
			'pgfw_signed_link_deliver',
			array(
				'type' => 'post',
				'id'   => 9,
				'mode' => 'viewer',
			)
		);
		$this->assertSame( array( 'generate:woo', 'generate:catalog', 'generate:form', 'download:signed_link' ), $this->types() );
		$this->assertSame( 55, $this->events[0][1]['object_id'] );
		$this->assertSame( 'invoice', $this->events[0][1]['extra']['document_type'] );
		$this->assertSame( 'cf7', $this->events[2][1]['extra']['plugin'] );
	}

	/**
	 * Emails: only attachments from the plugin's folders count.
	 */
	public function test_email_event() {
		$base = wp_upload_dir()['basedir'];
		do_action(
			'wp_mail_succeeded',
			array(
				'to'          => array( 'a@example.com' ),
				'subject'     => 'Your invoice',
				'attachments' => array( $base . '/invoices/inv-1.pdf', $base . '/2026/12/other.pdf', $base . '/pgfw-forms/cf7/x.pdf', '/etc/passwd' ),
			)
		);
		$this->assertSame( array( 'email:woo', 'email:form' ), $this->types() );
		$this->assertSame( 'Your invoice', $this->events[0][1]['extra']['subject'] );
	}

	/**
	 * Webhook CRUD: validation and secret kept on update.
	 */
	public function test_webhook_crud() {
		$this->assertWPError( PGFW_Webhooks::save( array( 'url' => 'ftp://x' ) ) );
		$this->assertWPError(
			PGFW_Webhooks::save(
				array(
					'url'    => 'https://hooks.example.com/a',
					'events' => array(),
				)
			)
		);
		$hook = PGFW_Webhooks::save(
			array(
				'name'    => 'Zap',
				'url'     => 'https://hooks.example.com/a',
				'events'  => array( 'document.generated', 'bogus' ),
				'sources' => array( 'woo' ),
				'secret'  => 's3',
			)
		);
		$this->assertSame( array( 'document.generated' ), $hook['events'] );
		$updated = PGFW_Webhooks::save(
			array(
				'id'     => $hook['id'],
				'url'    => 'https://hooks.example.com/b',
				'events' => array( 'document.emailed' ),
				'secret' => '',
			)
		);
		$this->assertSame( $hook['id'], $updated['id'] );
		$this->assertSame( 's3', $updated['secret'] );
		$this->assertCount( 1, PGFW_Webhooks::all() );
		$this->assertTrue( PGFW_Webhooks::delete( $hook['id'] ) );
		$this->assertSame( array(), PGFW_Webhooks::all() );
	}

	/**
	 * Matching webhooks receive a signed payload; others don't.
	 */
	public function test_delivery_and_signature() {
		$woo  = PGFW_Webhooks::save(
			array(
				'url'          => 'https://hooks.example.com/woo',
				'events'       => array( 'document.generated' ),
				'sources'      => array( 'woo' ),
				'secret'       => 'topsecret',
				'include_link' => 1,
			)
		);
		PGFW_Webhooks::save(
			array(
				'url'    => 'https://hooks.example.com/emails',
				'events' => array( 'document.emailed' ),
			)
		);
		PGFW_Webhooks::save(
			array(
				'url'    => 'https://hooks.example.com/paused',
				'events' => array( 'document.generated' ),
				'active' => 0,
			)
		);
		$post = self::factory()->post->create( array( 'post_title' => 'Brochure' ) );
		PGFW_Events::legacy_generated( $post, 'bulk', '', 100 );
		$this->assertSame( array(), $this->requests, 'post source does not match the woo hook' );

		$order = new class() {
			/**
			 * ID.
			 *
			 * @return int
			 */
			public function get_id() {
				return 77;
			}
		};
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'clerk@example.com' ) ) );
		do_action( 'pgfw_woo_document_generated', '', $order, 'invoice', array() );
		$this->assertCount( 1, $this->requests );
		$request = $this->requests[0];
		$this->assertSame( 'https://hooks.example.com/woo', $request['url'] );
		$headers = $request['args']['headers'];
		$this->assertSame( 'document.generated', $headers['X-PGFW-Event'] );
		$this->assertSame( 'sha256=' . hash_hmac( 'sha256', $request['args']['body'], 'topsecret' ), $headers['X-PGFW-Signature'] );
		$body = json_decode( $request['args']['body'], true );
		$this->assertSame( 'document.generated', $body['event'] );
		$this->assertSame( $headers['X-PGFW-Delivery'], $body['id'] );
		$this->assertSame( 77, $body['document']['object_id'] );
		$this->assertSame( 'invoice', $body['document']['document_type'] );
		$this->assertSame( 'clerk@example.com', $body['user']['email'] );
		$this->assertArrayHasKey( 'download_url', $body['document'] );

		$log = PGFW_Webhooks::get_log();
		$this->assertTrue( $log[0]['ok'] );
		$this->assertSame( $woo['id'], $log[0]['hook'] );
	}

	/**
	 * Post events with a link get a signed post URL; failures are logged.
	 */
	public function test_post_payload_link_and_failure_log() {
		PGFW_Webhooks::save(
			array(
				'url'          => 'https://hooks.example.com/all',
				'events'       => array( 'document.downloaded' ),
				'include_link' => 1,
				'link_ttl'     => 5,
			)
		);
		$this->status = 500;
		$post         = self::factory()->post->create( array( 'post_title' => 'Brochure' ) );
		PGFW_Events::legacy_generated( $post, 'open_window', '', 100 );
		$this->assertCount( 1, $this->requests );
		$body = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertSame( 'Brochure', $body['document']['title'] );
		$this->assertStringContainsString( 'pgfw_secure=', $body['document']['download_url'] );
		$log = PGFW_Webhooks::get_log();
		$this->assertFalse( $log[0]['ok'] );
		$this->assertSame( 500, $log[0]['code'] );
	}

	/**
	 * Test ping.
	 */
	public function test_ping() {
		$hook   = PGFW_Webhooks::save(
			array(
				'url'    => 'https://hooks.example.com/ping',
				'events' => array( 'document.generated' ),
			)
		);
		$result = PGFW_Webhooks::test( $hook['id'] );
		$this->assertTrue( $result['ok'] );
		$this->assertSame( 'webhook.test', $this->requests[0]['args']['headers']['X-PGFW-Event'] );
		$this->assertWPError( PGFW_Webhooks::test( 'nope' ) );
	}
}
