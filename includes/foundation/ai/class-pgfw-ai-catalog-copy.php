<?php
/**
 * AI Catalog Copy: short AI-written product descriptions used only in the product catalog PDF.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copy is stored per product (editable in the "Catalog copy (AI)" box). "Generate for all products"
 * runs in the background in batches; copy written by hand is never overwritten.
 */
class PGFW_AI_Catalog_Copy {

	/**
	 * Settings option.
	 */
	const OPTION = 'pgfw_ai_catalog_copy';

	/**
	 * Bulk run state option.
	 */
	const RUN = 'pgfw_ai_catalog_copy_run';

	/**
	 * Version bumped whenever copy changes (part of the catalog cache key).
	 */
	const VERSION = 'pgfw_ai_catalog_copy_ver';

	/**
	 * Product meta: text, hash, manual.
	 */
	const META = '_pgfw_ai_catalog_copy';

	/**
	 * AJAX action.
	 */
	const AJAX = 'pgfw_ai_catalog_copy';

	/**
	 * Background job type.
	 */
	const JOB = 'ai_catalog_copy';

	/**
	 * Products per job run.
	 */
	const BATCH = 10;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pgfw_catalog_product', array( __CLASS__, 'use_copy' ), 10, 3 );
		add_filter( 'pgfw_catalog_cache_key_parts', array( __CLASS__, 'cache_key' ) );
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_product', array( __CLASS__, 'save_meta_box' ) );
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
			'enabled' => ! empty( $raw['enabled'] ),
			'words'   => isset( $raw['words'] ) ? min( 80, max( 8, (int) $raw['words'] ) ) : 25,
			'tone'    => isset( $raw['tone'] ) ? substr( sanitize_text_field( (string) $raw['tone'] ), 0, 100 ) : '',
		);
	}

	/**
	 * Save settings.
	 *
	 * @param array $raw Raw.
	 * @return array
	 */
	public static function save( array $raw ) {
		$old      = self::settings();
		$settings = self::sanitize( $raw );
		update_option( self::OPTION, $settings, false );
		if ( $old !== $settings ) {
			self::bump();
		}
		return $settings;
	}

	/**
	 * Stored copy of a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array|null text, hash, manual.
	 */
	public static function get( $product_id ) {
		$copy = get_post_meta( $product_id, self::META, true );
		return is_array( $copy ) && isset( $copy['text'] ) && '' !== $copy['text'] ? wp_parse_args(
			$copy,
			array(
				'hash'   => '',
				'manual' => false,
			)
		) : null;
	}

	/**
	 * Hash of what the copy depends on.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function hash( $product ) {
		$settings = self::settings();
		return md5( implode( '|', array( $product->get_name(), $product->get_short_description(), $product->get_description(), $settings['words'], $settings['tone'], PGFW_AI_Client::model() ) ) );
	}

	/**
	 * Whether a product needs (new) AI copy.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public static function needs_copy( $product ) {
		$copy = self::get( $product->get_id() );
		return ! $copy || ( ! $copy['manual'] && self::hash( $product ) !== $copy['hash'] );
	}

	/**
	 * Write copy for one product.
	 *
	 * @param int $product_id Product ID.
	 * @return string|WP_Error Copy.
	 */
	public static function generate( $product_id ) {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			return new WP_Error( 'pgfw_ai_copy_product', __( 'Product not found.', 'pdf-generator-for-wp' ) );
		}
		$settings = self::settings();
		$clean    = function ( $text, $max ) {
			$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $text ) ) ) );
			return mb_strlen( $text ) > $max ? mb_substr( $text, 0, $max ) . ' […]' : $text;
		};
		$terms    = get_the_terms( $product_id, 'product_cat' );
		$prompt   = PGFW_AI_Prompts::get(
			'catalog_copy',
			array(
				'name'              => $product->get_name(),
				'categories'        => is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '',
				'short_description' => $clean( $product->get_short_description(), 1500 ),
				'description'       => $clean( $product->get_description(), 6000 ),
				'words'             => $settings['words'],
				'tone'              => '' !== $settings['tone'] ? ' Tone: ' . $settings['tone'] . '.' : '',
			)
		);
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}
		$data = PGFW_AI_Client::complete_json(
			array_merge(
				$prompt,
				array(
					'feature'     => 'catalog_copy',
					'required'    => 'copy',
					'object_type' => 'product',
					'object_id'   => $product_id,
					'max_tokens'  => 2000,
				)
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$text = isset( $data['copy'] ) && is_string( $data['copy'] ) ? trim( sanitize_textarea_field( $data['copy'] ) ) : '';
		if ( '' === $text ) {
			return new WP_Error( 'pgfw_ai_bad_json', __( 'The AI answer did not contain a description. Please try again.', 'pdf-generator-for-wp' ) );
		}
		update_post_meta(
			$product_id,
			self::META,
			array(
				'text'   => $text,
				'hash'   => self::hash( $product ),
				'manual' => false,
			)
		);
		self::bump();
		return $text;
	}

	/**
	 * Use the copy as the catalog description.
	 *
	 * @param array      $item     Catalog item.
	 * @param WC_Product $product  Product.
	 * @param array      $settings Catalog settings.
	 * @return array
	 */
	public static function use_copy( $item, $product, $settings ) {
		if ( ! self::settings()['enabled'] || empty( $settings['show_description'] ) || ! is_object( $product ) ) {
			return $item;
		}
		$copy = self::get( $product->get_id() );
		if ( $copy ) {
			$item['description'] = $copy['text'];
		}
		return $item;
	}

	/**
	 * Add the copy version to the catalog cache key.
	 *
	 * @param array $parts Parts.
	 * @return array
	 */
	public static function cache_key( $parts ) {
		$parts['ai_copy'] = self::settings()['enabled'] ? (int) get_option( self::VERSION, 1 ) : 0;
		return $parts;
	}

	/**
	 * Copy changed: rebuild cached catalogs.
	 *
	 * @return void
	 */
	public static function bump() {
		update_option( self::VERSION, (int) get_option( self::VERSION, 1 ) + 1, false );
	}

	/**
	 * Published product IDs, paged.
	 *
	 * @param int $page     Page (1-based).
	 * @param int $per_page Per page.
	 * @return int[]
	 */
	private static function product_ids( $page, $per_page ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'posts_per_page' => $per_page,
					'paged'          => $page,
				)
			)
		);
	}

	/**
	 * Coverage: products with copy / all published products.
	 *
	 * @return array{with:int,total:int}
	 */
	public static function coverage() {
		global $wpdb;
		$total = (int) wp_count_posts( 'product' )->publish;
		$with  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = 'product' AND p.post_status = 'publish'", self::META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array(
			'with'  => $with,
			'total' => $total,
		);
	}

	/**
	 * Bulk run state.
	 *
	 * @return array status (idle|running|done), done, failed, skipped, error.
	 */
	public static function run_state() {
		$state = get_option( self::RUN, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'status'  => 'idle',
				'done'    => 0,
				'failed'  => 0,
				'skipped' => 0,
				'error'   => '',
				'time'    => 0,
			)
		);
	}

	/**
	 * Start "Generate for all products".
	 *
	 * @return true|WP_Error
	 */
	public static function start() {
		if ( ! PGFW_AI_Client::is_ready() ) {
			return new WP_Error( 'pgfw_ai_off', __( 'Set up AI first.', 'pdf-generator-for-wp' ) );
		}
		if ( ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'pgfw_ai_copy_woo', __( 'WooCommerce is needed for catalog copy.', 'pdf-generator-for-wp' ) );
		}
		update_option(
			self::RUN,
			array(
				'status'  => 'running',
				'done'    => 0,
				'failed'  => 0,
				'skipped' => 0,
				'error'   => '',
				'time'    => time(),
			),
			false
		);
		if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() && PGFW_Job::dispatch( self::JOB, array( 'page' => 1 ) ) ) {
			return true;
		}
		self::run_job( array( 'page' => 1 ) );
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
	 * Job: one batch of products, then queue the next.
	 *
	 * @param array $payload page.
	 * @return void
	 */
	public static function run_job( $payload ) {
		$state = self::run_state();
		if ( 'running' !== $state['status'] ) {
			return;
		}
		$page = max( 1, isset( $payload['page'] ) ? (int) $payload['page'] : 1 );
		$ids  = self::product_ids( $page, self::BATCH );
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! self::needs_copy( $product ) ) {
				++$state['skipped'];
				continue;
			}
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
		if ( $more ) {
			if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() && PGFW_Job::dispatch( self::JOB, array( 'page' => $page + 1 ) ) ) {
				return;
			}
			self::run_job( array( 'page' => $page + 1 ) );
		}
	}

	/**
	 * Meta box on products.
	 *
	 * @return void
	 */
	public static function add_meta_box() {
		if ( self::settings()['enabled'] ) {
			add_meta_box( 'pgfw-ai-catalog-copy', __( 'Catalog copy (AI)', 'pdf-generator-for-wp' ), array( __CLASS__, 'meta_box' ), 'product', 'side' );
		}
	}

	/**
	 * Meta box.
	 *
	 * @param WP_Post $post Product post.
	 * @return void
	 */
	public static function meta_box( $post ) {
		$copy = self::get( $post->ID );
		wp_nonce_field( 'pgfw_ai_copy_save', 'pgfw_ai_copy_nonce' );
		echo '<div class="pgfw-ai-box">';
		echo '<p class="description">' . esc_html__( 'Short description used only in the product catalog PDF.', 'pdf-generator-for-wp' ) . '</p>';
		printf( '<textarea class="widefat" rows="4" name="pgfw_ai_copy" data-field="copy">%s</textarea>', esc_textarea( $copy ? $copy['text'] : '' ) );
		if ( $copy && $copy['manual'] ) {
			echo '<p class="description">' . esc_html__( 'Edited by hand: "Generate for all products" will not change it.', 'pdf-generator-for-wp' ) . '</p>';
		}
		PGFW_AI_Meta_Box::button( self::AJAX, $post->ID, __( 'Generate with AI', 'pdf-generator-for-wp' ) );
		echo '</div>';
	}

	/**
	 * Save the meta box: edited text is marked as written by hand.
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public static function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['pgfw_ai_copy_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pgfw_ai_copy_nonce'] ) ), 'pgfw_ai_copy_save' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! isset( $_POST['pgfw_ai_copy'] ) ) {
			return;
		}
		$text = trim( sanitize_textarea_field( wp_unslash( $_POST['pgfw_ai_copy'] ) ) );
		$old  = self::get( $post_id );
		if ( '' === $text ) {
			if ( $old ) {
				delete_post_meta( $post_id, self::META );
				self::bump();
			}
			return;
		}
		if ( $old && $old['text'] === $text ) {
			return;
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : null;
		update_post_meta(
			$post_id,
			self::META,
			array(
				'text'   => $text,
				'hash'   => $product ? self::hash( $product ) : '',
				'manual' => true,
			)
		);
		self::bump();
	}

	/**
	 * AJAX: generate copy for one product.
	 *
	 * @return void
	 */
	public static function ajax() {
		$post_id = PGFW_AI_Meta_Box::check_ajax( self::AJAX );
		$text    = self::generate( $post_id );
		if ( is_wp_error( $text ) ) {
			wp_send_json_error( array( 'message' => $text->get_error_message() ) );
		}
		wp_send_json_success( array( 'fields' => array( 'copy' => $text ) ) );
	}
}
