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
	 * Usage dashboard tab key.
	 */
	const USAGE_TAB = 'pdf-generator-for-wp-ai-usage';

	/**
	 * Form action.
	 */
	const ACTION = 'pgfw_ai_settings';

	/**
	 * Usage dashboard action.
	 */
	const USAGE_ACTION = 'pgfw_ai_usage';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wps_pgfw_plugin_standard_admin_settings_tabs', array( __CLASS__, 'add_tab' ) );
		add_filter( 'wps_pgfw_setting_page_loading_filter_hook', array( __CLASS__, 'tab_view' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . self::USAGE_ACTION, array( __CLASS__, 'handle_usage' ) );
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
		$tabs[ self::USAGE_TAB ] = array(
			'title' => esc_html__( 'AI usage', 'pdf-generator-for-wp' ),
			'name'  => self::USAGE_TAB,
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
		if ( 'admin/partials/' . self::USAGE_TAB . '.php' === $path ) {
			return __DIR__ . '/views/usage.php';
		}
		return $file;
	}

	/**
	 * Tab URL.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	public static function url( $tab = self::TAB ) {
		return add_query_arg(
			array(
				'page'     => 'pdf_generator_for_wp_menu',
				'pgfw_tab' => $tab,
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
		$summary  = isset( $_POST['pgfw_ai_summary'] ) && is_array( $_POST['pgfw_ai_summary'] ) ? wp_unslash( $_POST['pgfw_ai_summary'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_AI_Summary::sanitize().
		PGFW_AI_Summary::save( $summary );
		$cover = isset( $_POST['pgfw_ai_cover_settings'] ) && is_array( $_POST['pgfw_ai_cover_settings'] ) ? wp_unslash( $_POST['pgfw_ai_cover_settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_AI_Cover::sanitize().
		PGFW_AI_Cover::save( $cover );
		$copy = isset( $_POST['pgfw_ai_catalog_copy'] ) && is_array( $_POST['pgfw_ai_catalog_copy'] ) ? wp_unslash( $_POST['pgfw_ai_catalog_copy'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_AI_Catalog_Copy::sanitize().
		PGFW_AI_Catalog_Copy::save( $copy );
		$cleanup = isset( $_POST['pgfw_ai_cleanup'] ) && is_array( $_POST['pgfw_ai_cleanup'] ) ? wp_unslash( $_POST['pgfw_ai_cleanup'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_AI_Cleanup::sanitize().
		PGFW_AI_Cleanup::save( $cleanup );
		$alt = isset( $_POST['pgfw_ai_alt_text'] ) && is_array( $_POST['pgfw_ai_alt_text'] ) ? wp_unslash( $_POST['pgfw_ai_alt_text'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_AI_Alt_Text::sanitize().
		PGFW_AI_Alt_Text::save( $alt );
		$translate = isset( $_POST['pgfw_ai_translate'] ) && is_array( $_POST['pgfw_ai_translate'] ) ? wp_unslash( $_POST['pgfw_ai_translate'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_AI_Translate::sanitize().
		PGFW_AI_Translate::save( $translate );
		$chat = isset( $_POST['pgfw_ai_chat'] ) && is_array( $_POST['pgfw_ai_chat'] ) ? wp_unslash( $_POST['pgfw_ai_chat'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_AI_Chat::sanitize().
		PGFW_AI_Chat::save( $chat );
		$notice   = array( true, __( 'AI settings saved.', 'pdf-generator-for-wp' ) );

		$key = isset( $raw['api_key'] ) ? trim( sanitize_text_field( (string) $raw['api_key'] ) ) : '';
		if ( ! empty( $raw['clear_key'] ) ) {
			PGFW_AI_Key_Store::set( $settings['provider'], '' );
		} elseif ( '' !== $key && ! PGFW_AI_Key_Store::set( $settings['provider'], $key ) ) {
			$notice = array( false, __( 'The API key could not be encrypted and was not saved.', 'pdf-generator-for-wp' ) );
		}

		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'clear_cache' === $do ) {
			PGFW_AI_Client::clear_cache();
			$notice = array( true, __( 'AI settings saved and the AI cache cleared.', 'pdf-generator-for-wp' ) );
		}
		if ( 'catalog_copy_all' === $do ) {
			$started = PGFW_AI_Catalog_Copy::start();
			$notice  = is_wp_error( $started ) ? array( false, $started->get_error_message() ) : array( true, __( 'Writing catalog copy for all products in the background. Reload this page to see the progress.', 'pdf-generator-for-wp' ) );
		}
		if ( 'alt_text_all' === $do ) {
			$started = PGFW_AI_Alt_Text::start();
			$notice  = is_wp_error( $started ) ? array( false, $started->get_error_message() ) : array( true, __( 'Writing alt text for images without it in the background. Reload this page to see the progress.', 'pdf-generator-for-wp' ) );
		}
		if ( 'test' === $do ) {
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

	/**
	 * Usage dashboard actions: clear cache, delete log.
	 *
	 * @return void
	 */
	public static function handle_usage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::USAGE_ACTION );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'clear_log' === $do ) {
			PGFW_AI_Log::clear();
			$notice = array( true, __( 'AI usage log deleted.', 'pdf-generator-for-wp' ) );
		} else {
			PGFW_AI_Client::clear_cache();
			$notice = array( true, __( 'AI cache cleared.', 'pdf-generator-for-wp' ) );
		}
		set_transient( 'pgfw_ai_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( self::USAGE_TAB ) );
		exit;
	}
}
