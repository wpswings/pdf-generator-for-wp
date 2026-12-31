<?php
/**
 * AI Cover Page: an AI-written title, subtitle and blurb as the first page of a post's PDF.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The cover text is stored per post (editable in the "AI cover page" box) and added to the post's PDF
 * through pgfw_document_html, so it works with every engine. It replaces the classic cover for that post.
 */
class PGFW_AI_Cover {

	/**
	 * Settings option.
	 */
	const OPTION = 'pgfw_ai_cover';

	/**
	 * Post meta: title, subtitle, blurb, source (ai|manual).
	 */
	const META = '_pgfw_ai_cover';

	/**
	 * AJAX action.
	 */
	const AJAX = 'pgfw_ai_cover';

	/**
	 * Background job type.
	 */
	const JOB = 'ai_cover';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pgfw_document_html', array( __CLASS__, 'inject' ), 8, 2 );
		add_filter( 'wps_pgfw_add_cover_page_template_to_single_pdf', array( __CLASS__, 'suppress_classic' ), 99 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_publish' ), 10, 3 );
		add_action( 'pgfw_register_jobs', array( __CLASS__, 'register_job' ) );
	}

	/**
	 * Layouts.
	 *
	 * @return array
	 */
	public static function layouts() {
		return array(
			'classic' => __( 'Classic (white, blue band)', 'pdf-generator-for-wp' ),
			'bold'    => __( 'Bold (dark background)', 'pdf-generator-for-wp' ),
			'minimal' => __( 'Minimal (centred text)', 'pdf-generator-for-wp' ),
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
		$layout = isset( $raw['layout'] ) ? sanitize_key( $raw['layout'] ) : 'classic';
		return array(
			'enabled'    => ! empty( $raw['enabled'] ),
			'post_types' => isset( $raw['post_types'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $raw['post_types'] ), 'post_type_exists' ) ) : array( 'post', 'page' ),
			'layout'     => in_array( $layout, array( 'classic', 'bold', 'minimal' ), true ) ? $layout : 'classic',
			'image'      => array_key_exists( 'image', $raw ) ? ! empty( $raw['image'] ) : true,
			'auto'       => ! empty( $raw['auto'] ),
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
	 * Stored cover of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null title, subtitle, blurb, source.
	 */
	public static function get( $post_id ) {
		$cover = get_post_meta( $post_id, self::META, true );
		return is_array( $cover ) && ! empty( $cover['title'] ) ? wp_parse_args(
			$cover,
			array(
				'subtitle' => '',
				'blurb'    => '',
				'source'   => 'manual',
			)
		) : null;
	}

	/**
	 * Cover used for a post's PDF (null when off or none).
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public static function applies( $post_id ) {
		$settings = self::settings();
		if ( ! $post_id || ! $settings['enabled'] || ! in_array( get_post_type( $post_id ), $settings['post_types'], true ) ) {
			return null;
		}
		return self::get( $post_id );
	}

	/**
	 * Ask the AI for a cover and store it.
	 *
	 * @param int $post_id Post ID.
	 * @return array|WP_Error Cover.
	 */
	public static function generate( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'pgfw_ai_cover_post', __( 'Post not found.', 'pdf-generator-for-wp' ) );
		}
		$prompt = PGFW_AI_Prompts::get(
			'cover',
			array(
				'title'   => wp_strip_all_tags( get_the_title( $post ) ),
				'content' => PGFW_AI_Prompts::post_text( $post, 12000 ),
			)
		);
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}
		$data = PGFW_AI_Client::complete_json(
			array_merge(
				$prompt,
				array(
					'feature'     => 'cover',
					'required'    => 'title',
					'object_type' => 'post',
					'object_id'   => $post->ID,
				)
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$cover = self::clean( $data, 'ai' );
		if ( '' === $cover['title'] ) {
			return new WP_Error( 'pgfw_ai_bad_json', __( 'The AI answer did not contain a title. Please try again.', 'pdf-generator-for-wp' ) );
		}
		update_post_meta( $post->ID, self::META, $cover );
		return $cover;
	}

	/**
	 * Clean cover fields.
	 *
	 * @param array  $data   Raw.
	 * @param string $source ai|manual.
	 * @return array
	 */
	public static function clean( array $data, $source ) {
		$field = function ( $key ) use ( $data ) {
			return isset( $data[ $key ] ) && is_string( $data[ $key ] ) ? trim( sanitize_textarea_field( $data[ $key ] ) ) : '';
		};
		return array(
			'title'    => $field( 'title' ),
			'subtitle' => $field( 'subtitle' ),
			'blurb'    => $field( 'blurb' ),
			'source'   => $source,
		);
	}

	/**
	 * Cover HTML.
	 *
	 * @param WP_Post $post  Post.
	 * @param array   $cover Cover.
	 * @return string
	 */
	public static function render( $post, array $cover ) {
		$settings = self::settings();
		$layout   = $settings['layout'];
		$site     = get_bloginfo( 'name' );
		$date     = wp_date( get_option( 'date_format' ), strtotime( $post->post_date_gmt . ' UTC' ) );
		$image    = $settings['image'] ? (string) get_the_post_thumbnail_url( $post, 'large' ) : '';
		$template = locate_template( 'pdf-generator-for-wp/ai/cover.php' );
		$template = '' !== $template ? $template : __DIR__ . '/templates/cover.php';
		ob_start();
		include $template;

		/**
		 * Filter the AI cover page HTML.
		 *
		 * @since 1.7.0
		 * @param string  $html  HTML.
		 * @param WP_Post $post  Post.
		 * @param array   $cover Cover.
		 */
		return (string) apply_filters( 'pgfw_ai_cover_html', (string) ob_get_clean(), $post, $cover );
	}

	/**
	 * Post being turned into a PDF (single post only).
	 *
	 * @param array $context Generation context.
	 * @return int
	 */
	private static function context_post( $context ) {
		if ( ! is_array( $context ) || 'post' !== ( isset( $context['source'] ) ? $context['source'] : '' ) || ! isset( $context['object_id'] ) ) {
			return 0;
		}
		$id = $context['object_id'];
		if ( is_array( $id ) ) {
			$id = 1 === count( $id ) ? reset( $id ) : 0;
		}
		return (int) $id;
	}

	/**
	 * Put the cover in front of the post's PDF.
	 *
	 * @param string $html    Document HTML.
	 * @param array  $context Context.
	 * @return string
	 */
	public static function inject( $html, $context ) {
		$post_id = self::context_post( $context );
		$cover   = self::applies( $post_id );
		if ( ! $cover || false !== strpos( $html, 'pgfw-ai-cover' ) ) {
			return $html;
		}
		$markup = self::render( get_post( $post_id ), $cover );
		if ( preg_match( '/<body[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			$at = $m[0][1] + strlen( $m[0][0] );
			return substr( $html, 0, $at ) . $markup . substr( $html, $at );
		}
		return $markup . $html;
	}

	/**
	 * No classic cover page when the AI cover is used.
	 *
	 * @param string $html Classic cover HTML.
	 * @return string
	 */
	public static function suppress_classic( $html ) {
		return class_exists( 'PGFW_Events' ) && self::applies( self::context_post( PGFW_Events::context() ) ) ? '' : $html;
	}

	/**
	 * Meta box on enabled post types.
	 *
	 * @return void
	 */
	public static function add_meta_box() {
		$settings = self::settings();
		if ( ! $settings['enabled'] ) {
			return;
		}
		foreach ( $settings['post_types'] as $type ) {
			add_meta_box( 'pgfw-ai-cover', __( 'PDF cover page (AI)', 'pdf-generator-for-wp' ), array( __CLASS__, 'meta_box' ), $type, 'side' );
		}
	}

	/**
	 * Meta box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function meta_box( $post ) {
		$cover = self::get( $post->ID );
		$cover = $cover ? $cover : array(
			'title'    => '',
			'subtitle' => '',
			'blurb'    => '',
		);
		wp_nonce_field( 'pgfw_ai_cover_save', 'pgfw_ai_cover_nonce' );
		echo '<div class="pgfw-ai-box">';
		echo '<p class="description">' . esc_html__( 'First page of this post\'s PDF. Leave the title empty for no cover.', 'pdf-generator-for-wp' ) . '</p>';
		foreach ( array(
			'title'    => __( 'Title', 'pdf-generator-for-wp' ),
			'subtitle' => __( 'Subtitle', 'pdf-generator-for-wp' ),
		) as $key => $label ) {
			printf( '<p><label>%1$s<br><input type="text" class="widefat" name="pgfw_ai_cover[%2$s]" data-field="%2$s" value="%3$s"></label></p>', esc_html( $label ), esc_attr( $key ), esc_attr( $cover[ $key ] ) );
		}
		printf( '<p><label>%1$s<br><textarea class="widefat" rows="4" name="pgfw_ai_cover[blurb]" data-field="blurb">%2$s</textarea></label></p>', esc_html__( 'Intro', 'pdf-generator-for-wp' ), esc_textarea( $cover['blurb'] ) );
		PGFW_AI_Meta_Box::button( self::AJAX, $post->ID, __( 'Generate with AI', 'pdf-generator-for-wp' ) );
		echo '</div>';
	}

	/**
	 * Save the meta box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST['pgfw_ai_cover_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pgfw_ai_cover_nonce'] ) ), 'pgfw_ai_cover_save' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! isset( $_POST['pgfw_ai_cover'] ) || ! is_array( $_POST['pgfw_ai_cover'] ) ) {
			return;
		}
		$new = self::clean( wp_unslash( $_POST['pgfw_ai_cover'] ), 'manual' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in clean().
		if ( '' === $new['title'] ) {
			delete_post_meta( $post_id, self::META );
			return;
		}
		$old = self::get( $post_id );
		if ( $old && $old['title'] === $new['title'] && $old['subtitle'] === $new['subtitle'] && $old['blurb'] === $new['blurb'] ) {
			$new['source'] = $old['source'];
		}
		update_post_meta( $post_id, self::META, $new );
	}

	/**
	 * AJAX: generate, store and return the fields.
	 *
	 * @return void
	 */
	public static function ajax() {
		$post_id = PGFW_AI_Meta_Box::check_ajax( self::AJAX );
		$cover   = self::generate( $post_id );
		if ( is_wp_error( $cover ) ) {
			wp_send_json_error( array( 'message' => $cover->get_error_message() ) );
		}
		wp_send_json_success( array( 'fields' => $cover ) );
	}

	/**
	 * Queue a cover when a post is first published (if automatic covers are on).
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function on_publish( $new, $old, $post ) {
		$settings = self::settings();
		if ( 'publish' !== $new || 'publish' === $old || ! $settings['enabled'] || ! $settings['auto'] || ! in_array( $post->post_type, $settings['post_types'], true ) || self::get( $post->ID ) || ! PGFW_AI_Client::is_ready() ) {
			return;
		}
		if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() ) {
			PGFW_Job::dispatch( self::JOB, array( 'post_id' => $post->ID ), true );
		}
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
	 * Job: write the cover unless one was added meanwhile.
	 *
	 * @param array $payload post_id.
	 * @return void
	 */
	public static function run_job( $payload ) {
		$post_id = isset( $payload['post_id'] ) ? (int) $payload['post_id'] : 0;
		if ( $post_id && ! self::get( $post_id ) ) {
			self::generate( $post_id );
		}
	}
}
