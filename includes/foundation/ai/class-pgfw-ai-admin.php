<?php
/**
 * "AI" settings tab.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI settings admin.
 */
class PGFW_AI_Admin {

	/**
	 * Tab key.
	 */
	const TAB = 'pdf-generator-for-wp-ai';

	/**
	 * Form action.
	 */
	const ACTION = 'pgfw_ai_settings';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wps_pgfw_plugin_standard_admin_settings_tabs', array( __CLASS__, 'add_tab' ) );
		add_filter( 'wps_pgfw_setting_page_loading_filter_hook', array( __CLASS__, 'tab_view' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Add the tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'title' => esc_html__( 'AI', 'pdf-generator-for-wp' ),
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
			return __DIR__ . '/views/ai.php';
		}
		return $file;
	}

	/**
	 * Tab URL.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg(
			array(
				'page'     => 'pdf_generator_for_wp_menu',
				'pgfw_tab' => self::TAB,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Save settings or run the connection test.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$raw      = isset( $_POST['pgfw_ai'] ) && is_array( $_POST['pgfw_ai'] ) ? wp_unslash( $_POST['pgfw_ai'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_AI_Client::sanitize().
		$settings = PGFW_AI_Client::save( $raw );
		$notice   = array( true, __( 'AI settings saved.', 'pdf-generator-for-wp' ) );

		$key = isset( $raw['api_key'] ) ? trim( sanitize_text_field( (string) $raw['api_key'] ) ) : '';
		if ( ! empty( $raw['clear_key'] ) ) {
			PGFW_AI_Key_Store::set( $settings['provider'], '' );
		} elseif ( '' !== $key && ! PGFW_AI_Key_Store::set( $settings['provider'], $key ) ) {
			$notice = array( false, __( 'The API key could not be encrypted and was not saved.', 'pdf-generator-for-wp' ) );
		}

		if ( isset( $_POST['do'] ) && 'test' === sanitize_key( wp_unslash( $_POST['do'] ) ) ) {
			$result = PGFW_AI_Client::test();
			$notice = is_wp_error( $result )
				? array( false, __( 'Connection test failed: ', 'pdf-generator-for-wp' ) . $result->get_error_message() )
				/* translators: 1: model, 2: tokens */
				: array( true, sprintf( __( 'Connected. %1$s answered (%2$d tokens used).', 'pdf-generator-for-wp' ), $result['model'], $result['input_tokens'] + $result['output_tokens'] ) );
		}
		set_transient( 'pgfw_ai_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}
}
