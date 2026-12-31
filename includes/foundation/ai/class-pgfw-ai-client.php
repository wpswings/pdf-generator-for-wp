<?php
/**
 * AI client: one call shape for OpenAI, Anthropic Claude, Google Gemini and OpenAI-compatible APIs.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Usage:
 *
 *     $result = PGFW_AI_Client::complete( array( 'system' => '…', 'prompt' => '…', 'feature' => 'summary' ) );
 *     if ( ! is_wp_error( $result ) ) { echo $result['text']; }
 *
 * A shared WP Swings AI layer can take over every call through the `pgfw_ai_shared_layer` filter;
 * otherwise the bundled HTTP client uses the site's own (BYOK) key. Both respect the monthly token cap.
 */
class PGFW_AI_Client {

	/**
	 * Settings option.
	 */
	const OPTION = 'pgfw_ai_settings';

	/**
	 * Monthly usage option.
	 */
	const USAGE = 'pgfw_ai_usage';

	/**
	 * Cache generation option (bumped to clear the cache).
	 */
	const CACHE_GEN = 'pgfw_ai_cache_gen';

	/**
	 * Anthropic API version header.
	 */
	const ANTHROPIC_VERSION = '2026-10-21';

	/**
	 * Providers.
	 *
	 * @return array id => label.
	 */
	public static function providers() {
		return array(
			'openai'     => 'OpenAI',
			'anthropic'  => 'Anthropic Claude',
			'gemini'     => 'Google Gemini',
			'compatible' => __( 'OpenAI-compatible (OpenRouter, Azure, local…)', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Suggested models per provider (any model ID can be typed in "Custom model").
	 *
	 * @return array provider => [ model id => label ].
	 */
	public static function models() {
		/**
		 * Filter the model list shown per provider.
		 *
		 * @since 1.7.0
		 * @param array $models provider => [ id => label ].
		 */
		return (array) apply_filters(
			'pgfw_ai_models',
			array(
				'openai'     => array(
					'gpt-5-mini'   => 'GPT-5 mini',
					'gpt-5'        => 'GPT-5',
					'gpt-4.1-mini' => 'GPT-4.1 mini',
				),
				'anthropic'  => array(
					'claude-opus-5-5'   => 'Claude Opus 5.5',
					'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
					'claude-haiku-5-5'  => 'Claude Haiku 5.5',
				),
				'gemini'     => array(
					'gemini-2.5-flash' => 'Gemini 2.5 Flash',
					'gemini-2.5-pro'   => 'Gemini 2.5 Pro',
				),
				'compatible' => array(),
			)
		);
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $raw Raw.
	 * @return array
	 */
	public static function sanitize( array $raw ) {
		$providers = self::providers();
		$provider  = isset( $raw['provider'] ) && isset( $providers[ $raw['provider'] ] ) ? $raw['provider'] : 'openai';
		$models    = self::models();
		$model     = isset( $raw['model'] ) ? sanitize_text_field( (string) $raw['model'] ) : '';
		if ( '' === $model || ( '__custom' !== $model && ! isset( $models[ $provider ][ $model ] ) ) ) {
			$model = ! empty( $models[ $provider ] ) ? (string) key( $models[ $provider ] ) : '__custom';
		}
		return array(
			'enabled'      => ! empty( $raw['enabled'] ),
			'provider'     => $provider,
			'model'        => $model,
			'custom_model' => isset( $raw['custom_model'] ) ? sanitize_text_field( (string) $raw['custom_model'] ) : '',
			'base_url'     => isset( $raw['base_url'] ) ? esc_url_raw( untrailingslashit( (string) $raw['base_url'] ) ) : '',
			'monthly_cap'  => isset( $raw['monthly_cap'] ) ? max( 0, (int) $raw['monthly_cap'] ) : 500000,
			'max_tokens'   => isset( $raw['max_tokens'] ) ? min( 64000, max( 256, (int) $raw['max_tokens'] ) ) : 8000,
			'timeout'      => isset( $raw['timeout'] ) ? min( 300, max( 10, (int) $raw['timeout'] ) ) : 90,
			'cache'        => array_key_exists( 'cache', $raw ) ? ! empty( $raw['cache'] ) : true,
			'cache_days'   => isset( $raw['cache_days'] ) ? min( 365, max( 1, (int) $raw['cache_days'] ) ) : 30,
			'redact_pii'   => ! empty( $raw['redact_pii'] ),
		);
	}

	/**
	 * Save settings.
	 *
	 * @param array $raw Raw.
	 * @return array Saved settings.
	 */
	public static function save( array $raw ) {
		$settings = self::sanitize( $raw );
		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	/**
	 * Model ID in use.
	 *
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function model( $settings = null ) {
		$settings = $settings ? $settings : self::settings();
		return '__custom' === $settings['model'] ? $settings['custom_model'] : $settings['model'];
	}

	/**
	 * Shared layer callable, if one is registered.
	 *
	 * @return callable|null
	 */
	public static function shared_layer() {
		/**
		 * Let a shared WP Swings AI layer handle requests. Return a callable that takes the request
		 * array and returns [ text, model, provider, input_tokens, output_tokens ] or WP_Error.
		 *
		 * @since 1.7.0
		 * @param callable|null $layer Layer.
		 */
		$layer = apply_filters( 'pgfw_ai_shared_layer', null );
		return is_callable( $layer ) ? $layer : null;
	}

	/**
	 * AI features can run: enabled and either a shared layer or a key + model.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		$settings = self::settings();
		if ( ! $settings['enabled'] ) {
			return false;
		}
		if ( self::shared_layer() ) {
			return true;
		}
		if ( '' === self::model( $settings ) || ( 'compatible' === $settings['provider'] && '' === $settings['base_url'] ) ) {
			return false;
		}
		return '' !== PGFW_AI_Key_Store::get( $settings['provider'] ) || 'compatible' === $settings['provider'];
	}

	/**
	 * This month's usage.
	 *
	 * @return array{month:string,input:int,output:int,requests:int}
	 */
	public static function usage() {
		$usage = get_option( self::USAGE, array() );
		$month = gmdate( 'Y-m' );
		if ( ! is_array( $usage ) || ! isset( $usage['month'] ) || $month !== $usage['month'] ) {
			return array(
				'month'    => $month,
				'input'    => 0,
				'output'   => 0,
				'requests' => 0,
			);
		}
		return array(
			'month'    => $month,
			'input'    => (int) $usage['input'],
			'output'   => (int) $usage['output'],
			'requests' => (int) $usage['requests'],
		);
	}

	/**
	 * Tokens left this month (null = no cap).
	 *
	 * @return int|null
	 */
	public static function remaining() {
		$cap = self::settings()['monthly_cap'];
		if ( ! $cap ) {
			return null;
		}
		$usage = self::usage();
		return max( 0, $cap - $usage['input'] - $usage['output'] );
	}

	/**
	 * Rough token estimate (4 characters per token).
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function estimate_tokens( $text ) {
		return (int) ceil( strlen( (string) $text ) / 4 );
	}

	/**
	 * Run one completion.
	 *
	 * Request keys: system, prompt (required), max_tokens (defaults to the setting),
	 * json (ask for a JSON object), feature (key for logs: summary, translate…),
	 * images (list of [ mime, data ] with base64 data, for vision models), cache, object_type, object_id,
	 * required (JSON key that must not be empty for the answer to be cached).
	 *
	 * @param array $request Request.
	 * @return array|WP_Error [ text, model, provider, input_tokens, output_tokens, stop ].
	 */
	public static function complete( array $request ) {
		$settings = self::settings();
		$request  = wp_parse_args(
			$request,
			array(
				'system'      => '',
				'prompt'      => '',
				'max_tokens'  => $settings['max_tokens'],
				'json'        => false,
				'feature'     => 'general',
				'cache'       => true,
				'images'      => array(),
				'required'    => '',
				'object_type' => '',
				'object_id'   => 0,
			)
		);
		/**
		 * Filter an AI request before it is sent.
		 *
		 * @since 1.7.0
		 * @param array $request Request.
		 */
		$request = (array) apply_filters( 'pgfw_ai_request', $request );
		if ( '' === trim( (string) $request['prompt'] ) ) {
			return new WP_Error( 'pgfw_ai_empty', __( 'Nothing to send to the AI.', 'pdf-generator-for-wp' ) );
		}
		if ( ! $settings['enabled'] ) {
			return new WP_Error( 'pgfw_ai_disabled', __( 'AI features are turned off. Turn them on in PDF Generator → AI.', 'pdf-generator-for-wp' ) );
		}
		if ( $settings['redact_pii'] ) {
			$request['system'] = PGFW_AI_Privacy::redact( (string) $request['system'] );
			$request['prompt'] = PGFW_AI_Privacy::redact( (string) $request['prompt'] );
		}
		if ( $request['json'] ) {
			$request['system'] = trim( $request['system'] . "\n\nRespond with one valid JSON object only, no code fences or other text." );
		}

		$layer     = self::shared_layer();
		$cache_key = $settings['cache'] && $request['cache'] ? self::cache_key( $request, $layer ? 'shared' : $settings['provider'], self::model( $settings ) ) : '';
		if ( '' !== $cache_key ) {
			$hit = get_transient( $cache_key );
			if ( is_array( $hit ) && ! self::is_usable( $hit, $request ) ) {
				delete_transient( $cache_key ); // A failed answer stored by an earlier version.
			} elseif ( is_array( $hit ) ) {
				$hit['cached'] = true;
				/**
				 * Fires when an AI answer is served from the cache (no tokens used).
				 *
				 * @since 1.7.0
				 * @param array $hit     Cached result.
				 * @param array $request Request.
				 */
				do_action( 'pgfw_ai_cache_hit', $hit, $request );
				return $hit;
			}
		}

		$remaining = self::remaining();
		if ( null !== $remaining ) {
			$needed = self::estimate_tokens( $request['system'] . $request['prompt'] ) + 1500 * count( (array) $request['images'] );
			if ( $remaining - $needed < 256 ) {
				$error = new WP_Error( 'pgfw_ai_cap_reached', __( 'The monthly AI token limit has been reached. Raise it in PDF Generator → AI or wait until next month.', 'pdf-generator-for-wp' ) );
				/** This action is documented in includes/foundation/ai/class-pgfw-ai-client.php */
				do_action( 'pgfw_ai_request_failed', $error, $request );
				return $error;
			}
			$request['max_tokens'] = min( (int) $request['max_tokens'], $remaining - $needed );
		}

		$result = $layer ? call_user_func( $layer, $request ) : self::send( $request, $settings );
		if ( is_wp_error( $result ) ) {
			/**
			 * Fires when an AI request fails.
			 *
			 * @since 1.7.0
			 * @param WP_Error $result  Error.
			 * @param array    $request Request.
			 */
			do_action( 'pgfw_ai_request_failed', $result, $request );
			return $result;
		}
		$result = wp_parse_args(
			(array) $result,
			array(
				'text'          => '',
				'model'         => self::model( $settings ),
				'provider'      => $layer ? 'shared' : $settings['provider'],
				'input_tokens'  => 0,
				'output_tokens' => 0,
				'stop'          => '',
			)
		);
		$result['cached'] = false;
		self::record( (int) $result['input_tokens'], (int) $result['output_tokens'] );
		if ( '' !== $cache_key && self::is_usable( $result, $request ) ) {
			set_transient( $cache_key, $result, $settings['cache_days'] * DAY_IN_SECONDS );
		}

		/**
		 * Fires after a successful AI request (used by the usage log).
		 *
		 * @since 1.7.0
		 * @param array $result  Result.
		 * @param array $request Request.
		 */
		do_action( 'pgfw_ai_request_completed', $result, $request );
		return $result;
	}

	/**
	 * Whether an answer is complete and in the asked format, so it may be cached.
	 *
	 * @param array $result  Result (text, stop).
	 * @param array $request Request (json, required).
	 * @return bool
	 */
	private static function is_usable( array $result, array $request ) {
		$text = isset( $result['text'] ) ? trim( (string) $result['text'] ) : '';
		$stop = isset( $result['stop'] ) ? strtolower( (string) $result['stop'] ) : '';
		if ( '' === $text || in_array( $stop, array( 'length', 'max_tokens', 'model_context_window_exceeded' ), true ) ) {
			return false; // Empty or cut off.
		}
		if ( empty( $request['json'] ) ) {
			return true;
		}
		$data = self::decode_json( $text );
		if ( null === $data ) {
			return false;
		}
		$key = (string) $request['required'];
		if ( '' === $key ) {
			return true;
		}
		$value = isset( $data[ $key ] ) ? $data[ $key ] : '';
		return is_array( $value ) ? array() !== $value : is_string( $value ) && '' !== trim( $value );
	}

	/**
	 * Run a completion and decode its JSON object.
	 *
	 * @param array $request Request (see complete()).
	 * @return array|WP_Error Decoded object, with the raw result under '_result'.
	 */
	public static function complete_json( array $request ) {
		$request['json'] = true;
		$result          = self::complete( $request );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$data = self::decode_json( $result['text'] );
		if ( null === $data ) {
			return new WP_Error( 'pgfw_ai_bad_json', __( 'The AI answer was not valid JSON. Please try again.', 'pdf-generator-for-wp' ) );
		}
		$data['_result'] = $result;
		return $data;
	}

	/**
	 * Decode a JSON object from model text (tolerates code fences and surrounding words).
	 *
	 * @param string $text Text.
	 * @return array|null
	 */
	public static function decode_json( $text ) {
		$text = trim( (string) $text );
		$text = (string) preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $text );
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) ) {
			$start = strpos( $text, '{' );
			$end   = strrpos( $text, '}' );
			if ( false !== $start && false !== $end && $end > $start ) {
				$data = json_decode( substr( $text, $start, $end - $start + 1 ), true );
			}
		}
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Send the connection test (never cached).
	 *
	 * @return array|WP_Error
	 */
	public static function test() {
		$prompt = PGFW_AI_Prompts::get( 'connection_test' );
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}
		return self::complete(
			array_merge(
				$prompt,
				array(
					'max_tokens' => 2048,
					'feature'    => 'test',
					'cache'      => false,
				)
			)
		);
	}

	/**
	 * Cache key: a hash of everything that shapes the answer.
	 *
	 * @param array  $request  Request.
	 * @param string $provider Provider.
	 * @param string $model    Model.
	 * @return string
	 */
	public static function cache_key( array $request, $provider, $model ) {
		$images = array();
		foreach ( isset( $request['images'] ) ? (array) $request['images'] : array() as $image ) {
			$images[] = md5( isset( $image['data'] ) ? (string) $image['data'] : '' );
		}
		$parts = array( (int) get_option( self::CACHE_GEN, 1 ), $provider, $model, $request['system'], $request['prompt'], (int) ! empty( $request['json'] ), $images );
		return 'pgfw_ai_' . substr( hash( 'sha256', (string) wp_json_encode( $parts ) ), 0, 40 );
	}

	/**
	 * Clear the answer cache (old entries are never read again and expire on their own).
	 *
	 * @return void
	 */
	public static function clear_cache() {
		update_option( self::CACHE_GEN, (int) get_option( self::CACHE_GEN, 1 ) + 1, false );
	}

	/**
	 * Add tokens to this month's counter.
	 *
	 * @param int $input  Input tokens.
	 * @param int $output Output tokens.
	 * @return void
	 */
	private static function record( $input, $output ) {
		$usage = self::usage();
		++$usage['requests'];
		$usage['input']  += max( 0, $input );
		$usage['output'] += max( 0, $output );
		update_option( self::USAGE, $usage, false );
	}

	/**
	 * Bundled HTTP client.
	 *
	 * @param array $request  Request.
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	private static function send( array $request, array $settings ) {
		$provider = $settings['provider'];
		$model    = self::model( $settings );
		$key      = PGFW_AI_Key_Store::get( $provider );
		if ( '' === $model ) {
			return new WP_Error( 'pgfw_ai_no_model', __( 'Choose an AI model in PDF Generator → AI.', 'pdf-generator-for-wp' ) );
		}
		if ( '' === $key && 'compatible' !== $provider ) {
			return new WP_Error( 'pgfw_ai_no_key', __( 'Add your AI provider API key in PDF Generator → AI.', 'pdf-generator-for-wp' ) );
		}
		$max     = (int) $request['max_tokens'];
		$headers = array( 'Content-Type' => 'application/json' );
		$images  = array();
		foreach ( isset( $request['images'] ) ? (array) $request['images'] : array() as $image ) {
			if ( isset( $image['mime'], $image['data'] ) && in_array( $image['mime'], array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
				$images[] = array(
					'mime' => (string) $image['mime'],
					'data' => (string) $image['data'],
				);
			}
		}
		switch ( $provider ) {
			case 'anthropic':
				$url                          = 'https://api.anthropic.com/v1/messages';
				$headers['x-api-key']         = $key;
				$headers['anthropic-version'] = self::ANTHROPIC_VERSION;
				$body                         = array(
					'model'      => $model,
					'max_tokens' => $max,
					'messages'   => array(
						array(
							'role'    => 'user',
							'content' => $request['prompt'],
						),
					),
				);
				if ( $images ) {
					$content = array();
					foreach ( $images as $image ) {
						$content[] = array(
							'type'   => 'image',
							'source' => array(
								'type'       => 'base64',
								'media_type' => $image['mime'],
								'data'       => $image['data'],
							),
						);
					}
					$content[]                       = array(
						'type' => 'text',
						'text' => $request['prompt'],
					);
					$body['messages'][0]['content'] = $content;
				}
				if ( '' !== $request['system'] ) {
					$body['system'] = $request['system'];
				}
				break;
			case 'gemini':
				$url                       = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
				$headers['x-goog-api-key'] = $key;
				$body                      = array(
					'contents'         => array(
						array(
							'role'  => 'user',
							'parts' => array_merge(
								array_map(
									function ( $image ) {
										return array(
											'inlineData' => array(
												'mimeType' => $image['mime'],
												'data'     => $image['data'],
											),
										);
									},
									$images
								),
								array( array( 'text' => $request['prompt'] ) )
							),
						),
					),
					'generationConfig' => array( 'maxOutputTokens' => $max ),
				);
				if ( '' !== $request['system'] ) {
					$body['systemInstruction'] = array( 'parts' => array( array( 'text' => $request['system'] ) ) );
				}
				if ( $request['json'] ) {
					$body['generationConfig']['responseMimeType'] = 'application/json';
				}
				break;
			default:
				$url = 'compatible' === $provider ? $settings['base_url'] . '/chat/completions' : 'https://api.openai.com/v1/chat/completions';
				if ( '' !== $key ) {
					$headers['Authorization'] = 'Bearer ' . $key;
				}
				$messages = array();
				if ( '' !== $request['system'] ) {
					$messages[] = array(
						'role'    => 'system',
						'content' => $request['system'],
					);
				}
				$user_content = $request['prompt'];
				if ( $images ) {
					$user_content = array(
						array(
							'type' => 'text',
							'text' => $request['prompt'],
						),
					);
					foreach ( $images as $image ) {
						$user_content[] = array(
							'type'      => 'image_url',
							'image_url' => array( 'url' => 'data:' . $image['mime'] . ';base64,' . $image['data'] ),
						);
					}
				}
				$messages[] = array(
					'role'    => 'user',
					'content' => $user_content,
				);
				$body       = array(
					'model'    => $model,
					'messages' => $messages,
				);
				$body[ 'openai' === $provider ? 'max_completion_tokens' : 'max_tokens' ] = $max;
				if ( $request['json'] ) {
					$body['response_format'] = array( 'type' => 'json_object' );
				}
		}

		/**
		 * Filter the HTTP request sent to the AI provider.
		 *
		 * @since 1.7.0
		 * @param array  $args     wp_remote_post() args.
		 * @param string $provider Provider.
		 * @param array  $request  Request.
		 */
		$args     = (array) apply_filters(
			'pgfw_ai_http_args',
			array(
				'timeout' => $settings['timeout'],
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			),
			$provider,
			$request
		);
		$response = wp_remote_post( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'pgfw_ai_http', $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? $data : array();
		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : ( isset( $data[0]['error']['message'] ) ? (string) $data[0]['error']['message'] : '' );
			/* translators: 1: HTTP status, 2: provider message */
			return new WP_Error( 'pgfw_ai_api', sprintf( __( 'The AI provider returned an error (HTTP %1$d): %2$s', 'pdf-generator-for-wp' ), $code, $message ? $message : __( 'no details', 'pdf-generator-for-wp' ) ), array( 'status' => $code ) );
		}
		$result = self::parse( $provider, $data );
		if ( 'refusal' === $result['stop'] || 'SAFETY' === $result['stop'] || 'content_filter' === $result['stop'] ) {
			return new WP_Error( 'pgfw_ai_refused', __( 'The AI declined this request.', 'pdf-generator-for-wp' ) );
		}
		if ( '' === trim( $result['text'] ) ) {
			return new WP_Error( 'pgfw_ai_empty_answer', __( 'The AI returned an empty answer. Try raising "Max output tokens" in PDF Generator → AI.', 'pdf-generator-for-wp' ) );
		}
		$result['model']    = isset( $data['model'] ) ? (string) $data['model'] : $model;
		$result['provider'] = $provider;
		return $result;
	}

	/**
	 * Read text, usage and stop reason from a provider response.
	 *
	 * @param string $provider Provider.
	 * @param array  $data     Decoded body.
	 * @return array
	 */
	public static function parse( $provider, array $data ) {
		$text = '';
		if ( 'anthropic' === $provider ) {
			foreach ( isset( $data['content'] ) ? (array) $data['content'] : array() as $block ) {
				if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
					$text .= $block['text'];
				}
			}
			return array(
				'text'          => $text,
				'input_tokens'  => isset( $data['usage']['input_tokens'] ) ? (int) $data['usage']['input_tokens'] : 0,
				'output_tokens' => isset( $data['usage']['output_tokens'] ) ? (int) $data['usage']['output_tokens'] : 0,
				'stop'          => isset( $data['stop_reason'] ) ? (string) $data['stop_reason'] : '',
			);
		}
		if ( 'gemini' === $provider ) {
			$candidate = isset( $data['candidates'][0] ) ? $data['candidates'][0] : array();
			foreach ( isset( $candidate['content']['parts'] ) ? (array) $candidate['content']['parts'] : array() as $part ) {
				if ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
					$text .= $part['text'];
				}
			}
			return array(
				'text'          => $text,
				'input_tokens'  => isset( $data['usageMetadata']['promptTokenCount'] ) ? (int) $data['usageMetadata']['promptTokenCount'] : 0,
				'output_tokens' => ( isset( $data['usageMetadata']['candidatesTokenCount'] ) ? (int) $data['usageMetadata']['candidatesTokenCount'] : 0 ) + ( isset( $data['usageMetadata']['thoughtsTokenCount'] ) ? (int) $data['usageMetadata']['thoughtsTokenCount'] : 0 ),
				'stop'          => isset( $candidate['finishReason'] ) ? (string) $candidate['finishReason'] : '',
			);
		}
		$choice = isset( $data['choices'][0] ) ? $data['choices'][0] : array();
		return array(
			'text'          => isset( $choice['message']['content'] ) ? (string) $choice['message']['content'] : '',
			'input_tokens'  => isset( $data['usage']['prompt_tokens'] ) ? (int) $data['usage']['prompt_tokens'] : 0,
			'output_tokens' => isset( $data['usage']['completion_tokens'] ) ? (int) $data['usage']['completion_tokens'] : 0,
			'stop'          => isset( $choice['finish_reason'] ) ? (string) $choice['finish_reason'] : '',
		);
	}
}
