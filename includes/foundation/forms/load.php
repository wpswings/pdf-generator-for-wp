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
require_once __DIR__ . '/class-pgfw-form-settings.php';
require_once __DIR__ . '/class-pgfw-form-pdf.php';
require_once __DIR__ . '/class-pgfw-form-admin.php';
require_once __DIR__ . '/adapters/class-pgfw-form-adapter-cf7.php';
require_once __DIR__ . '/adapters/class-pgfw-form-adapter-wpforms.php';
require_once __DIR__ . '/adapters/class-pgfw-form-adapter-gravity.php';
require_once __DIR__ . '/adapters/class-pgfw-form-adapter-fluent.php';
require_once __DIR__ . '/adapters/class-pgfw-form-adapter-forminator.php';
require_once __DIR__ . '/adapters/class-pgfw-form-adapter-elementor.php';

add_filter(
	'pgfw_form_adapters',
	static function ( $adapters ) {
		$adapters['cf7']          = 'PGFW_Form_Adapter_CF7';
		$adapters['wpforms']      = 'PGFW_Form_Adapter_WPForms';
		$adapters['gravityforms'] = 'PGFW_Form_Adapter_Gravity';
		$adapters['fluentforms']  = 'PGFW_Form_Adapter_Fluent';
		$adapters['forminator']   = 'PGFW_Form_Adapter_Forminator';
		$adapters['elementor']    = 'PGFW_Form_Adapter_Elementor';
		return $adapters;
	},
	5
);

// After form plugins have registered their own hooks.
add_action( 'init', array( 'PGFW_Forms', 'init' ), 20 );

add_filter(
	'pgfw_smart_tag_resolvers',
	static function ( $resolvers ) {
		if ( interface_exists( 'PGFW_Smart_Tag_Resolver' ) ) {
			require_once __DIR__ . '/class-pgfw-smart-tag-resolver-form.php';
			$resolvers[] = new PGFW_Smart_Tag_Resolver_Form();
		}
		return $resolvers;
	}
);

PGFW_Form_PDF::init();
PGFW_Form_Admin::init();
