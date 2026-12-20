<?php
/**
 * Mock AI provider for tests (WPS-8655).
 *
 * Answers the real HTTP calls of PGFW_AI_Client in each provider's own response format, so tests cover the
 * request building and response parsing too, with no network and no key.
 *
 * Usage:
 *   $ai = PGFW_AI_Mock::start( 'anthropic' );        // settings + key + HTTP mock
 *   $ai->reply( 'Hello' );                            // next answer (queue); also arrays (sent as JSON) and callables
 *   $ai->when( 'Title:', array( 'summary' => 'x' ) ); // answer when the prompt contains a text
 *   $ai->fail( 429, 'Slow down' );                    // next call fails with an HTTP error
 *   $ai->calls();                                     // [ url, headers, body, system, prompt, max_tokens ] per call
 *   $ai->stop();
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Mock AI provider.
 */
class PGFW_AI_Mock {

	/**
	 * Provider being mocked.
	 *
	 * @var string
	 */
	public $provider;

	/**
	 * Queued answers.
	 *
	 * @var array
	 */
	private $queue = array();

	/**
	 * Answers by prompt text.
	 *
	 * @var array
	 */
	private $rules = array();

	/**
	 * Default answer.
	 *
	 * @var mixed
	 */
	private $default = 'Mock answer';

	/**
	 * Recorded calls.
	 *
	 * @var array
	 */
	private $calls = array();

	/**
	 * Tokens reported per answer.
	 *
	 * @var array
	 */
	public $usage = array( 10, 5 );

	/**
	 * Set up a provider and start answering.
	 *
	 * @param string $provider openai, anthropic, gemini or compatible.
	 * @param array  $settings Extra AI settings.
	 * @return self
	 */
	public static function start( $provider = 'openai', array $settings = array() ) {
		foreach ( array( PGFW_AI_Client::OPTION, PGFW_AI_Client::USAGE, PGFW_AI_Key_Store::OPTION ) as $option ) {
			delete_option( $option );
		}
		PGFW_AI_Client::save(
			array_merge(
				array(
					'enabled'  => 1,
					'provider' => $provider,
				),
				'compatible' === $provider ? array(
					'base_url'     => 'https://llm.example.test/v1',
					'model'        => '__custom',
					'custom_model' => 'mock-model',
				) : array(),
				$settings
			)
		);
		PGFW_AI_Key_Store::set( $provider, 'sk-mock-' . $provider . '-0000' );
		PGFW_AI_Client::clear_cache();
		$mock           = new self();
		$mock->provider = $provider;
		add_filter( 'pre_http_request', array( $mock, 'handle' ), 10, 3 );
		return $mock;
	}

	/**
	 * Stop answering.
	 *
	 * @return void
	 */
	public function stop() {
		remove_filter( 'pre_http_request', array( $this, 'handle' ), 10 );
	}

	/**
	 * Queue an answer (string, array sent as JSON, callable( $call ) or WP_Error).
	 *
	 * @param mixed $answer Answer.
	 * @return self
	 */
	public function reply( $answer ) {
		$this->queue[] = $answer;
		return $this;
	}

	/**
	 * Answer when the system or user prompt contains a text.
	 *
	 * @param string $needle Text.
	 * @param mixed  $answer Answer.
	 * @return self
	 */
	public function when( $needle, $answer ) {
		$this->rules[ $needle ] = $answer;
		return $this;
	}

	/**
	 * Answer used when nothing else matches.
	 *
	 * @param mixed $answer Answer.
	 * @return self
	 */
	public function otherwise( $answer ) {
		$this->default = $answer;
		return $this;
	}

	/**
	 * Queue an HTTP error.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Provider message.
	 * @return self
	 */
	public function fail( $status = 500, $message = 'Mock failure' ) {
		$this->queue[] = array( '__status' => (int) $status, '__message' => $message );
		return $this;
	}

	/**
	 * Recorded calls.
	 *
	 * @return array
	 */
	public function calls() {
		return $this->calls;
	}

	/**
	 * Number of calls.
	 *
	 * @return int
	 */
	public function count() {
		return count( $this->calls );
	}

	/**
	 * Last call.
	 *
	 * @return array|null
	 */
	public function last() {
		return $this->calls ? end( $this->calls ) : null;
	}

	/**
	 * Answer an HTTP request to a provider.
	 *
	 * @param mixed  $pre  Pre.
	 * @param array  $args Args.
	 * @param string $url  URL.
	 * @return mixed
	 */
	public function handle( $pre, $args, $url ) {
		$hosts = array( 'api.openai.com', 'api.anthropic.com', 'generativelanguage.googleapis.com', 'llm.example.test' );
		if ( ! in_array( wp_parse_url( $url, PHP_URL_HOST ), $hosts, true ) ) {
			return $pre;
		}
		$body = json_decode( (string) $args['body'], true );
		$call = array_merge(
			array(
				'url'     => $url,
				'headers' => $args['headers'],
				'body'    => $body,
			),
			$this->read( $body )
		);

		$this->calls[] = $call;
		$answer        = $this->pick( $call );
		if ( is_callable( $answer ) && ! is_string( $answer ) ) {
			$answer = call_user_func( $answer, $call );
		}
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( is_array( $answer ) && isset( $answer['__status'] ) ) {
			return $this->http( $answer['__status'], array( 'error' => array( 'message' => $answer['__message'] ) ) );
		}
		$text = is_array( $answer ) ? wp_json_encode( $answer ) : (string) $answer;
		return $this->http( 200, $this->format( $text ) );
	}

	/**
	 * Pick the answer for a call.
	 *
	 * @param array $call Call.
	 * @return mixed
	 */
	private function pick( array $call ) {
		if ( $this->queue ) {
			return array_shift( $this->queue );
		}
		foreach ( $this->rules as $needle => $answer ) {
			if ( false !== strpos( $call['system'] . "\n" . $call['prompt'], $needle ) ) {
				return $answer;
			}
		}
		return $this->default;
	}

	/**
	 * System prompt, user prompt and token limit of a provider request body.
	 *
	 * @param array $body Body.
	 * @return array
	 */
	private function read( $body ) {
		$system = '';
		$prompt = '';
		$max    = 0;
		$text   = function ( $content ) {
			if ( is_string( $content ) ) {
				return $content;
			}
			$out = '';
			foreach ( (array) $content as $part ) {
				$out .= isset( $part['text'] ) ? $part['text'] : '';
			}
			return $out;
		};
		if ( 'anthropic' === $this->provider ) {
			$system = isset( $body['system'] ) ? $text( $body['system'] ) : '';
			$prompt = $text( $body['messages'][0]['content'] );
			$max    = (int) $body['max_tokens'];
		} elseif ( 'gemini' === $this->provider ) {
			$system = isset( $body['systemInstruction'] ) ? $text( $body['systemInstruction']['parts'] ) : '';
			$prompt = $text( $body['contents'][0]['parts'] );
			$max    = (int) $body['generationConfig']['maxOutputTokens'];
		} else {
			foreach ( $body['messages'] as $message ) {
				if ( 'system' === $message['role'] ) {
					$system = $text( $message['content'] );
				} else {
					$prompt = $text( $message['content'] );
				}
			}
			$max = (int) ( isset( $body['max_completion_tokens'] ) ? $body['max_completion_tokens'] : $body['max_tokens'] );
		}
		return array(
			'system'     => $system,
			'prompt'     => $prompt,
			'max_tokens' => $max,
		);
	}

	/**
	 * A provider response with this text.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	private function format( $text ) {
		list( $in, $out ) = $this->usage;
		if ( 'anthropic' === $this->provider ) {
			return array(
				'model'       => 'mock-model',
				'content'     => array(
					array(
						'type' => 'text',
						'text' => $text,
					),
				),
				'stop_reason' => 'end_turn',
				'usage'       => array(
					'input_tokens'  => $in,
					'output_tokens' => $out,
				),
			);
		}
		if ( 'gemini' === $this->provider ) {
			return array(
				'candidates'    => array(
					array(
						'content'      => array( 'parts' => array( array( 'text' => $text ) ) ),
						'finishReason' => 'STOP',
					),
				),
				'usageMetadata' => array(
					'promptTokenCount'     => $in,
					'candidatesTokenCount' => $out,
				),
			);
		}
		return array(
			'model'   => 'mock-model',
			'choices' => array(
				array(
					'message'       => array( 'content' => $text ),
					'finish_reason' => 'stop',
				),
			),
			'usage'   => array(
				'prompt_tokens'     => $in,
				'completion_tokens' => $out,
			),
		);
	}

	/**
	 * HTTP response array.
	 *
	 * @param int   $status Status.
	 * @param array $body   Body.
	 * @return array
	 */
	private function http( $status, array $body ) {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}
}
