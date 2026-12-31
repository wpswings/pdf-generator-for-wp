<?php
/**
 * AI Alt-text: alt text for images, written by a vision model, saved to the Media Library and used in PDFs.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Alt text is written to the image's normal "Alternative text" field (only when it is empty, unless asked
 * for one image), so the site benefits too. While a PDF is made, images without alt get it from the Media Library.
 */
class PGFW_AI_Alt_Text {

	/**
	 * Settings option.
	 */
	const OPTION = 'pgfw_ai_alt_text';

	/**
	 * Bulk run state.
	 */
	const RUN = 'pgfw_ai_alt_text_run';

	/**
	 * Attachment meta set when the alt text was written by AI.
	 */
	const MARK = '_pgfw_ai_alt';

	/**
	 * Attachment meta set when generation failed (skipped by bulk runs).
	 */
	const FAILED = '_pgfw_ai_alt_failed';

	/**
	 * AJAX action.
	 */
	const AJAX = 'pgfw_ai_alt_text';

	/**
	 * Background job type.
	 */
	const JOB = 'ai_alt_text';

	/**
	 * Images per job run.
	 */
	const BATCH = 10;

	/**
	 * Largest side of the image sent to the AI, in pixels.
	 */
	const MAX_SIDE = 1024;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 998 );
		add_action( 'add_attachment', array( __CLASS__, 'on_upload' ) );
		add_action( 'add_meta_boxes_attachment', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_action( 'pgfw_register_jobs', array( __CLASS__, 'register_job' ) );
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
		return array(
			'enabled'  => ! empty( $raw['enabled'] ),
			'auto'     => ! empty( $raw['auto'] ),
			'pdf'      => ! isset( $raw['pdf'] ) || ! empty( $raw['pdf'] ),
			'language' => isset( $raw['language'] ) ? substr( sanitize_text_field( (string) $raw['language'] ), 0, 50 ) : '',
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
	 * Image prepared for the AI: [ mime, base64 data ].
	 *
	 * @param int $attachment_id Attachment.
	 * @return array|WP_Error
	 */
	public static function image_data( $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		$mime = (string) get_post_mime_type( $attachment_id );
		if ( ! $file || ! file_exists( $file ) || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
			return new WP_Error( 'pgfw_ai_alt_type', __( 'Only JPEG, PNG, GIF and WebP images can be described.', 'pdf-generator-for-wp' ) );
		}
		$editor = wp_get_image_editor( $file );
		if ( ! is_wp_error( $editor ) ) {
			$size = $editor->get_size();
			if ( max( (int) $size['width'], (int) $size['height'] ) > self::MAX_SIDE || 'image/jpeg' !== $mime ) {
				$editor->resize( self::MAX_SIDE, self::MAX_SIDE );
				$temp  = wp_tempnam( 'pgfw-alt' ) . '.jpg';
				$saved = $editor->save( $temp, 'image/jpeg' );
				if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) ) {
					$data = (string) file_get_contents( $saved['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					wp_delete_file( $saved['path'] );
					wp_delete_file( substr( $temp, 0, -4 ) );
					return array(
						'mime' => 'image/jpeg',
						'data' => base64_encode( $data ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					);
				}
				wp_delete_file( substr( $temp, 0, -4 ) );
			}
		}
		if ( filesize( $file ) > 5 * MB_IN_BYTES ) {
			return new WP_Error( 'pgfw_ai_alt_size', __( 'The image is too large to describe.', 'pdf-generator-for-wp' ) );
		}
		return array(
			'mime' => $mime,
			'data' => base64_encode( (string) file_get_contents( $file ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		);
	}

	/**
	 * Write alt text for an image.
	 *
	 * @param int  $attachment_id Attachment.
	 * @param bool $overwrite     Replace existing alt text.
	 * @return string|WP_Error Alt text.
	 */
	public static function generate( $attachment_id, $overwrite = false ) {
		$attachment = get_post( $attachment_id );
		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			return new WP_Error( 'pgfw_ai_alt_post', __( 'Image not found.', 'pdf-generator-for-wp' ) );
		}
		$current = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		if ( '' !== $current && ! $overwrite ) {
			return $current;
		}
		$image = self::image_data( $attachment_id );
		if ( is_wp_error( $image ) ) {
			update_post_meta( $attachment_id, self::FAILED, $image->get_error_code() );
			return $image;
		}
		$parent   = $attachment->post_parent ? get_post( $attachment->post_parent ) : null;
		$settings = self::settings();
		$prompt   = PGFW_AI_Prompts::get(
			'alt_text',
			array(
				'title'    => $attachment->post_title,
				'caption'  => wp_strip_all_tags( $attachment->post_excerpt ),
				'context'  => $parent ? wp_strip_all_tags( get_the_title( $parent ) ) : '-',
				'language' => '' !== $settings['language'] ? $settings['language'] : get_locale(),
			)
		);
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}
		$data = PGFW_AI_Client::complete_json(
			array_merge(
				$prompt,
				array(
					'feature'     => 'alt_text',
					'required'    => 'alt',
					'images'      => array( $image ),
					'max_tokens'  => 1500,
					'object_type' => 'attachment',
					'object_id'   => $attachment_id,
				)
			)
		);
		if ( is_wp_error( $data ) ) {
			if ( 'pgfw_ai_cap_reached' !== $data->get_error_code() ) {
				update_post_meta( $attachment_id, self::FAILED, $data->get_error_code() );
			}
			return $data;
		}
		$alt = isset( $data['alt'] ) && is_string( $data['alt'] ) ? trim( sanitize_text_field( $data['alt'] ) ) : '';
		if ( '' === $alt ) {
			return new WP_Error( 'pgfw_ai_bad_json', __( 'The AI answer did not contain alt text. Please try again.', 'pdf-generator-for-wp' ) );
		}
		$alt = mb_substr( $alt, 0, 250 );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		update_post_meta( $attachment_id, self::MARK, 1 );
		delete_post_meta( $attachment_id, self::FAILED );

		/**
		 * Fires after AI alt text was saved for an image.
		 *
		 * @since 1.7.0
		 * @param int    $attachment_id Attachment.
		 * @param string $alt           Alt text.
		 */
		do_action( 'pgfw_ai_alt_text_generated', $attachment_id, $alt );
		return $alt;
	}

	/**
	 * Fill missing alt attributes of images in a post PDF from the Media Library.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		$context = class_exists( 'PGFW_Events' ) ? PGFW_Events::context() : array();
		if ( ! self::settings()['enabled'] || ! self::settings()['pdf'] || 'post' !== ( isset( $context['source'] ) ? $context['source'] : '' ) || false === stripos( (string) $content, '<img' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $content;
		}
		return self::fill_alts( (string) $content );
	}

	/**
	 * Add alt text to images without it.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function fill_alts( $html ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( 'img' ) ) {
			$alt = $tags->get_attribute( 'alt' );
			if ( is_string( $alt ) && '' !== trim( $alt ) ) {
				continue;
			}
			$id    = 0;
			$class = (string) $tags->get_attribute( 'class' );
			if ( preg_match( '/\bwp-image-(\d+)\b/', $class, $m ) ) {
				$id = (int) $m[1];
			} else {
				$src = $tags->get_attribute( 'src' );
				$id  = is_string( $src ) ? attachment_url_to_postid( $src ) : 0;
			}
			$text = $id ? trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) : '';
			if ( '' !== $text ) {
				$tags->set_attribute( 'alt', $text );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * New image uploaded: describe it in the background.
	 *
	 * @param int $attachment_id Attachment.
	 * @return void
	 */
	public static function on_upload( $attachment_id ) {
		$settings = self::settings();
		if ( ! $settings['enabled'] || ! $settings['auto'] || ! wp_attachment_is_image( $attachment_id ) || ! PGFW_AI_Client::is_ready() ) {
			return;
		}
		if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() ) {
			PGFW_Job::dispatch( self::JOB, array( 'attachment_id' => (int) $attachment_id ), true );
		}
	}

	/**
	 * Images without alt text (and not failed before).
	 *
	 * @param int $limit Limit.
	 * @return int[]
	 */
	public static function missing( $limit ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ),
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'posts_per_page' => $limit,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'relation' => 'AND',
						array(
							'relation' => 'OR',
							array(
								'key'     => '_wp_attachment_image_alt',
								'compare' => 'NOT EXISTS',
							),
							array(
								'key'   => '_wp_attachment_image_alt',
								'value' => '',
							),
						),
						array(
							'key'     => self::FAILED,
							'compare' => 'NOT EXISTS',
						),
					),
				)
			)
		);
	}

	/**
	 * Count of images without alt text.
	 *
	 * @return int
	 */
	public static function missing_count() {
		return count( self::missing( 2000 ) );
	}

	/**
	 * Bulk run state.
	 *
	 * @return array
	 */
	public static function run_state() {
		$state = get_option( self::RUN, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'status' => 'idle',
				'done'   => 0,
				'failed' => 0,
				'error'  => '',
			)
		);
	}

	/**
	 * Start describing all images without alt text.
	 *
	 * @return true|WP_Error
	 */
	public static function start() {
		if ( ! PGFW_AI_Client::is_ready() ) {
			return new WP_Error( 'pgfw_ai_off', __( 'Set up AI first.', 'pdf-generator-for-wp' ) );
		}
		update_option(
			self::RUN,
			array(
				'status' => 'running',
				'done'   => 0,
				'failed' => 0,
				'error'  => '',
			),
			false
		);
		if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() && PGFW_Job::dispatch( self::JOB, array( 'bulk' => 1 ) ) ) {
			return true;
		}
		self::run_job( array( 'bulk' => 1 ) );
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
	 * Job: one image (upload) or one batch (bulk, then queue the next).
	 *
	 * @param array $payload attachment_id or bulk.
	 * @return void
	 */
	public static function run_job( $payload ) {
		if ( ! empty( $payload['attachment_id'] ) ) {
			self::generate( (int) $payload['attachment_id'] );
			return;
		}
		$state = self::run_state();
		if ( 'running' !== $state['status'] ) {
			return;
		}
		$ids = self::missing( self::BATCH );
		foreach ( $ids as $id ) {
			$result = self::generate( $id );
			if ( is_wp_error( $result ) ) {
				++$state['failed'];
				$state['error'] = $result->get_error_message();
				if ( 'pgfw_ai_cap_reached' === $result->get_error_code() ) {
					$state['status'] = 'done';
					update_option( self::RUN, $state, false );
					return;
				}
			} else {
				++$state['done'];
			}
		}
		$more            = count( $ids ) === self::BATCH;
		$state['status'] = $more ? 'running' : 'done';
		update_option( self::RUN, $state, false );
		if ( $more && ! ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() && PGFW_Job::dispatch( self::JOB, array( 'bulk' => 1 ) ) ) ) {
			self::run_job( array( 'bulk' => 1 ) );
		}
	}

	/**
	 * Meta box on the attachment edit screen.
	 *
	 * @param WP_Post $post Attachment.
	 * @return void
	 */
	public static function add_meta_box( $post ) {
		if ( self::settings()['enabled'] && wp_attachment_is_image( $post ) ) {
			add_meta_box( 'pgfw-ai-alt-text', __( 'Alt text (AI)', 'pdf-generator-for-wp' ), array( __CLASS__, 'meta_box' ), 'attachment', 'side' );
		}
	}

	/**
	 * Meta box.
	 *
	 * @param WP_Post $post Attachment.
	 * @return void
	 */
	public static function meta_box( $post ) {
		printf( '<div class="pgfw-ai-box" data-mirror="%s">', esc_attr( wp_json_encode( array( 'alt' => '#attachment_alt' ) ) ) );
		echo '<p class="description">' . esc_html__( 'Describe this image with AI. The text goes into "Alternative Text" and replaces what is there.', 'pdf-generator-for-wp' ) . '</p>';
		echo '<input type="hidden" data-field="alt">';
		PGFW_AI_Meta_Box::button( self::AJAX, $post->ID, __( 'Write alt text with AI', 'pdf-generator-for-wp' ) );
		echo '</div>';
	}

	/**
	 * AJAX: describe one image (replaces its alt text).
	 *
	 * @return void
	 */
	public static function ajax() {
		$id  = PGFW_AI_Meta_Box::check_ajax( self::AJAX );
		$alt = self::generate( $id, true );
		if ( is_wp_error( $alt ) ) {
			wp_send_json_error( array( 'message' => $alt->get_error_message() ) );
		}
		wp_send_json_success( array( 'fields' => array( 'alt' => $alt ) ) );
	}
}
