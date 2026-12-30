<?php
/**
 * Documents module: pgfw_document post type and the generated-files table.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/documents
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-document-cpt.php';
require_once __DIR__ . '/class-pgfw-generated-files.php';
require_once __DIR__ . '/class-pgfw-storage-health.php';

add_action( 'init', array( 'PGFW_Document_CPT', 'register' ) );
add_action( 'plugins_loaded', array( 'PGFW_Generated_Files', 'maybe_install' ) );
add_action( PGFW_Generated_Files::CRON_HOOK, array( 'PGFW_Generated_Files', 'purge_expired' ) );
add_action( 'init', array( 'PGFW_Generated_Files', 'schedule_purge' ) );
add_action( 'before_delete_post', array( 'PGFW_Generated_Files', 'delete_for_document' ) );
add_filter( 'site_status_tests', array( 'PGFW_Storage_Health', 'register' ) );
