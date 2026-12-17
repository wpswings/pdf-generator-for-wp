<?php
/**
 * "Forms" tab on WP Swings → PDF Generator: per-form PDF settings.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Forms settings tab.
 */
class PGFW_Form_Admin {

	/**
	 * Tab key (also the partial name the dashboard looks for).
	 */
	const TAB = 'pdf-generator-for-wp-forms';

	/**
	 * Save action.
	 */
	const ACTION = 'pgfw_save_form_settings';

	/**
	 * Hook the tab and the save handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wps_pgfw_plugin_standard_admin_settings_tabs', array( __CLASS__, 'add_tab' ) );
		add_filter( 'wps_pgfw_setting_page_loading_filter_hook', array( __CLASS__, 'tab_view' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
	}

	/**
	 * Add the "Forms" tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'title' => esc_html__( 'Forms', 'pdf-generator-for-wp' ),
			'name'  => self::TAB,
		);
		return $tabs;
	}

	/**
	 * Point the dashboard at our view for the tab.
	 *
	 * @param string $file Resolved file.
	 * @param string $path Requested relative path.
	 * @return string
	 */
	public static function tab_view( $file, $path ) {
		if ( 'admin/partials/' . self::TAB . '.php' === $path ) {
			return __DIR__ . '/views/form-settings.php';
		}
		return $file;
	}

	/**
	 * Data for the view: active adapters and their forms with settings.
	 *
	 * @return array
	 */
	public static function get_view_data() {
		$groups = array();
		foreach ( PGFW_Forms::get_active() as $source => $adapter ) {
			try {
				$forms = $adapter->get_forms();
			} catch ( Throwable $e ) {
				$forms = array();
			}
			$rows = array();
			foreach ( $forms as $form_id => $title ) {
				try {
					$fields = $adapter->get_fields( $form_id );
				} catch ( Throwable $e ) {
					$fields = array();
				}
				$rows[] = array(
					'id'       => (string) $form_id,
					'title'    => (string) $title,
					'fields'   => $fields,
					'settings' => PGFW_Form_Settings::get( $source, $form_id ),
				);
			}
			$groups[ $source ] = array(
				'label' => $adapter->get_label(),
				'forms' => $rows,
			);
		}
		return $groups;
	}

	/**
	 * Template choices: default, custom HTML and "form" documents.
	 *
	 * @return array
	 */
	public static function get_template_choices() {
		$choices = array(
			'default' => __( 'Default (all fields)', 'pdf-generator-for-wp' ),
			'custom'  => __( 'Custom HTML', 'pdf-generator-for-wp' ),
		);
		if ( class_exists( 'PGFW_Document_CPT' ) ) {
			foreach ( PGFW_Document_CPT::get_by_type( 'form' ) as $document ) {
				/* translators: %s: document title */
				$choices[ (string) $document->ID ] = sprintf( __( 'Document: %s', 'pdf-generator-for-wp' ), $document->post_title );
			}
		}
		return $choices;
	}

	/**
	 * Save handler (admin-post).
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$posted = isset( $_POST['pgfw_forms'] ) && is_array( $_POST['pgfw_forms'] ) ? wp_unslash( $_POST['pgfw_forms'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field in PGFW_Form_Settings::sanitize().
		self::save_posted( $posted );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => 'pdf_generator_for_wp_menu',
					'pgfw_tab' => self::TAB,
					'updated'  => 'true',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Store posted settings for registered adapters.
	 *
	 * @param array $posted source => form_id => settings.
	 * @return int Number of forms saved.
	 */
	public static function save_posted( array $posted ) {
		$saved = 0;
		foreach ( $posted as $source => $forms ) {
			$source = sanitize_key( $source );
			if ( ! PGFW_Forms::get( $source ) || ! is_array( $forms ) ) {
				continue;
			}
			foreach ( $forms as $form_id => $settings ) {
				if ( is_array( $settings ) ) {
					PGFW_Form_Settings::set( $source, $form_id, $settings );
					++$saved;
				}
			}
		}
		return $saved;
	}
}
