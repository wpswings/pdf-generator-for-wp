<?php
/**
 * Standard document events, developer hooks and outgoing webhooks.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/events
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-events.php';
require_once __DIR__ . '/class-pgfw-webhooks.php';
require_once __DIR__ . '/class-pgfw-webhooks-admin.php';

PGFW_Events::init();
PGFW_Webhooks::init();
PGFW_Webhooks_Admin::init();
