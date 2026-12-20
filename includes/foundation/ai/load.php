<?php
/**
 * AI layer: client, encrypted BYOK key, settings.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pgfw-ai-key-store.php';
require_once __DIR__ . '/class-pgfw-ai-client.php';
require_once __DIR__ . '/class-pgfw-ai-admin.php';

PGFW_AI_Admin::init();
