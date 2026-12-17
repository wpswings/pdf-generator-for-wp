<?php
/**
 * The pgfw_document post type: one saved document definition (template + settings).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/documents
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Document_CPT.
 */
class PGFW_Document_CPT {

	/**
	 * Post type slug.
	 */
	const POST_TYPE = 'pgfw_document';

	/**
	 * Meta key: document type (invoice, packing_slip, catalog, form, post ...).
	 */
	const META_TYPE = '_pgfw_document_type';

	/**
	 * Meta key: render engine slug ('' = active engine).
	 */
	const META_ENGINE = '_pgfw_document_engine';

	/**
	 * Meta key: Builder JSON template.
	 */
	const META_TEMPLATE = '_pgfw_document_template';

	/**
	 * Register the post type and its meta.
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'PDF Documents', 'pdf-generator-for-wp' ),
					'singular_name' => __( 'PDF Document', 'pdf-generator-for-wp' ),
					'add_new_item'  => __( 'Add New PDF Document', 'pdf-generator-for-wp' ),
					'edit_item'     => __( 'Edit PDF Document', 'pdf-generator-for-wp' ),
					'search_items'  => __( 'Search PDF Documents', 'pdf-generator-for-wp' ),
					'not_found'     => __( 'No PDF documents found.', 'pdf-generator-for-wp' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'hierarchical'        => false,
				'supports'            => array( 'title', 'author', 'custom-fields' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'capabilities'        => array(
					'create_posts' => 'manage_options',
				),
			)
		);

		$meta = array(
			self::META_TYPE     => 'sanitize_key',
			self::META_ENGINE   => 'sanitize_key',
			self::META_TEMPLATE => null,
		);
		foreach ( $meta as $key => $sanitize ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => $sanitize,
					'auth_callback'     => function () {
						return current_user_can( 'manage_options' );
					},
				)
			);
		}
	}

	/**
	 * Create a document.
	 *
	 * @param string $title Title.
	 * @param string $type  Document type.
	 * @param array  $args  Optional: engine, template, status, author.
	 * @return int|WP_Error Post ID.
	 */
	public static function create( $title, $type, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'engine'   => '',
				'template' => '',
				'status'   => 'publish',
				'author'   => get_current_user_id(),
			)
		);
		return wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_title'  => $title,
				'post_status' => $args['status'],
				'post_author' => (int) $args['author'],
				'meta_input'  => array(
					self::META_TYPE     => sanitize_key( $type ),
					self::META_ENGINE   => sanitize_key( $args['engine'] ),
					self::META_TEMPLATE => is_string( $args['template'] ) ? $args['template'] : wp_json_encode( $args['template'] ),
				),
			),
			true
		);
	}

	/**
	 * Documents of a type.
	 *
	 * @param string $type Document type.
	 * @return WP_Post[]
	 */
	public static function get_by_type( $type ) {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'meta_key'       => self::META_TYPE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => sanitize_key( $type ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}
}
