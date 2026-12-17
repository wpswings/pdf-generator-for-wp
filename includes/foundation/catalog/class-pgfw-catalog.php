<?php
/**
 * Product catalog generator: queries products, renders the catalog PDF, caches it and
 * runs the generation in the background queue.
 *
 * The cached file is reused until the settings or any catalog product change
 * (the cache key covers the settings, the product IDs and their last-modified dates).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/catalog
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product catalog.
 */
class PGFW_Catalog {

	/**
	 * Job type.
	 */
	const JOB = 'product_catalog';

	/**
	 * State option: cache key, file, status.
	 */
	const STATE = 'pgfw_catalog_state';

	/**
	 * Generated-files object type.
	 */
	const OBJECT_TYPE = 'catalog';

	/**
	 * Option bumped whenever a product, its stock or a product category changes (part of the cache key).
	 */
	const VERSION = 'pgfw_catalog_products_version';

	/**
	 * Hook the job handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'pgfw_register_jobs', array( __CLASS__, 'register_job' ) );
		if ( class_exists( 'PGFW_Job' ) ) {
			self::register_job();
		}
		$hooks = array(
			'woocommerce_new_product',
			'woocommerce_update_product',
			'woocommerce_delete_product',
			'woocommerce_trash_product',
			'woocommerce_update_product_variation',
			'woocommerce_product_set_stock',
			'woocommerce_variation_set_stock',
			'woocommerce_product_set_stock_status',
			'woocommerce_variation_set_stock_status',
			'created_product_cat',
			'edited_product_cat',
			'delete_product_cat',
		);
		foreach ( $hooks as $hook ) {
			add_action( $hook, array( __CLASS__, 'products_changed' ) );
		}
	}

	/**
	 * Mark the cached catalog as out of date.
	 *
	 * @return void
	 */
	public static function products_changed() {
		update_option( self::VERSION, uniqid( '', true ), false );
	}

	/**
	 * Register the queue handler.
	 *
	 * @return void
	 */
	public static function register_job() {
		if ( class_exists( 'PGFW_Job' ) ) {
			PGFW_Job::register( self::JOB, array( __CLASS__, 'run_job' ) );
		}
	}

	/**
	 * Product IDs for the settings, in catalog order.
	 *
	 * @param array $settings Settings.
	 * @return int[]
	 */
	public static function get_product_ids( array $settings ) {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$args = array(
			'status'  => 'publish',
			'limit'   => (int) apply_filters( 'pgfw_catalog_max_products', 2000 ),
			'return'  => 'ids',
			'type'    => array_keys( wc_get_product_types() ),
			'orderby' => 'menu_order',
			'order'   => 'ASC',
		);
		switch ( $settings['orderby'] ) {
			case 'title':
				$args['orderby'] = 'title';
				break;
			case 'date':
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
				break;
			case 'price':
			case 'price-desc':
			case 'sku':
				// wc_get_products cannot sort by price or SKU; sorted below.
				break;
			default:
				$args['orderby'] = array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				);
		}
		if ( ! $settings['include_out_of_stock'] ) {
			$args['stock_status'] = array( 'instock', 'onbackorder' );
		}
		if ( 'category' === $settings['source'] ) {
			$slugs = array();
			foreach ( $settings['categories'] as $term_id ) {
				$term = get_term( $term_id, 'product_cat' );
				if ( $term instanceof WP_Term ) {
					$slugs[] = $term->slug;
				}
			}
			if ( empty( $slugs ) ) {
				return array();
			}
			$args['category'] = $slugs;
		} elseif ( 'selected' === $settings['source'] ) {
			if ( empty( $settings['products'] ) ) {
				return array();
			}
			$args['include'] = $settings['products'];
		}
		if ( 'shop' === $settings['source'] && 'yes' !== get_option( 'pgfw_catalog_include_hidden' ) ) {
			$args['visibility'] = 'catalog';
		}

		/**
		 * Filter the wc_get_products() query of the catalog.
		 *
		 * @since 1.7.0
		 * @param array $args     Query args.
		 * @param array $settings Settings.
		 */
		$args = (array) apply_filters( 'pgfw_catalog_query_args', $args, $settings );
		$ids  = array_map( 'intval', (array) wc_get_products( $args ) );

		if ( in_array( $settings['orderby'], array( 'sku', 'price', 'price-desc' ), true ) ) {
			$ids = self::sort_ids( $ids, $settings['orderby'] );
		} elseif ( 'selected' === $settings['source'] && 'menu_order' === $settings['orderby'] ) {
			// Keep the order the products were picked in.
			$ids = array_values( array_intersect( $settings['products'], $ids ) );
		}
		return array_values( $ids );
	}

	/**
	 * Sort product IDs by SKU or price (variable products: lowest price). Ties keep the name order.
	 *
	 * @param int[]  $ids     Product IDs.
	 * @param string $orderby sku, price or price-desc.
	 * @return int[]
	 */
	private static function sort_ids( array $ids, $orderby ) {
		$keys  = array();
		$names = array();
		foreach ( $ids as $id ) {
			$product      = wc_get_product( $id );
			$names[ $id ] = $product ? $product->get_name() : '';
			if ( 'sku' === $orderby ) {
				$keys[ $id ] = $product ? (string) $product->get_sku() : '';
			} else {
				$keys[ $id ] = $product ? (float) $product->get_price() : 0.0;
			}
		}
		usort(
			$ids,
			function ( $a, $b ) use ( $keys, $names, $orderby ) {
				if ( 'sku' === $orderby ) {
					$cmp = strnatcasecmp( $keys[ $a ], $keys[ $b ] );
				} else {
					$cmp = $keys[ $a ] <=> $keys[ $b ];
					$cmp = 'price-desc' === $orderby ? -$cmp : $cmp;
				}
				return 0 !== $cmp ? $cmp : strnatcasecmp( $names[ $a ], $names[ $b ] );
			}
		);
		return $ids;
	}

	/**
	 * Catalog data for the template.
	 *
	 * @param array $settings Settings.
	 * @param int[] $ids      Product IDs (default: from the settings).
	 * @return array title, subtitle, cover_image, sections[ id, name, anchor, products[] ], count, settings.
	 */
	public static function get_data( array $settings, ?array $ids = null ) {
		$ids      = null === $ids ? self::get_product_ids( $settings ) : $ids;
		$sections = array();
		$selected = 'category' === $settings['source'] ? $settings['categories'] : array();

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$item = self::product_data( $product, $settings );

			if ( $settings['toc'] ) {
				$term = self::primary_category( $product, $selected );
				$key  = $term ? (int) $term->term_id : 0;
				if ( ! isset( $sections[ $key ] ) ) {
					$sections[ $key ] = array(
						'id'       => $key,
						'name'     => $term ? $term->name : __( 'Other products', 'pdf-generator-for-wp' ),
						'anchor'   => 'pgfw-cat-' . $key,
						'products' => array(),
					);
				}
				$sections[ $key ]['products'][] = $item;
			} else {
				if ( ! isset( $sections[0] ) ) {
					$sections[0] = array(
						'id'       => 0,
						'name'     => '',
						'anchor'   => 'pgfw-cat-0',
						'products' => array(),
					);
				}
				$sections[0]['products'][] = $item;
			}
		}

		if ( $settings['toc'] ) {
			// Sections in category order (the selected order for "category" source), "Other" last.
			$order = $selected;
			uasort(
				$sections,
				function ( $a, $b ) use ( $order ) {
					if ( 0 === $a['id'] || 0 === $b['id'] ) {
						return 0 === $a['id'] ? 1 : -1;
					}
					$pa = array_search( $a['id'], $order, true );
					$pb = array_search( $b['id'], $order, true );
					if ( false !== $pa && false !== $pb ) {
						return $pa - $pb;
					}
					return strnatcasecmp( $a['name'], $b['name'] );
				}
			);
		}

		$data = array(
			'title'       => $settings['cover_title'],
			'subtitle'    => $settings['cover_subtitle'],
			'cover_image' => $settings['cover_image'] ? self::image_src( $settings['cover_image'], 'large' ) : '',
			'date'        => date_i18n( get_option( 'date_format' ) ),
			'sections'    => array_values( $sections ),
			'count'       => count( $ids ),
			'settings'    => $settings,
		);

		/**
		 * Filter the catalog template data.
		 *
		 * @since 1.7.0
		 * @param array $data     Data.
		 * @param array $settings Settings.
		 */
		return (array) apply_filters( 'pgfw_catalog_data', $data, $settings );
	}

	/**
	 * One product for the template.
	 *
	 * @param WC_Product $product  Product.
	 * @param array      $settings Settings.
	 * @return array
	 */
	public static function product_data( $product, array $settings ) {
		$description = $product->get_short_description();
		if ( '' === trim( $description ) ) {
			$description = $product->get_description();
		}
		$stock = '';
		if ( $settings['show_stock'] ) {
			$availability = $product->get_availability();
			$stock        = ! empty( $availability['availability'] ) ? $availability['availability'] : ( $product->is_in_stock() ? __( 'In stock', 'pdf-generator-for-wp' ) : __( 'Out of stock', 'pdf-generator-for-wp' ) );
		}
		$item = array(
			'id'          => $product->get_id(),
			'name'        => $product->get_name(),
			'url'         => get_permalink( $product->get_id() ),
			'sku'         => $settings['show_sku'] ? (string) $product->get_sku() : '',
			'price'       => $settings['show_price'] ? self::price_html( $product ) : '',
			'stock'       => wp_strip_all_tags( (string) $stock ),
			'in_stock'    => $product->is_in_stock(),
			'description' => $settings['show_description'] ? wp_trim_words( wp_strip_all_tags( strip_shortcodes( $description ) ), (int) apply_filters( 'pgfw_catalog_description_words', 30 ) ) : '',
			'image'       => $settings['show_image'] ? self::product_image( $product ) : '',
		);

		/**
		 * Filter one catalog product.
		 *
		 * @since 1.7.0
		 * @param array      $item     Product data.
		 * @param WC_Product $product  Product.
		 * @param array      $settings Settings.
		 */
		return (array) apply_filters( 'pgfw_catalog_product', $item, $product, $settings );
	}

	/**
	 * Catalog HTML.
	 *
	 * @param array $settings Settings.
	 * @param int[] $ids      Product IDs (default: from the settings).
	 * @return string
	 */
	public static function get_html( array $settings, ?array $ids = null ) {
		$pgfw_catalog = self::get_data( $settings, $ids );

		/**
		 * Filter the catalog template file.
		 *
		 * @since 1.7.0
		 * @param string $template Absolute path.
		 * @param array  $settings Settings.
		 */
		$template = (string) apply_filters( 'pgfw_catalog_template', __DIR__ . '/templates/catalog.php', $settings );
		ob_start();
		include $template;
		$html = (string) ob_get_clean();

		/**
		 * Filter the catalog HTML before rendering.
		 *
		 * @since 1.7.0
		 * @param string $html         HTML.
		 * @param array  $pgfw_catalog Template data.
		 */
		return (string) apply_filters( 'pgfw_catalog_html', $html, $pgfw_catalog );
	}

	/**
	 * Cache key of the current catalog.
	 *
	 * @param array $settings Settings.
	 * @param int[] $ids      Product IDs.
	 * @return string
	 */
	public static function cache_key( array $settings, array $ids ) {
		global $wpdb;
		$modified = '';
		if ( $ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$modified = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE ID IN ($placeholders) OR post_parent IN ($placeholders)", array_merge( $ids, $ids ) ) );
		}
		$parts = array(
			'settings' => $settings,
			'ids'      => $ids,
			'modified' => $modified,
			'products' => (string) get_option( self::VERSION, '' ),
			'currency' => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'version'  => defined( 'PDF_GENERATOR_FOR_WP_VERSION' ) ? PDF_GENERATOR_FOR_WP_VERSION : '',
			'engine'   => (string) get_option( 'pgfw_engine', '' ),
		);

		/**
		 * Filter the parts of the catalog cache key (add anything else the catalog depends on).
		 *
		 * @since 1.7.0
		 * @param array $parts    Parts.
		 * @param array $settings Settings.
		 */
		return md5( (string) wp_json_encode( apply_filters( 'pgfw_catalog_cache_key_parts', $parts, $settings ) ) );
	}

	/**
	 * Saved state.
	 *
	 * @return array status (idle|queued|running|done|failed), cache_key, file_id, path, count, generated_at, queued_at, error.
	 */
	public static function get_state() {
		$state = get_option( self::STATE, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'status'       => 'idle',
				'cache_key'    => '',
				'file_id'      => 0,
				'path'         => '',
				'count'        => 0,
				'generated_at' => 0,
				'queued_at'    => 0,
				'error'        => '',
			)
		);
	}

	/**
	 * Update the state.
	 *
	 * @param array $changes Changes.
	 * @return array New state.
	 */
	private static function update_state( array $changes ) {
		$state = array_merge( self::get_state(), $changes );
		update_option( self::STATE, $state, false );
		return $state;
	}

	/**
	 * The cached file, when it exists and matches the current settings and products.
	 *
	 * @param array|null $settings Settings (default: saved).
	 * @return string File path, '' when missing or stale.
	 */
	public static function get_cached_file( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : PGFW_Catalog_Settings::get();
		$state    = self::get_state();
		if ( '' === $state['path'] || ! file_exists( $state['path'] ) ) {
			return '';
		}
		return self::cache_key( $settings, self::get_product_ids( $settings ) ) === $state['cache_key'] ? $state['path'] : '';
	}

	/**
	 * Latest generated file, current or stale.
	 *
	 * @return string
	 */
	public static function get_latest_file() {
		$state = self::get_state();
		return '' !== $state['path'] && file_exists( $state['path'] ) ? $state['path'] : '';
	}

	/**
	 * Queue the catalog generation. Runs at once when the queue is not available.
	 *
	 * @param bool $force Rebuild even when the cache is current.
	 * @return string queued|cached|done|failed
	 */
	public static function queue( $force = false ) {
		if ( ! $force && '' !== self::get_cached_file() ) {
			return 'cached';
		}
		$payload = array( 'force' => (bool) $force );
		if ( class_exists( 'PGFW_Job' ) && PGFW_Job::is_available() ) {
			$state = self::get_state();
			if ( in_array( $state['status'], array( 'queued', 'running' ), true ) && PGFW_Job::is_pending( self::JOB, $payload ) ) {
				return 'queued';
			}
			if ( PGFW_Job::dispatch( self::JOB, $payload ) ) {
				self::update_state(
					array(
						'status'    => 'queued',
						'queued_at' => time(),
						'error'     => '',
					)
				);
				return 'queued';
			}
		}
		$result = self::generate( $force );
		return is_wp_error( $result ) ? 'failed' : 'done';
	}

	/**
	 * Queue handler.
	 *
	 * @param array $payload Payload (force).
	 * @return void
	 */
	public static function run_job( $payload = array() ) {
		self::generate( ! empty( $payload['force'] ) );
	}

	/**
	 * Generate the catalog now (or return the cached file).
	 *
	 * @param bool       $force    Rebuild even when the cache is current.
	 * @param array|null $settings Settings (default: saved).
	 * @return string|WP_Error File path.
	 */
	public static function generate( $force = false, $settings = null ) {
		$settings = is_array( $settings ) ? $settings : PGFW_Catalog_Settings::get();
		if ( ! function_exists( 'wc_get_products' ) ) {
			return self::fail( new WP_Error( 'pgfw_catalog_no_woocommerce', __( 'WooCommerce is not active.', 'pdf-generator-for-wp' ) ) );
		}
		$ids   = self::get_product_ids( $settings );
		$key   = self::cache_key( $settings, $ids );
		$state = self::get_state();
		if ( ! $force && $key === $state['cache_key'] && '' !== $state['path'] && file_exists( $state['path'] ) ) {
			if ( 'done' !== $state['status'] ) {
				self::update_state( array( 'status' => 'done' ) );
			}
			return $state['path'];
		}
		if ( empty( $ids ) ) {
			return self::fail( new WP_Error( 'pgfw_catalog_empty', __( 'No products match the catalog settings.', 'pdf-generator-for-wp' ) ) );
		}

		self::update_state(
			array(
				'status' => 'running',
				'error'  => '',
			)
		);
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}

		try {
			$html   = self::get_html( $settings, $ids );
			$engine = pgfw_get_engine( array( 'remote' => true ) );
			$engine->load_html( $html );
			$engine->set_paper( (string) apply_filters( 'pgfw_catalog_paper', $settings['paper'], $settings ), $settings['orientation'] );
			$engine->render();
			if ( method_exists( $engine, 'add_page_text' ) && apply_filters( 'pgfw_catalog_page_numbers', true, $settings ) ) {
				/* translators: {PAGE_NUM} and {PAGE_COUNT} are replaced by the PDF engine. */
				$label = __( 'Page {PAGE_NUM} of {PAGE_COUNT}', 'pdf-generator-for-wp' );
				$x     = 'landscape' === $settings['orientation'] ? 380 : 270;
				$y     = 'landscape' === $settings['orientation'] ? 570 : 815;
				$engine->add_page_text( $x, $y, $label, 'helvetica', 8, array( 0.4, 0.4, 0.4 ) );
			}
			if ( function_exists( 'wps_pgfw_apply_pdf_security' ) ) {
				wps_pgfw_apply_pdf_security( $engine );
			}
			$output = $engine->output();
		} catch ( \Throwable $e ) {
			return self::fail( new WP_Error( 'pgfw_catalog_render_failed', $e->getMessage() ) );
		}

		$dir = self::get_dir();
		if ( is_wp_error( $dir ) ) {
			return self::fail( $dir );
		}
		$path = $dir . $settings['filename'] . '-' . substr( $key, 0, 8 ) . '.pdf';
		if ( false === file_put_contents( $path, $output ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return self::fail( new WP_Error( 'pgfw_catalog_write_failed', __( 'Could not save the PDF file.', 'pdf-generator-for-wp' ) ) );
		}

		// Keep only the latest catalog.
		if ( $state['file_id'] && class_exists( 'PGFW_Generated_Files' ) ) {
			PGFW_Generated_Files::delete( (int) $state['file_id'], $state['path'] !== $path );
		} elseif ( '' !== $state['path'] && $state['path'] !== $path && file_exists( $state['path'] ) && 0 === strpos( wp_normalize_path( $state['path'] ), wp_normalize_path( $dir ) ) ) {
			wp_delete_file( $state['path'] );
		}
		$file_id = class_exists( 'PGFW_Generated_Files' ) ? PGFW_Generated_Files::add(
			array(
				'path'        => $path,
				'object_type' => self::OBJECT_TYPE,
				'object_id'   => 0,
			)
		) : 0;

		self::update_state(
			array(
				'status'       => 'done',
				'cache_key'    => $key,
				'file_id'      => (int) $file_id,
				'path'         => $path,
				'count'        => count( $ids ),
				'generated_at' => time(),
				'error'        => '',
			)
		);

		/**
		 * Fires after the catalog PDF is generated.
		 *
		 * @since 1.7.0
		 * @param string $path     File path.
		 * @param int[]  $ids      Product IDs.
		 * @param array  $settings Settings.
		 */
		do_action( 'pgfw_catalog_generated', $path, $ids, $settings );

		return $path;
	}

	/**
	 * Record a failure.
	 *
	 * @param WP_Error $error Error.
	 * @return WP_Error
	 */
	private static function fail( WP_Error $error ) {
		self::update_state(
			array(
				'status' => 'failed',
				'error'  => $error->get_error_message(),
			)
		);
		return $error;
	}

	/**
	 * Protected storage folder (uploads/pgfw-catalogs/).
	 *
	 * @return string|WP_Error Folder with trailing slash.
	 */
	public static function get_dir() {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . 'pgfw-catalogs/';
		if ( ! file_exists( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'pgfw_catalog_dir', __( 'Could not create the catalog folder.', 'pdf-generator-for-wp' ) );
		}
		if ( ! file_exists( $dir . '.htaccess' ) ) {
			file_put_contents( $dir . '.htaccess', "deny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/**
	 * Delete the catalog file and state.
	 *
	 * @return void
	 */
	public static function reset() {
		$state = self::get_state();
		if ( $state['file_id'] && class_exists( 'PGFW_Generated_Files' ) ) {
			PGFW_Generated_Files::delete( (int) $state['file_id'], true );
		}
		if ( '' !== $state['path'] && file_exists( $state['path'] ) ) {
			wp_delete_file( $state['path'] );
		}
		delete_option( self::STATE );
	}

	/**
	 * Category a product is listed under: the first of its categories that is in $preferred,
	 * else its first category.
	 *
	 * @param WC_Product $product   Product.
	 * @param int[]      $preferred Preferred category IDs.
	 * @return WP_Term|null
	 */
	private static function primary_category( $product, array $preferred ) {
		$ids = $product->get_category_ids();
		foreach ( $preferred as $id ) {
			if ( in_array( $id, $ids, true ) ) {
				$term = get_term( $id, 'product_cat' );
				return $term instanceof WP_Term ? $term : null;
			}
		}
		$default = (int) get_option( 'default_product_cat' );
		foreach ( $ids as $id ) {
			if ( (int) $id !== $default || 1 === count( $ids ) ) {
				$term = get_term( $id, 'product_cat' );
				return $term instanceof WP_Term ? $term : null;
			}
		}
		return null;
	}

	/**
	 * Image source for the PDF: a data URI of the local file (no HTTP requests while rendering),
	 * else the URL.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $size          Image size.
	 * @return string
	 */
	public static function image_src( $attachment_id, $size ) {
		$src  = '';
		$img  = wp_get_attachment_image_src( $attachment_id, $size );
		$path = self::image_path( $attachment_id, $size );
		if ( $img ) {
			$src = $img[0];
		}
		if ( '' !== $path ) {
			$type = wp_check_filetype( $path );
			$types = array( 'image/jpeg', 'image/png', 'image/gif' );
			if ( function_exists( 'imagecreatefromwebp' ) ) {
				$types[] = 'image/webp'; // The PDF engines read WebP through GD.
			}
			if ( filesize( $path ) <= 1048576 && in_array( $type['type'], $types, true ) ) {
				$src = 'data:' . $type['type'] . ';base64,' . base64_encode( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			}
		}

		/**
		 * Filter a catalog image source.
		 *
		 * @since 1.7.0
		 * @param string $src           Data URI or URL ('' for none).
		 * @param int    $attachment_id Attachment ID.
		 * @param string $size          Size.
		 */
		return (string) apply_filters( 'pgfw_catalog_image_src', $src, $attachment_id, $size );
	}

	/**
	 * Local file of an attachment image size (the full image when the size does not exist).
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $size          Image size.
	 * @return string '' when not readable.
	 */
	private static function image_path( $attachment_id, $size ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file ) {
			return '';
		}
		$meta = image_get_intermediate_size( $attachment_id, $size );
		if ( $meta && ! empty( $meta['file'] ) ) {
			$sized = trailingslashit( dirname( $file ) ) . basename( $meta['file'] );
			if ( is_readable( $sized ) ) {
				return $sized;
			}
		}
		return is_readable( $file ) ? $file : '';
	}

	/**
	 * Price HTML without screen-reader text ("Original price was: ...").
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private static function price_html( $product ) {
		$html = (string) $product->get_price_html();
		$html = preg_replace( '#<span[^>]*class="[^"]*screen-reader-text[^"]*"[^>]*>.*?</span>#s', '', $html );
		return trim( wp_kses( (string) $html, self::price_tags() ) );
	}

	/**
	 * Product image, else the WooCommerce placeholder image (when one is set).
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private static function product_image( $product ) {
		$image_id = (int) $product->get_image_id();
		if ( ! $image_id ) {
			/**
			 * Filter the placeholder image (attachment ID; 0 for none) of products without an image.
			 *
			 * @since 1.7.0
			 * @param int        $image_id Attachment ID.
			 * @param WC_Product $product  Product.
			 */
			$image_id = (int) apply_filters( 'pgfw_catalog_placeholder_image', (int) get_option( 'woocommerce_placeholder_image', 0 ), $product );
		}
		return $image_id && wp_attachment_is_image( $image_id ) ? self::image_src( $image_id, 'woocommerce_thumbnail' ) : '';
	}

	/**
	 * Tags allowed in the price HTML.
	 *
	 * @return array
	 */
	private static function price_tags() {
		return array(
			'span' => array( 'class' => true ),
			'del'  => array( 'aria-hidden' => true ),
			'ins'  => array(),
			'bdi'  => array(),
			'small' => array( 'class' => true ),
		);
	}
}
