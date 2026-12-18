<?php
/**
 * AI usage log, prompts, cache and PII redaction tests (WPS-8647).
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * AI usage, prompts, cache, privacy.
 */
class Test_PGFW_AI_Usage extends WP_UnitTestCase {

	/**
	 * Captured request bodies.
	 *
	 * @var array
	 */
	private $sent = array();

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
		foreach ( array( PGFW_AI_Client::OPTION, PGFW_AI_Client::USAGE, PGFW_AI_Key_Store::OPTION, PGFW_AI_Client::CACHE_GEN ) as $option ) {
			delete_option( $option );
		}
		PGFW_AI_Log::install();
		PGFW_AI_Log::clear();
		$this->sent   = array();
		$this->status = 200;
		PGFW_AI_Client::save(
			array(
				'enabled'     => 1,
				'provider'    => 'anthropic',
				'model'       => 'claude-haiku-5-5',
				'monthly_cap' => 0,
			)
		);
		PGFW_AI_Key_Store::set( 'anthropic', 'sk-ant-test' );
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		parent::tear_down();
	}

	/**
	 * Fake Anthropic API.
	 *
	 * @param mixed  $pre  Pre.
	 * @param array  $args Args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function mock_http( $pre, $args, $url ) {
		$this->sent[] = json_decode( $args['body'], true );
		$body         = 200 === $this->status ? array(
			'model'       => 'claude-haiku-5-5',
			'content'     => array(
				array(
					'type' => 'text',
					'text' => 'Answer ' . count( $this->sent ),
				),
			),
			'stop_reason' => 'end_turn',
			'usage'       => array(
				'input_tokens'  => 1000000,
				'output_tokens' => 200000,
			),
		) : array( 'error' => array( 'message' => 'Overloaded' ) );
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => $this->status,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Successful call is logged with tokens and estimated cost; repeat is served from cache.
	 */
	public function test_log_and_cache() {
		$request = array(
			'prompt'      => 'Summarise this',
			'feature'     => 'summary',
			'object_type' => 'post',
			'object_id'   => 7,
		);
		$first   = PGFW_AI_Client::complete( $request );
		$second  = PGFW_AI_Client::complete( $request );
		$this->assertSame( 'Answer 1', $first['text'] );
		$this->assertFalse( $first['cached'] );
		$this->assertSame( 'Answer 1', $second['text'] );
		$this->assertTrue( $second['cached'] );
		$this->assertCount( 1, $this->sent, 'second call not sent' );
		$this->assertSame( 1, PGFW_AI_Client::usage()['requests'], 'cache hits use no tokens' );

		$rows = PGFW_AI_Log::recent();
		$this->assertSame( array( 'cached', 'ok' ), wp_list_pluck( $rows, 'status' ) );
		$this->assertSame( 'summary', $rows[1]['feature'] );
		$this->assertSame( '7', $rows[1]['object_id'] );
		$this->assertEqualsWithDelta( 0.2, (float) $rows[1]['cost'], 0.000001, '1M in × $0.10 + 0.2M out × $0.50' );

		PGFW_AI_Client::complete( array_merge( $request, array( 'prompt' => 'Something else' ) ) );
		PGFW_AI_Client::complete( array_merge( $request, array( 'cache' => false ) ) );
		$this->assertCount( 3, $this->sent );
		PGFW_AI_Client::clear_cache();
		PGFW_AI_Client::complete( $request );
		$this->assertCount( 4, $this->sent );
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'cache' => 0 ) ) );
		PGFW_AI_Client::complete( $request );
		$this->assertCount( 5, $this->sent );

		$totals = PGFW_AI_Log::totals( gmdate( 'Y-m-01 00:00:00' ) );
		$this->assertSame( 6, $totals['requests'] );
		$this->assertSame( 1, $totals['cached'] );
		$feature = PGFW_AI_Log::by_feature( '2000-01-01 00:00:00' );
		$this->assertSame( 'summary', $feature[0]['feature'] );
		$days = PGFW_AI_Log::by_day( 30 );
		$this->assertCount( 30, $days );
		$this->assertSame( 6000000, end( $days ) );
	}

	/**
	 * Failures and cap blocks are logged as errors.
	 */
	public function test_errors_logged() {
		$this->status = 529;
		PGFW_AI_Client::complete(
			array(
				'prompt'  => 'x',
				'feature' => 'translate',
			)
		);
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'monthly_cap' => 100 ) ) );
		PGFW_AI_Client::complete(
			array(
				'prompt'  => 'y',
				'feature' => 'translate',
			)
		);
		$rows = PGFW_AI_Log::recent();
		$this->assertSame( array( 'error', 'error' ), wp_list_pluck( $rows, 'status' ) );
		$this->assertStringContainsString( 'token limit', $rows[0]['error'] );
		$this->assertStringContainsString( 'Overloaded', $rows[1]['error'] );
	}

	/**
	 * Old rows are purged; prices match dated model IDs; unknown models cost 0.
	 */
	public function test_purge_and_prices() {
		global $wpdb;
		PGFW_AI_Log::add( array( 'feature' => 'old' ) );
		PGFW_AI_Log::add( array( 'feature' => 'new' ) );
		$wpdb->update( PGFW_AI_Log::table(), array( 'created_at' => '2020-01-01 00:00:00' ), array( 'feature' => 'old' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 1, PGFW_AI_Log::purge() );
		$this->assertSame( array( 'new' ), wp_list_pluck( PGFW_AI_Log::recent(), 'feature' ) );
		$this->assertEqualsWithDelta( 0.00225, PGFW_AI_Log::cost( 'gpt-5-mini-2026-08-07', 1000, 1000 ), 1e-9 );
		$this->assertEqualsWithDelta( 0.00225, PGFW_AI_Log::cost( 'gpt-5-mini', 1000, 1000 ), 1e-9, 'not gpt-5' );
		$this->assertSame( 0.0, PGFW_AI_Log::cost( 'my-local-llama', 1000, 1000 ) );
	}

	/**
	 * Prompt files, placeholders and the per-feature filter.
	 */
	public function test_prompts() {
		$prompt = PGFW_AI_Prompts::get( 'connection_test' );
		$this->assertStringContainsString( 'API connection', $prompt['system'] );
		$this->assertSame( 'Reply with the single word OK.', $prompt['prompt'] );
		$this->assertWPError( PGFW_AI_Prompts::get( 'nope' ) );
		$this->assertSame( 'Hi Ann, ', PGFW_AI_Prompts::fill( 'Hi {{ name }}, {{missing}}', array( 'name' => 'Ann' ) ) );
		add_filter(
			'pgfw_ai_prompt_connection_test',
			function ( $p ) {
				$p['prompt'] = 'Say YES.';
				return $p;
			}
		);
		$this->assertSame( 'Say YES.', PGFW_AI_Prompts::get( 'connection_test' )['prompt'] );
		PGFW_AI_Client::test();
		$this->assertSame( 'Say YES.', $this->sent[0]['messages'][0]['content'] );
	}

	/**
	 * Personal data is removed when the toggle is on; ordinary numbers stay.
	 */
	public function test_redaction() {
		$text = 'Mail jane.doe@example.com or call +44 20 7946 0958. Card 4111 1111 1111 1111, IBAN GB82 WEST 1234 5698 7654 32, IP 192.168.1.20. Price 19.99, year 2026, order #1234, due 2026-12-18.';
		$out  = PGFW_AI_Privacy::redact( $text );
		foreach ( array( '[EMAIL]', '[PHONE]', '[CARD]', '[IBAN]', '[IP]' ) as $placeholder ) {
			$this->assertStringContainsString( $placeholder, $out );
		}
		foreach ( array( 'jane.doe', '+44', '7946', '4111', 'WEST', '192.168' ) as $gone ) {
			$this->assertStringNotContainsString( $gone, $out );
		}
		foreach ( array( '19.99', 'year 2026', '#1234', '2026-12-18' ) as $kept ) {
			$this->assertStringContainsString( $kept, $out );
		}

		PGFW_AI_Client::complete( array( 'prompt' => 'Contact jane@example.com' ) );
		$this->assertSame( 'Contact jane@example.com', $this->sent[0]['messages'][0]['content'], 'off by default' );
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'redact_pii' => 1 ) ) );
		PGFW_AI_Client::complete( array( 'prompt' => 'Contact jane@example.com' ) );
		$this->assertSame( 'Contact [EMAIL]', $this->sent[1]['messages'][0]['content'] );
	}

	/**
	 * Privacy notice names the provider and mentions redaction only when on.
	 */
	public function test_privacy_notice() {
		$this->assertStringContainsString( 'Anthropic Claude', PGFW_AI_Privacy::notice_text() );
		$this->assertStringNotContainsString( 'removed', PGFW_AI_Privacy::notice_text() );
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'redact_pii' => 1 ) ) );
		$this->assertStringContainsString( 'removed', PGFW_AI_Privacy::notice_text() );
	}
}
