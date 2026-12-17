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
require_once __DIR__ . '/adapters/class-pgfw-form-adapter-cf7.php';
require_once __DIR__ . '/adapters/class-pgfw-form-adapter-wpforms.php';
require_once __DIR__ . '/adapters/class-pgfw-form-adapter-gravity.php';

add_filter(
	'pgfw_form_adapters',
	static function ( $adapters ) {
		$adapters['cf7']          = 'PGFW_Form_Adapter_CF7';
		$adapters['wpforms']      = 'PGFW_Form_Adapter_WPForms';
		$adapters['gravityforms'] = 'PGFW_Form_Adapter_Gravity';
		return $adapters;
	},
	5
);

// After form plugins have registered their own hooks.
add_action( 'init', array( 'PGFW_Forms', 'init' ), 20 );
