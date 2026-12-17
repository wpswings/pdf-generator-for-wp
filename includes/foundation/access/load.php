<?php
/**
 * Restrict PDF access by role, WP Swings Membership plan or WP Swings Subscription.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/access
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-access-providers.php';
require_once __DIR__ . '/class-pgfw-access.php';
require_once __DIR__ . '/class-pgfw-access-admin.php';

PGFW_Access::init();
PGFW_Access_Admin::init();
