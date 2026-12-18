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
require_once __DIR__ . '/class-pgfw-ai-prompts.php';
require_once __DIR__ . '/class-pgfw-ai-privacy.php';
require_once __DIR__ . '/class-pgfw-ai-log.php';
require_once __DIR__ . '/class-pgfw-ai-summary.php';
require_once __DIR__ . '/class-pgfw-ai-meta-box.php';
require_once __DIR__ . '/class-pgfw-ai-cover.php';
require_once __DIR__ . '/class-pgfw-ai-catalog-copy.php';
require_once __DIR__ . '/class-pgfw-ai-cleanup.php';
require_once __DIR__ . '/class-pgfw-ai-alt-text.php';
require_once __DIR__ . '/class-pgfw-ai-translate.php';
require_once __DIR__ . '/class-pgfw-ai-form-mapper.php';
require_once __DIR__ . '/class-pgfw-ai-template.php';
require_once __DIR__ . '/class-pgfw-pdf-index.php';
require_once __DIR__ . '/class-pgfw-ai-chat.php';
require_once __DIR__ . '/class-pgfw-ai-admin.php';

PGFW_AI_Log::init();
PGFW_AI_Privacy::init();
PGFW_AI_Summary::init();
PGFW_AI_Cover::init();
PGFW_AI_Catalog_Copy::init();
PGFW_AI_Cleanup::init();
PGFW_AI_Alt_Text::init();
PGFW_AI_Translate::init();
PGFW_AI_Form_Mapper::init();
PGFW_AI_Template::init();
PGFW_PDF_Index::init();
PGFW_AI_Chat::init();
PGFW_AI_Admin::init();
