<?php
/**
 * Migrates 1.6.x Builder layouts to v2 documents, and keeps them in sync.
 *
 * The 1.6.x editor and renderer still read pgfw_pdf_builder_settings; v2 documents
 * live in pgfw_pdf_builder_documents (one per post type) for new features (AI, REST).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/builder
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGFW_Builder_Migration.
 */
class PGFW_Builder_Migration {

	/**
	 * The v1 option (editor).
	 */
	const V1_OPTION = 'pgfw_pdf_builder_settings';

	/**
	 * The v2 documents option.
	 */
	const DOCUMENTS_OPTION = 'pgfw_pdf_builder_documents';

	/**
	 * Backup of the v1 option taken before the first migration.
	 */
	const BACKUP_OPTION = 'pgfw_pdf_builder_settings_v1_backup';

	/**
	 * Stored schema version.
	 */
	const VERSION_OPTION = 'pgfw_builder_schema_version';

	/**
	 * Migrate once per schema version.
	 *
	 * @return void
	 */
	public static function maybe_migrate() {
		if ( (int) get_option( self::VERSION_OPTION, 1 ) >= PGFW_Builder_Schema::VERSION ) {
			return;
		}
		self::migrate();
	}

	/**
	 * Run the migration.
	 *
	 * @return int Number of layouts migrated.
	 */
	public static function migrate() {
		$v1 = get_option( self::V1_OPTION, array() );
		if ( is_array( $v1 ) && ! empty( $v1 ) && false === get_option( self::BACKUP_OPTION ) ) {
			add_option( self::BACKUP_OPTION, $v1, '', false );
		}
		$count = self::sync_from_v1();
		update_option( self::VERSION_OPTION, PGFW_Builder_Schema::VERSION );

		/**
		 * Fires after Builder layouts were migrated to schema v2.
		 *
		 * @since 1.7.0
		 * @param int $count Layouts migrated.
		 */
		do_action( 'pgfw_builder_migrated', $count );
		return $count;
	}

	/**
	 * Rebuild v2 documents from the v1 option.
	 *
	 * @return int Number of layouts converted.
	 */
	public static function sync_from_v1() {
		$v1      = get_option( self::V1_OPTION, array() );
		$layouts = ( is_array( $v1 ) && isset( $v1['layouts'] ) && is_array( $v1['layouts'] ) ) ? $v1['layouts'] : array();
		$size    = function_exists( 'wps_pgfw_get_pdf_page_size_px' ) ? wps_pgfw_get_pdf_page_size_px() : array();

		$documents = array();
		foreach ( $layouts as $post_type => $layout ) {
			$documents[ sanitize_key( $post_type ) ] = PGFW_Builder_Schema::from_v1( $layout, $size );
		}
		update_option( self::DOCUMENTS_OPTION, $documents, false );
		return count( $documents );
	}

	/**
	 * Save a v2 document and mirror it into the v1 option so the current editor/renderer use it.
	 *
	 * @param string $post_type Post type.
	 * @param array  $doc       v2 document.
	 * @return true|WP_Error
	 */
	public static function save_document( $post_type, array $doc ) {
		$valid = PGFW_Builder_Schema::validate( $doc );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$post_type = sanitize_key( $post_type );
		$v1        = get_option( self::V1_OPTION, array() );
		$v1        = is_array( $v1 ) ? $v1 : array();
		if ( ! isset( $v1['layouts'] ) || ! is_array( $v1['layouts'] ) ) {
			$v1['layouts'] = array();
		}
		$v1['layouts'][ $post_type ] = PGFW_Builder_Schema::to_v1( $doc );
		update_option( self::V1_OPTION, $v1 ); // Triggers sync_from_v1().
		return true;
	}
}
