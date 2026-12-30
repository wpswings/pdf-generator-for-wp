<?php
/**
 * Secure viewer page (standalone, no theme). Data: $pgfw_viewer (see PGFW_Secure_Viewer::viewer_data()).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/secure/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_viewer_config = array(
	'url'       => $pgfw_viewer['raw_url'],
	'worker'    => add_query_arg( 'ver', $pgfw_viewer['version'], $pgfw_viewer['worker'] ),
	'watermark' => $pgfw_viewer['watermark'],
	'wmColor'   => $pgfw_viewer['settings']['watermark_color'],
	'wmOpacity' => (float) $pgfw_viewer['settings']['watermark_opacity'],
	'wmSize'    => (int) $pgfw_viewer['settings']['watermark_size'],
	'wmAngle'   => (int) $pgfw_viewer['settings']['watermark_angle'],
	'noPrint'   => (bool) $pgfw_viewer['no_print'],
	'noSave'    => '' === $pgfw_viewer['download'],
	'i18n'      => array(
		'error'   => __( 'The document could not be loaded. The link may have expired; reload the page to try again.', 'pdf-generator-for-wp' ),
		'loading' => __( 'Loading…', 'pdf-generator-for-wp' ),
	),
);
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $pgfw_viewer['title'] ); ?></title>
<style>
	html, body { margin: 0; height: 100%; background: #525659; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
	body.pgfw-no-select { -webkit-user-select: none; user-select: none; }
	.pgfw-bar { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; gap: 8px; padding: 6px 12px; background: #323639; color: #f1f1f1; font-size: 13px; }
	.pgfw-bar .pgfw-title { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.pgfw-bar button, .pgfw-bar a { background: #4a4d50; color: #fff; border: 0; border-radius: 3px; padding: 4px 10px; cursor: pointer; font-size: 13px; text-decoration: none; }
	.pgfw-bar button:hover, .pgfw-bar a:hover { background: #5f6368; }
	.pgfw-pages { padding: 16px 0 40px; }
	.pgfw-page { position: relative; margin: 0 auto 14px; background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.5); overflow: hidden; }
	.pgfw-page canvas { display: block; width: 100%; height: 100%; }
	.pgfw-wm { position: absolute; inset: 0; pointer-events: none; overflow: hidden; }
	.pgfw-wm span { position: absolute; left: -25%; width: 150%; text-align: center; white-space: nowrap; transform-origin: center; }
	.pgfw-msg { color: #fff; text-align: center; padding: 40px 20px; }
	<?php if ( $pgfw_viewer['no_print'] ) : ?>
	@media print { body { display: none !important; } }
	<?php endif; ?>
</style>
</head>
<body class="<?php echo '' === $pgfw_viewer['download'] ? 'pgfw-no-select' : ''; ?>">
	<div class="pgfw-bar">
		<span class="pgfw-title"><?php echo esc_html( $pgfw_viewer['title'] ); ?></span>
		<button type="button" data-pgfw="prev" aria-label="<?php esc_attr_e( 'Previous page', 'pdf-generator-for-wp' ); ?>">&#8593;</button>
		<span><span id="pgfw-page">0</span> / <span id="pgfw-pages">0</span></span>
		<button type="button" data-pgfw="next" aria-label="<?php esc_attr_e( 'Next page', 'pdf-generator-for-wp' ); ?>">&#8595;</button>
		<button type="button" data-pgfw="out" aria-label="<?php esc_attr_e( 'Zoom out', 'pdf-generator-for-wp' ); ?>">&minus;</button>
		<span id="pgfw-zoom">100%</span>
		<button type="button" data-pgfw="in" aria-label="<?php esc_attr_e( 'Zoom in', 'pdf-generator-for-wp' ); ?>">+</button>
		<button type="button" data-pgfw="fit"><?php esc_html_e( 'Fit width', 'pdf-generator-for-wp' ); ?></button>
		<?php if ( '' !== $pgfw_viewer['download'] ) : ?>
			<a class="pgfw-download" href="<?php echo esc_url( $pgfw_viewer['download'] ); ?>"><?php esc_html_e( 'Download', 'pdf-generator-for-wp' ); ?></a>
		<?php endif; ?>
	</div>
	<div class="pgfw-pages" id="pgfw-pages-wrap"><div class="pgfw-msg"><?php esc_html_e( 'Loading…', 'pdf-generator-for-wp' ); ?></div></div>
	<script data-pgfw-config>window.pgfwViewer = <?php echo wp_json_encode( $pgfw_viewer_config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
	<script type="module">
		import * as pdfjsLib from <?php echo wp_json_encode( add_query_arg( 'ver', $pgfw_viewer['version'], $pgfw_viewer['pdfjs'] ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ); ?>;
		window.pgfwPdfjs = pdfjsLib;
		await import( <?php echo wp_json_encode( add_query_arg( 'ver', $pgfw_viewer['version'], $pgfw_viewer['script'] ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ); ?> );
	</script>
</body>
</html>
