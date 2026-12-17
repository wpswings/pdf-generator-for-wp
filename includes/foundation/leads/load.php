<?php
/**
 * Lead gate module: email + GDPR consent before gated downloads, lead storage and CRM push
 * (HubSpot, Mailchimp, Brevo, webhook).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-lead-settings.php';
require_once __DIR__ . '/class-pgfw-leads.php';
require_once __DIR__ . '/class-pgfw-lead-crm.php';
require_once __DIR__ . '/class-pgfw-lead-gate.php';
require_once __DIR__ . '/class-pgfw-lead-admin.php';

PGFW_Leads::init();
PGFW_Lead_CRM::init();
PGFW_Lead_Gate::init();
PGFW_Lead_Admin::init();
