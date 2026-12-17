<?php
/**
 * "Webhooks" tab.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/events
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Webhooks admin.
 */
class PGFW_Webhooks_Admin {

	/**
	 * Tab key.
	 */
	const TAB = 'pdf-generator-for-wp-webhooks';

	/**
	 * Form action.
	 */
	const ACTION = 'pgfw_webhooks';

	/**
	 * Hook the tab and handler.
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
			'title' => esc_html__( 'Webhooks', 'pdf-generator-for-wp' ),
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
			return __DIR__ . '/views/webhooks.php';
		}
		return $file;
	}

	/**
	 * Tab URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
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
	 * Save, delete or test.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id     = isset( $_POST['webhook_id'] ) ? sanitize_key( wp_unslash( $_POST['webhook_id'] ) ) : '';
		$notice = array();
		if ( 'delete' === $do ) {
			PGFW_Webhooks::delete( $id );
			$notice = array( true, __( 'Webhook deleted.', 'pdf-generator-for-wp' ) );
		} elseif ( 'test' === $do ) {
			$result = PGFW_Webhooks::test( $id );
			if ( is_wp_error( $result ) ) {
				$notice = array( false, $result->get_error_message() );
			} else {
				/* translators: %d: HTTP status */
				$notice = array( $result['ok'], $result['ok'] ? sprintf( __( 'Test sent: HTTP %d.', 'pdf-generator-for-wp' ), $result['code'] ) : sprintf( __( 'Test failed: HTTP %1$d %2$s', 'pdf-generator-for-wp' ), $result['code'], $result['message'] ) );
			}
		} else {
			$raw       = isset( $_POST['webhook'] ) && is_array( $_POST['webhook'] ) ? wp_unslash( $_POST['webhook'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_Webhooks::sanitize().
			$raw['id'] = $id;
			$saved     = PGFW_Webhooks::save( $raw );
			$notice    = is_wp_error( $saved ) ? array( false, $saved->get_error_message() ) : array( true, __( 'Webhook saved.', 'pdf-generator-for-wp' ) );
			if ( is_wp_error( $saved ) && $id ) {
				set_transient( 'pgfw_webhook_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
				wp_safe_redirect( self::url( array( 'edit' => $id ) ) );
				exit;
			}
		}
		set_transient( 'pgfw_webhook_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}
}
