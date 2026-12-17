<?php
/**
 * Builder module: versioned Builder JSON schema (v2) and migration from the 1.6.x layout format.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/builder
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-builder-schema.php';
require_once __DIR__ . '/class-pgfw-builder-conditions.php';
require_once __DIR__ . '/class-pgfw-builder-fields.php';
require_once __DIR__ . '/class-pgfw-builder-migration.php';

add_action( 'plugins_loaded', array( 'PGFW_Builder_Migration', 'maybe_migrate' ), 20 );
// Keep v2 documents in sync whenever the 1.6.x editor saves its layouts.
add_action( 'update_option_pgfw_pdf_builder_settings', array( 'PGFW_Builder_Migration', 'sync_from_v1' ), 10, 0 );
add_action( 'add_option_pgfw_pdf_builder_settings', array( 'PGFW_Builder_Migration', 'sync_from_v1' ), 10, 0 );

if ( ! function_exists( 'pgfw_builder_get_document' ) ) {
	/**
	 * Builder v2 document for a post type (empty document when none is saved).
	 *
	 * @since 1.7.0
	 * @param string $post_type Post type.
	 * @return array
	 */
	function pgfw_builder_get_document( $post_type ) {
		$documents = get_option( PGFW_Builder_Migration::DOCUMENTS_OPTION, array() );
		return isset( $documents[ $post_type ] ) && is_array( $documents[ $post_type ] ) ? $documents[ $post_type ] : PGFW_Builder_Schema::empty_document();
	}
}
