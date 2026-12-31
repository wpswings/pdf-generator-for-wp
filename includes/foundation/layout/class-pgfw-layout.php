<?php
/**
 * PDF layout tools: table of contents, bookmarks, page numbers, [pgfw_pagebreak], [pgfw_hide] and [pgfw_toc].
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/layout
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Headings get ids when the HTML reaches the engine (pgfw_engine_html).
 * - Dompdf: a quick pre-render finds the page of each heading to fill in the table of contents, and the real
 *   render records heading positions for bookmarks, which are appended after output (PGFW_PDF_Outline).
 * - mPDF: its own table of contents (<tocpagebreak>) and bookmarks are used.
 */
class PGFW_Layout {

	/**
	 * Token for a page number in the table of contents.
	 */
	const TOKEN = '{{PGFW_TOC_PAGE:%s}}';

	/**
	 * Per engine state: headings, toc, bookmarks, positions.
	 *
	 * @var array
	 */
	private static $state = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'pgfw_pagebreak', array( __CLASS__, 'shortcode_pagebreak' ) );
		add_shortcode( 'pgfw_hide', array( __CLASS__, 'shortcode_hide' ) );
		add_shortcode( 'pgfw_toc', array( __CLASS__, 'shortcode_toc' ) );
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
		add_filter( 'pgfw_engine_html', array( __CLASS__, 'prepare_html' ), 20, 2 );
		// Last: before_render() loads this HTML again, so it must have the changes of all other filters (watermark).
		add_filter( 'pgfw_engine_html', array( __CLASS__, 'keep_html' ), PHP_INT_MAX, 2 );
		add_action( 'pgfw_before_render', array( __CLASS__, 'before_render' ), 5 );
		add_filter( 'pgfw_engine_output', array( __CLASS__, 'add_bookmarks' ), 10, 2 );
		add_filter( 'pgfw_settings_body_fields_html_arr_filter_hook', array( __CLASS__, 'body_fields' ) );
		add_filter( 'pgfw_settings_footer_fields_html_arr_filter_hook', array( __CLASS__, 'footer_fields' ) );
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array toc, toc_title, toc_depth, bookmarks, page_format, page_position.
	 */
	public static function settings() {
		$body   = get_option( 'pgfw_body_save_settings', array() );
		$body   = is_array( $body ) ? $body : array();
		$footer = get_option( 'pgfw_footer_setting_submit', array() );
		$footer = is_array( $footer ) ? $footer : array();
		$title  = isset( $body['pgfw_toc_title'] ) ? sanitize_text_field( $body['pgfw_toc_title'] ) : '';
		$format = isset( $footer['pgfw_pageno_format'] ) ? sanitize_text_field( $footer['pgfw_pageno_format'] ) : '';
		$preset = isset( $footer['pgfw_pageno_preset'] ) ? (string) $footer['pgfw_pageno_preset'] : 'custom';

		/**
		 * Filter the layout settings.
		 *
		 * @since 1.7.0
		 * @param array $settings Settings.
		 */
		return (array) apply_filters(
			'pgfw_layout_settings',
			array(
				'toc'           => isset( $body['pgfw_toc_enable'] ) && 'yes' === $body['pgfw_toc_enable'],
				'toc_title'     => '' !== $title ? $title : __( 'Contents', 'pdf-generator-for-wp' ),
				'toc_depth'     => isset( $body['pgfw_toc_depth'] ) ? min( 6, max( 1, (int) $body['pgfw_toc_depth'] ) ) : 3,
				'bookmarks'     => isset( $body['pgfw_bookmarks_enable'] ) && 'yes' === $body['pgfw_bookmarks_enable'],
				'page_format'   => '' !== $format ? $format : '{PAGE_NUM}/{PAGE_COUNT}',
				'page_position' => in_array( $preset, array( 'custom', 'bottom-center', 'bottom-right', 'top-right' ), true ) ? $preset : 'custom',
			)
		);
	}

	/**
	 * Whether a PDF is being made right now.
	 *
	 * @return bool
	 */
	public static function is_pdf() {
		$context = class_exists( 'PGFW_Events' ) ? PGFW_Events::context() : array();

		/**
		 * Filter whether shortcodes render for a PDF (page breaks shown, [pgfw_hide] content removed).
		 *
		 * @since 1.7.0
		 * @param bool  $is_pdf  PDF context.
		 * @param array $context Event context.
		 */
		return (bool) apply_filters( 'pgfw_is_pdf_context', ! empty( $context ), $context );
	}

	/**
	 * [pgfw_pagebreak]: starts a new page in the PDF; nothing on the web.
	 *
	 * @return string
	 */
	public static function shortcode_pagebreak() {
		return self::is_pdf() ? '<div class="pgfw-page-break" style="page-break-after:always;height:0;margin:0;padding:0;"></div>' : '';
	}

	/**
	 * [pgfw_hide]…[/pgfw_hide]: hidden in the PDF. [pgfw_hide in="web"]…: only in the PDF.
	 *
	 * @param array  $atts    Attributes.
	 * @param string $content Content.
	 * @return string
	 */
	public static function shortcode_hide( $atts, $content = '' ) {
		$atts = shortcode_atts( array( 'in' => 'pdf' ), $atts, 'pgfw_hide' );
		$show = 'web' === $atts['in'] ? self::is_pdf() : ! self::is_pdf();
		return $show ? do_shortcode( (string) $content ) : '';
	}

	/**
	 * [pgfw_toc]: put the table of contents here (PDF only).
	 *
	 * @return string
	 */
	public static function shortcode_toc() {
		return self::is_pdf() ? '<div class="pgfw-toc-placeholder"></div>' : '';
	}

	/**
	 * Gutenberg blocks.
	 *
	 * @return void
	 */
	public static function register_blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'pgfw-layout-blocks', plugins_url( 'assets/blocks.js', __FILE__ ), array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ), PDF_GENERATOR_FOR_WP_VERSION, true );
		register_block_type(
			'pgfw/page-break',
			array(
				'editor_script'   => 'pgfw-layout-blocks',
				'render_callback' => array( __CLASS__, 'shortcode_pagebreak' ),
			)
		);
		register_block_type(
			'pgfw/toc',
			array(
				'editor_script'   => 'pgfw-layout-blocks',
				'render_callback' => array( __CLASS__, 'shortcode_toc' ),
			)
		);
		register_block_type(
			'pgfw/hide',
			array(
				'editor_script'   => 'pgfw-layout-blocks',
				'attributes'      => array(
					'in' => array(
						'type'    => 'string',
						'default' => 'pdf',
					),
				),
				'render_callback' => function ( $attributes, $content ) {
					return self::shortcode_hide( array( 'in' => isset( $attributes['in'] ) && 'web' === $attributes['in'] ? 'web' : 'pdf' ), $content );
				},
			)
		);
	}

	/**
	 * Whether automatic table of contents / bookmarks apply to this PDF.
	 *
	 * @param PGFW_Engine_Interface $engine Engine.
	 * @return bool
	 */
	private static function applies( $engine ) {
		$context = class_exists( 'PGFW_Events' ) ? PGFW_Events::context() : array();
		$source  = isset( $context['source'] ) ? $context['source'] : '';

		/**
		 * Filter whether the automatic table of contents and bookmarks apply to a PDF ([pgfw_toc] always works).
		 *
		 * @since 1.7.0
		 * @param bool                  $applies Default: post and bulk PDFs.
		 * @param array                 $context Event context.
		 * @param PGFW_Engine_Interface $engine  Engine.
		 */
		return (bool) apply_filters( 'pgfw_layout_applies', in_array( $source, array( 'post', 'bulk' ), true ), $context, $engine );
	}

	/**
	 * Give headings ids, collect them and insert the table of contents.
	 *
	 * @param string                $html   HTML.
	 * @param PGFW_Engine_Interface $engine Engine.
	 * @return string
	 */
	public static function prepare_html( $html, $engine = null ) {
		if ( ! is_object( $engine ) ) {
			return $html;
		}
		$settings    = self::settings();
		$placeholder = false !== strpos( $html, 'pgfw-toc-placeholder' );
		$auto        = self::applies( $engine );
		$toc         = $placeholder || ( $auto && $settings['toc'] );
		$bookmarks   = $auto && $settings['bookmarks'];
		unset( self::$state[ spl_object_id( $engine ) ] );
		if ( ! $toc && ! $bookmarks ) {
			return $html;
		}

		$cover_end = self::cover_end( $html );
		$headings  = array();
		$depth     = max( $settings['toc_depth'], $bookmarks ? 6 : 1 );
		$html      = preg_replace_callback(
			'#<h([1-6])(\s[^>]*)?>(.*?)</h\1>#is',
			function ( $m ) use ( &$headings, $depth ) {
				$level = (int) $m[1];
				$title = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $m[3] ), ENT_QUOTES, 'UTF-8' ) ) );
				if ( $level > $depth || '' === $title ) {
					return $m[0];
				}
				$attrs = isset( $m[2] ) ? $m[2] : '';
				if ( preg_match( '/\sid=["\']([^"\']+)["\']/i', $attrs, $id ) ) {
					$id = $id[1];
				} else {
					$id    = 'pgfw-h-' . ( count( $headings ) + 1 );
					$attrs = ' id="' . $id . '"' . $attrs;
				}
				$headings[] = array(
					'id'    => $id,
					'level' => $level,
					'title' => $title,
				);
				return '<h' . $level . $attrs . '>' . $m[3] . '</h' . $level . '>';
			},
			$html
		);

		// Positions changed by the added ids: find the cover end again, and skip headings on the cover in the TOC.
		$cover_end = null === $cover_end ? null : self::cover_end( $html );
		$listed    = array();
		foreach ( $headings as $heading ) {
			$pos = strpos( $html, 'id="' . $heading['id'] . '"' );
			if ( $heading['level'] <= $settings['toc_depth'] && ( null === $cover_end || false === $pos || $pos > $cover_end ) ) {
				$listed[] = $heading;
			}
		}

		/**
		 * Filter the headings listed in the table of contents.
		 *
		 * @since 1.7.0
		 * @param array $listed id, level, title.
		 * @param array $headings All headings with ids.
		 */
		$listed = (array) apply_filters( 'pgfw_toc_headings', $listed, $headings );

		self::$state[ spl_object_id( $engine ) ] = array(
			'engine'    => $engine->get_name(),
			'headings'  => $headings,
			'listed'    => $listed,
			'toc'       => $toc && $listed,
			'bookmarks' => $bookmarks && $headings,
			'depth'     => $settings['toc_depth'],
			'found'     => array(),
			'html'      => '',
		);
		if ( ! $toc || ! $listed ) {
			return str_replace( '<div class="pgfw-toc-placeholder"></div>', '', $html );
		}

		if ( 'mpdf' === $engine->get_name() ) {
			$toc_html = '<tocpagebreak toc-preHTML="' . esc_attr( '<h2 class="pgfw-toc-title">' . esc_html( $settings['toc_title'] ) . '</h2>' ) . '" />';
		} else {
			$toc_html = self::toc_html( $listed, $settings['toc_title'] );
		}
		if ( $placeholder ) {
			$html = preg_replace( '#<div class="pgfw-toc-placeholder"></div>#', $toc_html, $html, 1 );
			$html = str_replace( '<div class="pgfw-toc-placeholder"></div>', '', $html );
		} elseif ( null !== $cover_end ) {
			$html = substr( $html, 0, $cover_end ) . $toc_html . substr( $html, $cover_end );
		} elseif ( preg_match( '#<body[^>]*>#i', $html, $body, PREG_OFFSET_CAPTURE ) ) {
			$at   = $body[0][1] + strlen( $body[0][0] );
			$html = substr( $html, 0, $at ) . $toc_html . substr( $html, $at );
		} else {
			$html = $toc_html . $html;
		}
		return $html; // With page number tokens; see keep_html().
	}

	/**
	 * Keep the final HTML (all filters applied) for the page numbers, and fill in temporary numbers.
	 *
	 * @param string                $html   HTML.
	 * @param PGFW_Engine_Interface $engine Engine.
	 * @return string
	 */
	public static function keep_html( $html, $engine = null ) {
		$key = is_object( $engine ) ? spl_object_id( $engine ) : 0;
		if ( empty( self::$state[ $key ]['toc'] ) ) {
			return $html;
		}
		self::$state[ $key ]['html'] = (string) $html;
		return self::fill_numbers( $html, array() );
	}

	/**
	 * Table of contents markup (Dompdf), with page number tokens.
	 *
	 * @param array  $listed Headings.
	 * @param string $title  Title.
	 * @return string
	 */
	public static function toc_html( array $listed, $title ) {
		$min  = min( wp_list_pluck( $listed, 'level' ) );
		$rows = '';
		foreach ( $listed as $heading ) {
			$indent = ( $heading['level'] - $min ) * 16;
			$weight = $heading['level'] === $min ? 'bold' : 'normal';
			$rows  .= '<tr><td style="padding:4px 8px 4px ' . $indent . 'px;font-weight:' . $weight . ';border-bottom:1px dotted #c3c4c7;"><a href="#' . esc_attr( $heading['id'] ) . '" style="color:inherit;text-decoration:none;">' . esc_html( $heading['title'] ) . '</a></td>'
				. '<td style="padding:4px 0;text-align:right;width:48px;border-bottom:1px dotted #c3c4c7;">' . sprintf( self::TOKEN, esc_attr( $heading['id'] ) ) . '</td></tr>';
		}

		$html = '<div class="pgfw-toc" style="page-break-after:always;"><h2 class="pgfw-toc-title" style="margin:0 0 12px;">' . esc_html( $title ) . '</h2><table style="width:100%;border-collapse:collapse;">' . $rows . '</table></div>';

		/**
		 * Filter the table of contents markup (keep the {{PGFW_TOC_PAGE:id}} tokens for page numbers).
		 *
		 * @since 1.7.0
		 * @param string $html   Markup.
		 * @param array  $listed Headings.
		 */
		return (string) apply_filters( 'pgfw_toc_html', $html, $listed );
	}

	/**
	 * Replace page number tokens (unknown pages become "00" so the layout keeps its size).
	 *
	 * @param string $html  HTML.
	 * @param array  $pages id => page.
	 * @return string
	 */
	public static function fill_numbers( $html, array $pages ) {
		return (string) preg_replace_callback(
			'/\{\{PGFW_TOC_PAGE:([^}]+)\}\}/',
			function ( $m ) use ( $pages ) {
				return isset( $pages[ $m[1] ] ) ? (string) (int) $pages[ $m[1] ] : '00';
			},
			$html
		);
	}

	/**
	 * Position right after the AI cover page (or null).
	 *
	 * @param string $html HTML.
	 * @return int|null
	 */
	private static function cover_end( $html ) {
		if ( ! preg_match( '/<div[^>]*class="[^"]*pgfw-ai-cover\b/', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$depth = 0;
		$pos   = $m[0][1];
		while ( preg_match( '#<(/?)div\b[^>]*>#i', $html, $tag, PREG_OFFSET_CAPTURE, $pos ) ) {
			$depth += '/' === $tag[1][0] ? -1 : 1;
			$pos    = $tag[0][1] + strlen( $tag[0][0] );
			if ( 0 === $depth ) {
				return $pos;
			}
		}
		return null;
	}

	/**
	 * Before rendering: Dompdf pre-render for page numbers and bookmark positions; mPDF options.
	 *
	 * @param PGFW_Engine_Interface $engine Engine.
	 * @return void
	 */
	public static function before_render( $engine ) {
		$key = is_object( $engine ) ? spl_object_id( $engine ) : 0;
		if ( empty( self::$state[ $key ] ) ) {
			return;
		}
		$state = self::$state[ $key ];
		if ( 'mpdf' === $state['engine'] ) {
			// Levels relative to the shallowest heading, so mPDF adds no empty parent entries.
			$level_map = function ( array $headings, $depth ) {
				$min = $headings ? min( wp_list_pluck( $headings, 'level' ) ) : 1;
				$map = array();
				for ( $level = $min; $level <= $depth; $level++ ) {
					$map[ 'H' . $level ] = $level - $min;
				}
				return $map;
			};
			if ( $state['bookmarks'] ) {
				$engine->set_option( 'h2bookmarks', $level_map( $state['headings'], 6 ) );
			}
			if ( $state['toc'] ) {
				$engine->set_option( 'h2toc', $level_map( $state['listed'], $state['depth'] ) );
			}
			return;
		}
		$native = $engine->get_native();
		if ( ! $native instanceof \Dompdf\Dompdf ) {
			return;
		}
		if ( $state['toc'] ) {
			$pre = new \Dompdf\Dompdf( clone $native->getOptions() );
			$pre->setPaper( $native->getPaperSize() );
			$pre->setBasePath( $native->getBasePath() );
			$pages = array();
			$pre->setCallbacks( array( self::collector( wp_list_pluck( $state['listed'], 'id' ), $pages ) ) );
			$pre->loadHtml( self::fill_numbers( $state['html'], array() ), 'UTF-8' );
			$pre->render();
			$native->loadHtml(
				self::fill_numbers(
					$state['html'],
					array_map(
						function ( $found ) {
							return $found['page'];
						},
						$pages
					)
				),
				'UTF-8'
			);
		}
		if ( $state['bookmarks'] ) {
			$callbacks = array();
			foreach ( (array) $native->getCallbacks() as $event => $list ) {
				foreach ( (array) $list as $callback ) {
					$callbacks[] = array(
						'event' => $event,
						'f'     => $callback,
					);
				}
			}
			$callbacks[] = self::collector( wp_list_pluck( $state['headings'], 'id' ), self::$state[ $key ]['found'] );
			$native->setCallbacks( $callbacks );
		}
	}

	/**
	 * Dompdf callback that records the page and position of headings.
	 *
	 * @param string[] $ids   Heading ids.
	 * @param array    $found Filled with id => [ page, y ] (y from the page bottom, in points).
	 * @return array
	 */
	private static function collector( array $ids, array &$found ) {
		$ids = array_flip( $ids );
		return array(
			'event' => 'end_frame',
			'f'     => function ( $frame, $canvas ) use ( $ids, &$found ) {
				$node = $frame->get_node();
				if ( ! $node instanceof DOMElement || ! preg_match( '/^h[1-6]$/i', $node->nodeName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
					return;
				}
				$id = $node->getAttribute( 'id' );
				if ( isset( $ids[ $id ] ) && ! isset( $found[ $id ] ) ) {
					$found[ $id ] = array(
						'page' => (int) $canvas->get_page_number(),
						'y'    => (float) $canvas->get_height() - (float) $frame->get_position( 'y' ) + 4,
					);
				}
			},
		);
	}

	/**
	 * Append bookmarks to Dompdf output.
	 *
	 * @param string                $pdf    PDF bytes.
	 * @param PGFW_Engine_Interface $engine Engine.
	 * @return string
	 */
	public static function add_bookmarks( $pdf, $engine ) {
		$key = is_object( $engine ) ? spl_object_id( $engine ) : 0;
		if ( empty( self::$state[ $key ]['bookmarks'] ) || empty( self::$state[ $key ]['found'] ) ) {
			return $pdf;
		}
		$items = array();
		foreach ( self::$state[ $key ]['headings'] as $heading ) {
			if ( isset( self::$state[ $key ]['found'][ $heading['id'] ] ) ) {
				$items[] = array_merge( $heading, self::$state[ $key ]['found'][ $heading['id'] ] );
			}
		}

		/**
		 * Filter the bookmarks added to a PDF.
		 *
		 * @since 1.7.0
		 * @param array $items title, level, page, y.
		 */
		return PGFW_PDF_Outline::append( $pdf, (array) apply_filters( 'pgfw_pdf_bookmarks', $items ) );
	}

	/**
	 * Draw the page number on every page with the format and position from the settings.
	 *
	 * @param PGFW_Engine_Interface $engine Engine (rendered).
	 * @param int                   $left   Custom left (px).
	 * @param int                   $top    Custom top (px).
	 * @return void
	 */
	public static function page_numbers( $engine, $left = 100, $top = 100 ) {
		$settings = self::settings();
		$label    = $settings['page_format'];
		$size     = 8;
		$x        = (float) ( $left ? $left : 100 );
		$y        = (float) ( $top ? $top : 100 );
		if ( 'custom' !== $settings['page_position'] ) {
			list( $width, $height ) = self::page_size( $engine );
			$text_width             = mb_strlen( str_replace( array( '{PAGE_NUM}', '{PAGE_COUNT}' ), '00', $label ) ) * $size * 0.55;
			$x                      = 'bottom-center' === $settings['page_position'] ? ( $width - $text_width ) / 2 : $width - $text_width - 36;
			$y                      = 'top-right' === $settings['page_position'] ? 24 : $height - 28;
		}
		$engine->add_page_text( $x, $y, $label, 'helvetica', $size, array( 0, 0, 0 ) );
	}

	/**
	 * Page width and height in points.
	 *
	 * @param PGFW_Engine_Interface $engine Engine.
	 * @return float[]
	 */
	private static function page_size( $engine ) {
		$native = $engine->get_native();
		if ( $native instanceof \Dompdf\Dompdf ) {
			$size = $native->getPaperSize();
			return array( (float) $size[2], (float) $size[3] );
		}
		if ( is_object( $native ) && isset( $native->w, $native->h ) ) {
			return array( $native->w * 72 / 25.4, $native->h * 72 / 25.4 );
		}
		return array( 595.28, 841.89 );
	}

	/**
	 * Settings fields under Body.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function body_fields( $fields ) {
		$saved = get_option( 'pgfw_body_save_settings', array() );
		$saved = is_array( $saved ) ? $saved : array();
		$value = function ( $key, $default ) use ( $saved ) {
			return isset( $saved[ $key ] ) ? $saved[ $key ] : $default;
		};
		$yes   = array(
			'yes' => __( 'YES', 'pdf-generator-for-wp' ),
			'no'  => __( 'NO', 'pdf-generator-for-wp' ),
		);
		$new   = array(
			array(
				'title'        => __( 'Table of contents', 'pdf-generator-for-wp' ),
				'type'         => 'radio-switch',
				'description'  => __( 'Add a table of contents with page numbers at the start of post PDFs (after the cover page). Put [pgfw_toc] or the "PDF Table of Contents" block in a post to choose the place.', 'pdf-generator-for-wp' ),
				'id'           => 'pgfw_toc_enable',
				'value'        => $value( 'pgfw_toc_enable', 'no' ),
				'class'        => 'pgfw_toc_enable',
				'name'         => 'pgfw_toc_enable',
				'parent-class' => 'wps_pgfw_setting_separate_border',
				'options'      => $yes,
			),
			array(
				'title'        => __( 'Table of contents title', 'pdf-generator-for-wp' ),
				'type'         => 'text',
				'description'  => __( 'Heading above the table of contents.', 'pdf-generator-for-wp' ),
				'id'           => 'pgfw_toc_title',
				'value'        => $value( 'pgfw_toc_title', '' ),
				'class'        => 'pgfw_toc_title',
				'name'         => 'pgfw_toc_title',
				'placeholder'  => __( 'Contents', 'pdf-generator-for-wp' ),
				'parent-class' => 'wps_pgfw_setting_separate_border',
			),
			array(
				'title'        => __( 'Headings in the table of contents', 'pdf-generator-for-wp' ),
				'type'         => 'select',
				'description'  => __( 'Deepest heading level listed.', 'pdf-generator-for-wp' ),
				'id'           => 'pgfw_toc_depth',
				'value'        => $value( 'pgfw_toc_depth', '3' ),
				'class'        => 'pgfw_toc_depth',
				'name'         => 'pgfw_toc_depth',
				'parent-class' => 'wps_pgfw_setting_separate_border',
				'options'      => array(
					'1' => __( 'H1 only', 'pdf-generator-for-wp' ),
					'2' => __( 'H1 to H2', 'pdf-generator-for-wp' ),
					'3' => __( 'H1 to H3', 'pdf-generator-for-wp' ),
					'4' => __( 'H1 to H4', 'pdf-generator-for-wp' ),
					'6' => __( 'All headings', 'pdf-generator-for-wp' ),
				),
			),
			array(
				'title'        => __( 'Bookmarks', 'pdf-generator-for-wp' ),
				'type'         => 'radio-switch',
				'description'  => __( 'Add bookmarks from the headings, shown in the side panel of PDF readers for quick navigation.', 'pdf-generator-for-wp' ),
				'id'           => 'pgfw_bookmarks_enable',
				'value'        => $value( 'pgfw_bookmarks_enable', 'no' ),
				'class'        => 'pgfw_bookmarks_enable',
				'name'         => 'pgfw_bookmarks_enable',
				'parent-class' => 'wps_pgfw_setting_separate_border',
				'options'      => $yes,
			),
		);
		return array_merge( $fields, $new );
	}

	/**
	 * Page number format and position under Footer (after the page number fields).
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function footer_fields( $fields ) {
		$saved = get_option( 'pgfw_footer_setting_submit', array() );
		$saved = is_array( $saved ) ? $saved : array();
		$new   = array(
			array(
				'title'        => __( 'Page number text', 'pdf-generator-for-wp' ),
				'type'         => 'text',
				'description'  => __( 'Text of the page number. {PAGE_NUM} is the page, {PAGE_COUNT} the total, e.g. "Page {PAGE_NUM} of {PAGE_COUNT}".', 'pdf-generator-for-wp' ),
				'id'           => 'pgfw_pageno_format',
				'value'        => isset( $saved['pgfw_pageno_format'] ) ? $saved['pgfw_pageno_format'] : '',
				'class'        => 'wps_pgfw_pro_tag',
				'name'         => 'pgfw_pageno_format',
				'placeholder'  => '{PAGE_NUM}/{PAGE_COUNT}',
				'parent-class' => 'wps_pgfw_setting_separate_border',
			),
			array(
				'title'        => __( 'Page number placement', 'pdf-generator-for-wp' ),
				'type'         => 'select',
				'description'  => __( '"Custom" uses the left and top values above.', 'pdf-generator-for-wp' ),
				'id'           => 'pgfw_pageno_preset',
				'value'        => isset( $saved['pgfw_pageno_preset'] ) ? $saved['pgfw_pageno_preset'] : 'custom',
				'class'        => 'wps_pgfw_pro_tag',
				'name'         => 'pgfw_pageno_preset',
				'parent-class' => 'wps_pgfw_setting_separate_border',
				'options'      => array(
					'custom'        => __( 'Custom', 'pdf-generator-for-wp' ),
					'bottom-center' => __( 'Bottom centre', 'pdf-generator-for-wp' ),
					'bottom-right'  => __( 'Bottom right', 'pdf-generator-for-wp' ),
					'top-right'     => __( 'Top right', 'pdf-generator-for-wp' ),
				),
			),
		);
		$after = array_search( 'pgfw_wartermark_position', array_column( $fields, 'id' ), true );
		if ( false === $after ) {
			return array_merge( $fields, $new );
		}
		array_splice( $fields, $after + 1, 0, $new );
		return $fields;
	}
}
