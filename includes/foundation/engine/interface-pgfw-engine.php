<?php
/**
 * Contract every PDF render engine implements.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/engine
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Engine_Interface.
 *
 * Typical flow: load_html() → set_paper() → render() → [set_password(), add_page_text()] → output() / stream().
 *
 * Constructor options shared by all engines:
 * - remote       (bool) Allow remote images/CSS. Default true.
 * - html5        (bool) Use an HTML5 parser where the engine has one. Default false.
 * - http_headers (bool) Send a browser-like user agent when fetching remote assets. Default true.
 */
interface PGFW_Engine_Interface {

	/**
	 * Engine slug, e.g. "dompdf".
	 *
	 * @return string
	 */
	public function get_name();

	/**
	 * Whether the engine supports a feature: password, page_text, rtl, acroform, pdfa.
	 *
	 * @param string $feature Feature slug.
	 * @return bool
	 */
	public function supports( $feature );

	/**
	 * Set an engine-specific option.
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value Option value.
	 * @return void
	 */
	public function set_option( $key, $value );

	/**
	 * Base URL/path used to resolve relative links.
	 *
	 * @param string $path Base path.
	 * @return void
	 */
	public function set_base_path( $path );

	/**
	 * Load the HTML to render.
	 *
	 * Engines pass the HTML through the pgfw_engine_html filter first:
	 *
	 *     apply_filters( 'pgfw_engine_html', string $html, PGFW_Engine_Interface $engine )
	 *
	 * (used e.g. by the dynamic watermark).
	 *
	 * @param string $html     HTML document.
	 * @param string $encoding Encoding.
	 * @return void
	 */
	public function load_html( $html, $encoding = 'UTF-8' );

	/**
	 * Set paper size and orientation.
	 *
	 * @param string|array $size        Named size ("a4") or array( 0, 0, width_pt, height_pt ).
	 * @param string       $orientation portrait|landscape.
	 * @return void
	 */
	public function set_paper( $size, $orientation = 'portrait' );

	/**
	 * Render the loaded HTML.
	 *
	 * Engines fire do_action( 'pgfw_before_render', $engine, $context ) before rendering and
	 * do_action( 'pgfw_after_render', $engine, $context ) after it.
	 *
	 * @return void
	 */
	public function render();

	/**
	 * Protect the rendered PDF with a password. Call after render().
	 *
	 * @param string $user_password  Password needed to open the file.
	 * @param string $owner_password Owner password.
	 * @param array  $permissions    Allowed actions: print, copy, modify, add.
	 * @return bool Whether the password was applied.
	 */
	public function set_password( $user_password, $owner_password = '', array $permissions = array( 'print', 'copy', 'modify', 'add' ) );

	/**
	 * Write text on every page. Call after render(). Supports {PAGE_NUM} and {PAGE_COUNT}.
	 *
	 * @param float  $x     X position in pt.
	 * @param float  $y     Y position in pt.
	 * @param string $text  Text.
	 * @param string $font  Font family.
	 * @param float  $size  Font size in pt.
	 * @param array  $color RGB, each 0-1.
	 * @return bool Whether the text was added.
	 */
	public function add_page_text( $x, $y, $text, $font = 'times', $size = 8, array $color = array( 0, 0, 0 ) );

	/**
	 * Rendered PDF bytes.
	 *
	 * @return string
	 */
	public function output();

	/**
	 * Send the PDF to the browser.
	 *
	 * @param string $file_name File name.
	 * @param array  $args      Attachment (1 download / 0 inline), compress.
	 * @return void
	 */
	public function stream( $file_name, array $args = array() );

	/**
	 * Underlying library object, for engine-specific features.
	 *
	 * @return object
	 */
	public function get_native();
}
