<?php
/**
 * Analytics: activity log of PDF generation, downloads, emails, flipbook views and leads, plus AI usage.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/analytics
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-analytics.php';
require_once __DIR__ . '/class-pgfw-analytics-admin.php';
PGFW_Analytics::init();
PGFW_Analytics_Admin::init();
