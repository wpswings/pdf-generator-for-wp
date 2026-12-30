<?php
/**
 * AI test suite (WPS-8655): mock provider, cache hit/miss, token cap and prompt overrides.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Shared AI layer behaviour, run through PGFW_AI_Mock (real request building and response parsing, no network).
 */
class Test_PGFW_AI_Suite extends WP_UnitTestCase {

	/**
	 * Mock provider.
	 *
	 * @var PGFW_AI_Mock
	 */
	private $ai;

	/**
	 * Theme folder for prompt overrides.
	 *
	 * @var string
	 */
	private $theme_dir = '';

	/**
	 * Tear down.
	 */
	public function tear_down() {
		if ( $this->ai ) {
			$this->ai->stop();
		}
		if ( $this->theme_dir ) {
			array_map( 'unlink', glob( $this->theme_dir . '/pdf-generator-for-wp/ai-prompts/*' ) );
			rmdir( $this->theme_dir . '/pdf-generator-for-wp/ai-prompts' );
			rmdir( $this->theme_dir . '/pdf-generator-for-wp' );
			rmdir( $this->theme_dir );
			wp_set_template_globals();
		}
		parent::tear_down();
	}

	/**
	 * Count an action.
	 *
	 * @param string $hook Hook.
	 * @return object Counter with ->n and ->args.
	 */
	private function watch( $hook ) {
		$counter = (object) array(
			'n'    => 0,
			'args' => array(),
		);
		add_action(
			$hook,
			function () use ( $counter ) {
				++$counter->n;
				$counter->args[] = func_get_args();
			},
			10,
			2
		);
		return $counter;
	}

	/**
	 * The mock speaks every provider format; answers come from the queue, then rules, then the default.
	 */
	public function test_mock_each_provider() {
		$hosts = array(
			'openai'     => 'api.openai.com',
			'anthropic'  => 'api.anthropic.com',
			'gemini'     => 'generativelanguage.googleapis.com',
			'compatible' => 'llm.example.test',
		);
		foreach ( $hosts as $provider => $host ) {
			$this->ai = PGFW_AI_Mock::start( $provider, array( 'cache' => 0 ) );
			$this->ai->when( 'Title:', array( 'summary' => 'From rule' ) )->otherwise( 'Default text' )->reply( 'Queued text' );

			$first = PGFW_AI_Client::complete(
				array(
					'system' => 'Be brief.',
					'prompt' => 'Hello',
				)
			);
			$this->assertSame( 'Queued text', $first['text'], $provider );
			$this->assertSame( $provider, $first['provider'] );
			$this->assertSame( array( 10, 5 ), array( $first['input_tokens'], $first['output_tokens'] ) );
			$this->assertSame( $host, wp_parse_url( $this->ai->last()['url'], PHP_URL_HOST ) );
			$this->assertSame( 'Be brief.', $this->ai->last()['system'] );
			$this->assertSame( 'Hello', $this->ai->last()['prompt'] );

			$json = PGFW_AI_Client::complete_json( array( 'prompt' => "Title: Bees\nText" ) );
			$this->assertSame( 'From rule', $json['summary'], $provider );
			$this->assertStringContainsString( 'valid JSON object', $this->ai->last()['system'] );

			$this->assertSame( 'Default text', PGFW_AI_Client::complete( array( 'prompt' => 'Other' ) )['text'] );
			$this->assertSame( 3, $this->ai->count() );
			$this->assertSame( 3, PGFW_AI_Client::usage()['requests'] );
			$this->ai->stop();
		}
	}

	/**
	 * Provider errors become WP_Error; nothing is cached or counted.
	 */
	public function test_mock_errors() {
		$this->ai = PGFW_AI_Mock::start( 'anthropic' );
		$failed   = $this->watch( 'pgfw_ai_request_failed' );
		$request  = array( 'prompt' => 'Same question' );

		$this->ai->fail( 429, 'Slow down' );
		$error = PGFW_AI_Client::complete( $request );
		$this->assertSame( 'pgfw_ai_api', $error->get_error_code() );
		$this->assertSame( 429, $error->get_error_data()['status'] );
		$this->assertStringContainsString( 'Slow down', $error->get_error_message() );

		$this->ai->reply( new WP_Error( 'http_request_failed', 'Timed out' ) );
		$this->assertSame( 'pgfw_ai_http', PGFW_AI_Client::complete( $request )->get_error_code() );

		$this->ai->reply( '   ' );
		$this->assertSame( 'pgfw_ai_empty_answer', PGFW_AI_Client::complete( $request )->get_error_code() );

		$this->ai->reply( 'not json' );
		$this->assertSame( 'pgfw_ai_bad_json', PGFW_AI_Client::complete_json( array( 'prompt' => 'json please' ) )->get_error_code() );

		$this->assertSame( 3, $failed->n );
		$this->assertSame( 1, PGFW_AI_Client::usage()['requests'], 'only the answered (bad JSON) call used tokens' );
		$ok = PGFW_AI_Client::complete( $request );
		$this->assertFalse( $ok['cached'], 'failures are not cached' );
		$this->assertSame( 5, $this->ai->count() );
	}

	/**
	 * Failed answers (bad JSON, cut off, missing content) are not cached: the next try asks again (#242).
	 */
	public function test_failed_answers_are_not_cached() {
		$this->ai = PGFW_AI_Mock::start( 'openai' );
		$request  = array(
			'prompt'   => 'Write a cover',
			'required' => 'title',
		);
		$this->ai->reply( '{"title":"Cut o' );
		$this->assertSame( 'pgfw_ai_bad_json', PGFW_AI_Client::complete_json( $request )->get_error_code() );
		$this->ai->reply( array( 'title' => ' ' ) );
		$this->assertSame( ' ', PGFW_AI_Client::complete_json( $request )['title'] );
		$this->ai->reply( array( 'title' => 'Good' ) );
		$this->assertSame( 'Good', PGFW_AI_Client::complete_json( $request )['title'] );
		$this->assertSame( 3, $this->ai->count() );
		$this->assertTrue( PGFW_AI_Client::complete_json( $request )['_result']['cached'], 'good answers are cached' );

		// Cut off at the token limit.
		$stop  = 'length';
		$layer = function () use ( &$stop ) {
			return function () use ( &$stop ) {
				return array(
					'text' => 'Half a sent',
					'stop' => $stop,
				);
			};
		};
		add_filter( 'pgfw_ai_shared_layer', $layer );
		PGFW_AI_Client::complete( array( 'prompt' => 'Long text' ) );
		$this->assertFalse( PGFW_AI_Client::complete( array( 'prompt' => 'Long text' ) )['cached'] );
		$stop = 'stop';
		PGFW_AI_Client::complete( array( 'prompt' => 'Long text' ) );
		$this->assertTrue( PGFW_AI_Client::complete( array( 'prompt' => 'Long text' ) )['cached'] );
		remove_filter( 'pgfw_ai_shared_layer', $layer );

		// A bad answer cached by an earlier version is dropped.
		$stored = array(
			'system' => 'Respond with one valid JSON object only, no code fences or other text.',
			'prompt' => 'Old',
			'json'   => true,
		);
		$key    = PGFW_AI_Client::cache_key( $stored, 'openai', PGFW_AI_Client::model() );
		set_transient( $key, array( 'text' => '{"broken' ), HOUR_IN_SECONDS );
		$this->ai->reply( array( 'ok' => 1 ) );
		$this->assertSame( 1, PGFW_AI_Client::complete_json( array( 'prompt' => 'Old' ) )['ok'] );
	}

	/**
	 * Same request = cache hit (no call, no tokens, action fires); any change to what is sent = miss.
	 */
	public function test_cache_hit_and_miss() {
		$this->ai = PGFW_AI_Mock::start( 'openai', array( 'cache_days' => 7 ) );
		$hits     = $this->watch( 'pgfw_ai_cache_hit' );
		$base     = array(
			'system'  => 'S',
			'prompt'  => 'P',
			'feature' => 'summary',
		);

		$this->assertFalse( PGFW_AI_Client::complete( $base )['cached'] );
		$usage = PGFW_AI_Client::usage();
		$hit   = PGFW_AI_Client::complete( $base );
		$this->assertTrue( $hit['cached'] );
		$this->assertSame( 'Mock answer', $hit['text'] );
		$this->assertSame( 1, $this->ai->count() );
		$this->assertSame( 1, $hits->n );
		$this->assertSame( $usage, PGFW_AI_Client::usage(), 'hits use no tokens' );

		// Log keys are not part of what is sent: still a hit.
		$this->assertTrue( PGFW_AI_Client::complete( array_merge( $base, array( 'feature' => 'translate', 'object_id' => 9 ) ) )['cached'] );

		// Expiry follows the "cache days" setting.
		$key     = PGFW_AI_Client::cache_key( array_merge( $base, array( 'json' => false ) ), 'openai', PGFW_AI_Client::model() );
		$timeout = (int) get_option( '_transient_timeout_' . $key );
		$this->assertEqualsWithDelta( time() + 7 * DAY_IN_SECONDS, $timeout, 5 );

		$misses = array(
			'system' => array( 'system' => 'S2' ),
			'prompt' => array( 'prompt' => 'P2' ),
			'json'   => array( 'json' => true ),
			'image'  => array(
				'images' => array(
					array(
						'mime' => 'image/png',
						'data' => base64_encode( 'png-1' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					),
				),
			),
		);
		foreach ( $misses as $label => $change ) {
			$before = $this->ai->count();
			$this->ai->reply( 'json' === $label ? '{"a":1}' : 'Answer ' . $label );
			$this->assertFalse( PGFW_AI_Client::complete( array_merge( $base, $change ) )['cached'], $label );
			$this->assertSame( $before + 1, $this->ai->count(), $label );
		}
		$other_image = $misses['image'];
		$other_image['images'][0]['data'] = base64_encode( 'png-2' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertFalse( PGFW_AI_Client::complete( array_merge( $base, $other_image ) )['cached'], 'other image' );

		// Model and provider are part of the key.
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'model' => '__custom', 'custom_model' => 'my-model' ) ) );
		$this->assertFalse( PGFW_AI_Client::complete( $base )['cached'], 'model changed' );

		// Request opt-out: always sent, never stored.
		$count = $this->ai->count();
		PGFW_AI_Client::complete( array_merge( $base, array( 'prompt' => 'fresh', 'cache' => false ) ) );
		PGFW_AI_Client::complete( array_merge( $base, array( 'prompt' => 'fresh', 'cache' => false ) ) );
		$this->assertSame( $count + 2, $this->ai->count() );
		$this->assertFalse( PGFW_AI_Client::complete( array_merge( $base, array( 'prompt' => 'fresh' ) ) )['cached'], 'opt-out stored nothing' );

		// Clear cache: next call is a miss; setting off: never cached.
		PGFW_AI_Client::clear_cache();
		$this->assertFalse( PGFW_AI_Client::complete( $base )['cached'] );
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'cache' => 0 ) ) );
		$this->assertFalse( PGFW_AI_Client::complete( $base )['cached'] );
		$this->assertFalse( PGFW_AI_Client::complete( $base )['cached'] );
	}

	/**
	 * Changes made by pgfw_ai_request are what gets sent and cached.
	 */
	public function test_request_filter_and_cache() {
		$this->ai = PGFW_AI_Mock::start( 'gemini' );
		PGFW_AI_Client::complete( array( 'prompt' => 'Q' ) );
		$filter = function ( $request ) {
			$request['system'] = 'Answer in French.';
			return $request;
		};
		add_filter( 'pgfw_ai_request', $filter );
		$this->assertFalse( PGFW_AI_Client::complete( array( 'prompt' => 'Q' ) )['cached'], 'filtered request is a different request' );
		$this->assertSame( 'Answer in French.', $this->ai->last()['system'] );
		$this->assertTrue( PGFW_AI_Client::complete( array( 'prompt' => 'Q' ) )['cached'] );
		remove_filter( 'pgfw_ai_request', $filter );
	}

	/**
	 * Monthly token cap: no cap, output clamped to what is left, images reserved, 256-token floor, month rollover.
	 */
	public function test_token_cap() {
		$this->ai = PGFW_AI_Mock::start(
			'openai',
			array(
				'monthly_cap' => 0,
				'max_tokens'  => 8000,
				'cache'       => 0,
			)
		);
		$set_usage = function ( $tokens, $month = null ) {
			update_option(
				PGFW_AI_Client::USAGE,
				array(
					'month'    => $month ? $month : gmdate( 'Y-m' ),
					'input'    => $tokens,
					'output'   => 0,
					'requests' => 1,
				)
			);
		};
		$failed = $this->watch( 'pgfw_ai_request_failed' );

		// No cap.
		$set_usage( 10000000 );
		$this->assertNull( PGFW_AI_Client::remaining() );
		PGFW_AI_Client::complete( array( 'prompt' => 'abcd' ) );
		$this->assertSame( 8000, $this->ai->last()['max_tokens'] );

		// Cap: output limited to what is left after the prompt estimate (4 chars = 1 token).
		PGFW_AI_Client::save( array_merge( PGFW_AI_Client::settings(), array( 'monthly_cap' => 5000 ) ) );
		$set_usage( 1000 );
		PGFW_AI_Client::complete( array( 'prompt' => str_repeat( 'a', 400 ) ) );
		$this->assertSame( 3900, $this->ai->last()['max_tokens'] );
		$this->assertSame( 4000 - 15, PGFW_AI_Client::remaining(), 'mock usage 10 + 5 counted' );

		// Each image reserves 1500 tokens.
		$set_usage( 1000 );
		PGFW_AI_Client::complete(
			array(
				'prompt' => 'abcd',
				'images' => array(
					array(
						'mime' => 'image/png',
						'data' => 'AAAA',
					),
				),
			)
		);
		$this->assertSame( 4000 - 1 - 1500, $this->ai->last()['max_tokens'] );

		// Floor: at least 256 output tokens must fit.
		$set_usage( 5000 - 257 );
		PGFW_AI_Client::complete( array( 'prompt' => 'abcd' ) );
		$this->assertSame( 256, $this->ai->last()['max_tokens'] );
		$set_usage( 5000 - 256 );
		$calls = $this->ai->count();
		$error = PGFW_AI_Client::complete( array( 'prompt' => 'abcd' ) );
		$this->assertSame( 'pgfw_ai_cap_reached', $error->get_error_code() );
		$this->assertSame( $calls, $this->ai->count(), 'no call once the cap is reached' );
		$this->assertSame( 'pgfw_ai_cap_reached', $failed->args[0][0]->get_error_code() );
		$this->assertSame( 'pgfw_ai_cap_reached', PGFW_AI_Client::complete_json( array( 'prompt' => 'abcd' ) )->get_error_code() );

		// A smaller request max is kept.
		$set_usage( 0 );
		PGFW_AI_Client::complete(
			array(
				'prompt'     => 'abcd',
				'max_tokens' => 300,
			)
		);
		$this->assertSame( 300, $this->ai->last()['max_tokens'] );

		// Last month's usage does not count.
		$set_usage( 99999, '2000-01' );
		$this->assertSame( 5000, PGFW_AI_Client::remaining() );
		PGFW_AI_Client::complete( array( 'prompt' => 'abcd' ) );
		$this->assertSame( gmdate( 'Y-m' ), get_option( PGFW_AI_Client::USAGE )['month'] );
		$this->assertSame( 1, PGFW_AI_Client::usage()['requests'] );
	}

	/**
	 * A cached answer is still served when the cap is reached (it costs nothing).
	 */
	public function test_cache_hit_ignores_cap() {
		$this->ai = PGFW_AI_Mock::start( 'anthropic', array( 'monthly_cap' => 5000 ) );
		PGFW_AI_Client::complete( array( 'prompt' => 'Cached question' ) );
		update_option(
			PGFW_AI_Client::USAGE,
			array(
				'month'    => gmdate( 'Y-m' ),
				'input'    => 5000,
				'output'   => 0,
				'requests' => 9,
			)
		);
		$this->assertTrue( PGFW_AI_Client::complete( array( 'prompt' => 'Cached question' ) )['cached'] );
		$this->assertWPError( PGFW_AI_Client::complete( array( 'prompt' => 'New question' ) ) );
		$this->assertSame( 1, $this->ai->count() );
	}

	/**
	 * Every bundled prompt loads with a system and a user part, and fills its placeholders.
	 */
	public function test_bundled_prompts() {
		$files = glob( PDF_GENERATOR_FOR_WP_DIR_PATH . 'includes/foundation/ai/prompts/*.txt' );
		$this->assertGreaterThanOrEqual( 10, count( $files ) );
		foreach ( $files as $file ) {
			$feature = basename( $file, '.txt' );
			preg_match_all( '/\{\{\s*([a-z0-9_]+)\s*\}\}/i', (string) file_get_contents( $file ), $m ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$vars   = array_fill_keys( $m[1], 'VALUE-X' );
			$prompt = PGFW_AI_Prompts::get( $feature, $vars );
			$this->assertNotWPError( $prompt, $feature );
			$this->assertNotSame( '', $prompt['system'], $feature . ' system' );
			$this->assertNotSame( '', $prompt['prompt'], $feature . ' user' );
			$this->assertSame( 0, preg_match( '/\{\{\s*[a-z0-9_]+\s*\}\}/i', $prompt['system'] . $prompt['prompt'] ), $feature . ': placeholders filled (smart tags like {{site.name}} stay)' );
			if ( $m[1] ) {
				$this->assertStringContainsString( 'VALUE-X', $prompt['system'] . $prompt['prompt'], $feature );
			}
		}
		$this->assertSame( 'pgfw_ai_no_prompt', PGFW_AI_Prompts::get( 'no_such_feature' )->get_error_code() );
	}

	/**
	 * Placeholders: unknown ones are emptied, values are not expanded again, non-scalars are ignored.
	 */
	public function test_placeholders() {
		$this->assertSame( 'Hi Ann, !', PGFW_AI_Prompts::fill( 'Hi {{ name }}, {{missing}}!', array( 'name' => 'Ann' ) ) );
		$this->assertSame( 'T: {{secret}}', PGFW_AI_Prompts::fill( 'T: {{title}}', array( 'title' => '{{secret}}', 'secret' => 'leak' ) ) );
		$this->assertSame( 'A: ', PGFW_AI_Prompts::fill( 'A: {{list}}', array( 'list' => array( 1 ) ) ) );
	}

	/**
	 * Overrides: the pgfw_ai_prompt_{feature} filter and a theme file change what is sent to the provider.
	 */
	public function test_prompt_overrides() {
		$this->ai = PGFW_AI_Mock::start( 'anthropic', array( 'cache' => 0 ) );
		$send     = function () {
			$prompt = PGFW_AI_Prompts::get(
				'summary',
				array(
					'title'   => 'Bees',
					'content' => 'Bees pollinate.',
				)
			);
			PGFW_AI_Client::complete( array_merge( $prompt, array( 'feature' => 'summary' ) ) );
			return $this->ai->last();
		};
		$default  = $send();
		$this->assertStringContainsString( 'Bees pollinate.', $default['prompt'] );

		// Filter: receives the filled prompt and the vars; only its own feature.
		$seen   = null;
		$filter = function ( $prompt, $vars ) use ( &$seen ) {
			$seen             = $vars;
			$prompt['system'] = 'Custom system for ' . $vars['title'];
			return $prompt;
		};
		add_filter( 'pgfw_ai_prompt_summary', $filter, 10, 2 );
		$this->assertSame( 'Custom system for Bees', $send()['system'] );
		$this->assertSame( 'Bees', $seen['title'] );
		$this->assertNotSame( 'Custom system for Bees', PGFW_AI_Prompts::get( 'cover', array( 'title' => 'Bees' ) )['system'], 'other features untouched' );
		remove_filter( 'pgfw_ai_prompt_summary', $filter, 10 );

		// Theme file: wp-content/themes/<theme>/pdf-generator-for-wp/ai-prompts/summary.txt.
		$this->theme_dir = get_temp_dir() . 'pgfw-theme-' . wp_generate_password( 6, false );
		wp_mkdir_p( $this->theme_dir . '/pdf-generator-for-wp/ai-prompts' );
		file_put_contents( $this->theme_dir . '/pdf-generator-for-wp/ai-prompts/summary.txt', "Theme system.\n---USER---\nSummarise {{title}} for kids." ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$GLOBALS['wp_stylesheet_path'] = $this->theme_dir;
		$this->assertSame( $this->theme_dir . '/pdf-generator-for-wp/ai-prompts/summary.txt', PGFW_AI_Prompts::locate( 'summary' ) );
		$theme = $send();
		$this->assertSame( 'Theme system.', $theme['system'] );
		$this->assertSame( 'Summarise Bees for kids.', $theme['prompt'] );

		// The filter runs after the theme file.
		add_filter(
			'pgfw_ai_prompt_summary',
			function ( $prompt ) {
				$prompt['prompt'] .= ' Use 3 bullets.';
				return $prompt;
			}
		);
		$this->assertSame( 'Summarise Bees for kids. Use 3 bullets.', $send()['prompt'] );
	}
}
