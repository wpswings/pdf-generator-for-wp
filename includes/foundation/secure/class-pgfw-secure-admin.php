<?php
/**
 * "Secure PDF" tab on WP Swings → PDF Generator: settings and a signed-link generator.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/secure
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Secure PDF admin.
 */
class PGFW_Secure_Admin {

	/**
	 * Tab key.
	 */
	const TAB = 'pdf-generator-for-wp-secure';

	/**
	 * Save action.
	 */
	const ACTION = 'pgfw_save_secure';

	/**
	 * Link generator action.
	 */
	const LINK = 'pgfw_secure_create_link';

	/**
	 * Hook the tab and handlers.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wps_pgfw_plugin_standard_admin_settings_tabs', array( __CLASS__, 'add_tab' ) );
		add_filter( 'wps_pgfw_setting_page_loading_filter_hook', array( __CLASS__, 'tab_view' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_' . self::LINK, array( __CLASS__, 'create_link' ) );
	}

	/**
	 * Add the tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'title' => esc_html__( 'Secure PDF', 'pdf-generator-for-wp' ),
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
			return __DIR__ . '/views/secure-settings.php';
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
	 * Save settings.
	 *
	 * @return void
	 */
	public static function save() {
		self::check();
		check_admin_referer( self::ACTION );
		$posted          = isset( $_POST['pgfw_secure'] ) && is_array( $_POST['pgfw_secure'] ) ? wp_unslash( $_POST['pgfw_secure'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in PGFW_Secure_Settings::sanitize().
		$posted['_form'] = 1;
		PGFW_Secure_Settings::set( $posted );
		wp_safe_redirect( self::tab_url( array( 'updated' => 'true' ) ) );
		exit;
	}

	/**
	 * Create a signed link (shown once on the tab).
	 *
	 * @return void
	 */
	public static function create_link() {
		self::check();
		check_admin_referer( self::LINK );
		$result = self::make_link(
			isset( $_POST['pgfw_link_type'] ) ? sanitize_key( wp_unslash( $_POST['pgfw_link_type'] ) ) : 'post',
			isset( $_POST['pgfw_link_id'] ) ? absint( $_POST['pgfw_link_id'] ) : 0,
			isset( $_POST['pgfw_link_mode'] ) ? sanitize_key( wp_unslash( $_POST['pgfw_link_mode'] ) ) : 'viewer',
			isset( $_POST['pgfw_link_minutes'] ) ? absint( $_POST['pgfw_link_minutes'] ) : 0,
			! empty( $_POST['pgfw_link_anyone'] )
		);
		set_transient( 'pgfw_secure_link_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::tab_url( array( 'link' => '1' ) ) );
		exit;
	}

	/**
	 * Build a link for the generator.
	 *
	 * @param string $type    post or file.
	 * @param int    $id      Target ID.
	 * @param string $mode    viewer, download or inline.
	 * @param int    $minutes Expiry in minutes (0 = default).
	 * @param bool   $anyone  Not bound to a user.
	 * @return array url or error, plus the details.
	 */
	public static function make_link( $type, $id, $mode, $minutes, $anyone ) {
		$type = 'file' === $type ? 'file' : 'post';
		$mode = in_array( $mode, array( 'viewer', 'download', 'inline' ), true ) ? $mode : 'viewer';
		if ( 'post' === $type ? ! get_post( $id ) : '' === PGFW_Signed_Links::file_path( $id ) ) {
			return array( 'error' => 'post' === $type ? __( 'No post with that ID.', 'pdf-generator-for-wp' ) : __( 'No generated file with that ID.', 'pdf-generator-for-wp' ) );
		}
		$settings = PGFW_Secure_Settings::get();
		$minutes  = $minutes > 0 ? min( 43200, $minutes ) : $settings['link_ttl'];
		$args     = array(
			'mode' => $mode,
			'ttl'  => $minutes * MINUTE_IN_SECONDS,
			'user' => $anyone ? 0 : get_current_user_id(),
			'ip'   => false,
		);
		return array(
			'url'     => PGFW_Signed_Links::url( $type, $id, $args ),
			'type'    => $type,
			'id'      => $id,
			'mode'    => $mode,
			'expires' => PGFW_Signed_Links::now() + $args['ttl'],
			'anyone'  => (bool) $anyone,
		);
	}

	/**
	 * Capability check.
	 *
	 * @return void
	 */
	private static function check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'pdf-generator-for-wp' ), '', array( 'response' => 403 ) );
		}
	}
}
