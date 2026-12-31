<?php
/**
 * Signed-link endpoint (?pgfw_secure=TOKEN), PDF.js secure viewer and [pgfw_secure_pdf] shortcode.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/secure
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Secure viewer and delivery.
 */
class PGFW_Secure_Viewer {

	/**
	 * Shortcode.
	 */
	const SHORTCODE = 'pgfw_secure_pdf';

	/**
	 * Lifetime of the viewer's own data link (seconds).
	 */
	const RAW_TTL = 300;

	/**
	 * Hook the endpoint and the shortcode.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_handle' ), 30 );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Handle ?pgfw_secure=TOKEN.
	 *
	 * @return void
	 */
	public static function maybe_handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the signed token is the authorisation.
		if ( ! isset( $_GET[ PGFW_Signed_Links::QUERY_VAR ] ) ) {
			return;
		}
		$token   = sanitize_text_field( wp_unslash( $_GET[ PGFW_Signed_Links::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$payload = PGFW_Signed_Links::verify( $token );
		if ( is_wp_error( $payload ) ) {
			self::error( $payload );
		}
		$allowed = self::allowed( $payload );
		if ( is_wp_error( $allowed ) ) {
			self::error( $allowed );
		}
		if ( 'viewer' === $payload['mode'] ) {
			nocache_headers();
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Referrer-Policy: no-referrer' );
			echo self::viewer_html( $payload ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the view.
			exit;
		}
		if ( 'raw' === $payload['mode'] && ! self::is_viewer_request() ) {
			self::error( new WP_Error( 'pgfw_link_viewer_only', __( 'This PDF can only be opened in the viewer.', 'pdf-generator-for-wp' ), array( 'status' => 403 ) ) );
		}
		$result = self::deliver( $payload );
		if ( is_wp_error( $result ) ) {
			self::error( $result );
		}
		exit;
	}

	/**
	 * Whether the visitor may still open the target of a valid link.
	 *
	 * @param array $payload Verified payload.
	 * @return true|WP_Error
	 */
	private static function allowed( array $payload ) {
		/**
		 * Filter whether a valid signed link may be opened by the current visitor (checked on every request).
		 *
		 * @since 1.7.0
		 * @param true|WP_Error $allowed Allowed.
		 * @param array         $payload Verified link payload: type, id, mode, expires, user, ip.
		 */
		return apply_filters( 'pgfw_signed_link_allowed', true, $payload );
	}

	/**
	 * Whether the request comes from the viewer's script. It sends its own header, which a browser never
	 * does when the data link is opened in a tab, saved with "Save link as" or put in another page.
	 *
	 * @return bool
	 */
	public static function is_viewer_request() {
		$dest = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : 'empty';
		return isset( $_SERVER['HTTP_X_PGFW_VIEWER'] ) && '1' === $_SERVER['HTTP_X_PGFW_VIEWER'] && 'empty' === $dest;
	}

	/**
	 * Stop with an error page.
	 *
	 * @param WP_Error $error Error.
	 * @return void
	 */
	private static function error( WP_Error $error ) {
		$data = $error->get_error_data();
		wp_die( esc_html( $error->get_error_message() ), esc_html__( 'PDF not available', 'pdf-generator-for-wp' ), array( 'response' => isset( $data['status'] ) ? (int) $data['status'] : 403 ) );
	}

	/**
	 * Send the PDF of a verified token (download, inline or raw viewer data).
	 *
	 * @param array $payload Verified payload.
	 * @return true|WP_Error
	 */
	public static function deliver( array $payload ) {
		$inline  = 'download' !== $payload['mode'];
		$allowed = self::allowed( $payload );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		/**
		 * Fires before a PDF is delivered through a signed link.
		 *
		 * @since 1.7.0
		 * @param array $payload Verified link payload.
		 */
		do_action( 'pgfw_signed_link_deliver', $payload );

		if ( 'file' === $payload['type'] ) {
			$path = PGFW_Signed_Links::file_path( $payload['id'] );
			if ( '' === $path ) {
				return new WP_Error( 'pgfw_link_missing', __( 'The PDF no longer exists.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
			}
			$name  = class_exists( 'PGFW_Pdf_Service' ) ? PGFW_Pdf_Service::download_name( $path ) : basename( $path );
			$bytes = self::watermarked_file( $path );
			if ( null !== $bytes ) {
				self::send_headers( $name, $inline, strlen( $bytes ), 'raw' === $payload['mode'] );
				echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PDF bytes.
				return true;
			}
			self::send_headers( $name, $inline, (int) filesize( $path ), 'raw' === $payload['mode'] );
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
			return true;
		}

		if ( ! PGFW_Signed_Links::post_available( $payload['id'] ) ) {
			return new WP_Error( 'pgfw_link_missing', __( 'The PDF no longer exists.', 'pdf-generator-for-wp' ), array( 'status' => 404 ) );
		}
		self::render_post( $payload['id'], $inline, 'raw' === $payload['mode'] );
		return true;
	}

	/**
	 * A stored PDF with the current visitor's watermark written into it. The file itself is not changed.
	 *
	 * @param string $path File path.
	 * @return string|null PDF bytes, null when the watermark is off or cannot be added (e.g. password-protected).
	 */
	public static function watermarked_file( $path ) {
		$settings = PGFW_Secure_Settings::get();
		if ( ! $settings['watermark_enabled'] || ! $settings['watermark_secure'] ) {
			return null;
		}
		require_once __DIR__ . '/class-pgfw-pdf-stamp.php';
		return PGFW_Pdf_Stamp::apply( (string) file_get_contents( $path ), PGFW_Watermark::text(), $settings ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
	}

	/**
	 * Response headers for a PDF.
	 *
	 * @param string $name   File name.
	 * @param bool   $inline Inline (else attachment).
	 * @param int    $size   Size in bytes (0 when unknown).
	 * @param bool   $raw    Viewer data (no file name hint).
	 * @return void
	 */
	private static function send_headers( $name, $inline, $size = 0, $raw = false ) {
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . ( $raw ? '' : '; filename="' . sanitize_file_name( $name ) . '"' ) );
		if ( $size ) {
			header( 'Content-Length: ' . $size );
		}
	}

	/**
	 * Render a post's PDF through the plugin's post-to-PDF generator, with the watermark.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $inline  Inline (else download).
	 * @param bool $raw     Viewer data.
	 * @return void
	 */
	public static function render_post( $post_id, $inline, $raw = false ) {
		if ( ! class_exists( 'Pdf_Generator_For_Wp_Common' ) ) {
			require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'common/class-pdf-generator-for-wp-common.php';
		}
		$mode  = $inline ? 'open_window' : 'download_locally';
		$force = function ( $value ) use ( $mode ) {
			$value                                   = is_array( $value ) ? $value : array();
			$value['pgfw_general_pdf_generate_mode'] = $mode;
			return $value;
		};
		add_filter( 'option_pgfw_general_settings_save', $force );
		add_filter( 'default_option_pgfw_general_settings_save', $force );

		$settings  = PGFW_Secure_Settings::get();
		$watermark = $settings['watermark_enabled'] && $settings['watermark_secure'];
		if ( $watermark ) {
			PGFW_Watermark::begin( $raw ? 'secure_viewer' : 'signed_link' );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'X-Robots-Tag: noindex, nofollow' );
		}
		try {
			$common = new Pdf_Generator_For_Wp_Common( 'pdf-generator-for-wp', PDF_GENERATOR_FOR_WP_VERSION );
			$common->pgfw_generate_pdf( $post_id );
		} finally {
			if ( $watermark ) {
				PGFW_Watermark::end();
			}
			remove_filter( 'option_pgfw_general_settings_save', $force );
			remove_filter( 'default_option_pgfw_general_settings_save', $force );
		}
	}

	/**
	 * Data for the viewer page.
	 *
	 * @param array $payload Verified viewer payload.
	 * @return array
	 */
	public static function viewer_data( array $payload ) {
		$settings = PGFW_Secure_Settings::get();
		$title    = '';
		if ( 'post' === $payload['type'] ) {
			$title = get_the_title( $payload['id'] );
		} elseif ( class_exists( 'PGFW_Generated_Files' ) ) {
			$row   = PGFW_Generated_Files::get( $payload['id'] );
			$title = $row ? ( class_exists( 'PGFW_Pdf_Service' ) ? PGFW_Pdf_Service::download_name( $row['path'] ) : basename( (string) $row['path'] ) ) : '';
		}
		// The viewer reads the PDF through its own short link, bound to this visitor and network.
		$raw = PGFW_Signed_Links::url(
			$payload['type'],
			$payload['id'],
			array(
				'mode' => 'raw',
				'ttl'  => self::RAW_TTL,
				'user' => get_current_user_id(),
				'ip'   => true,
			)
		);
		$download = '';
		if ( ! $settings['viewer_no_download'] ) {
			$download = PGFW_Signed_Links::url(
				$payload['type'],
				$payload['id'],
				array(
					'mode' => 'download',
					'ttl'  => max( 60, $payload['expires'] - PGFW_Signed_Links::now() ),
					'user' => $payload['user'],
				)
			);
		}
		// The watermark is inside the PDF. Only stored files that cannot be changed get it drawn over the pages.
		$overlay = '';
		if ( 'file' === $payload['type'] && $settings['watermark_enabled'] && $settings['watermark_secure'] ) {
			$path    = PGFW_Signed_Links::file_path( $payload['id'] );
			$overlay = '' !== $path && null !== self::watermarked_file( $path ) ? '' : PGFW_Watermark::text();
		}

		$data = array(
			'title'     => '' !== $title ? $title : __( 'Document', 'pdf-generator-for-wp' ),
			'raw_url'   => $raw,
			'download'  => $download,
			'no_print'  => (bool) $settings['viewer_no_print'],
			'watermark' => $overlay,
			'settings'  => $settings,
			'pdfjs'     => PDF_GENERATOR_FOR_WP_DIR_URL . 'package/lib/pdfjs/pdf.min.js',
			'worker'    => PDF_GENERATOR_FOR_WP_DIR_URL . 'package/lib/pdfjs/pdf.worker.min.js',
			'script'    => PDF_GENERATOR_FOR_WP_DIR_URL . 'includes/foundation/secure/assets/viewer.js',
			'version'   => PDF_GENERATOR_FOR_WP_VERSION,
			'payload'   => $payload,
		);

		/**
		 * Filter the secure viewer data.
		 *
		 * @since 1.7.0
		 * @param array $data    Data.
		 * @param array $payload Link payload.
		 */
		return (array) apply_filters( 'pgfw_secure_viewer_data', $data, $payload );
	}

	/**
	 * Viewer page HTML.
	 *
	 * @param array $payload Verified viewer payload.
	 * @return string
	 */
	public static function viewer_html( array $payload ) {
		$pgfw_viewer = self::viewer_data( $payload );
		ob_start();
		include __DIR__ . '/views/viewer.php';
		return (string) ob_get_clean();
	}

	/**
	 * [pgfw_secure_pdf post="123" file="45" mode="viewer|download|inline" expires="60" height="800" label="" class=""].
	 *
	 * Without post or file, the current post is used. A generated file can only be shared from content
	 * written by an administrator or by the file's owner.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'post'    => 0,
				'file'    => 0,
				'mode'    => 'viewer',
				'expires' => 0,
				'height'  => 800,
				'label'   => __( 'Download PDF', 'pdf-generator-for-wp' ),
				'class'   => '',
			),
			$atts,
			self::SHORTCODE
		);
		$mode = in_array( $atts['mode'], array( 'viewer', 'download', 'inline' ), true ) ? $atts['mode'] : 'viewer';
		$args = array( 'mode' => $mode );
		if ( (int) $atts['expires'] > 0 ) {
			$args['ttl'] = (int) $atts['expires'] * MINUTE_IN_SECONDS;
		}

		if ( (int) $atts['file'] > 0 ) {
			if ( ! self::can_share_file( (int) $atts['file'] ) ) {
				return '';
			}
			$url = PGFW_Signed_Links::url( 'file', (int) $atts['file'], $args );
		} else {
			$post_id = (int) $atts['post'] > 0 ? (int) $atts['post'] : (int) get_the_ID();
			if ( ! $post_id || ! get_post( $post_id ) ) {
				return '';
			}

			/**
			 * Filter whether the current visitor may see a post's PDF through [pgfw_secure_pdf].
			 *
			 * @since 1.7.0
			 * @param bool $allowed Allowed.
			 * @param int  $post_id Post ID.
			 */
			if ( ! apply_filters( 'pgfw_secure_pdf_post_allowed', true, $post_id ) ) {
				/**
				 * Filter the HTML shown instead of [pgfw_secure_pdf] when the visitor has no access.
				 *
				 * @since 1.7.0
				 * @param string $html    HTML.
				 * @param int    $post_id Post ID.
				 */
				return (string) apply_filters( 'pgfw_secure_pdf_denied_html', '', $post_id );
			}
			$url = PGFW_Signed_Links::url( 'post', $post_id, $args );
		}

		if ( 'viewer' === $mode ) {
			return sprintf(
				'<iframe class="pgfw-secure-viewer-frame %1$s" src="%2$s" style="width:100%%;height:%3$dpx;border:1px solid #dcdcde;" loading="lazy" referrerpolicy="no-referrer" title="%4$s"></iframe>',
				esc_attr( $atts['class'] ),
				esc_url( $url ),
				max( 200, (int) $atts['height'] ),
				esc_attr__( 'PDF viewer', 'pdf-generator-for-wp' )
			);
		}
		return sprintf(
			'<a class="pgfw-secure-link %1$s" href="%2$s" rel="nofollow"%4$s>%3$s</a>',
			esc_attr( $atts['class'] ),
			esc_url( $url ),
			esc_html( $atts['label'] ),
			'inline' === $mode ? ' target="_blank"' : ''
		);
	}

	/**
	 * Whether the content holding the shortcode may share a generated file.
	 *
	 * @param int $file_id Row ID.
	 * @return bool
	 */
	private static function can_share_file( $file_id ) {
		$row    = class_exists( 'PGFW_Generated_Files' ) ? PGFW_Generated_Files::get( $file_id ) : null;
		$author = (int) get_post_field( 'post_author', get_the_ID() );
		$ok     = $row && $author && ( user_can( $author, 'manage_options' ) || (int) $row['owner_id'] === $author );

		/**
		 * Filter whether [pgfw_secure_pdf file="..."] may share a generated file.
		 *
		 * @since 1.7.0
		 * @param bool       $ok      Allowed.
		 * @param array|null $row     Generated-file row.
		 * @param int        $author  Author of the content holding the shortcode.
		 */
		return (bool) apply_filters( 'pgfw_secure_can_share_file', $ok, $row, $author );
	}
}
