<?php
/**
 * Forms module: adapters for form plugins.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-form-adapter.php';
require_once __DIR__ . '/class-pgfw-forms.php';

// After form plugins have registered their own hooks.
add_action( 'init', array( 'PGFW_Forms', 'init' ), 20 );
