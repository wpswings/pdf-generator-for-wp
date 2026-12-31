<?php
/**
 * Chat with PDF: visitors ask questions about a flipbook or a PDF and get answers with page references.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The PDF is indexed once (PGFW_PDF_Index). A question finds the best passages with BM25, and AI writes the answer
 * from those passages only. Without AI, the best passages are shown instead.
 */
class PGFW_AI_Chat {

	/**
	 * Settings option.
	 */
	const OPTION = 'pgfw_ai_chat';

	/**
	 * Post meta: chat on for this flipbook / PDF.
	 */
	const ENABLED = '_pgfw_chat_enabled';

	/**
	 * AJAX action (rebuild index).
	 */
	const AJAX = 'pgfw_pdf_index';

	/**
	 * Background job type.
	 */
	const JOB = 'pdf_index';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'pgfw_register_jobs', array( __CLASS__, 'register_job' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ), 10, 2 );
		add_action( 'save_post_flipbook', array( __CLASS__, 'save_meta_box' ), 20 );
		add_action( 'edit_attachment', array( __CLASS__, 'save_meta_box' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_shortcode( 'pgfw_pdf_chat', array( __CLASS__, 'shortcode' ) );
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'after_flipbook' ), 10, 3 );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor' ) );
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
		$title   = isset( $raw['title'] ) ? sanitize_text_field( (string) $raw['title'] ) : '';
		$welcome = isset( $raw['welcome'] ) ? sanitize_text_field( (string) $raw['welcome'] ) : '';
		return array(
			'enabled'       => ! empty( $raw['enabled'] ),
			'auto'          => ! isset( $raw['auto'] ) || ! empty( $raw['auto'] ),
			'title'         => '' !== $title ? $title : __( 'Ask this document', 'pdf-generator-for-wp' ),
			'welcome'       => '' !== $welcome ? $welcome : __( 'Ask a question and I will answer from this document, with page numbers.', 'pdf-generator-for-wp' ),
			'audience'      => isset( $raw['audience'] ) && 'logged_in' === $raw['audience'] ? 'logged_in' : 'everyone',
			'visitor_limit' => isset( $raw['visitor_limit'] ) ? max( 0, (int) $raw['visitor_limit'] ) : 30,
			'sources'       => isset( $raw['sources'] ) ? min( 8, max( 1, (int) $raw['sources'] ) ) : 4,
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
	 * Document type of a post (flipbook, attachment or '').
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	public static function type_of( $id ) {
		$type = get_post_type( $id );
		if ( 'flipbook' === $type ) {
			return 'flipbook';
		}
		return 'attachment' === $type && 'application/pdf' === get_post_mime_type( $id ) ? 'attachment' : '';
	}

	/**
	 * Whether visitors can chat with a document.
	 *
	 * @param int $id Post ID.
	 * @return true|WP_Error
	 */
	public static function can_chat( $id ) {
		$settings = self::settings();
		$type     = self::type_of( $id );
		if ( ! $settings['enabled'] || ! $type || ! get_post_meta( $id, self::ENABLED, true ) ) {
			return new WP_Error( 'pgfw_chat_off', __( 'Questions are not available for this document.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		if ( 'flipbook' === $type && 'publish' !== get_post_status( $id ) && ! current_user_can( 'read_post', $id ) ) {
			return new WP_Error( 'pgfw_chat_off', __( 'Questions are not available for this document.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		// The page a PDF was uploaded to: a private or password-protected page also locks its PDFs.
		$parent = 'attachment' === $type ? (int) wp_get_post_parent_id( $id ) : 0;
		if ( 'attachment' === $type && ! is_post_status_viewable( (string) get_post_status( $id ) ) && ! current_user_can( 'read_post', $id ) ) {
			return new WP_Error( 'pgfw_chat_off', __( 'Questions are not available for this document.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		foreach ( array_filter( array( (int) $id, $parent ) ) as $locked ) {
			if ( post_password_required( $locked ) && ! current_user_can( 'edit_post', $locked ) ) {
				return new WP_Error( 'pgfw_chat_password', __( 'Enter the password of this document to ask questions.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
			}
		}
		if ( 'logged_in' === $settings['audience'] && ! is_user_logged_in() ) {
			return new WP_Error( 'pgfw_chat_login', __( 'Please log in to ask questions.', 'pdf-generator-for-wp' ), array( 'status' => 401 ) );
		}
		if ( class_exists( 'PGFW_Access' ) && ( ! PGFW_Access::can( $id ) || ( $parent && ! PGFW_Access::can( $parent ) ) ) ) {
			return new WP_Error( 'pgfw_chat_plan', __( 'Your plan does not include this document.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		if ( 'flipbook' === $type && class_exists( 'PGFW_Flipbook_Tools' ) && PGFW_Flipbook_Tools::gated( $id ) ) {
			return new WP_Error( 'pgfw_chat_gated', __( 'Leave your email address to read this flipbook and ask questions.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) );
		}
		$status = PGFW_PDF_Index::status( $id );
		if ( ! $status || 'ok' !== $status['status'] ) {
			return new WP_Error( 'pgfw_chat_index', __( 'This document is not ready for questions yet.', 'pdf-generator-for-wp' ), array( 'status' => 409 ) );
		}

		/**
		 * Filter whether the current visitor may ask questions about a document.
		 *
		 * @since 1.7.0
		 * @param true|WP_Error $allowed Allowed.
		 * @param int           $id      Flipbook or attachment ID.
		 */
		return apply_filters( 'pgfw_chat_allowed', true, (int) $id );
	}

	/**
	 * REST route.
	 *
	 * @return void
	 */
	public static function register_route() {
		register_rest_route(
			'pgfw/v2',
			'/chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'       => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'question' => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 2,
						'maxLength' => 500,
					),
				),
			)
		);
	}

	/**
	 * POST /pgfw/v2/chat.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest( $request ) {
		$id      = (int) $request['id'];
		$allowed = self::can_chat( $id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$limited = self::rate_limited();
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$answer = self::answer( $id, sanitize_textarea_field( (string) $request['question'] ) );
		return is_wp_error( $answer ) ? $answer : rest_ensure_response( $answer );
	}

	/**
	 * Answer a question.
	 *
	 * @param int    $id       Flipbook or attachment ID.
	 * @param string $question Question.
	 * @return array|WP_Error answer, mode (ai|search|none), sources [page, excerpt].
	 */
	public static function answer( $id, $question ) {
		$type     = self::type_of( $id );
		$passages = PGFW_PDF_Index::search( $type, $id, $question, self::settings()['sources'] );
		$sources  = array_map(
			function ( $p ) {
				return array(
					'page'    => $p['page'],
					'excerpt' => mb_substr( $p['content'], 0, 280 ) . ( mb_strlen( $p['content'] ) > 280 ? '…' : '' ),
				);
			},
			$passages
		);
		if ( ! $passages ) {
			return array(
				'mode'    => 'none',
				'answer'  => __( 'I could not find anything about that in this document. Try other words.', 'pdf-generator-for-wp' ),
				'sources' => array(),
			);
		}
		if ( ! PGFW_AI_Client::is_ready() ) {
			return array(
				'mode'    => 'search',
				'answer'  => __( 'These parts of the document match your question:', 'pdf-generator-for-wp' ),
				'sources' => $sources,
			);
		}
		$excerpts = '';
		foreach ( $passages as $p ) {
			$excerpts .= '[p. ' . $p['page'] . '] ' . $p['content'] . "\n\n";
		}
		$prompt = PGFW_AI_Prompts::get(
			'chat',
			array(
				'title'    => wp_strip_all_tags( get_the_title( $id ) ),
				'excerpts' => $excerpts,
				'question' => $question,
			)
		);
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}
		$data = PGFW_AI_Client::complete_json(
			array_merge(
				$prompt,
				array(
					'feature'     => 'chat',
					'required'    => 'answer',
					'object_type' => $type,
					'object_id'   => $id,
					'max_tokens'  => 2000,
				)
			)
		);
		if ( is_wp_error( $data ) ) {
			return new WP_Error( 'pgfw_chat_failed', __( 'The answer could not be created. Please try again.', 'pdf-generator-for-wp' ), array( 'status' => 502 ) );
		}
		$answer = isset( $data['answer'] ) && is_string( $data['answer'] ) ? sanitize_textarea_field( $data['answer'] ) : '';
		$used   = array_map( 'intval', isset( $data['pages'] ) ? (array) $data['pages'] : array() );
		if ( $used ) {
			$cited   = array_values(
				array_filter(
					$sources,
					function ( $s ) use ( $used ) {
						return in_array( $s['page'], $used, true );
					}
				)
			);
			$sources = $cited ? $cited : $sources;
		}

		/**
		 * Filter a chat answer.
		 *
		 * @since 1.7.0
		 * @param array  $result   mode, answer, sources.
		 * @param int    $id       Document ID.
		 * @param string $question Question.
		 */
		return (array) apply_filters(
			'pgfw_chat_answer',
			array(
				'mode'    => 'ai',
				'answer'  => '' !== $answer ? $answer : __( 'I could not find anything about that in this document.', 'pdf-generator-for-wp' ),
				'sources' => $sources,
			),
			(int) $id,
			$question
		);
	}

	/**
	 * Visitors (not editors) may ask N questions per hour per IP.
	 *
	 * @return true|WP_Error
	 */
	private static function rate_limited() {
		$limit = self::settings()['visitor_limit'];
		if ( ! $limit || current_user_can( 'edit_posts' ) ) {
			return true;
		}
		$ip    = class_exists( 'PGFW_Watermark' ) ? PGFW_Watermark::client_ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		$key   = 'pgfw_chat_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error( 'pgfw_chat_rate', __( 'You have asked many questions. Please try again later.', 'pdf-generator-for-wp' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Register the job.
	 *
	 * @return void
	 */
	public static function register_job() {
		PGFW_Job::register( self::JOB, array( __CLASS__, 'run_job' ) );
	}

	/**
	 * Job: index a document.
	 *
	 * @param array $payload id.
	 * @return void
	 */
	public static function run_job( $payload ) {
		$id   = isset( $payload['id'] ) ? (int) $payload['id'] : 0;
		$type = $id ? self::type_of( $id ) : '';
		if ( $type ) {
			PGFW_PDF_Index::build( $type, $id );
		}
	}

	/**
	 * Index now or in the background.
	 *
	 * @param int  $id   Document ID.
	 * @param bool $sync Index now.
	 * @return array|WP_Error|true Status, or true when queued.
	 */
	public static function index( $id, $sync = false ) {
		if ( ! $sync && class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() && PGFW_Job::dispatch( self::JOB, array( 'id' => (int) $id ), true ) ) {
			update_post_meta(
				$id,
				PGFW_PDF_Index::META,
				array(
					'status' => 'pending',
					'time'   => time(),
				)
			);
			return true;
		}
		return PGFW_PDF_Index::build( self::type_of( $id ), $id );
	}

	/**
	 * Meta box on flipbooks and PDFs.
	 *
	 * @param string  $post_type Post type.
	 * @param WP_Post $post      Post.
	 * @return void
	 */
	public static function add_meta_box( $post_type, $post = null ) {
		if ( self::settings()['enabled'] && $post && self::type_of( $post->ID ) ) {
			add_meta_box( 'pgfw-pdf-chat', __( 'Chat with this PDF', 'pdf-generator-for-wp' ), array( __CLASS__, 'meta_box' ), $post_type, 'side' );
		}
	}

	/**
	 * Status line.
	 *
	 * @param int $id Document ID.
	 * @return string
	 */
	public static function status_text( $id ) {
		$status = PGFW_PDF_Index::status( $id );
		if ( ! $status ) {
			return __( 'Not indexed yet.', 'pdf-generator-for-wp' );
		}
		if ( 'pending' === $status['status'] ) {
			return __( 'Reading the PDF in the background…', 'pdf-generator-for-wp' );
		}
		if ( 'error' === $status['status'] ) {
			return $status['error'];
		}
		/* translators: 1: pages, 2: passages, 3: date */
		return sprintf( __( 'Ready: %1$d pages, %2$d passages (indexed %3$s).', 'pdf-generator-for-wp' ), $status['pages'], $status['chunks'], wp_date( get_option( 'date_format' ), $status['time'] ) );
	}

	/**
	 * Meta box content.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function meta_box( $post ) {
		wp_nonce_field( 'pgfw_chat_save', 'pgfw_chat_nonce' );
		echo '<div class="pgfw-ai-box">';
		printf( '<p><label><input type="checkbox" name="pgfw_chat_enabled" value="1" %s> %s</label></p>', checked( (bool) get_post_meta( $post->ID, self::ENABLED, true ), true, false ), esc_html__( 'Let visitors ask questions about this PDF', 'pdf-generator-for-wp' ) );
		printf( '<textarea class="widefat" rows="2" readonly data-field="status">%s</textarea>', esc_textarea( self::status_text( $post->ID ) ) );
		echo '<p class="description">' . esc_html__( 'Shortcode:', 'pdf-generator-for-wp' ) . ' <code>[pgfw_pdf_chat id="' . (int) $post->ID . '"]</code></p>';
		if ( class_exists( 'PGFW_AI_Meta_Box' ) ) {
			PGFW_AI_Meta_Box::enqueue();
		}
		printf(
			'<p><button type="button" class="button pgfw-ai-generate" data-action="%1$s" data-post="%2$d" data-nonce="%3$s" data-working="%4$s" data-done="%5$s" data-failed="%6$s">%7$s</button> <span class="pgfw-ai-box-status" aria-live="polite"></span></p>',
			esc_attr( self::AJAX ),
			(int) $post->ID,
			esc_attr( wp_create_nonce( self::AJAX . '_' . (int) $post->ID ) ),
			esc_attr__( 'Reading…', 'pdf-generator-for-wp' ),
			esc_attr__( 'Done.', 'pdf-generator-for-wp' ),
			esc_attr__( 'Could not read the PDF.', 'pdf-generator-for-wp' ),
			esc_html__( 'Read PDF again', 'pdf-generator-for-wp' )
		);
		echo '</div>';
	}

	/**
	 * Save the checkbox; index when turned on or when the PDF changed.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['pgfw_chat_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pgfw_chat_nonce'] ) ), 'pgfw_chat_save' ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( empty( $_POST['pgfw_chat_enabled'] ) ) {
			delete_post_meta( $post_id, self::ENABLED );
			return;
		}
		update_post_meta( $post_id, self::ENABLED, 1 );
		$status = PGFW_PDF_Index::status( $post_id );
		if ( ! ( $status && 'pending' === $status['status'] ) && ! PGFW_PDF_Index::is_current( self::type_of( $post_id ), $post_id ) ) {
			self::index( $post_id );
		}
	}

	/**
	 * AJAX: read the PDF again now.
	 *
	 * @return void
	 */
	public static function ajax() {
		$id     = PGFW_AI_Meta_Box::check_ajax( self::AJAX );
		$result = self::type_of( $id ) ? PGFW_PDF_Index::build( self::type_of( $id ), $id ) : new WP_Error( 'pgfw_chat_type', __( 'Not a PDF.', 'pdf-generator-for-wp' ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'fields' => array( 'status' => self::status_text( $id ) ) ) );
	}

	/**
	 * Chat widget markup.
	 *
	 * @param int $id Document ID.
	 * @return string
	 */
	public static function widget( $id ) {
		if ( is_wp_error( self::can_chat( $id ) ) ) {
			return '';
		}
		$settings = self::settings();
		self::enqueue();
		$uid = 'pgfw-chat-' . (int) $id . '-' . wp_rand( 100, 999 );
		return sprintf(
			'<div class="pgfw-chat" data-id="%1$d" style="border:1px solid #dcdcde;border-radius:8px;margin:1.5em 0;max-width:720px;font-size:15px;">'
			. '<div style="padding:10px 14px;border-bottom:1px solid #dcdcde;font-weight:600;">%2$s</div>'
			. '<div class="pgfw-chat-log" aria-live="polite" style="padding:10px 14px;max-height:360px;overflow:auto;"><p class="pgfw-chat-msg pgfw-chat-bot" style="margin:.4em 0;color:#50575e;">%3$s</p></div>'
			. '<form class="pgfw-chat-form" style="display:flex;gap:8px;padding:10px 14px;border-top:1px solid #dcdcde;"><label for="%4$s" class="screen-reader-text">%5$s</label><input id="%4$s" type="text" maxlength="500" required placeholder="%5$s" style="flex:1;min-width:0;"><button type="submit" class="wp-element-button">%6$s</button></form>'
			. '</div>',
			(int) $id,
			esc_html( $settings['title'] ),
			esc_html( $settings['welcome'] ),
			esc_attr( $uid ),
			esc_attr__( 'Your question', 'pdf-generator-for-wp' ),
			esc_html__( 'Ask', 'pdf-generator-for-wp' )
		);
	}

	/**
	 * [pgfw_pdf_chat id=""].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'pgfw_pdf_chat' );
		return $atts['id'] ? self::widget( (int) $atts['id'] ) : '';
	}

	/**
	 * Show the chat under [flipbook] when automatic display is on.
	 *
	 * @param string $output Shortcode output.
	 * @param string $tag    Tag.
	 * @param array  $attr   Attributes.
	 * @return string
	 */
	public static function after_flipbook( $output, $tag, $attr ) {
		if ( 'flipbook' !== $tag || ! self::settings()['auto'] || empty( $attr['id'] ) ) {
			return $output;
		}
		return $output . self::widget( (int) $attr['id'] );
	}

	/**
	 * Gutenberg block.
	 *
	 * @return void
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'pgfw-pdf-chat-block', plugins_url( 'assets/chat-block.js', __FILE__ ), array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ), PDF_GENERATOR_FOR_WP_VERSION, true );
		register_block_type(
			'pgfw/pdf-chat',
			array(
				'editor_script'   => 'pgfw-pdf-chat-block',
				'render_callback' => function ( $attributes ) {
					return ! empty( $attributes['id'] ) ? self::widget( (int) $attributes['id'] ) : '';
				},
				'attributes'      => array(
					'id' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
			)
		);
		if ( is_admin() ) {
			add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'block_data' ) );
		}
	}

	/**
	 * Documents with chat on (for the block and the Elementor widget).
	 *
	 * @return array ID => title.
	 */
	public static function documents() {
		$ids  = get_posts(
			array(
				'post_type'      => array( 'flipbook', 'attachment' ),
				'post_status'    => array( 'publish', 'inherit' ),
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'meta_key'       => self::ENABLED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		$list = array();
		foreach ( $ids as $id ) {
			$list[ (int) $id ] = get_the_title( $id ) . ( 'attachment' === get_post_type( $id ) ? ' (PDF)' : '' );
		}
		return $list;
	}

	/**
	 * Data for the block editor.
	 *
	 * @return void
	 */
	public static function block_data() {
		$options = array();
		foreach ( self::documents() as $id => $title ) {
			$options[] = array(
				'value' => $id,
				'label' => $title,
			);
		}
		wp_localize_script( 'pgfw-pdf-chat-block', 'pgfwChatBlock', array( 'documents' => $options ) );
	}

	/**
	 * Elementor widget.
	 *
	 * @param object $widgets_manager Elementor widgets manager.
	 * @return void
	 */
	public static function register_elementor( $widgets_manager ) {
		if ( class_exists( '\Elementor\Widget_Base' ) ) {
			require_once __DIR__ . '/class-pgfw-elementor-pdf-chat.php';
			$widgets_manager->register( new PGFW_Elementor_PDF_Chat() );
		}
	}

	/**
	 * Front-end script.
	 *
	 * @return void
	 */
	private static function enqueue() {
		if ( wp_script_is( 'pgfw-pdf-chat', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script( 'pgfw-pdf-chat', plugins_url( 'assets/chat.js', __FILE__ ), array(), PDF_GENERATOR_FOR_WP_VERSION, true );
		wp_add_inline_script(
			'pgfw-pdf-chat',
			'window.pgfwChat = ' . wp_json_encode(
				array(
					'endpoint' => rest_url( 'pgfw/v2/chat' ),
					'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
					'i18n'     => array(
						'thinking' => __( 'Looking in the document…', 'pdf-generator-for-wp' ),
						'failed'   => __( 'Something went wrong. Please try again.', 'pdf-generator-for-wp' ),
						'sources'  => __( 'Sources', 'pdf-generator-for-wp' ),
						'page'     => __( 'p.', 'pdf-generator-for-wp' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
