<?php
/**
 * AI Template Generator: describe a layout, get a Builder JSON v2 document in the PDF Builder.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The AI answer is validated and sanitised with PGFW_Builder_Schema, then cleaned further (allowed types and
 * sources only, frames kept inside the page, known meta keys only) and handed to the Builder in its own
 * layout format. Nothing is saved until the admin clicks "Save Layout".
 */
class PGFW_AI_Template {

	/**
	 * AJAX action.
	 */
	const AJAX = 'pgfw_ai_builder_generate';

	/**
	 * Most pages in a generated layout.
	 */
	const MAX_PAGES = 3;

	/**
	 * Most blocks per page.
	 */
	const MAX_BLOCKS = 40;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	/**
	 * Generate a layout.
	 *
	 * @param string $description What the admin wants.
	 * @param array  $context     post_type, width, height, meta_keys.
	 * @return array|WP_Error Builder v2 document.
	 */
	public static function generate( $description, array $context ) {
		$description = trim( (string) $description );
		if ( '' === $description ) {
			return new WP_Error( 'pgfw_ai_template_empty', __( 'Describe the layout you want.', 'pdf-generator-for-wp' ) );
		}
		$width  = min( 3000, max( 200, (int) ( isset( $context['width'] ) ? $context['width'] : 794 ) ) );
		$height = min( 4000, max( 200, (int) ( isset( $context['height'] ) ? $context['height'] : 1123 ) ) );
		$meta   = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', isset( $context['meta_keys'] ) ? (array) $context['meta_keys'] : array() ) ) ), 0, 50 );
		$prompt = PGFW_AI_Prompts::get(
			'builder_template',
			array(
				'description' => mb_substr( $description, 0, 2000 ),
				'post_type'   => isset( $context['post_type'] ) ? sanitize_key( $context['post_type'] ) : 'post',
				'width'       => $width,
				'height'      => $height,
				'meta_keys'   => $meta ? implode( ', ', $meta ) : '(none: do not use meta blocks)',
				'max_pages'   => self::MAX_PAGES,
			)
		);
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}
		$doc = PGFW_AI_Client::complete_json(
			array_merge(
				$prompt,
				array(
					'feature'    => 'template',
					'required'   => 'pages',
					'max_tokens' => 16000,
				)
			)
		);
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		return self::clean( $doc, $width, $height, $meta );
	}

	/**
	 * Validate and clean an AI document.
	 *
	 * @param mixed $doc    Document.
	 * @param int   $width  Page width.
	 * @param int   $height Page height.
	 * @param array $meta   Allowed meta keys.
	 * @return array|WP_Error
	 */
	public static function clean( $doc, $width, $height, array $meta ) {
		if ( is_array( $doc ) && ! isset( $doc['schema'] ) && isset( $doc['pages'] ) ) {
			$doc['schema']  = PGFW_Builder_Schema::SCHEMA;
			$doc['version'] = PGFW_Builder_Schema::VERSION;
		}
		$valid = PGFW_Builder_Schema::validate( $doc );
		if ( is_wp_error( $valid ) ) {
			/* translators: %s: validation error */
			return new WP_Error( 'pgfw_ai_template_invalid', sprintf( __( 'The AI layout was not valid (%s). Please try again or describe it differently.', 'pdf-generator-for-wp' ), $valid->get_error_message() ) );
		}
		$doc                   = PGFW_Builder_Schema::sanitize( $doc );
		$doc['page']['width']  = $width;
		$doc['page']['height'] = $height;
		$text_sources          = array( 'static', 'post_title', 'post_date', 'post_author', 'post_excerpt', 'post_content' );
		$pages                 = array();
		foreach ( array_slice( $doc['pages'], 0, self::MAX_PAGES ) as $page ) {
			$blocks = array();
			foreach ( $page['blocks'] as $block ) {
				$type   = $block['type'];
				$source = $block['data']['source'];
				if ( 'text' === $type ) {
					$block['data']['source']  = in_array( $source, $text_sources, true ) ? $source : 'static';
					$block['data']['content'] = 'static' === $block['data']['source'] ? trim( wp_strip_all_tags( (string) preg_replace( '#<br\s*/?>|</(p|li|h[1-6]|div)>#i', "\n", $block['data']['content'] ) ) ) : '';
				} elseif ( 'image' === $type ) {
					$block['data']['source']  = 'featured_image';
					$block['data']['content'] = '';
				} elseif ( 'meta' === $type ) {
					if ( ! in_array( $block['data']['meta_key'], $meta, true ) ) {
						continue;
					}
					$block['data']['source'] = '';
				} elseif ( 'rectangle' === $type ) {
					$block['data']['content'] = '';
				} elseif ( 'text' !== $type ) {
					continue;
				}
				$f                          = $block['frame'];
				$f['width']                 = min( $width, max( 10, $f['width'] ) );
				$f['height']                = min( $height, max( 8, $f['height'] ) );
				$f['x']                     = min( $width - $f['width'], max( 0, $f['x'] ) );
				$f['y']                     = min( $height - $f['height'], max( 0, $f['y'] ) );
				$block['frame']             = $f;
				$block['style']['font_size'] = min( 96, max( 6, $block['style']['font_size'] ) );
				$block['conditions']        = array();
				$blocks[]                   = $block;
				if ( count( $blocks ) >= self::MAX_BLOCKS ) {
					break;
				}
			}
			$pages[] = array(
				'id'     => $page['id'],
				'blocks' => $blocks,
			);
		}
		if ( ! array_filter( wp_list_pluck( $pages, 'blocks' ) ) ) {
			return new WP_Error( 'pgfw_ai_template_empty', __( 'The AI layout had no usable blocks. Please try again.', 'pdf-generator-for-wp' ) );
		}
		$doc['pages'] = $pages;

		/**
		 * Filter an AI-generated Builder document before it is sent to the Builder.
		 *
		 * @since 1.7.0
		 * @param array $doc Builder v2 document.
		 */
		return (array) apply_filters( 'pgfw_ai_template_document', $doc );
	}

	/**
	 * AJAX: generate a layout for the Builder.
	 *
	 * @return void
	 */
	public static function ajax() {
		check_ajax_referer( self::AJAX );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'pdf-generator-for-wp' ) ), 403 );
		}
		$meta = isset( $_POST['meta_keys'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['meta_keys'] ) ), true ) : array();
		$doc  = self::generate(
			isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			array(
				'post_type' => isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'post',
				'width'     => isset( $_POST['width'] ) ? (int) $_POST['width'] : 794,
				'height'    => isset( $_POST['height'] ) ? (int) $_POST['height'] : 1123,
				'meta_keys' => is_array( $meta ) ? $meta : array(),
			)
		);
		if ( is_wp_error( $doc ) ) {
			wp_send_json_error( array( 'message' => $doc->get_error_message() ) );
		}
		$blocks = 0;
		foreach ( $doc['pages'] as $page ) {
			$blocks += count( $page['blocks'] );
		}
		wp_send_json_success(
			array(
				'layout'   => PGFW_Builder_Schema::to_v1( $doc ),
				'document' => $doc,
				/* translators: 1: blocks, 2: pages */
				'message'  => sprintf( __( 'Layout created with %1$d blocks on %2$d page(s). Adjust anything you like, then click Save Layout.', 'pdf-generator-for-wp' ), $blocks, count( $doc['pages'] ) ),
			)
		);
	}

	/**
	 * Script on the Builder tab.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! isset( $_GET['pgfw_tab'] ) || 'pdf-generator-for-wp-builder' !== $_GET['pgfw_tab'] || ! wp_script_is( 'pgfw-pdf-builder-js', 'enqueued' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		wp_enqueue_script( 'pgfw-ai-builder', plugins_url( 'assets/ai-builder.js', __FILE__ ), array( 'jquery', 'pgfw-pdf-builder-js' ), PDF_GENERATOR_FOR_WP_VERSION, true );
		wp_localize_script(
			'pgfw-ai-builder',
			'pgfwAiBuilder',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::AJAX ),
				'i18n'    => array(
					'working' => __( 'Designing…', 'pdf-generator-for-wp' ),
					'wait'    => __( 'The AI is designing the layout. This can take up to a minute.', 'pdf-generator-for-wp' ),
					'failed'  => __( 'The layout could not be created. Please try again.', 'pdf-generator-for-wp' ),
					'confirm' => __( 'Replace the current layout of this post type with the AI layout? It is not saved until you click Save Layout.', 'pdf-generator-for-wp' ),
				),
			)
		);
	}

	/**
	 * Button and dialog markup for the Builder.
	 *
	 * @return void
	 */
	public static function markup() {
		$ready = PGFW_AI_Client::is_ready();
		printf(
			'<button type="button" class="pgfw-btn pgfw-btn--ghost" id="pgfw-ai-builder-open" %s title="%s"><span class="dashicons dashicons-admin-customizer"></span> %s</button>',
			$ready ? '' : 'disabled',
			esc_attr( $ready ? __( 'Describe a layout and let AI build it', 'pdf-generator-for-wp' ) : __( 'Set up AI in PDF Generator → AI to use this.', 'pdf-generator-for-wp' ) ),
			esc_html__( 'Generate with AI', 'pdf-generator-for-wp' )
		);
	}

	/**
	 * Dialog markup.
	 *
	 * @return void
	 */
	public static function dialog() {
		?>
		<div id="pgfw-ai-builder-modal" class="pgfw-pdf-builder-modal" style="display:none;">
			<div class="pgfw-pdf-builder-modal__backdrop pgfw-ai-builder-close"></div>
			<div class="pgfw-pdf-builder-modal__dialog" style="max-width:640px;">
				<div class="pgfw-pdf-builder-modal__header">
					<h3><?php esc_html_e( 'Generate a layout with AI', 'pdf-generator-for-wp' ); ?></h3>
					<button type="button" class="pgfw-pdf-builder-modal__close pgfw-ai-builder-close">&times;</button>
				</div>
				<p class="description"><?php esc_html_e( 'Describe the PDF you want: style, colors, what goes where. The layout replaces the current one for this post type, and is saved only when you click Save Layout.', 'pdf-generator-for-wp' ); ?></p>
				<textarea id="pgfw-ai-builder-prompt" rows="5" class="large-text" placeholder="<?php esc_attr_e( 'e.g. A clean magazine-style article: dark green header band with the site name and post title in white, featured image below, then the author and date, the content, and a footer with the site URL.', 'pdf-generator-for-wp' ); ?>"></textarea>
				<p>
					<button type="button" class="button button-primary" id="pgfw-ai-builder-generate"><?php esc_html_e( 'Generate layout', 'pdf-generator-for-wp' ); ?></button>
					<span id="pgfw-ai-builder-status" aria-live="polite" style="margin-left:8px;"></span>
				</p>
			</div>
		</div>
		<?php
	}
}
