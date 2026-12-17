<?php
/**
 * Default form entry PDF.
 *
 * Output HTML with smart tags; they are replaced after this file runs.
 * Override in a theme: {theme}/pdf-generator-for-wp/forms/{source}.php or entry.php.
 *
 * Available: $pgfw_form_entry (normalised entry: source, form_id, entry_id, date, fields, meta).
 *
 * @package Pdf_Generator_For_Wp
 * @since   1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
	body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
	h1 { font-size: 20px; margin: 0 0 4px; color: #2c3e50; }
	.pgfw-form-meta { color: #666; margin-bottom: 18px; }
	.pgfw-form-fields th { color: #444; }
	.pgfw-form-footer { margin-top: 24px; color: #888; font-size: 9px; }
</style>
</head>
<body class="pgfw-form-entry pgfw-form-<?php echo esc_attr( $pgfw_form_entry['source'] ); ?>">
	<h1>{{form.title|default:<?php echo esc_html__( 'Form submission', 'pdf-generator-for-wp' ); ?>}}</h1>
	<div class="pgfw-form-meta">
		{{site.name}} &middot; {{form.date}}
		<?php if ( '' !== (string) $pgfw_form_entry['entry_id'] ) : ?>
			&middot; <?php esc_html_e( 'Entry', 'pdf-generator-for-wp' ); ?> #{{form.entry_id}}
		<?php endif; ?>
	</div>
	{{form.all_fields}}
	<div class="pgfw-form-footer">{{site.url}}</div>
</body>
</html>
