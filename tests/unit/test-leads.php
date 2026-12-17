<?php
/**
 * Lead gate and CRM push tests (WPS-8639).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Lead gate.
 */
class Test_PGFW_Leads extends WP_UnitTestCase {

	/**
	 * Captured HTTP requests.
	 *
	 * @var array[]
	 */
	private $requests = array();

	/**
	 * Mocked responses, by URL substring => status (in order).
	 *
	 * @var array
	 */
	private $responses = array();

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( PGFW_Lead_Settings::OPTION );
		PGFW_Leads::install();
		PGFW_Lead_Gate::reset();
		$this->requests  = array();
		$this->responses = array();
		$_SERVER['REMOTE_ADDR'] = '198.51.100.4';
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		PGFW_Lead_Gate::reset();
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
		$code = 200;
		foreach ( $this->responses as $needle => $codes ) {
			if ( false !== strpos( $url, $needle ) && $codes ) {
				$code = array_shift( $this->responses[ $needle ] );
				break;
			}
		}
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'message' => 'mock ' . $code ) ),
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Enable the gate with the given providers.
	 *
	 * @param array $providers Provider settings.
	 * @param array $extra     More settings.
	 */
	private function enable( array $providers = array(), array $extra = array() ) {
		PGFW_Lead_Settings::set(
			array_merge(
				array(
					'enabled'   => 1,
					'providers' => $providers,
				),
				$extra
			)
		);
	}

	/**
	 * Settings: defaults, form checkbox semantics and saved secrets kept when left empty.
	 */
	public function test_settings_and_secrets() {
		$defaults = PGFW_Lead_Settings::get();
		$this->assertFalse( $defaults['enabled'] );
		$this->assertTrue( $defaults['consent_required'] );

		PGFW_Lead_Settings::set(
			array(
				'_form'     => 1,
				'enabled'   => 1,
				'providers' => array(
					'hubspot' => array(
						'enabled' => 1,
						'token'   => 'pat-123',
					),
					'webhook' => array( 'url' => 'javascript:alert(1)' ),
				),
			)
		);
		$saved = PGFW_Lead_Settings::get();
		$this->assertTrue( $saved['enabled'] );
		$this->assertFalse( $saved['consent_required'], 'Unchecked box in the form is off.' );
		$this->assertSame( 'pat-123', $saved['providers']['hubspot']['token'] );
		$this->assertSame( '', $saved['providers']['webhook']['url'] );

		PGFW_Lead_Settings::set(
			array(
				'_form'     => 1,
				'providers' => array( 'hubspot' => array( 'token' => '' ) ),
			)
		);
		$this->assertSame( 'pat-123', PGFW_Lead_Settings::get()['providers']['hubspot']['token'], 'Empty secret keeps the saved one.' );

		PGFW_Lead_Settings::set(
			array(
				'_form'     => 1,
				'providers' => array( 'hubspot' => array( 'clear_token' => 1 ) ),
			)
		);
		$this->assertSame( '', PGFW_Lead_Settings::get()['providers']['hubspot']['token'], 'Remove clears it.' );
	}

	/**
	 * Gate required only when enabled, for guests, until a lead is left.
	 */
	public function test_required_and_unlock() {
		$this->assertFalse( PGFW_Lead_Gate::required( 'download_button', 1 ) );
		$this->enable();
		$this->assertTrue( PGFW_Lead_Gate::required( 'download_button', 1 ) );
		$this->assertTrue( PGFW_Lead_Gate::required( 'catalog' ) );

		wp_set_current_user( self::factory()->user->create() );
		$this->assertFalse( PGFW_Lead_Gate::required( 'download_button', 1 ), 'Logged-in users skip.' );
		wp_set_current_user( 0 );

		$value = PGFW_Lead_Gate::unlock();
		$this->assertFalse( PGFW_Lead_Gate::required( 'download_button', 1 ) );

		PGFW_Lead_Gate::reset();
		$_COOKIE[ PGFW_Lead_Gate::COOKIE ] = $value;
		$this->assertTrue( PGFW_Lead_Gate::is_unlocked(), 'Signed cookie unlocks.' );
		$_COOKIE[ PGFW_Lead_Gate::COOKIE ] = ( time() + 9999 ) . '.' . substr( $value, strpos( $value, '.' ) + 1 );
		$this->assertFalse( PGFW_Lead_Gate::is_unlocked(), 'Forged expiry is refused.' );
	}

	/**
	 * Validation: email, consent, required name, honeypot.
	 */
	public function test_submit_validation() {
		$this->enable( array(), array( 'require_name' => 1 ) );
		$result = PGFW_Lead_Gate::submit( array( 'email' => 'nope' ), 'download_button', 1 );
		$this->assertWPError( $result );
		$this->assertEqualsCanonicalizing( array( 'pgfw_lead_email', 'pgfw_lead_name', 'pgfw_lead_consent' ), $result->get_error_codes() );

		$spam = PGFW_Lead_Gate::submit(
			array(
				'email'   => 'a@example.com',
				'name'    => 'A',
				'consent' => 1,
				'website' => 'http://spam',
			),
			'download_button',
			1
		);
		$this->assertSame( 'pgfw_lead_spam', $spam->get_error_code() );
		$this->assertSame( 0, PGFW_Leads::count() );
		$this->assertFalse( PGFW_Lead_Gate::is_unlocked() );
	}

	/**
	 * A valid lead is stored with consent proof and unlocks downloads.
	 */
	public function test_submit_stores_lead() {
		$this->enable();
		$post = self::factory()->post->create();
		$id   = PGFW_Lead_Gate::submit(
			array(
				'email'   => 'Jane@Example.com',
				'name'    => 'Jane Doe',
				'consent' => 1,
			),
			'download_button',
			$post,
			'http://example.org/page'
		);
		$this->assertIsInt( $id );
		$lead = PGFW_Leads::get( $id );
		$this->assertSame( 'jane@example.com', $lead['email'] );
		$this->assertSame( 'Jane Doe', $lead['name'] );
		$this->assertSame( '1', (string) $lead['consent'] );
		$this->assertStringContainsString( 'I agree', $lead['consent_text'] );
		$this->assertSame( 'download_button', $lead['source'] );
		$this->assertSame( (string) $post, (string) $lead['object_id'] );
		$this->assertSame( '198.51.100.4', $lead['ip'] );
		$this->assertTrue( PGFW_Lead_Gate::is_unlocked() );
		$this->assertSame( array(), $this->requests, 'No CRM configured, no requests.' );
	}

	/**
	 * Push to all four providers, with the expected requests.
	 */
	public function test_push_all_providers() {
		$this->enable(
			array(
				'hubspot'   => array(
					'enabled' => 1,
					'token'   => 'pat-1',
				),
				'mailchimp' => array(
					'enabled' => 1,
					'api_key' => 'abc-us21',
					'list_id' => 'L1',
					'tags'    => 'pdf, lead',
				),
				'brevo'     => array(
					'enabled' => 1,
					'api_key' => 'xkey',
					'list_id' => 7,
				),
				'webhook'   => array(
					'enabled' => 1,
					'url'     => 'https://hooks.example.com/in',
					'secret'  => 's3cret',
				),
			)
		);
		$this->responses = array( 'api.hubapi.com/crm/v3/objects/contacts' => array( 409, 200 ) );
		$id              = PGFW_Leads::add(
			array(
				'email'   => 'jo@example.com',
				'name'    => 'Jo Ann Smith',
				'consent' => 1,
			)
		);
		$results         = PGFW_Lead_CRM::push( $id );
		foreach ( array( 'hubspot', 'mailchimp', 'brevo', 'webhook' ) as $provider ) {
			$this->assertTrue( $results[ $provider ]['ok'], $provider . ': ' . $results[ $provider ]['message'] );
		}
		$urls = wp_list_pluck( $this->requests, 'url' );
		$this->assertContains( 'https://api.hubapi.com/crm/v3/objects/contacts/jo%40example.com?idProperty=email', $urls, 'HubSpot updates on 409.' );
		$mc = 'https://us21.api.mailchimp.com/3.0/lists/L1/members/' . md5( 'jo@example.com' );
		$this->assertContains( $mc, $urls );
		$this->assertContains( $mc . '/tags', $urls );
		$this->assertContains( 'https://api.brevo.com/v3/contacts', $urls );

		foreach ( $this->requests as $request ) {
			if ( 'https://api.brevo.com/v3/contacts' === $request['url'] ) {
				$body = json_decode( $request['args']['body'], true );
				$this->assertSame( array( 7 ), $body['listIds'] );
				$this->assertSame( 'Ann Smith', $body['attributes']['LASTNAME'] );
			}
			if ( 'https://hooks.example.com/in' === $request['url'] ) {
				$this->assertSame( 'sha256=' . hash_hmac( 'sha256', $request['args']['body'], 's3cret' ), $request['args']['headers']['X-PGFW-Signature'] );
				$this->assertSame( 'jo@example.com', json_decode( $request['args']['body'], true )['lead']['email'] );
			}
		}
		$this->assertTrue( PGFW_Leads::get( $id )['crm']['brevo']['ok'], 'Results saved on the lead.' );

		// A second push sends nothing again.
		$this->requests = array();
		PGFW_Lead_CRM::push( $id );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Without consent, marketing lists are skipped but the webhook still gets the lead; errors are recorded.
	 */
	public function test_push_consent_and_errors() {
		$this->enable(
			array(
				'brevo'   => array(
					'enabled' => 1,
					'api_key' => 'k',
				),
				'webhook' => array(
					'enabled' => 1,
					'url'     => 'https://hooks.example.com/in',
				),
			)
		);
		$this->responses = array( 'hooks.example.com' => array( 500 ) );
		$id              = PGFW_Leads::add( array( 'email' => 'x@example.com' ) );
		$results         = PGFW_Lead_CRM::push( $id );
		$this->assertTrue( $results['brevo']['skipped'] );
		$this->assertFalse( $results['webhook']['ok'] );
		$this->assertStringContainsString( '500', $results['webhook']['message'] );
		$this->assertCount( 1, $this->requests );

		// A retry only resends what failed.
		$this->requests = array();
		PGFW_Lead_CRM::push( $id );
		$this->assertSame( array( 'https://hooks.example.com/in' ), wp_list_pluck( $this->requests, 'url' ) );
	}

	/**
	 * Active providers need their credentials.
	 */
	public function test_active_providers() {
		$this->enable(
			array(
				'hubspot'   => array( 'enabled' => 1 ),
				'mailchimp' => array(
					'enabled' => 1,
					'api_key' => 'nodc',
					'list_id' => 'L',
				),
				'brevo'     => array( 'api_key' => 'k' ),
				'webhook'   => array(
					'enabled' => 1,
					'url'     => 'https://x.example.com',
				),
			)
		);
		$this->assertSame( array( 'webhook' ), PGFW_Lead_CRM::active_providers() );
	}

	/**
	 * CSV export escapes formulas; privacy exporter and eraser.
	 */
	public function test_csv_and_privacy() {
		PGFW_Leads::add(
			array(
				'email' => 'p@example.com',
				'name'  => '=HYPERLINK("http://evil")',
			)
		);
		PGFW_Leads::add( array( 'email' => 'q@example.com' ) );
		$csv = PGFW_Leads::csv();
		$this->assertStringStartsWith( 'id,created_at,email,name', $csv );
		$this->assertStringContainsString( "'=HYPERLINK", $csv );

		$export = PGFW_Leads::export_personal_data( 'p@example.com' );
		$this->assertCount( 1, $export['data'] );
		$this->assertArrayHasKey( 'pgfw-leads', array_flip( array_column( $export['data'], 'group_id' ) ) );

		$erase = PGFW_Leads::erase_personal_data( 'P@example.com' );
		$this->assertTrue( $erase['items_removed'] );
		$this->assertSame( array(), PGFW_Leads::by_email( 'p@example.com' ) );
		$this->assertSame( 1, PGFW_Leads::count() );
	}

	/**
	 * Admin connection test reports missing settings and runs the provider.
	 */
	public function test_admin_connection_test() {
		$missing = PGFW_Lead_Admin::run_test( 'brevo', 'admin@example.com' );
		$this->assertFalse( $missing['ok'] );
		PGFW_Lead_Settings::set( array( 'providers' => array( 'brevo' => array( 'api_key' => 'k' ) ) ) );
		$this->responses = array( 'brevo' => array( 401 ) );
		$failed          = PGFW_Lead_Admin::run_test( 'brevo', 'admin@example.com' );
		$this->assertFalse( $failed['ok'] );
		$this->assertStringContainsString( '401', $failed['message'] );
		$ok = PGFW_Lead_Admin::run_test( 'brevo', 'admin@example.com' );
		$this->assertTrue( $ok['ok'] );
	}
}
