<?php
/**
 * Dompdf render engine.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/engine
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Engine_Dompdf.
 */
class PGFW_Engine_Dompdf extends PGFW_Engine_Base {

	/**
	 * Features.
	 *
	 * @var string[]
	 */
	protected $features = array( 'password', 'page_text' );

	/**
	 * Dompdf instance.
	 *
	 * @var \Dompdf\Dompdf
	 */
	private $dompdf;

	/**
	 * Constructor.
	 *
	 * @param array $options See PGFW_Engine_Interface.
	 */
	public function __construct( array $options = array() ) {
		parent::__construct( $options );
		require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'package/lib/dompdf/vendor/autoload.php';

		$dompdf_options = new \Dompdf\Options();
		$dompdf_options->set( 'isRemoteEnabled', (bool) $this->options['remote'] );
		if ( $this->options['html5'] ) {
			$dompdf_options->set( 'isHtml5ParserEnabled', true );
		}
		$this->dompdf = new \Dompdf\Dompdf( $dompdf_options );
		$this->dompdf->setHttpContext( $this->http_context() );
	}

	/**
	 * Engine slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'dompdf';
	}

	/**
	 * Set a Dompdf option.
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public function set_option( $key, $value ) {
		$this->dompdf->set_option( $key, $value );
	}

	/**
	 * Base path.
	 *
	 * @param string $path Base path.
	 * @return void
	 */
	public function set_base_path( $path ) {
		$this->dompdf->setBasePath( $path );
	}

	/**
	 * Load HTML.
	 *
	 * @param string $html     HTML.
	 * @param string $encoding Encoding.
	 * @return void
	 */
	public function load_html( $html, $encoding = 'UTF-8' ) {
		/** This filter is documented in includes/foundation/engine/interface-pgfw-engine.php */
		$html = (string) apply_filters( 'pgfw_engine_html', $html, $this );
		$this->dompdf->loadHtml( $html, $encoding );
	}

	/**
	 * Paper.
	 *
	 * @param string|array $size        Size.
	 * @param string       $orientation Orientation.
	 * @return void
	 */
	public function set_paper( $size, $orientation = 'portrait' ) {
		$this->dompdf->setPaper( $size, $orientation );
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	public function render() {
		$context = class_exists( 'PGFW_Events' ) ? PGFW_Events::context() : array();

		/**
		 * Fires just before a document is rendered to PDF.
		 *
		 * @since 1.7.0
		 * @param PGFW_Engine_Interface $engine  Engine (get_native() gives the library object).
		 * @param array                 $context source, object_id, mode ... (may be empty).
		 */
		do_action( 'pgfw_before_render', $this, $context );
		$this->dompdf->render();

		/**
		 * Fires right after a document is rendered, before it is saved or sent.
		 *
		 * @since 1.7.0
		 * @param PGFW_Engine_Interface $engine  Engine.
		 * @param array                 $context Context.
		 */
		do_action( 'pgfw_after_render', $this, $context );
	}

	/**
	 * Password-protect the rendered PDF.
	 *
	 * @param string $user_password  User password.
	 * @param string $owner_password Owner password.
	 * @param array  $permissions    Permissions.
	 * @return bool
	 */
	public function set_password( $user_password, $owner_password = '', array $permissions = array( 'print', 'copy', 'modify', 'add' ) ) {
		$canvas = $this->dompdf->getCanvas();
		if ( ! $canvas || ! method_exists( $canvas, 'get_cpdf' ) ) {
			return false;
		}
		$allowed = array_fill_keys( $this->normalise_permissions( $permissions ), true );
		$canvas->get_cpdf()->setEncryption( $user_password, '' !== $owner_password ? $owner_password : $user_password, $allowed );
		return true;
	}

	/**
	 * Text on every page.
	 *
	 * @param float  $x     X.
	 * @param float  $y     Y.
	 * @param string $text  Text.
	 * @param string $font  Font family.
	 * @param float  $size  Size.
	 * @param array  $color RGB 0-1.
	 * @return bool
	 */
	public function add_page_text( $x, $y, $text, $font = 'times', $size = 8, array $color = array( 0, 0, 0 ) ) {
		$canvas = $this->dompdf->getCanvas();
		if ( ! $canvas ) {
			return false;
		}
		$font_file = $this->dompdf->getFontMetrics()->getFont( $font );
		$canvas->page_text( $x, $y, $text, $font_file, $size, $color );
		return true;
	}

	/**
	 * Output.
	 *
	 * @param array $options Dompdf output options (compress).
	 * @return string
	 */
	public function output( array $options = array() ) {
		/**
		 * Filter the finished PDF bytes (e.g. to add bookmarks).
		 *
		 * @since 1.7.0
		 * @param string                $pdf    PDF bytes.
		 * @param PGFW_Engine_Interface $engine Engine.
		 */
		return (string) apply_filters( 'pgfw_engine_output', (string) $this->dompdf->output( $options ), $this );
	}

	/**
	 * Send the PDF to the browser. Uses output(), so the pgfw_engine_output filter (bookmarks) also
	 * applies to downloads; Dompdf's own stream() would skip it.
	 *
	 * @param string $file_name File name.
	 * @param array  $args      Attachment (default true), compress (default true).
	 * @return void
	 */
	public function stream( $file_name, array $args = array() ) {
		$pdf  = ltrim( $this->output( array( 'compress' => ! isset( $args['compress'] ) || $args['compress'] ) ) );
		$type = isset( $args['Attachment'] ) && ! $args['Attachment'] ? 'inline' : 'attachment';
		$name = str_replace( array( "\r", "\n", "'" ), '', basename( (string) $file_name, '.pdf' ) ) . '.pdf';
		if ( ! headers_sent() ) {
			header( 'Cache-Control: private' );
			header( 'Content-Type: application/pdf' );
			header( 'Content-Length: ' . strlen( $pdf ) );
			header( \Dompdf\Helpers::buildContentDispositionHeader( $type, $name ) );
		}
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF.
		flush();
	}

	/**
	 * Native Dompdf object.
	 *
	 * @return \Dompdf\Dompdf
	 */
	public function get_native() {
		return $this->dompdf;
	}
}
