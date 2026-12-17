<?php
/**
 * "Lead gate" tab: gate settings, CRM connections, captured leads and CSV export.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lead gate admin.
 */
class PGFW_Lead_Admin {

	/**
	 * Tab key.
	 */
	const TAB = 'pdf-generator-for-wp-leads';

	/**
	 * Save action.
	 */
	const ACTION = 'pgfw_save_leads';

	/**
	 * CSV export action.
	 */
	const EXPORT = 'pgfw_export_leads';

	/**
	 * Provider test action.
	 */
	const TEST = 'pgfw_test_lead_provider';

	/**
	 * Hook the tab and handlers.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wps_pgfw_plugin_standard_admin_settings_tabs', array( __CLASS__, 'add_tab' ) );
		add_filter( 'wps_pgfw_setting_page_loading_filter_hook', array( __CLASS__, 'tab_view' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_' . self::EXPORT, array( __CLASS__, 'export' ) );
		add_action( 'admin_post_' . self::TEST, array( __CLASS__, 'test_provider' ) );
	}

	/**
	 * Add the tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'title' => esc_html__( 'Lead gate', 'pdf-generator-for-wp' ),
			'name'  => self::TAB,
		);
		return $tabs;
	}

	/**
	 * Point the dashboard at our view.
	 *
	 * @param string $file Resolved file.
	 * @param string $path Requested relative path.
	 * @return string
	 */
	public static function tab_view( $file, $path ) {
		if ( 'admin/partials/' . self::TAB . '.php' === $path ) {
			return __DIR__ . '/views/lead-settings.php';
		}
		return $file;
	}

	/**
	 * Tab URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function tab_url( array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page'     => 'pdf_generator_for_wp_menu',
					'pgfw_tab' => self::TAB,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Capability check.
	 *
	 * @return void
	 */
	private static function check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Save settings.
	 *
	 * @return void
	 */
	public static function save() {
		self::check();
		check_admin_referer( self::ACTION );
		$posted          = isset( $_POST['pgfw_leads'] ) && is_array( $_POST['pgfw_leads'] ) ? wp_unslash( $_POST['pgfw_leads'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_Lead_Settings::sanitize().
		$posted['_form'] = 1;
		PGFW_Lead_Settings::set( $posted );
		wp_safe_redirect( self::tab_url( array( 'updated' => 'true' ) ) );
		exit;
	}

	/**
	 * Download all leads as CSV.
	 *
	 * @return void
	 */
	public static function export() {
		self::check();
		check_admin_referer( self::EXPORT );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="pdf-leads-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo PGFW_Leads::csv(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
		exit;
	}

	/**
	 * Send a test contact to one provider and show the result.
	 *
	 * @return void
	 */
	public static function test_provider() {
		self::check();
		check_admin_referer( self::TEST );
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$result   = self::run_test( $provider, wp_get_current_user()->user_email );
		set_transient( 'pgfw_lead_test_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::tab_url( array( 'tested' => $provider ) ) . '#pgfw-lead-crm' );
		exit;
	}

	/**
	 * Run a provider test with the saved settings.
	 *
	 * @param string $provider Provider key.
	 * @param string $email    Test contact email.
	 * @return array provider, ok, message.
	 */
	public static function run_test( $provider, $email ) {
		$settings = PGFW_Lead_Settings::get();
		$labels   = PGFW_Lead_CRM::labels();
		if ( ! isset( $labels[ $provider ] ) ) {
			return array(
				'provider' => $provider,
				'ok'       => false,
				'message'  => __( 'Unknown provider.', 'pdf-generator-for-wp' ),
			);
		}
		$copy                                   = $settings;
		$copy['providers'][ $provider ]['enabled'] = true;
		if ( ! in_array( $provider, PGFW_Lead_CRM::active_providers( $copy ), true ) ) {
			return array(
				'provider' => $provider,
				'ok'       => false,
				'message'  => __( 'Fill in and save the connection details first.', 'pdf-generator-for-wp' ),
			);
		}
		$lead     = array(
			'id'           => 0,
			'email'        => $email,
			'name'         => wp_get_current_user()->display_name,
			'consent'      => 1,
			'consent_text' => 'PDF Generator connection test',
			'source'       => 'test',
			'object_id'    => 0,
			'page_url'     => admin_url(),
			'ip'           => '',
			'created_at'   => current_time( 'mysql', true ),
		);
		$response = call_user_func( array( 'PGFW_Lead_CRM', $provider ), $lead, $settings['providers'][ $provider ] );
		return array(
			'provider' => $provider,
			'ok'       => true === $response,
			'message'  => is_wp_error( $response ) ? $response->get_error_message() : '',
		);
	}
}
