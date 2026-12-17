<?php
/**
 * Builder JSON schema v2: a versioned, self-describing layout format that both the editor and AI tools can read and write.
 *
 * Shape:
 * {
 *   "schema": "pgfw-builder", "version": 2,
 *   "page": { "unit": "px", "width": 794, "height": 1123, "background": "#ffffff" },
 *   "watermark": { "enable": false, "text": "", "color": "#999999", "opacity": 0.2, "font_size": 60 },
 *   "pages": [ { "id": "page_1", "blocks": [ {
 *       "id": "...", "type": "text|image|meta|rectangle",
 *       "frame": { "x": 0, "y": 0, "width": 200, "height": 30 },
 *       "style": { "font_size": 14, "color": "#000000", "align": "left", "bold": false, "italic": false,
 *                  "background": "", "border": { "width": 0, "color": "#000000" } },
 *       "data":  { "source": "static", "content": "", "meta_key": "", "label": "" }
 *   } ] } ]
 * }
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/builder
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Builder_Schema.
 */
class PGFW_Builder_Schema {

	/**
	 * Schema identifier.
	 */
	const SCHEMA = 'pgfw-builder';

	/**
	 * Current schema version.
	 */
	const VERSION = 2;

	/**
	 * Allowed block types.
	 *
	 * @return string[]
	 */
	public static function block_types() {
		/**
		 * Filter the Builder block types.
		 *
		 * @since 1.7.0
		 * @param string[] $types Block types.
		 */
		return (array) apply_filters( 'pgfw_builder_block_types', array( 'text', 'image', 'meta', 'rectangle', 'signature', 'field' ) );
	}

	/**
	 * Empty v2 document.
	 *
	 * @return array
	 */
	public static function empty_document() {
		return array(
			'schema'    => self::SCHEMA,
			'version'   => self::VERSION,
			'page'      => array(
				'unit'       => 'px',
				'width'      => 794,
				'height'     => 1123,
				'background' => '',
			),
			'watermark' => self::default_watermark(),
			'pages'     => array(
				array(
					'id'     => 'page_1',
					'blocks' => array(),
				),
			),
		);
	}

	/**
	 * Default watermark.
	 *
	 * @return array
	 */
	public static function default_watermark() {
		return array(
			'enable'    => false,
			'text'      => '',
			'color'     => '#999999',
			'opacity'   => 0.2,
			'font_size' => 60,
		);
	}

	/**
	 * Convert a 1.6.x layout (pages[] or legacy blocks[]) to a v2 document.
	 *
	 * @param array $layout v1 layout for one post type.
	 * @param array $size   Optional page size in px: width, height.
	 * @return array
	 */
	public static function from_v1( $layout, array $size = array() ) {
		$layout = is_array( $layout ) ? $layout : array();
		$doc    = self::empty_document();

		if ( ! empty( $size['width'] ) && ! empty( $size['height'] ) ) {
			$doc['page']['width']  = (int) $size['width'];
			$doc['page']['height'] = (int) $size['height'];
		}
		$doc['page']['background'] = ! empty( $layout['background_color'] ) ? (string) $layout['background_color'] : '';
		if ( ! empty( $layout['watermark'] ) && is_array( $layout['watermark'] ) ) {
			$doc['watermark'] = array_merge( self::default_watermark(), $layout['watermark'] );
		}

		if ( ! empty( $layout['pages'] ) && is_array( $layout['pages'] ) ) {
			$pages = array_values( $layout['pages'] );
		} elseif ( ! empty( $layout['blocks'] ) && is_array( $layout['blocks'] ) ) {
			$pages = array( array( 'blocks' => $layout['blocks'] ) );
		} else {
			$pages = array( array( 'blocks' => array() ) );
		}

		$doc['pages'] = array();
		foreach ( $pages as $index => $page ) {
			$blocks = ( is_array( $page ) && ! empty( $page['blocks'] ) && is_array( $page['blocks'] ) ) ? $page['blocks'] : array();
			$doc['pages'][] = array(
				'id'     => 'page_' . ( $index + 1 ),
				'blocks' => array_values( array_filter( array_map( array( __CLASS__, 'block_from_v1' ), $blocks ) ) ),
			);
		}
		return self::sanitize( $doc );
	}

	/**
	 * Convert a v2 document back to the 1.6.x layout shape used by the current editor and renderer.
	 *
	 * @param array $doc v2 document.
	 * @return array
	 */
	public static function to_v1( array $doc ) {
		$doc   = self::sanitize( $doc );
		$pages = array();
		foreach ( $doc['pages'] as $page ) {
			$blocks = array();
			foreach ( $page['blocks'] as $block ) {
				$blocks[] = array(
					'id'               => $block['id'],
					'type'             => $block['type'],
					'x'                => $block['frame']['x'],
					'y'                => $block['frame']['y'],
					'width'            => $block['frame']['width'],
					'height'           => $block['frame']['height'],
					'font_size'        => $block['style']['font_size'],
					'color'            => $block['style']['color'],
					'align'            => $block['style']['align'],
					'bold'             => $block['style']['bold'],
					'italic'           => $block['style']['italic'],
					'background_color' => $block['style']['background'],
					'border_width'     => $block['style']['border']['width'],
					'border_color'     => $block['style']['border']['color'],
					'source'           => $block['data']['source'],
					'content'          => $block['data']['content'],
					'meta_key'         => $block['data']['meta_key'],
					'label'            => $block['data']['label'],
					'field_type'       => $block['data']['field_type'],
					'field_name'       => $block['data']['field_name'],
					'options'          => $block['data']['options'],
					'conditions'       => $block['conditions'],
				);
			}
			$pages[] = array( 'blocks' => $blocks );
		}
		return array(
			'pages'            => $pages,
			'background_color' => $doc['page']['background'],
			'watermark'        => $doc['watermark'],
		);
	}

	/**
	 * Validate a v2 document.
	 *
	 * @param mixed $doc Document.
	 * @return true|WP_Error
	 */
	public static function validate( $doc ) {
		if ( ! is_array( $doc ) ) {
			return new WP_Error( 'pgfw_builder_invalid', __( 'Builder document must be an object.', 'pdf-generator-for-wp' ) );
		}
		if ( ( isset( $doc['schema'] ) ? $doc['schema'] : '' ) !== self::SCHEMA ) {
			return new WP_Error( 'pgfw_builder_schema', __( 'Unknown Builder schema.', 'pdf-generator-for-wp' ) );
		}
		if ( (int) ( isset( $doc['version'] ) ? $doc['version'] : 0 ) !== self::VERSION ) {
			return new WP_Error( 'pgfw_builder_version', __( 'Unsupported Builder schema version.', 'pdf-generator-for-wp' ) );
		}
		if ( empty( $doc['pages'] ) || ! is_array( $doc['pages'] ) ) {
			return new WP_Error( 'pgfw_builder_pages', __( 'Builder document needs at least one page.', 'pdf-generator-for-wp' ) );
		}
		foreach ( $doc['pages'] as $p => $page ) {
			if ( ! isset( $page['blocks'] ) || ! is_array( $page['blocks'] ) ) {
				/* translators: %d: page number. */
				return new WP_Error( 'pgfw_builder_blocks', sprintf( __( 'Page %d has no blocks list.', 'pdf-generator-for-wp' ), $p + 1 ) );
			}
			foreach ( $page['blocks'] as $b => $block ) {
				if ( ! is_array( $block ) || ! in_array( isset( $block['type'] ) ? $block['type'] : '', self::block_types(), true ) ) {
					/* translators: 1: block number, 2: page number. */
					return new WP_Error( 'pgfw_builder_block_type', sprintf( __( 'Block %1$d on page %2$d has an unknown type.', 'pdf-generator-for-wp' ), $b + 1, $p + 1 ) );
				}
				if ( ! isset( $block['frame'] ) || ! is_array( $block['frame'] ) ) {
					/* translators: 1: block number, 2: page number. */
					return new WP_Error( 'pgfw_builder_block_frame', sprintf( __( 'Block %1$d on page %2$d has no frame.', 'pdf-generator-for-wp' ), $b + 1, $p + 1 ) );
				}
			}
		}
		return true;
	}

	/**
	 * Sanitize a v2 document (fills defaults, clamps values, strips unknown keys).
	 *
	 * @param array $doc Document.
	 * @return array
	 */
	public static function sanitize( array $doc ) {
		$clean = self::empty_document();

		$page                         = isset( $doc['page'] ) && is_array( $doc['page'] ) ? $doc['page'] : array();
		$clean['page']['width']       = isset( $page['width'] ) ? max( 10, (int) $page['width'] ) : $clean['page']['width'];
		$clean['page']['height']      = isset( $page['height'] ) ? max( 10, (int) $page['height'] ) : $clean['page']['height'];
		$clean['page']['background']  = isset( $page['background'] ) ? (string) sanitize_hex_color( $page['background'] ) : '';

		$wm                 = isset( $doc['watermark'] ) && is_array( $doc['watermark'] ) ? $doc['watermark'] : array();
		$clean['watermark'] = array(
			'enable'    => ! empty( $wm['enable'] ),
			'text'      => isset( $wm['text'] ) ? sanitize_text_field( $wm['text'] ) : '',
			'color'     => ! empty( $wm['color'] ) && sanitize_hex_color( $wm['color'] ) ? sanitize_hex_color( $wm['color'] ) : '#999999',
			'opacity'   => isset( $wm['opacity'] ) ? max( 0.05, min( 1, (float) $wm['opacity'] ) ) : 0.2,
			'font_size' => isset( $wm['font_size'] ) ? max( 10, (int) $wm['font_size'] ) : 60,
		);

		$clean['pages'] = array();
		$pages          = isset( $doc['pages'] ) && is_array( $doc['pages'] ) ? array_values( $doc['pages'] ) : array();
		foreach ( $pages as $index => $page_item ) {
			$blocks = array();
			foreach ( ( isset( $page_item['blocks'] ) && is_array( $page_item['blocks'] ) ) ? $page_item['blocks'] : array() as $block ) {
				$block = self::sanitize_block( $block );
				if ( $block ) {
					$blocks[] = $block;
				}
			}
			$clean['pages'][] = array(
				'id'     => ! empty( $page_item['id'] ) ? sanitize_key( $page_item['id'] ) : 'page_' . ( $index + 1 ),
				'blocks' => $blocks,
			);
		}
		if ( empty( $clean['pages'] ) ) {
			$clean['pages'] = self::empty_document()['pages'];
		}
		return $clean;
	}

	/**
	 * Sanitize one v2 block.
	 *
	 * @param mixed $block Block.
	 * @return array|null
	 */
	public static function sanitize_block( $block ) {
		if ( ! is_array( $block ) || empty( $block['type'] ) || ! in_array( $block['type'], self::block_types(), true ) ) {
			return null;
		}
		$frame  = isset( $block['frame'] ) && is_array( $block['frame'] ) ? $block['frame'] : array();
		$style  = isset( $block['style'] ) && is_array( $block['style'] ) ? $block['style'] : array();
		$border = isset( $style['border'] ) && is_array( $style['border'] ) ? $style['border'] : array();
		$data   = isset( $block['data'] ) && is_array( $block['data'] ) ? $block['data'] : array();
		$align  = isset( $style['align'] ) ? $style['align'] : 'left';
		$color  = isset( $style['color'] ) ? sanitize_hex_color( $style['color'] ) : '';
		$bcolor = isset( $border['color'] ) ? sanitize_hex_color( $border['color'] ) : '';

		return array(
			'id'    => ! empty( $block['id'] ) ? sanitize_key( $block['id'] ) : uniqid( 'pgfw_block_' ),
			'type'  => $block['type'],
			'frame' => array(
				'x'      => isset( $frame['x'] ) ? (int) $frame['x'] : 0,
				'y'      => isset( $frame['y'] ) ? (int) $frame['y'] : 0,
				'width'  => isset( $frame['width'] ) ? max( 1, (int) $frame['width'] ) : 100,
				'height' => isset( $frame['height'] ) ? max( 1, (int) $frame['height'] ) : 30,
			),
			'style' => array(
				'font_size'  => isset( $style['font_size'] ) ? max( 1, (int) $style['font_size'] ) : 14,
				'color'      => $color ? $color : '#000000',
				'align'      => in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'left',
				'bold'       => ! empty( $style['bold'] ),
				'italic'     => ! empty( $style['italic'] ),
				'background' => isset( $style['background'] ) ? (string) sanitize_hex_color( $style['background'] ) : '',
				'border'     => array(
					'width' => isset( $border['width'] ) ? max( 0, (int) $border['width'] ) : 0,
					'color' => $bcolor ? $bcolor : '#000000',
				),
			),
			'data'  => array(
				'source'   => isset( $data['source'] ) ? sanitize_text_field( $data['source'] ) : 'static',
				'content'  => isset( $data['content'] ) ? ( 'signature' === $block['type'] && class_exists( 'PGFW_Builder_Fields' ) ? PGFW_Builder_Fields::sanitize_image_source( $data['content'] ) : wp_kses_post( $data['content'] ) ) : '',
				'meta_key' => isset( $data['meta_key'] ) ? sanitize_text_field( $data['meta_key'] ) : '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'label'      => isset( $data['label'] ) ? sanitize_text_field( $data['label'] ) : '',
				'field_type' => isset( $data['field_type'] ) ? sanitize_key( $data['field_type'] ) : '',
				'field_name' => isset( $data['field_name'] ) && class_exists( 'PGFW_Builder_Fields' ) ? PGFW_Builder_Fields::sanitize_field_name( $data['field_name'] ) : '',
				'options'    => isset( $data['options'] ) ? sanitize_text_field( $data['options'] ) : '',
			),
			'conditions' => isset( $block['conditions'] ) && class_exists( 'PGFW_Builder_Conditions' ) ? PGFW_Builder_Conditions::sanitize( $block['conditions'] ) : array(),
		);
	}

	/**
	 * Convert one v1 block to v2.
	 *
	 * @param mixed $block v1 block.
	 * @return array|null
	 */
	public static function block_from_v1( $block ) {
		if ( ! is_array( $block ) || empty( $block['type'] ) ) {
			return null;
		}
		$v = function ( $key, $fallback ) use ( $block ) {
			return array_key_exists( $key, $block ) ? $block[ $key ] : $fallback;
		};
		return self::sanitize_block(
			array(
				'id'    => $v( 'id', '' ),
				'type'  => $block['type'],
				'frame' => array(
					'x'      => $v( 'x', 0 ),
					'y'      => $v( 'y', 0 ),
					'width'  => $v( 'width', 100 ),
					'height' => $v( 'height', 30 ),
				),
				'style' => array(
					'font_size'  => $v( 'font_size', 14 ),
					'color'      => $v( 'color', '#000000' ),
					'align'      => $v( 'align', 'left' ),
					'bold'       => $v( 'bold', false ),
					'italic'     => $v( 'italic', false ),
					'background' => $v( 'background_color', '' ),
					'border'     => array(
						'width' => $v( 'border_width', 0 ),
						'color' => $v( 'border_color', '#000000' ),
					),
				),
				'data'  => array(
					'source'   => $v( 'source', 'static' ),
					'content'  => $v( 'content', '' ),
					'meta_key' => $v( 'meta_key', '' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'label'      => $v( 'label', '' ),
					'field_type' => $v( 'field_type', '' ),
					'field_name' => $v( 'field_name', '' ),
					'options'    => $v( 'options', '' ),
				),
				'conditions' => $v( 'conditions', array() ),
			)
		);
	}

	/**
	 * JSON Schema (draft 2020-12) of the v2 document, for validation and AI prompts.
	 *
	 * @return array
	 */
	public static function json_schema() {
		$json = file_get_contents( __DIR__ . '/builder-v2.schema.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return $json ? (array) json_decode( $json, true ) : array();
	}
}
