<?php
/**
 * Render engine module loader.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/engine
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-pgfw-engine.php';
require_once __DIR__ . '/class-pgfw-engine-base.php';
require_once __DIR__ . '/class-pgfw-engine-dompdf.php';
require_once __DIR__ . '/class-pgfw-engines.php';

if ( ! function_exists( 'pgfw_get_engine' ) ) {
	/**
	 * Create a render engine instance (the active one unless a name is given).
	 *
	 * @since 1.7.0
	 * @param array       $options Engine options, see PGFW_Engine_Interface::__construct().
	 * @param string|null $name    Engine name, e.g. "dompdf". Null uses the active engine.
	 * @return PGFW_Engine_Interface
	 */
	function pgfw_get_engine( array $options = array(), $name = null ) {
		return PGFW_Engines::create( $name, $options );
	}
}
