# PDF Generator for WP – Developer guide

This guide covers the REST API, WP-CLI, outgoing webhooks and the PHP hooks of PDF Generator for WP (1.7+).

- [REST API v2](#rest-api-v2)
- [WP-CLI](#wp-cli)
- [Webhooks](#webhooks)
- [AI client](#ai-client)
- [Core hooks](#core-hooks)
- [Hook reference by feature](#hook-reference-by-feature)

---

## REST API v2

Base: `https://example.com/wp-json/pgfw/v2`

**Authentication:** any WordPress REST method works. Application Passwords (WP Admin → Users → Profile → Application Passwords) with HTTP Basic auth is the simplest.

Users need the `edit_posts` capability (filter `pgfw_api_capability`). A user sees and deletes only their own documents; administrators see all of them.

| Method | Route | What it does |
|---|---|---|
| POST | `/generate` | Create a PDF from `post_id` or `html`. Answers `201` and a `Location` header. |
| GET | `/documents` | List documents. Parameters: `page`, `per_page` (≤100), `post_id`, `source`, `author` (admins only). Total in `X-WP-Total`. |
| GET | `/documents/{id}` | One document. Add `share=true` for a signed link. |
| GET | `/documents/{id}/download` | The PDF file itself. |
| DELETE | `/documents/{id}` | Delete the row and the file. |

### `POST /generate`

| Parameter | Type | Notes |
|---|---|---|
| `post_id` | int | A post, page or product. Same output as its *Download PDF* button. The post must be readable by the user and pass the *Access by plan* rules. |
| `html` | string | Instead of `post_id`. Needs `unfiltered_html`. Remote images are off unless `pgfw_api_html_remote` returns true. |
| `title`, `filename` | string | |
| `paper`, `orientation` | string | `a4`, `letter`…; `portrait` or `landscape`. |
| `expires` | int | Minutes until the file is deleted (0 = keep it). |
| `return` | `url`/`base64` | `base64` adds the PDF itself as `content`. |
| `share`, `share_ttl` | bool, int | Adds `share_url`: a signed link that works without login, valid for `share_ttl` minutes (default 60). |

```bash
curl -u "admin:abcd efgh ijkl mnop qrst uvwx" \
  -H "Content-Type: application/json" \
  -d '{"post_id":42,"share":true}' \
  https://example.com/wp-json/pgfw/v2/generate
```

```json
{
  "id": 12, "source": "post", "source_id": 42, "filename": "hello-world.pdf",
  "size": 2524, "hash": "…", "author": 1,
  "created_at": "2026-12-17T13:09:47", "expires_at": null, "exists": true,
  "download_url": "https://example.com/wp-json/pgfw/v2/documents/12/download",
  "share_url": "https://example.com/?pgfw_secure=…"
}
```

Errors use the usual REST format, with these statuses:
- `401`: not logged in.
- `403`: not allowed.
- `404`: unknown post or document. Documents of other users also answer 404.
- `400`: neither `post_id` nor `html` was sent.

Files are stored in `wp-content/uploads/pgfw-api/` (not readable from the web). The `pgfw_purge_expired_files` cron purges expired ones.

---

## WP-CLI

```bash
wp pgfw generate --post=42 [--output=./] [--expires=60] [--porcelain]
wp pgfw bulk [--type=product] [--status=publish] [--ids=1,2,3] [--limit=50] [--output-dir=./pdfs] [--format=table|csv|json|ids]
wp pgfw regenerate [<id>...] [--post=42] [--all] [--catalog]
wp pgfw list [--source=post] [--post=42] [--format=table|csv|json|ids|count]
wp pgfw delete <id>...
```

- `bulk` keeps going when a post fails and reports the failures at the end.
- `regenerate` rewrites stored post PDFs in place: the document IDs and links stay the same.
- `--catalog` rebuilds the WooCommerce product catalog.
- Add the global `--user=<login>` to make that user the owner of the documents.

The WP-CLI commands use the same storage as the REST API.

---

## Webhooks

WP Admin → WP Swings → PDF Generator → **Webhooks**.

**Events:** `document.generated`, `document.downloaded`, `document.emailed`.

**Sources (optional filter):**
- `post`: the Download PDF button, email and bulk;
- `api`: the REST API and WP-CLI;
- `woo`, `form`, `catalog`;
- `signed_link`: signed links and the secure viewer.

Each delivery is a `POST` with a JSON body:

```json
{
  "id": "5d1c…-uuid",
  "event": "document.generated",
  "created_at": "2026-12-17T13:09:47+00:00",
  "site": { "name": "My shop", "url": "https://example.com/" },
  "document": {
    "source": "woo", "object_id": 1234, "filename": "invoice-1234.pdf", "size": 48211,
    "mode": "", "document_type": "invoice",
    "download_url": "https://example.com/?pgfw_secure=…"
  },
  "user": { "id": 7, "email": "jane@example.com", "name": "Jane" }
}
```

What `document` contains depends on the source:
- posts add `title` and `permalink`;
- emails add `to` and `subject`;
- API documents add `document_id`.

`download_url` is only present when *Include a signed download link* is ticked.

**Headers:**
- `X-PGFW-Event`;
- `X-PGFW-Delivery` (unique per delivery; use it to drop duplicates);
- `X-PGFW-Signature: sha256=<hex>`, when a secret is set.

**Delivery:**
- In the background (Action Scheduler).
- Any 2xx counts as success.
- Failures are retried up to 3 times, after 1 and then 5 minutes.
- The last 50 deliveries are shown in the tab.
- **Send test** sends the event `webhook.test`.

Verify the signature (PHP):

```php
$body     = file_get_contents( 'php://input' );
$expected = 'sha256=' . hash_hmac( 'sha256', $body, 'your-secret' );
if ( ! hash_equals( $expected, $_SERVER['HTTP_X_PGFW_SIGNATURE'] ?? '' ) ) {
	http_response_code( 401 );
	exit;
}
```

Node.js:

```js
const crypto = require('crypto');
const expected = 'sha256=' + crypto.createHmac('sha256', SECRET).update(rawBody).digest('hex');
const ok = crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(req.get('X-PGFW-Signature') || ''));
```

Filters: `pgfw_webhook_payload( $payload, $event, $hook )`, `pgfw_webhook_request_args( $args, $hook )`.

Webhook requests use `wp_safe_remote_post()`, so local and private addresses are refused unless you allow them with `http_request_host_is_external`.

---

## AI client

WP Admin → WP Swings → PDF Generator → **AI**: provider (OpenAI, Anthropic Claude, Google Gemini or any OpenAI-compatible API), API key, model, monthly token limit.

The key is stored encrypted (sodium, derived from `AUTH_KEY`). Define `PGFW_AI_API_KEY` in `wp-config.php` to keep it out of the database entirely.

```php
if ( PGFW_AI_Client::is_ready() ) {
	$result = PGFW_AI_Client::complete( array(
		'system'  => 'You write short product blurbs.',
		'prompt'  => 'Blue cotton t-shirt',
		'feature' => 'my_feature',
	) ); // [ text, model, provider, input_tokens, output_tokens, stop ] or WP_Error
	$data = PGFW_AI_Client::complete_json( array( 'prompt' => 'Give {"title":…}' ) ); // decoded array or WP_Error
}
```

The monthly token limit applies to every call: when it is reached, calls return the `pgfw_ai_cap_reached` error.

| Hook | Type | Use |
|---|---|---|
| `pgfw_ai_shared_layer( $callable )` | filter | Return a callable to handle every request (a shared WP Swings AI layer). |
| `pgfw_ai_request( $request )` | filter | Change a request before it is sent. |
| `pgfw_ai_http_args( $args, $provider, $request )` | filter | Change the HTTP request (proxy, timeout, headers). |
| `pgfw_ai_models( $models )` | filter | Models offered per provider. |
| `pgfw_ai_request_completed( $result, $request )` | action | After a successful call. |
| `pgfw_ai_request_failed( $error, $request )` | action | After a failed call (also when the token limit blocks it). |
| `pgfw_ai_cache_hit( $result, $request )` | action | An answer was served from the cache. |
| `pgfw_ai_prompt_{feature}( $prompt, $vars )` | filter | Change a feature's prompt (`[ system, prompt ]`). |
| `pgfw_ai_redact_patterns( $patterns )` | filter | Personal-data patterns removed when *Remove personal data* is on. |
| `pgfw_ai_prices( $prices )` | filter | USD per 1M tokens `[ input, output ]` per model, for the usage dashboard. |
| `pgfw_ai_log_days( $days )` | filter | Days the usage log is kept (default 90). |

**Prompts** are plain text files in `includes/foundation/ai/prompts/{feature}.txt`: the system part, a line `---USER---`, then the user part with `{{placeholders}}`. A theme can override any file by copying it to `{theme}/pdf-generator-for-wp/ai-prompts/{feature}.txt`. Load one with `PGFW_AI_Prompts::get( 'summary', array( 'content' => $text ) )`.

**Cache:** identical requests (same provider, model and text) are answered from the cache for *Cache answers* days. Pass `'cache' => false` in a request to skip it, and call `PGFW_AI_Client::clear_cache()` to empty it.

**AI Summary PDF:** the button posts to `POST /wp-json/pgfw/v2/ai/summary` with `{"post_id": 42}`. The answer is `{"status":"ready","url":…}` or `{"status":"pending","retry_after":3}` (poll again). Use `[pgfw_ai_summary id="42" label="Quick read"]` to place the button. Hooks: `pgfw_ai_summary_allowed`, `pgfw_ai_summary_content`, `pgfw_ai_summary_data`, `pgfw_ai_summary_html`, and the action `pgfw_ai_summary_generated( $file_id, $post, $summary )`. To change the template, copy `includes/foundation/ai/templates/summary.php` to `{theme}/pdf-generator-for-wp/ai/summary.php`.

**AI Cover Page:** the cover is stored in the `_pgfw_ai_cover` post meta (`title`, `subtitle`, `blurb`). It is added to single-post PDFs through `pgfw_document_html` and replaces the classic cover for that post. Use `pgfw_ai_cover_html( $html, $post, $cover )` to change it, or copy `templates/cover.php` to `{theme}/pdf-generator-for-wp/ai/cover.php`.

**AI Catalog Copy:** the copy is stored in the `_pgfw_ai_catalog_copy` product meta (`text`, `hash`, `manual`). It is used through `pgfw_catalog_product` and changes the catalog cache key. Run it for all products from PHP with `PGFW_AI_Catalog_Copy::start()`.

**Content clean-up:** while a post PDF is being made, `the_content` (priority 999) drops leftover shortcodes, scripts, forms, embeds and blocks whose class or id is in `pgfw_cleanup_noise_words( $words )`. The AI analysis (`_pgfw_ai_cleanup` post meta) adds blocks to leave out and page breaks; blocks are matched by a fingerprint of their text. Use `pgfw_cleanup_content( $clean, $original, $post_ids )` to change the result. `_pgfw_cleanup_off` turns it off for one post.

**AI alt text:** saved to the image's `_wp_attachment_image_alt` (marked with `_pgfw_ai_alt`), only when empty unless done from the image screen. Action `pgfw_ai_alt_text_generated( $attachment_id, $alt )`. Images without alt in post PDFs get it from the Media Library. `PGFW_AI_Client::complete()` accepts `images` (`[ [ 'mime' => …, 'data' => base64 ] ]`) for all providers.

**AI Translate PDF:** `POST /wp-json/pgfw/v2/ai/translate {post_id, lang}` returns `pending` (poll again) or `ready` with a 15-minute signed download link. Translations are stored per language in `_pgfw_ai_translations` and rebuilt when the post, the model or its clean-up changes. Hooks: `pgfw_ai_translate_languages( $languages )`, `pgfw_ai_translate_allowed( $allowed, $post, $lang )`, `pgfw_ai_translate_content( $html, $post )`, `pgfw_ai_translate_human( $id, $post_id, $lang )` (WPML/Polylang lookup), `pgfw_ai_translate_html( $html, $post, $lang, $result )`, action `pgfw_ai_translation_generated( $file_id, $post, $lang, $human_id )`. Template: `{theme}/pdf-generator-for-wp/ai/translation.php`. Shortcode `[pgfw_ai_translate id="" label=""]`.

**Form field mapping:** each form's PDF settings hold `field_map` (template field key => form field key). Placeholders such as `{{form.field.email}}` resolve to the mapped field when the form has no field with that key, so one template works with any form. `PGFW_Form_Settings::template_keys( $html )` lists a template's field keys. The AI Form Mapper (`PGFW_AI_Form_Mapper::suggest()`, button "Map fields with AI" in the Forms tab) only suggests the map, using the prompt `prompts/form_map.txt`.

**AI Template Generator:** "Generate with AI" in the PDF Builder sends a description, the page size, the post type and its custom fields. The answer must be a `pgfw-builder` v2 document. It is checked with `PGFW_Builder_Schema::validate()` and `sanitize()`, then limited to text, image (featured image), meta (known keys only) and rectangle blocks, kept inside the page, at most 3 pages and 40 blocks per page. Filter the result with `pgfw_ai_template_document( $doc )`; the prompt is `prompts/builder_template.txt`. The Builder exposes `window.pgfwBuilder` (`postType()`, `pageSize()`, `metaFields()`, `applyLayout( v1Layout )`) and fires `pgfw-builder-ready` on `document`. Static text blocks now resolve smart tags (`{{site.name}}`, `{{post.title}}`, …) in the PDF.

**Usage log:** every request is stored in the `{prefix}pgfw_ai_log` table. Pass `object_type` / `object_id` in a request to link it to a post. The **AI usage** tab shows the totals.

---

## Core hooks

These work for every document, whichever engine (Dompdf, or mPDF with PRO) and whichever source.

### `pgfw_document_html` (filter)

Change the HTML right before it is rendered.

```php
add_filter( 'pgfw_document_html', function ( $html, $context, $engine ) {
	// $context: [ 'source' => 'post', 'object_id' => 42, 'mode' => 'download_locally' ] (may be empty)
	return str_replace( '</body>', '<p style="font-size:8px">Printed ' . gmdate( 'Y-m-d' ) . '</p></body>', $html );
}, 10, 3 );
```

`pgfw_engine_html( $html, $engine )` is the lower-level filter, applied by each engine. The dynamic watermark uses it.

### `pgfw_before_render` / `pgfw_after_render` (actions)

```php
add_action( 'pgfw_before_render', function ( $engine, $context ) {
	$dompdf = $engine->get_native(); // Dompdf\Dompdf or \Mpdf\Mpdf
}, 10, 2 );
```

### `pgfw_after_generate` / `pgfw_after_download` / `pgfw_after_email` (actions)

These are standard events with one payload shape. Webhooks are built on them.

```php
add_action( 'pgfw_after_generate', function ( array $event ) {
	// $event = [ 'source', 'object_id', 'path', 'filename', 'size', 'mode', 'user_id', 'extra', 'time' ]
	if ( 'woo' === $event['source'] ) {
		my_archive_copy( $event['path'] );
	}
} );
```

When each event fires:
- `pgfw_after_download` fires when a PDF is sent to a browser: the Download PDF button (download or open in the browser), signed links, and REST downloads.
- `pgfw_after_email` fires once for each PDF from this plugin attached to an email that was sent successfully (`wp_mail_succeeded`).
- `pgfw_document_event( $event, $type )` can change an event or drop it (return `false`).

### Engines

| Hook | Type | Use |
|---|---|---|
| `pgfw_render_engines( $engines )` | filter | Register an engine class (`PGFW_Engine_Interface`). |
| `pgfw_active_render_engine( $name )` | filter | Choose the engine. |
| `pgfw_render_engine_instance( $engine, $options )` | filter | Configure or replace the engine instance. |

```php
$engine = pgfw_get_engine( [ 'remote' => true ] );
$engine->load_html( '<h1>Hello</h1>' );
$engine->set_paper( 'a4', 'portrait' );
$engine->render();
file_put_contents( $path, $engine->output() );
```

### Generating from PHP

```php
$id  = PGFW_Pdf_Service::generate_post( 42, [ 'expires' => 60 ] );         // int|WP_Error
$id  = PGFW_Pdf_Service::generate_html( '<h1>Quote</h1>', [ 'title' => 'Quote 7' ] );
$row = PGFW_Generated_Files::get( $id );                                   // path, size, hash …
$url = pgfw_signed_url( 'file', $id, [ 'ttl' => HOUR_IN_SECONDS, 'user' => 0 ] );
```

### Background jobs

`pgfw_register_jobs` → `PGFW_Job::register( 'my_job', $callback )`; then `PGFW_Job::dispatch( 'my_job', $payload )`. There are also `pgfw_job_before_run` and `pgfw_job_after_run`.

---

## Hook reference by feature

| Feature | Filters | Actions |
|---|---|---|
| REST API / CLI | `pgfw_api_capability`, `pgfw_api_document_data`, `pgfw_api_html_remote` | `pgfw_api_document_generated`, `pgfw_api_document_downloaded`, `pgfw_api_document_deleted`, `pgfw_api_document_regenerated` |
| Events / webhooks | `pgfw_document_html`, `pgfw_document_event`, `pgfw_is_plugin_pdf`, `pgfw_webhook_payload`, `pgfw_webhook_request_args` | `pgfw_after_generate`, `pgfw_after_download`, `pgfw_after_email`, `pgfw_before_render`, `pgfw_after_render` |
| WooCommerce documents | `pgfw_woo_document_types`, `pgfw_woo_document_html`, `pgfw_woo_document_template`, `pgfw_woo_document_template_args`, `pgfw_woo_document_paper`, `pgfw_woo_document_file_name`, `pgfw_woo_email_documents`, `pgfw_invoice_number`, `pgfw_credit_note_number`, `pgfw_my_account_document_links`, `pgfw_woo_bulk_print_types`, `pgfw_woo_bulk_print_limit` | `pgfw_woo_document_generated`, `pgfw_invoice_number_reset` |
| Form PDFs | `pgfw_form_adapters`, `pgfw_form_entry`, `pgfw_form_field_value`, `pgfw_form_all_fields_html`, `pgfw_form_pdf_html`, `pgfw_form_pdf_template`, `pgfw_form_pdf_paper`, `pgfw_form_pdf_settings`, `pgfw_form_attachments` | `pgfw_form_submitted`, `pgfw_form_submitted_{plugin}`, `pgfw_form_pdf_generated` |
| Smart tags | `pgfw_smart_tag_resolvers`, `pgfw_smart_tag_value`, `pgfw_smart_tag_modifier_{name}`, `pgfw_field_smart_tags`, `pgfw_field_smart_tag_value`, `pgfw_jetengine_fields`, `pgfw_smart_tag_allow_protected_meta` | |
| PDF builder | `pgfw_builder_block_types`, `pgfw_builder_block_visible`, `pgfw_builder_condition_value`, `pgfw_builder_acroform`, `pgfw_builder_signature_source` | `pgfw_builder_migrated` |
| Product catalog | `pgfw_catalog_settings`, `pgfw_catalog_query_args`, `pgfw_catalog_max_products`, `pgfw_catalog_product`, `pgfw_catalog_data`, `pgfw_catalog_html`, `pgfw_catalog_template`, `pgfw_catalog_paper`, `pgfw_catalog_page_numbers`, `pgfw_catalog_image_src`, `pgfw_catalog_placeholder_image`, `pgfw_catalog_description_words`, `pgfw_catalog_public_download`, `pgfw_catalog_cache_key_parts` | `pgfw_catalog_generated` |
| Secure viewer / watermark / signed links | `pgfw_secure_settings`, `pgfw_secure_viewer_data`, `pgfw_secure_can_share_file`, `pgfw_secure_pdf_post_allowed`, `pgfw_secure_pdf_denied_html`, `pgfw_signed_link_post_available`, `pgfw_watermark_apply`, `pgfw_watermark_text`, `pgfw_watermark_placeholders`, `pgfw_watermark_ip`, `pgfw_watermark_html` | `pgfw_signed_link_deliver` |
| Lead gate / CRM | `pgfw_lead_settings`, `pgfw_lead_gate_required`, `pgfw_lead_rate_limit`, `pgfw_lead_push_providers`, `pgfw_lead_push_custom`, `pgfw_lead_webhook_payload` | `pgfw_lead_captured`, `pgfw_lead_pushed` |
| Access by plan | `pgfw_access_rule`, `pgfw_access_can`, `pgfw_access_user_plans`, `pgfw_access_user_subscriptions`, `pgfw_access_denied_html`, `pgfw_access_post_types`, `pgfw_access_has_membership`, `pgfw_access_has_subscriptions` | |
| Settings REST (v1) | `pgfw_rest_settings_groups` | `pgfw_rest_settings_updated` |
| Legacy (1.x) | `pgfw_pdf_download_button_filter` and the `wps_pgfw_*` hooks | `wps_pgfw_update_pdf_details_indb` |

Each hook is documented with its parameters in a docblock next to its `apply_filters()` or `do_action()` call.

## Chat with PDF / Flipbook (1.7.0)

The PDF of a flipbook (`_fb_pdf_url`) or a PDF in the Media Library is read once with the bundled smalot/pdfparser (`package/lib/pdfparser`, LGPL-3.0). Its text is split into page-aware passages in `{prefix}pgfw_pdf_chunks`. Each question finds the best passages with BM25, and AI answers from those passages only, with page numbers. Without AI, the matching passages are shown.

- REST: `POST /wp-json/pgfw/v2/chat` `{id, question}` → `{mode: ai|search|none, answer, sources: [{page, excerpt}]}`.
- Placements: `[pgfw_pdf_chat id="123"]`, the `pgfw/pdf-chat` block, the "Chat with PDF" Elementor widget, or automatically under `[flipbook]`.
- `pgfw_pdf_index_file` (filter): local PDF file of a document `($file, $type, $id)`.
- `pgfw_pdf_index_stopwords` (filter): words ignored by search.
- `pgfw_pdf_indexed` (action): after a PDF was indexed `($type, $id, $status)`.
- `pgfw_chat_allowed` (filter): `true|WP_Error` whether the visitor may ask `($allowed, $id)`.
- `pgfw_chat_answer` (filter): the answer `($result, $id, $question)`.
- `pgfw_ai_prompt_chat` (filter) / `pdf-generator-for-wp/prompts/chat.txt` in the theme: the prompt.

## Table of contents, bookmarks, page numbers, page break / hide (1.7.0)

Settings: **Body** › Table of contents / title / headings / Bookmarks. **Footer** › Page number text (`{PAGE_NUM}`, `{PAGE_COUNT}`) and placement.

- Shortcodes and blocks: `[pgfw_pagebreak]` / "PDF Page Break", `[pgfw_toc]` / "PDF Table of Contents" (places the TOC), `[pgfw_hide]…[/pgfw_hide]` / "Hide in PDF" (`in="web"`: shown only in the PDF).
- Dompdf: a pre-render finds each heading's page for the TOC; bookmarks are appended after output (`PGFW_PDF_Outline`, incremental update; skipped for password-protected PDFs). mPDF: native `<tocpagebreak>` and `h2bookmarks`.
- `pgfw_engine_output` (filter): finished PDF bytes from the Dompdf engine `($pdf, $engine)`.
- `pgfw_layout_settings` (filter): settings.
- `pgfw_layout_applies` (filter): whether the automatic TOC/bookmarks apply `($applies, $context, $engine)`. Default: post and bulk PDFs.
- `pgfw_is_pdf_context` (filter): whether shortcodes render for a PDF `($is_pdf, $context)`.
- `pgfw_toc_headings` (filter): headings listed `($listed, $headings)`.
- `pgfw_toc_html` (filter): TOC markup (keep the `{{PGFW_TOC_PAGE:id}}` tokens).
- `pgfw_pdf_bookmarks` (filter): bookmarks `[title, level, page, y]`.

## Flipbook search, lead gate and views (1.7.0)

- **Search:** when a flipbook's PDF is in the Media Library, the text of each page is saved with the flipbook (`_fb_page_text`). A search box then appears above the book; clicking a result turns to that page. Image-only flipbooks have no search.
- **Lead gate:** Lead capture › Gate these downloads › "Flipbooks". The `[flipbook]` shortcode shows the email form instead of the book, and the page images are not sent. The lead is stored with source `flipbook`.
- **Views:** views, unique visitors (per day), views in the last 30 days, average pages read, and when it was last viewed. Shown in the "Views and search" box on the flipbook edit screen and in the Views column (`_fb_stats`).
- REST (public, the gate applies): `GET pgfw/v1/flipbook/{id}/search?q=` and `POST pgfw/v1/flipbook/{id}/track` (`event=view&unique=0|1` or `event=read&pages=N`; 120 requests/hour per IP).
- `pgfw_flipbook_page_text` (filter): page text `($text, $post_id)`.
- `pgfw_flipbook_search_enabled` (filter): show the search box `($enabled, $post_id)`.
- `pgfw_flipbook_track` (filter): count views `($enabled, $post_id)`.
- `pgfw_flipbook_track_rate_limit` (filter): tracking requests per IP per hour.
- `pgfw_flipbook_gate_text` (filter): text above the lead form.
- `pgfw_flipbook_tracked` (action): `($post_id, $event, $value)`.
- `pgfw_lead_gate_required` (filter) is also called with source `flipbook` and the flipbook ID.

## Analytics (1.7.0)

PDF Generator › **Analytics**:
- Tiles: PDFs generated (with total size), downloads, emails sent, AI requests (tokens and cost), flipbook views, leads.
- A bar chart per day (click a tile to change the metric) with a table view.
- Top posts and Top users tables.
- CSV exports: per post, per user, all activity.

Data: `{prefix}pgfw_activity` is fed by the existing document events (`pgfw_after_generate`, `pgfw_after_download`, `pgfw_after_email`), plus `pgfw_flipbook_tracked` (views) and `pgfw_lead_captured`. AI usage is read from the AI usage log (`{prefix}pgfw_ai_log`). An email is tied to its post through the file it attaches; recipients are not stored. Rows older than 365 days are removed by the daily cleanup, and a deleted user's rows are anonymized.

- `pgfw_analytics_record` (filter): row before it is stored; return false to skip it.
- `pgfw_analytics_retention_days` (filter): days kept (0 keeps everything).
- `pgfw_analytics_capability` (filter): capability needed for the dashboard and exports (default `manage_options`).
- `PGFW_Analytics::record( $type, $data )`: add your own activity.
