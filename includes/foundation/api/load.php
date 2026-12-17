<?php
/**
 * Developer platform: PDF service and REST API v2.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/api
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-pdf-service.php';

add_action(
	'rest_api_init',
	function () {
		require_once __DIR__ . '/class-pgfw-rest-v2-controller.php';
		( new PGFW_REST_V2_Controller() )->register_routes();
	},
	5
);
add_filter(
	'rest_pre_serve_request',
	function ( $served, $result, $request, $server ) {
		if ( ! class_exists( 'PGFW_REST_V2_Controller' ) ) {
			return $served;
		}
		return PGFW_REST_V2_Controller::serve_download( $served, $result, $request, $server );
	},
	10,
	4
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/class-pgfw-cli.php';
	WP_CLI::add_command( 'pgfw', 'PGFW_CLI' );
}
