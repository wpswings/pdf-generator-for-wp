<?php
/**
 * The file that defines the core plugin api class
 *
 * A class definition that includes api's endpoints and functions used across the plugin
 *
 * @link       https://wpswings.com/
 * @since      1.0.0
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/package/rest-api/version1
 */

/**
 * The core plugin  api class.
 *
 * This is used to define internationalization, api-specific hooks, and
 * endpoints for plugin.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/package/rest-api/version1
 * @author     WP Swings <webmaster@wpswings.com>
 */
class Pdf_Generator_For_Wp_Rest_Api {

	/**
	 * The ID of this plugin.
	 *
	 * @since  1.0.0
	 * @var    string
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @since  1.0.0
	 * @var    string
	 */
	protected $version;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string $plugin_name Plugin name.
	 * @param string $version     Plugin version.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register REST routes.
	 *
	 * The 1.x placeholder routes (pgfw-route/v1/pgfw-dummy-data and pgfw-route/v1/tab-content)
	 * were removed in 1.7.0 and replaced by the settings controller at pgfw/v1/settings.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function wps_pgfw_add_endpoint() {
		if ( class_exists( 'PGFW_Settings_REST_Controller' ) ) {
			( new PGFW_Settings_REST_Controller() )->register_routes();
		}
	}
}
