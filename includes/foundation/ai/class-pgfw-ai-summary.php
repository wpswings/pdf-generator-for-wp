<?php
/**
 * AI Summary PDF: a one-page TL;DR + key points PDF of a post, from a front-end "Summary" button.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Flow: the button POSTs to pgfw/v2/ai/summary. A summary that is up to date is returned at once;
 * otherwise a background job is queued and the button polls the same endpoint until the PDF is ready.
 * A poll that finds the job still waiting after a few seconds runs it itself, so it never waits on cron.
 */
class PGFW_AI_Summary {

	/**
	 * Settings option.
	 */
	const OPTION = 'pgfw_ai_summary';

	/**
	 * Post meta with the current summary: [ hash, file_id ].
	 */
	const META = '_pgfw_ai_summary';

	/**
	 * Background job type.
	 */
	const JOB = 'ai_summary';

	/**
	 * Bump when the template or output changes, to rebuild summaries.
	 */
	const VERSION = '1';

	/**
	 * Seconds a queued job may wait before a poll runs it.
	 */
	const ASSIST_AFTER = 4;

	/**
	 * Seconds after which a running job is considered stuck.
	 */
	const STALE_AFTER = 180;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'pgfw_register_jobs', array( __CLASS__, 'register_job' ) );
		add_filter( 'the_content', array( __CLASS__, 'content_button' ), 25 );
		add_shortcode( 'pgfw_ai_summary', array( __CLASS__, 'shortcode' ) );
		add_action( 'save_post', array( __CLASS__, 'forget_state' ) );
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
		$types = isset( $raw['post_types'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $raw['post_types'] ), 'post_type_exists' ) ) : array( 'post' );
		$label = isset( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : '';
		return array(
			'enabled'       => ! empty( $raw['enabled'] ),
			'post_types'    => $types,
			'label'         => '' !== $label ? $label : __( 'AI summary (PDF)', 'pdf-generator-for-wp' ),
			'audience'      => isset( $raw['audience'] ) && 'logged_in' === $raw['audience'] ? 'logged_in' : 'everyone',
			'position'      => isset( $raw['position'] ) && in_array( $raw['position'], array( 'after_content', 'before_content', 'shortcode' ), true ) ? $raw['position'] : 'after_content',
			'max_chars'     => isset( $raw['max_chars'] ) ? min( 400000, max( 1000, (int) $raw['max_chars'] ) ) : 40000,
			'visitor_limit' => isset( $raw['visitor_limit'] ) ? max( 0, (int) $raw['visitor_limit'] ) : 10,
		);
	}

	/**
	 * Save settings.
	 *
	 * @param array $raw Raw.
	 * @return array
	 */
	public static function save( array $raw ) {
		$settings = self::sanitize( $raw );
		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	/**
	 * Register the background job.
	 *
	 * @return void
	 */
	public static function register_job() {
		PGFW_Job::register( self::JOB, array( __CLASS__, 'run_job' ) );
	}

	/**
	 * Register the REST route.
	 *
	 * @return void
	 */
	public static function register_route() {
		register_rest_route(
			'pgfw/v2',
			'/ai/summary',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'post_id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
				),
			)
		);
	}

	/**
	 * Whether the current visitor may summarise a post.
	 *
	 * @param int $post_id Post ID.
	 * @return true|WP_Error
	 */
	public static function can_summarize( $post_id ) {
		$settings = self::settings();
		$post     = get_post( $post_id );
		if ( ! $settings['enabled'] || ! PGFW_AI_Client::is_ready() ) {
			return new WP_Error( 'pgfw_ai_summary_off', __( 'AI summaries are not available.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		if ( ! $post || ! in_array( $post->post_type, $settings['post_types'], true ) ) {
			return new WP_Error( 'pgfw_ai_summary_post', __( 'This content cannot be summarised.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		$readable = is_post_publicly_viewable( $post ) ? ! post_password_required( $post ) : current_user_can( 'read_post', $post->ID );
		if ( ! $readable ) {
			return new WP_Error( 'pgfw_ai_summary_post', __( 'This content cannot be summarised.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		if ( 'logged_in' === $settings['audience'] && ! is_user_logged_in() ) {
			return new WP_Error( 'pgfw_ai_summary_login', __( 'Please log in to get the AI summary.', 'pdf-generator-for-wp' ), array( 'status' => 401 ) );
		}
		if ( class_exists( 'PGFW_Access' ) && ! PGFW_Access::can( $post->ID ) ) {
			return new WP_Error( 'pgfw_ai_summary_plan', __( 'Your plan does not include this content.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}

		/**
		 * Filter whether the current visitor may get the AI summary of a post.
		 *
		 * @since 1.7.0
		 * @param true|WP_Error $allowed Allowed.
		 * @param WP_Post       $post    Post.
		 */
		return apply_filters( 'pgfw_ai_summary_allowed', true, $post );
	}

	/**
	 * POST /pgfw/v2/ai/summary.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest( $request ) {
		$post_id = (int) $request['post_id'];
		$allowed = self::can_summarize( $post_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$result = self::request( $post_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * Get the summary of a post, starting or advancing its generation.
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error [ status ready, url, file_id, cached ] or [ status pending, retry_after ].
	 */
	public static function request( $post_id ) {
		$hash  = self::hash( $post_id );
		$ready = self::ready( $post_id, $hash );
		if ( $ready ) {
			$ready['cached'] = true;
			return $ready;
		}

		$state = self::state( $post_id );
		if ( $state && $hash === $state['hash'] ) {
			$age = time() - (int) $state['time'];
			if ( 'error' === $state['status'] ) {
				self::forget_state( $post_id );
				return new WP_Error( 'pgfw_ai_summary_failed', $state['error'], array( 'status' => 502 ) );
			}
			$run = ( 'pending' === $state['status'] && $age >= self::ASSIST_AFTER ) || ( 'running' === $state['status'] && $age >= self::STALE_AFTER );
			if ( ! $run ) {
				return self::pending();
			}
		} else {
			$limited = self::rate_limited();
			if ( is_wp_error( $limited ) ) {
				return $limited;
			}
			self::set_state( $post_id, $hash, 'pending' );
			if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() && PGFW_Job::dispatch(
				self::JOB,
				array(
					'post_id' => $post_id,
					'hash'    => $hash,
				)
			) ) {
				return self::pending();
			}
		}

		$built = self::build( $post_id, $hash );
		if ( is_wp_error( $built ) ) {
			self::forget_state( $post_id );
			return $built;
		}
		$ready = self::ready( $post_id, $hash );
		if ( ! $ready ) {
			return new WP_Error( 'pgfw_ai_summary_failed', __( 'The summary could not be created.', 'pdf-generator-for-wp' ), array( 'status' => 500 ) );
		}
		$ready['cached'] = false;
		return $ready;
	}

	/**
	 * Background job handler.
	 *
	 * @param array $payload post_id, hash.
	 * @return void
	 */
	public static function run_job( $payload ) {
		$post_id = isset( $payload['post_id'] ) ? (int) $payload['post_id'] : 0;
		$hash    = isset( $payload['hash'] ) ? (string) $payload['hash'] : '';
		$state   = self::state( $post_id );
		if ( ! $post_id || ! $state || $hash !== $state['hash'] || 'pending' !== $state['status'] ) {
			return; // Already done, picked up by a poll, or replaced.
		}
		self::build( $post_id, $hash );
	}

	/**
	 * Create the summary PDF (AI call, template, PDF) and remember it.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $hash    Content hash.
	 * @return int|WP_Error Generated-file ID.
	 */
	public static function build( $post_id, $hash ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'pgfw_ai_summary_post', __( 'This content cannot be summarised.', 'pdf-generator-for-wp' ) );
		}
		self::set_state( $post_id, $hash, 'running' );
		$summary = self::summarize( $post );
		if ( is_wp_error( $summary ) ) {
			self::set_state( $post_id, $hash, 'error', $summary->get_error_message() );
			return $summary;
		}
		$id = PGFW_Pdf_Service::generate_html(
			self::render( $post, $summary ),
			array(
				/* translators: %s: post title */
				'title'       => sprintf( __( '%s – summary', 'pdf-generator-for-wp' ), get_the_title( $post ) ),
				'filename'    => sanitize_title( get_the_title( $post ) ) . '-summary',
				'object_type' => 'ai_summary',
				'object_id'   => $post->ID,
				'owner_id'    => 0,
			)
		);
		if ( is_wp_error( $id ) ) {
			self::set_state( $post_id, $hash, 'error', $id->get_error_message() );
			return $id;
		}
		$old = get_post_meta( $post->ID, self::META, true );
		if ( is_array( $old ) && ! empty( $old['file_id'] ) && (int) $old['file_id'] !== (int) $id ) {
			PGFW_Generated_Files::delete( (int) $old['file_id'] );
		}
		update_post_meta(
			$post->ID,
			self::META,
			array(
				'hash'    => $hash,
				'file_id' => (int) $id,
				'time'    => time(),
			)
		);
		self::forget_state( $post->ID );

		/**
		 * Fires after an AI summary PDF is created.
		 *
		 * @since 1.7.0
		 * @param int     $id      Generated-file ID.
		 * @param WP_Post $post    Post.
		 * @param array   $summary tldr, key_points, takeaway.
		 */
		do_action( 'pgfw_ai_summary_generated', (int) $id, $post, $summary );
		return (int) $id;
	}

	/**
	 * Ask the AI for the summary.
	 *
	 * @param WP_Post $post Post.
	 * @return array|WP_Error tldr, key_points, takeaway.
	 */
	public static function summarize( $post ) {
		$prompt = PGFW_AI_Prompts::get(
			'summary',
			array(
				'title'   => wp_strip_all_tags( get_the_title( $post ) ),
				'content' => self::content( $post ),
			)
		);
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}
		$data = PGFW_AI_Client::complete_json(
			array_merge(
				$prompt,
				array(
					'feature'     => 'summary',
					'object_type' => 'post',
					'object_id'   => $post->ID,
				)
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$summary = array(
			'tldr'       => isset( $data['tldr'] ) && is_string( $data['tldr'] ) ? sanitize_textarea_field( $data['tldr'] ) : '',
			'key_points' => array(),
			'takeaway'   => isset( $data['takeaway'] ) && is_string( $data['takeaway'] ) ? sanitize_textarea_field( $data['takeaway'] ) : '',
		);
		foreach ( isset( $data['key_points'] ) ? (array) $data['key_points'] : array() as $point ) {
			if ( is_string( $point ) && '' !== trim( $point ) && count( $summary['key_points'] ) < 8 ) {
				$summary['key_points'][] = sanitize_textarea_field( $point );
			}
		}
		if ( '' === $summary['tldr'] ) {
			return new WP_Error( 'pgfw_ai_bad_json', __( 'The AI answer did not contain a summary. Please try again.', 'pdf-generator-for-wp' ) );
		}

		/**
		 * Filter the summary before it is rendered.
		 *
		 * @since 1.7.0
		 * @param array   $summary tldr, key_points, takeaway.
		 * @param WP_Post $post    Post.
		 */
		return (array) apply_filters( 'pgfw_ai_summary_data', $summary, $post );
	}

	/**
	 * Plain text of a post, limited to the "max characters" setting.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function content( $post ) {
		$text = do_blocks( strip_shortcodes( (string) $post->post_content ) );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		$max  = self::settings()['max_chars'];
		if ( mb_strlen( $text ) > $max ) {
			$text = mb_substr( $text, 0, $max ) . ' […]';
		}

		/**
		 * Filter the text sent to the AI for a summary.
		 *
		 * @since 1.7.0
		 * @param string  $text Text.
		 * @param WP_Post $post Post.
		 */
		return (string) apply_filters( 'pgfw_ai_summary_content', $text, $post );
	}

	/**
	 * Render the summary template.
	 *
	 * @param WP_Post $post    Post.
	 * @param array   $summary Summary.
	 * @return string
	 */
	public static function render( $post, array $summary ) {
		$template  = locate_template( 'pdf-generator-for-wp/ai/summary.php' );
		$template  = '' !== $template ? $template : __DIR__ . '/templates/summary.php';
		$site      = get_bloginfo( 'name' );
		$date      = wp_date( get_option( 'date_format' ) );
		$permalink = get_permalink( $post );
		ob_start();
		include $template;
		$html = (string) ob_get_clean();

		/**
		 * Filter the summary PDF HTML.
		 *
		 * @since 1.7.0
		 * @param string  $html    HTML.
		 * @param WP_Post $post    Post.
		 * @param array   $summary Summary.
		 */
		return (string) apply_filters( 'pgfw_ai_summary_html', $html, $post, $summary );
	}

	/**
	 * Hash of everything that changes the summary.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function hash( $post_id ) {
		$post   = get_post( $post_id );
		$prompt = PGFW_AI_Prompts::locate( 'summary' );
		return md5(
			implode(
				'|',
				array(
					self::VERSION,
					$post ? $post->post_modified_gmt : '',
					$post ? md5( $post->post_title . $post->post_content ) : '',
					PGFW_AI_Client::settings()['provider'],
					PGFW_AI_Client::model(),
					'' !== $prompt ? md5_file( $prompt ) : '',
				)
			)
		);
	}

	/**
	 * Ready response when the stored summary matches the hash.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $hash    Hash.
	 * @return array|null
	 */
	private static function ready( $post_id, $hash ) {
		$meta = get_post_meta( $post_id, self::META, true );
		if ( ! is_array( $meta ) || empty( $meta['file_id'] ) || ! isset( $meta['hash'] ) || ! hash_equals( (string) $meta['hash'], (string) $hash ) ) {
			return null;
		}
		$row = PGFW_Generated_Files::get( (int) $meta['file_id'] );
		if ( ! $row || ! is_readable( $row['path'] ) ) {
			return null;
		}
		return array(
			'status'  => 'ready',
			'file_id' => (int) $meta['file_id'],
			'url'     => self::download_url( (int) $meta['file_id'] ),
		);
	}

	/**
	 * Short-lived signed download link that works without login.
	 *
	 * @param int $file_id Generated-file ID.
	 * @return string
	 */
	public static function download_url( $file_id ) {
		return PGFW_Signed_Links::url(
			'file',
			$file_id,
			array(
				'mode' => 'download',
				'ttl'  => 15 * MINUTE_IN_SECONDS,
				'user' => 0,
				'ip'   => false,
			)
		);
	}

	/**
	 * Pending response.
	 *
	 * @return array
	 */
	private static function pending() {
		return array(
			'status'      => 'pending',
			'retry_after' => 3,
		);
	}

	/**
	 * Visitors (not editors) may start only N new summaries per hour per IP.
	 *
	 * @return true|WP_Error
	 */
	private static function rate_limited() {
		$limit = self::settings()['visitor_limit'];
		if ( ! $limit || current_user_can( 'edit_posts' ) ) {
			return true;
		}
		$ip    = class_exists( 'PGFW_Watermark' ) ? PGFW_Watermark::client_ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		$key   = 'pgfw_ai_sum_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error( 'pgfw_ai_summary_rate', __( 'Too many summary requests. Please try again later.', 'pdf-generator-for-wp' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Generation state of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null hash, status (pending|running|error), time, error.
	 */
	private static function state( $post_id ) {
		$state = get_transient( 'pgfw_ai_sum_' . (int) $post_id );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Store the generation state.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $hash    Hash.
	 * @param string $status  Status.
	 * @param string $error   Error message.
	 * @return void
	 */
	private static function set_state( $post_id, $hash, $status, $error = '' ) {
		set_transient(
			'pgfw_ai_sum_' . (int) $post_id,
			array(
				'hash'   => $hash,
				'status' => $status,
				'time'   => time(),
				'error'  => $error,
			),
			HOUR_IN_SECONDS
		);
	}

	/**
	 * Forget the generation state (also on post save).
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function forget_state( $post_id ) {
		delete_transient( 'pgfw_ai_sum_' . (int) $post_id );
	}

	/**
	 * Button markup.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $label   Label.
	 * @return string
	 */
	public static function button( $post_id, $label = '' ) {
		$settings = self::settings();
		self::enqueue();
		return sprintf(
			'<div class="pgfw-ai-summary" style="margin:1em 0;"><button type="button" class="pgfw-ai-summary-button wp-element-button" data-post="%1$d">%2$s</button> <span class="pgfw-ai-summary-status" aria-live="polite" style="margin-left:.5em;font-size:.9em;"></span></div>',
			(int) $post_id,
			esc_html( '' !== $label ? $label : $settings['label'] )
		);
	}

	/**
	 * Whether the button should show for a post to the current visitor.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function show_for( $post_id ) {
		$settings = self::settings();
		if ( ! $settings['enabled'] || ! in_array( get_post_type( $post_id ), $settings['post_types'], true ) || ! PGFW_AI_Client::is_ready() ) {
			return false;
		}
		if ( 'logged_in' === $settings['audience'] && ! is_user_logged_in() ) {
			return false;
		}
		return ! class_exists( 'PGFW_Access' ) || PGFW_Access::can( $post_id );
	}

	/**
	 * Add the button before or after the content of a single post.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function content_button( $content ) {
		$settings = self::settings();
		if ( 'shortcode' === $settings['position'] || ! is_singular() || ! in_the_loop() || ! is_main_query() || ! self::show_for( get_the_ID() ) ) {
			return $content;
		}
		$button = self::button( get_the_ID() );
		return 'before_content' === $settings['position'] ? $button . $content : $content . $button;
	}

	/**
	 * [pgfw_ai_summary id="" label=""].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts    = shortcode_atts(
			array(
				'id'    => 0,
				'label' => '',
			),
			$atts,
			'pgfw_ai_summary'
		);
		$post_id = $atts['id'] ? (int) $atts['id'] : (int) get_the_ID();
		return $post_id && self::show_for( $post_id ) ? self::button( $post_id, sanitize_text_field( $atts['label'] ) ) : '';
	}

	/**
	 * Front-end script.
	 *
	 * @return void
	 */
	private static function enqueue() {
		if ( wp_script_is( 'pgfw-ai-summary', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script( 'pgfw-ai-summary', plugins_url( 'assets/summary.js', __FILE__ ), array(), PDF_GENERATOR_FOR_WP_VERSION, true );
		wp_add_inline_script(
			'pgfw-ai-summary',
			'window.pgfwAiSummary = ' . wp_json_encode(
				array(
					'endpoint' => rest_url( 'pgfw/v2/ai/summary' ),
					'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
					'timeout'  => 180,
					'i18n'     => array(
						'working' => __( 'Summarising…', 'pdf-generator-for-wp' ),
						'wait'    => __( 'The AI is reading the article. This can take up to a minute.', 'pdf-generator-for-wp' ),
						'failed'  => __( 'The summary could not be created. Please try again.', 'pdf-generator-for-wp' ),
						'slow'    => __( 'This is taking longer than expected. Please try again in a minute.', 'pdf-generator-for-wp' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
