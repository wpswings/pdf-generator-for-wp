<?php
/**
 * AI client, encrypted key and token cap tests (WPS-8646).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * AI client.
 */
class Test_PGFW_AI_Client extends WP_UnitTestCase {

	/**
	 * Captured requests.
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Next mocked response: [ code, body array ].
	 *
	 * @var array
	 */
	private $reply = array();

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( PGFW_AI_Client::OPTION );
		delete_option( PGFW_AI_Client::USAGE );
		delete_option( PGFW_AI_Key_Store::OPTION );
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		remove_all_filters( 'pgfw_ai_shared_layer' );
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
			'url'     => $url,
			'headers' => $args['headers'],
			'body'    => json_decode( $args['body'], true ),
		);
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $this->reply[1] ),
			'response' => array(
				'code'    => $this->reply[0],
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Configure a provider.
	 *
	 * @param string $provider Provider.
	 * @param array  $extra    Extra settings.
	 */
	private function setup_provider( $provider, array $extra = array() ) {
		PGFW_AI_Client::save(
			array_merge(
				array(
					'enabled'  => 1,
					'provider' => $provider,
				),
				$extra
			)
		);
		PGFW_AI_Key_Store::set( $provider, 'sk-test-' . $provider . '-1234' );
	}

	/**
	 * Key is encrypted at rest, decrypts, masks and clears; tampering is detected.
	 */
	public function test_key_store() {
		$this->assertTrue( PGFW_AI_Key_Store::set( 'openai', 'sk-secret-ABCD' ) );
		$raw = get_option( PGFW_AI_Key_Store::OPTION );
		$this->assertStringStartsWith( PGFW_AI_Key_Store::PREFIX, $raw['openai'] );
		$this->assertStringNotContainsString( 'sk-secret', $raw['openai'] );
		$this->assertSame( 'sk-secret-ABCD', PGFW_AI_Key_Store::get( 'openai' ) );
		$this->assertSame(
			array(
				'state' => 'saved',
				'hint'  => '••••ABCD',
			),
			PGFW_AI_Key_Store::status( 'openai' )
		);
		$this->assertNotSame( PGFW_AI_Key_Store::encrypt( 'x' ), PGFW_AI_Key_Store::encrypt( 'x' ), 'random nonce' );

		$raw['openai'] = substr( $raw['openai'], 0, -4 ) . 'AAAA';
		update_option( PGFW_AI_Key_Store::OPTION, $raw );
		$this->assertSame( '', PGFW_AI_Key_Store::get( 'openai' ) );
		$this->assertSame( 'unreadable', PGFW_AI_Key_Store::status( 'openai' )['state'] );

		PGFW_AI_Key_Store::set( 'openai', '' );
		$this->assertSame( 'none', PGFW_AI_Key_Store::status( 'openai' )['state'] );
	}

	/**
	 * Defaults and model validation.
	 */
	public function test_settings() {
		$s = PGFW_AI_Client::settings();
		$this->assertFalse( $s['enabled'] );
		$this->assertSame( 500000, $s['monthly_cap'] );
		$s = PGFW_AI_Client::sanitize(
			array(
				'provider' => 'anthropic',
				'model'    => 'gpt-5',
			)
		);
		$this->assertSame( 'claude-opus-5-5', $s['model'], 'model from another provider is replaced' );
		$s = PGFW_AI_Client::sanitize(
			array(
				'provider'     => 'compatible',
				'model'        => '__custom',
				'custom_model' => 'llama-3',
				'max_tokens'   => 5,
			)
		);
		$this->assertSame( 'llama-3', PGFW_AI_Client::model( $s ) );
		$this->assertSame( 256, $s['max_tokens'] );
		$this->assertFalse( PGFW_AI_Client::is_ready() );
	}

	/**
	 * OpenAI request and response.
	 */
	public function test_openai() {
		$this->setup_provider( 'openai' );
		$this->reply = array(
			200,
			array(
				'model'   => 'gpt-5-mini-2026',
				'choices' => array(
					array(
						'message'       => array( 'content' => 'Hello' ),
						'finish_reason' => 'stop',
					),
				),
				'usage'   => array(
					'prompt_tokens'     => 12,
					'completion_tokens' => 3,
				),
			),
		);
		$this->assertTrue( PGFW_AI_Client::is_ready() );
		$r = PGFW_AI_Client::complete(
			array(
				'system' => 'Be brief.',
				'prompt' => 'Hi',
			)
		);
		$this->assertSame( 'Hello', $r['text'] );
		$this->assertSame( 15, $r['input_tokens'] + $r['output_tokens'] );
		$q = $this->requests[0];
		$this->assertSame( 'https://api.openai.com/v1/chat/completions', $q['url'] );
		$this->assertSame( 'Bearer sk-test-openai-1234', $q['headers']['Authorization'] );
		$this->assertSame( 'gpt-5-mini', $q['body']['model'] );
		$this->assertSame( 'system', $q['body']['messages'][0]['role'] );
		$this->assertSame( 8000, $q['body']['max_completion_tokens'] );
		$usage = PGFW_AI_Client::usage();
		$this->assertSame( array( 12, 3, 1 ), array( $usage['input'], $usage['output'], $usage['requests'] ) );
	}

	/**
	 * Anthropic: headers, no sampling params, text blocks joined, thinking skipped.
	 */
	public function test_anthropic() {
		$this->setup_provider( 'anthropic' );
		$this->reply = array(
			200,
			array(
				'model'       => 'claude-opus-5-5',
				'content'     => array(
					array(
						'type'     => 'thinking',
						'thinking' => '',
					),
					array(
						'type' => 'text',
						'text' => '{"a":1}',
					),
				),
				'stop_reason' => 'end_turn',
				'usage'       => array(
					'input_tokens'  => 20,
					'output_tokens' => 9,
				),
			),
		);
		$r = PGFW_AI_Client::complete_json(
			array(
				'system' => 'S',
				'prompt' => 'P',
			)
		);
		$this->assertSame( 1, $r['a'] );
		$q = $this->requests[0];
		$this->assertSame( 'https://api.anthropic.com/v1/messages', $q['url'] );
		$this->assertSame( 'sk-test-anthropic-1234', $q['headers']['x-api-key'] );
		$this->assertSame( '2026-10-21', $q['headers']['anthropic-version'] );
		$this->assertStringContainsString( 'JSON', $q['body']['system'] );
		$this->assertArrayNotHasKey( 'temperature', $q['body'] );
		$this->assertSame( 'user', $q['body']['messages'][0]['role'] );

		$this->reply = array(
			200,
			array(
				'content'     => array(),
				'stop_reason' => 'refusal',
			),
		);
		$this->assertSame( 'pgfw_ai_refused', PGFW_AI_Client::complete( array( 'prompt' => 'x' ) )->get_error_code() );
	}

	/**
	 * Gemini and OpenAI-compatible endpoints.
	 */
	public function test_gemini_and_compatible() {
		$this->setup_provider( 'gemini' );
		$this->reply = array(
			200,
			array(
				'candidates'    => array(
					array(
						'content'      => array(
							'parts' => array(
								array(
									'text'    => 'thinking…',
									'thought' => true,
								),
								array( 'text' => 'Bonjour' ),
							),
						),
						'finishReason' => 'STOP',
					),
				),
				'usageMetadata' => array(
					'promptTokenCount'     => 5,
					'candidatesTokenCount' => 2,
					'thoughtsTokenCount'   => 10,
				),
			),
		);
		$r = PGFW_AI_Client::complete(
			array(
				'prompt' => 'Hi',
				'json'   => true,
			)
		);
		$this->assertSame( 'Bonjour', $r['text'] );
		$this->assertSame( 12, $r['output_tokens'] );
		$q = $this->requests[0];
		$this->assertStringEndsWith( '/models/gemini-2.5-flash:generateContent', $q['url'] );
		$this->assertSame( 'sk-test-gemini-1234', $q['headers']['x-goog-api-key'] );
		$this->assertSame( 'application/json', $q['body']['generationConfig']['responseMimeType'] );

		$this->setup_provider(
			'compatible',
			array(
				'base_url'     => 'https://openrouter.example/api/v1/',
				'model'        => '__custom',
				'custom_model' => 'llama-3',
			)
		);
		$this->reply = array(
			200,
			array(
				'choices' => array( array( 'message' => array( 'content' => 'ok' ) ) ),
			),
		);
		PGFW_AI_Client::complete( array( 'prompt' => 'Hi' ) );
		$q = $this->requests[1];
		$this->assertSame( 'https://openrouter.example/api/v1/chat/completions', $q['url'] );
		$this->assertSame( 8000, $q['body']['max_tokens'] );
		$this->assertSame( 'llama-3', $q['body']['model'] );
	}

	/**
	 * Errors: disabled, no key, provider message.
	 */
	public function test_errors() {
		$this->assertSame( 'pgfw_ai_disabled', PGFW_AI_Client::complete( array( 'prompt' => 'x' ) )->get_error_code() );
		PGFW_AI_Client::save(
			array(
				'enabled'  => 1,
				'provider' => 'openai',
			)
		);
		$this->assertSame( 'pgfw_ai_no_key', PGFW_AI_Client::complete( array( 'prompt' => 'x' ) )->get_error_code() );
		PGFW_AI_Key_Store::set( 'openai', 'sk-bad' );
		$this->reply = array( 401, array( 'error' => array( 'message' => 'Incorrect API key provided' ) ) );
		$e           = PGFW_AI_Client::complete( array( 'prompt' => 'x' ) );
		$this->assertStringContainsString( 'HTTP 401', $e->get_error_message() );
		$this->assertStringContainsString( 'Incorrect API key', $e->get_error_message() );
		$this->assertSame( 0, PGFW_AI_Client::usage()['requests'], 'failed calls are not counted' );
	}

	/**
	 * Monthly cap: output is clamped to what is left; requests stop at the limit; new month resets.
	 */
	public function test_token_cap() {
		$this->setup_provider( 'openai', array( 'monthly_cap' => 5000 ) );
		update_option(
			PGFW_AI_Client::USAGE,
			array(
				'month'    => gmdate( 'Y-m' ),
				'input'    => 3000,
				'output'   => 500,
				'requests' => 4,
			)
		);
		$this->reply = array(
			200,
			array(
				'choices' => array( array( 'message' => array( 'content' => 'ok' ) ) ),
				'usage'   => array(
					'prompt_tokens'     => 100,
					'completion_tokens' => 1300,
				),
			),
		);
		PGFW_AI_Client::complete( array( 'prompt' => str_repeat( 'a', 400 ) ) );
		$this->assertSame( 1400, $this->requests[0]['body']['max_completion_tokens'] );
		$this->assertSame( 100, PGFW_AI_Client::remaining() );
		$e = PGFW_AI_Client::complete( array( 'prompt' => 'x' ) );
		$this->assertSame( 'pgfw_ai_cap_reached', $e->get_error_code() );
		$this->assertCount( 1, $this->requests );

		update_option(
			PGFW_AI_Client::USAGE,
			array(
				'month'    => '2000-01',
				'input'    => 99999,
				'output'   => 0,
				'requests' => 1,
			)
		);
		$this->assertSame( 5000, PGFW_AI_Client::remaining() );
	}

	/**
	 * "Cache answers" can be turned off: the form always sends a value (#241).
	 */
	public function test_cache_setting_can_be_turned_off() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		include PDF_GENERATOR_FOR_WP_DIR_PATH . 'includes/foundation/ai/views/ai.php';
		$html = (string) ob_get_clean();

		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( $html );
		libxml_clear_errors();
		$sent = array();
		foreach ( $dom->getElementsByTagName( 'input' ) as $input ) {
			if ( 'pgfw_ai[cache]' === $input->getAttribute( 'name' ) ) {
				$sent[ $input->getAttribute( 'type' ) ] = $input->getAttribute( 'value' );
			}
		}
		$this->assertSame(
			array(
				'hidden'   => '0',
				'checkbox' => '1',
			),
			$sent,
			'the hidden field comes first, so a ticked box wins'
		);
		PGFW_AI_Client::save( array( 'cache' => $sent['hidden'] ) );
		$this->assertFalse( PGFW_AI_Client::settings()['cache'] );
		PGFW_AI_Client::save( array( 'cache' => $sent['checkbox'] ) );
		$this->assertTrue( PGFW_AI_Client::settings()['cache'] );
	}

	/**
	 * A shared layer handles requests without a key; usage still counted and filters run.
	 */
	public function test_shared_layer() {
		PGFW_AI_Client::save( array( 'enabled' => 1 ) );
		$seen = array();
		add_filter(
			'pgfw_ai_shared_layer',
			function () use ( &$seen ) {
				return function ( $request ) use ( &$seen ) {
					$seen[] = $request['feature'];
					return array(
						'text'          => 'shared',
						'input_tokens'  => 4,
						'output_tokens' => 1,
					);
				};
			}
		);
		$done = null;
		add_action(
			'pgfw_ai_request_completed',
			function ( $result ) use ( &$done ) {
				$done = $result;
			}
		);
		$this->assertTrue( PGFW_AI_Client::is_ready() );
		$r = PGFW_AI_Client::complete(
			array(
				'prompt'  => 'x',
				'feature' => 'summary',
			)
		);
		$this->assertSame( 'shared', $r['text'] );
		$this->assertSame( 'shared', $done['provider'] );
		$this->assertSame( array( 'summary' ), $seen );
		$this->assertSame( array(), $this->requests );
		$this->assertSame( 5, PGFW_AI_Client::usage()['input'] + PGFW_AI_Client::usage()['output'] );
	}

	/**
	 * JSON decoding tolerates fences and chatter.
	 */
	public function test_decode_json() {
		$this->assertSame( array( 'a' => 1 ), PGFW_AI_Client::decode_json( "```json\n{\"a\":1}\n```" ) );
		$this->assertSame( array( 'b' => 2 ), PGFW_AI_Client::decode_json( 'Here you go: {"b":2} Thanks!' ) );
		$this->assertNull( PGFW_AI_Client::decode_json( 'no json' ) );
	}
}
