<?php
/**
 * Generate PDFs to stored files for developers (REST API v2, WP-CLI).
 *
 * Files live in uploads/pgfw-api/ (not web-readable) and are recorded in the generated-files table,
 * so they can be listed, downloaded through the API or a signed link, and deleted.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/api
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PDF generation service.
 */
class PGFW_Pdf_Service {

	/**
	 * Upload sub-directory.
	 */
	const DIR = 'pgfw-api';

	/**
	 * Generate the PDF of a post (same output as its "Download PDF" button) and store it.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args    owner_id, expires (minutes, 0 = keep), filename.
	 * @return int|WP_Error Generated-file row ID.
	 */
	public static function generate_post( $post_id, array $args = array() ) {
		$post = get_post( (int) $post_id );
		if ( ! $post ) {
			return new WP_Error( 'pgfw_post_not_found', __( 'Post not found.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		$bytes = self::render_post( $post->ID );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		$args['filename'] = ! empty( $args['filename'] ) ? $args['filename'] : sanitize_title( $post->post_title );
		return self::store( $bytes, 'post', $post->ID, $args );
	}

	/**
	 * Generate a PDF from HTML and store it.
	 *
	 * @param string $html HTML (a full document or a fragment).
	 * @param array  $args paper (a4, letter, ...), orientation, title, owner_id, expires, filename, remote (load remote images),
	 *                     object_type and object_id (what the file belongs to; default html / 0).
	 * @return int|WP_Error Generated-file row ID.
	 */
	public static function generate_html( $html, array $args = array() ) {
		$html = (string) $html;
		if ( '' === trim( $html ) ) {
			return new WP_Error( 'pgfw_empty_html', __( 'The HTML is empty.', 'pdf-generator-for-wp' ), array( 'status' => 400 ) );
		}
		if ( false === stripos( $html, '<html' ) ) {
			$title = isset( $args['title'] ) ? esc_html( (string) $args['title'] ) : '';
			$html  = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . $title . '</title><style>body{font-family:"DejaVu Sans",sans-serif;font-size:12px;}</style></head><body>' . $html . '</body></html>';
		}

		/**
		 * Filter whether HTML sent to the API may load remote images and stylesheets.
		 *
		 * @since 1.7.0
		 * @param bool  $remote Default: the "remote" argument, off unless given.
		 * @param array $args   Arguments.
		 */
		$remote = (bool) apply_filters( 'pgfw_api_html_remote', ! empty( $args['remote'] ), $args );
		$paper  = isset( $args['paper'] ) ? strtolower( preg_replace( '/[^A-Za-z0-9]/', '', (string) $args['paper'] ) ) : 'a4';
		$orient = isset( $args['orientation'] ) && 'landscape' === $args['orientation'] ? 'landscape' : 'portrait';
		try {
			$engine = pgfw_get_engine( array( 'remote' => $remote ) );
			$engine->load_html( $html );
			$engine->set_paper( '' !== $paper ? $paper : 'a4', $orient );
			$engine->render();
			if ( function_exists( 'wps_pgfw_apply_pdf_security' ) ) {
				wps_pgfw_apply_pdf_security( $engine );
			}
			$bytes = (string) $engine->output();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'pgfw_render_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
		$args['filename'] = ! empty( $args['filename'] ) ? $args['filename'] : ( ! empty( $args['title'] ) ? sanitize_title( $args['title'] ) : 'document' );
		$type = isset( $args['object_type'] ) ? sanitize_key( (string) $args['object_type'] ) : '';
		return self::store( $bytes, '' !== $type ? $type : 'html', isset( $args['object_id'] ) ? absint( $args['object_id'] ) : 0, $args );
	}

	/**
	 * Render a post through the legacy generator and return the PDF bytes.
	 *
	 * @param int $post_id Post ID.
	 * @return string|WP_Error
	 */
	public static function render_post( $post_id ) {
		if ( ! class_exists( 'Pdf_Generator_For_Wp_Common' ) ) {
			require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'common/class-pdf-generator-for-wp-common.php';
		}
		$engine  = null;
		$capture = function ( $instance ) use ( &$engine ) {
			$engine = $instance;
			return $instance;
		};
		add_filter( 'pgfw_render_engine_instance', $capture, 999 );
		$started = time();
		try {
			$common = new Pdf_Generator_For_Wp_Common( 'pdf-generator-for-wp', PDF_GENERATOR_FOR_WP_VERSION );
			$level  = ob_get_level();
			ob_start();
			$run  = function () use ( $common, $post_id ) {
				return $common->pgfw_generate_pdf_from_library( array( (int) $post_id ), 'bulk', 'continuous_on_same_page' );
			};
			// The API reports its own event (pgfw_api_document_generated), not the legacy one.
			$name = class_exists( 'PGFW_Events' ) ? PGFW_Events::quietly( $run ) : $run();
			self::end_buffers( $level );
			$bytes = $engine ? (string) $engine->output() : '';
		} catch ( \Throwable $e ) {
			self::end_buffers( isset( $level ) ? $level : ob_get_level() );
			return new WP_Error( 'pgfw_render_failed', $e->getMessage(), array( 'status' => 500 ) );
		} finally {
			remove_filter( 'pgfw_render_engine_instance', $capture, 999 );
		}
		// The legacy bulk mode also writes a copy to uploads/post_to_pdf/: remove the one this call made.
		if ( ! empty( $name ) ) {
			$legacy = wp_upload_dir()['basedir'] . '/post_to_pdf/' . $name . '.pdf';
			if ( is_file( $legacy ) && filemtime( $legacy ) >= $started && filesize( $legacy ) === strlen( $bytes ) ) {
				wp_delete_file( $legacy );
			}
		}
		if ( 0 !== strpos( $bytes, '%PDF' ) ) {
			return new WP_Error( 'pgfw_render_failed', __( 'The PDF could not be generated.', 'pdf-generator-for-wp' ), array( 'status' => 500 ) );
		}
		return $bytes;
	}

	/**
	 * Close the output buffers opened since a level (the legacy generator may close some itself).
	 *
	 * @param int $level Level to return to.
	 * @return void
	 */
	private static function end_buffers( $level ) {
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
	}

	/**
	 * Save PDF bytes and record them.
	 *
	 * @param string $bytes       PDF.
	 * @param string $object_type post or html.
	 * @param int    $object_id   Post ID.
	 * @param array  $args        owner_id, expires (minutes), filename.
	 * @return int|WP_Error Row ID.
	 */
	public static function store( $bytes, $object_type, $object_id, array $args = array() ) {
		$dir = self::dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$name = sanitize_file_name( isset( $args['filename'] ) ? preg_replace( '/\.pdf$/i', '', (string) $args['filename'] ) : 'document' );
		$name = '' !== $name ? $name : 'document';
		$path = trailingslashit( $dir ) . $name . '-' . strtolower( wp_generate_password( 12, false ) ) . '.pdf';
		if ( false === file_put_contents( $path, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'pgfw_write_failed', __( 'The PDF could not be saved.', 'pdf-generator-for-wp' ), array( 'status' => 500 ) );
		}
		$expires = isset( $args['expires'] ) ? (int) $args['expires'] : 0;
		$id      = PGFW_Generated_Files::add(
			array(
				'path'        => $path,
				'object_type' => $object_type,
				'object_id'   => (int) $object_id,
				'owner_id'    => isset( $args['owner_id'] ) ? (int) $args['owner_id'] : get_current_user_id(),
				'expires_at'  => $expires > 0 ? time() + $expires * MINUTE_IN_SECONDS : null,
			)
		);
		if ( ! $id ) {
			wp_delete_file( $path );
			return new WP_Error( 'pgfw_write_failed', __( 'The PDF could not be saved.', 'pdf-generator-for-wp' ), array( 'status' => 500 ) );
		}

		/**
		 * Fires after a PDF is generated and stored through the API or WP-CLI.
		 *
		 * @since 1.7.0
		 * @param int    $id          Generated-file row ID.
		 * @param string $object_type post or html.
		 * @param int    $object_id   Post ID.
		 */
		do_action( 'pgfw_api_document_generated', $id, $object_type, (int) $object_id );
		return $id;
	}

	/**
	 * Download name of a stored file (without the random suffix).
	 *
	 * @param string $path Stored path.
	 * @return string
	 */
	public static function download_name( $path ) {
		return sanitize_file_name( (string) preg_replace( '/-[a-z0-9]{12}\.pdf$/', '.pdf', basename( (string) $path ) ) );
	}

	/**
	 * Storage directory, created with deny rules.
	 *
	 * @return string|WP_Error
	 */
	public static function dir() {
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . self::DIR;
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'pgfw_write_failed', __( 'The upload folder is not writable.', 'pdf-generator-for-wp' ), array( 'status' => 500 ) );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}
}
