<?php
/**
 * Generates a PDF for each submitted form entry, using the form's settings, and
 * hands it to the adapter for the notification email.
 *
 * Files are stored in uploads/pgfw-forms/{source}/ (direct access blocked) and recorded
 * in the generated-files table; retention_days sets when the purge cron deletes them.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form PDF generation.
 */
class PGFW_Form_PDF {

	/**
	 * Files generated in this request: "source:form_id:entry_key" => path.
	 *
	 * @var array
	 */
	private static $generated = array();

	/**
	 * Hook generation and attachments.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'pgfw_form_submitted', array( __CLASS__, 'on_submitted' ), 10, 2 );
		add_filter( 'pgfw_form_attachments', array( __CLASS__, 'attachments' ), 10, 3 );
	}

	/**
	 * Entry submitted: generate when enabled for the form.
	 *
	 * @param array             $entry   Normalised entry.
	 * @param PGFW_Form_Adapter $adapter Adapter.
	 * @return void
	 */
	public static function on_submitted( $entry, $adapter ) {
		$settings = PGFW_Form_Settings::get( $entry['source'], $entry['form_id'] );
		if ( empty( $settings['enabled'] ) ) {
			return;
		}
		$path = self::generate( $entry, $adapter, $settings );
		if ( is_wp_error( $path ) ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( $path->get_error_message(), array( 'source' => 'pdf-generator-for-wp' ) );
			}
			return;
		}
		self::$generated[ self::entry_key( $entry ) ] = $path;
	}

	/**
	 * Attach the entry's PDF when the form has "attach" on.
	 *
	 * @param string[]          $files   Files.
	 * @param array             $entry   Entry.
	 * @param PGFW_Form_Adapter $adapter Adapter.
	 * @return string[]
	 */
	public static function attachments( $files, $entry, $adapter = null ) {
		$key = self::entry_key( $entry );
		if ( empty( self::$generated[ $key ] ) ) {
			return $files;
		}
		$settings = PGFW_Form_Settings::get( $entry['source'], $entry['form_id'] );
		if ( ! empty( $settings['attach'] ) ) {
			$files[] = self::$generated[ $key ];
		}
		return $files;
	}

	/**
	 * Generated file of an entry in this request.
	 *
	 * @param array $entry Entry.
	 * @return string
	 */
	public static function get_generated( array $entry ) {
		$key = self::entry_key( $entry );
		return isset( self::$generated[ $key ] ) ? self::$generated[ $key ] : '';
	}

	/**
	 * Render and store the PDF.
	 *
	 * @param array             $entry    Entry.
	 * @param PGFW_Form_Adapter $adapter  Adapter.
	 * @param array             $settings Form settings.
	 * @return string|WP_Error Path.
	 */
	public static function generate( array $entry, $adapter, array $settings ) {
		if ( ! isset( $entry['meta']['form_title'] ) ) {
			$entry['meta']['form_title'] = self::form_title( $adapter, $entry['form_id'] );
		}
		if ( ! empty( $settings['field_map'] ) ) {
			$entry = PGFW_Form_Settings::apply_map( $entry, (array) $settings['field_map'] );
		}
		$context = array(
			'form_entry'   => $entry,
			'form_adapter' => $adapter,
			'post'         => null,
			'user'         => (int) $entry['user_id'],
		);

		// A Builder document fills in its own smart tags; parsing its HTML again would run tags typed by the visitor.
		$document = self::get_document( $settings['template'] );
		$html     = $document ? self::render_document( $document, $context ) : '';
		$paper    = '' !== $html ? self::paper( $document ) : 'A4';
		if ( '' === $html ) {
			$html = PGFW_Smart_Tags::parse( self::get_template_html( $settings, $entry ), $context );
		}

		/**
		 * Filter the final HTML of a form PDF.
		 *
		 * @param string $html     HTML.
		 * @param array  $entry    Entry.
		 * @param array  $settings Form settings.
		 */
		$html = (string) apply_filters( 'pgfw_form_pdf_html', $html, $entry, $settings );

		try {
			$engine = pgfw_get_engine( array( 'remote' => true ) );
			$engine->load_html( $html );
			$engine->set_paper( apply_filters( 'pgfw_form_pdf_paper', $paper, $entry ) );
			$engine->render();
			if ( function_exists( 'wps_pgfw_apply_pdf_security' ) ) {
				wps_pgfw_apply_pdf_security( $engine );
			}
			$output = $engine->output();
		} catch ( Throwable $e ) {
			return new WP_Error( 'pgfw_form_pdf_failed', $e->getMessage() );
		}

		$dir = self::get_dir( $entry['source'] );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$name = self::file_name( $settings['filename'], $context, $entry );
		// Own secret folder per file: nginx ignores the .htaccess, and names made from form fields can be guessed.
		$dir .= '/' . strtolower( wp_generate_password( 32, false ) );
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'pgfw_form_pdf_dir', __( 'Could not create the form PDF folder.', 'pdf-generator-for-wp' ) );
		}
		$path = trailingslashit( $dir ) . wp_unique_filename( $dir, $name );
		if ( false === file_put_contents( $path, $output ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'pgfw_form_pdf_write', __( 'Could not write the form PDF.', 'pdf-generator-for-wp' ) );
		}

		$days = (int) $settings['retention_days'];
		if ( class_exists( 'PGFW_Generated_Files' ) ) {
			PGFW_Generated_Files::add(
				array(
					'path'        => $path,
					'object_type' => 'form_' . $entry['source'],
					'object_id'   => is_numeric( $entry['entry_id'] ) ? (int) $entry['entry_id'] : 0,
					'owner_id'    => (int) $entry['user_id'],
					'expires_at'  => $days > 0 ? time() + $days * DAY_IN_SECONDS : null,
				)
			);
		}

		/**
		 * Fires after a form PDF was generated.
		 *
		 * @param string $path     File path.
		 * @param array  $entry    Entry.
		 * @param array  $settings Form settings.
		 */
		do_action( 'pgfw_form_pdf_generated', $path, $entry, $settings );

		return $path;
	}

	/**
	 * Template HTML (with smart tags) for the form settings.
	 *
	 * @param array $settings Settings.
	 * @param array $entry    Entry.
	 * @return string
	 */
	public static function get_template_html( array $settings, array $entry ) {
		$html = '';
		if ( 'custom' === $settings['template'] && '' !== trim( $settings['custom_html'] ) ) {
			$html = $settings['custom_html'];
		} elseif ( ctype_digit( (string) $settings['template'] ) ) {
			// Document with HTML instead of a Builder template (Builder documents: see render_document()).
			$document = get_post( (int) $settings['template'] );
			if ( $document && class_exists( 'PGFW_Document_CPT' ) && PGFW_Document_CPT::POST_TYPE === $document->post_type ) {
				$html = $document->post_content;
			}
		}
		if ( '' === trim( $html ) ) {
			ob_start();
			$pgfw_form_entry = $entry;
			include self::locate_template( $entry['source'] );
			$html = (string) ob_get_clean();
		}
		return $html;
	}

	/**
	 * Builder template (v2 schema) of the PDF document chosen for a form.
	 *
	 * @param string $template Template setting (document ID).
	 * @return array Empty when the setting is not a document with a Builder template.
	 */
	public static function get_document( $template ) {
		if ( ! ctype_digit( (string) $template ) || ! class_exists( 'PGFW_Document_CPT' ) || ! class_exists( 'PGFW_Builder_Schema' ) ) {
			return array();
		}
		$post = get_post( (int) $template );
		if ( ! $post || PGFW_Document_CPT::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return array();
		}
		$document = json_decode( (string) get_post_meta( $post->ID, PGFW_Document_CPT::META_TEMPLATE, true ), true );
		return is_array( $document ) && true === PGFW_Builder_Schema::validate( $document ) ? $document : array();
	}

	/**
	 * HTML of a Builder document for a form entry.
	 *
	 * @param array $document Builder document.
	 * @param array $context  Smart tag context.
	 * @return string
	 */
	private static function render_document( array $document, array $context ) {
		require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'admin/partials/pdf_templates/pdf-generator-for-wp-builder-render.php';
		return pgfw_builder_render_pages( PGFW_Builder_Schema::to_v1( $document ), $context, PGFW_Builder_Schema::sanitize( $document )['page'] );
	}

	/**
	 * Paper of a Builder document: its canvas size in points (96 px = 72 pt).
	 *
	 * @param array $document Builder document.
	 * @return array
	 */
	private static function paper( array $document ) {
		$page = PGFW_Builder_Schema::sanitize( $document )['page'];
		return array( 0, 0, $page['width'] * 0.75, $page['height'] * 0.75 );
	}

	/**
	 * Placeholders of a Builder document as text, for the field mapper.
	 *
	 * @param array $document Builder document.
	 * @return string
	 */
	public static function document_text( array $document ) {
		$text = '';
		foreach ( PGFW_Builder_Schema::to_v1( $document )['pages'] as $page ) {
			foreach ( $page['blocks'] as $block ) {
				$text .= $block['label'] . ' ' . ( 'signature' === $block['type'] ? '' : $block['content'] ) . "\n";
				if ( 'signature' === $block['type'] && 'field' === $block['source'] ) {
					$text .= $block['label'] . ' {{' . $block['meta_key'] . "}}\n";
				}
				foreach ( isset( $block['conditions']['rules'] ) ? (array) $block['conditions']['rules'] : array() as $rule ) {
					$text .= '{{' . $rule['field'] . "}}\n";
				}
			}
		}
		return $text;
	}

	/**
	 * Default template: theme override first.
	 *
	 * @param string $source Adapter ID.
	 * @return string
	 */
	public static function locate_template( $source ) {
		$source   = sanitize_key( $source );
		$template = locate_template( array( 'pdf-generator-for-wp/forms/' . $source . '.php', 'pdf-generator-for-wp/forms/entry.php' ) );
		if ( ! $template ) {
			$template = PDF_GENERATOR_FOR_WP_DIR_PATH . 'templates/forms/entry.php';
		}
		return (string) apply_filters( 'pgfw_form_pdf_template', $template, $source );
	}

	/**
	 * File name from the pattern.
	 *
	 * @param string $pattern Pattern with smart tags.
	 * @param array  $context Smart tag context.
	 * @param array  $entry   Entry.
	 * @return string
	 */
	public static function file_name( $pattern, array $context, array $entry ) {
		// Smart tags escape their values for HTML: decode before turning them into a file name.
		$text = html_entity_decode( PGFW_Smart_Tags::parse( (string) $pattern, $context ), ENT_QUOTES, 'UTF-8' );
		$name = sanitize_file_name( remove_accents( wp_strip_all_tags( $text ) ) );
		$name = preg_replace( '/\.pdf$/i', '', trim( $name, '-_.' ) );
		if ( '' === $name ) {
			$name = 'form-' . sanitize_file_name( $entry['form_id'] ) . '-' . gmdate( 'Ymd-His' );
		}
		return $name . '.pdf';
	}

	/**
	 * Storage folder, created with access blocked.
	 *
	 * @param string $source Adapter ID.
	 * @return string|WP_Error
	 */
	public static function get_dir( $source ) {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'pgfw_form_pdf_dir', $upload['error'] );
		}
		$base = trailingslashit( $upload['basedir'] ) . 'pgfw-forms';
		$dir  = $base . '/' . sanitize_key( $source );
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'pgfw_form_pdf_dir', __( 'Could not create the form PDF folder.', 'pdf-generator-for-wp' ) );
		}
		if ( ! file_exists( $base . '/.htaccess' ) ) {
			file_put_contents( $base . '/.htaccess', "deny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $base . '/index.php' ) ) {
			file_put_contents( $base . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/**
	 * Form title from the adapter (empty on failure).
	 *
	 * @param PGFW_Form_Adapter $adapter Adapter.
	 * @param string            $form_id Form ID.
	 * @return string
	 */
	private static function form_title( $adapter, $form_id ) {
		try {
			$forms = $adapter ? $adapter->get_forms() : array();
		} catch ( Throwable $e ) {
			$forms = array();
		}
		return isset( $forms[ (string) $form_id ] ) ? (string) $forms[ (string) $form_id ] : '';
	}

	/**
	 * Key of an entry in this request.
	 *
	 * @param array $entry Entry.
	 * @return string
	 */
	private static function entry_key( array $entry ) {
		return $entry['source'] . ':' . $entry['form_id'] . ':' . ( '' !== (string) $entry['entry_id'] ? $entry['entry_id'] : md5( wp_json_encode( $entry['fields'] ) . $entry['date'] ) );
	}

	/**
	 * Forget generated files (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$generated = array();
	}
}
