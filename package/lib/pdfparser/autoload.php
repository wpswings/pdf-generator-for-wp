<?php
/**
 * Autoloader for the bundled smalot/pdfparser (LGPL-3.0, https://github.com/smalot/pdfparser).
 *
 * @package Pdf_Generator_For_Wp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	function ( $class ) {
		if ( 0 !== strpos( $class, 'Smalot\\PdfParser\\' ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', $class ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);
