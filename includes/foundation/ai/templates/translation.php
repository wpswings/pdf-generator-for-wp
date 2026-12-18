<?php
/**
 * AI Translate PDF template.
 *
 * Copy to {theme}/pdf-generator-for-wp/ai/translation.php to customise.
 * Available: $post (WP_Post), $title, $html (sanitised), $lang (code), $language (name), $rtl, $human (bool),
 * $site, $date, $permalink.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai/templates
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>" dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>">
<head>
<meta charset="utf-8">
<style>
	@page { margin: 18mm 16mm 22mm; }
	body { font-family: DejaVu Sans, sans-serif; color: #1d2327; font-size: 11pt; line-height: 1.55; direction: <?php echo $rtl ? 'rtl' : 'ltr'; ?>; }
	.top { border-bottom: 2px solid #2271b1; padding-bottom: 8px; margin-bottom: 16px; }
	.site { color: #646970; font-size: 9pt; text-transform: uppercase; letter-spacing: 1px; }
	h1 { font-size: 20pt; line-height: 1.2; margin: 6px 0 4px; }
	.note { font-size: 8.5pt; color: #646970; }
	img { max-width: 100%; height: auto; }
	table { border-collapse: collapse; } td, th { border: 1px solid #dcdcde; padding: 4px 6px; }
	blockquote { border-<?php echo $rtl ? 'right' : 'left'; ?>: 3px solid #c3c4c7; margin: 0; padding: 0 12px; color: #50575e; }
	.foot { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8pt; color: #646970; border-top: 1px solid #dcdcde; padding-top: 4px; }
</style>
</head>
<body>
	<div class="foot"><?php echo esc_html( $site ); ?> · <?php echo esc_html( $permalink ); ?></div>
	<div class="top">
		<div class="site"><?php echo esc_html( $site ); ?></div>
		<h1><?php echo esc_html( $title ); ?></h1>
		<div class="note">
			<?php
			echo esc_html(
				$human
					/* translators: %s: language name */
					? sprintf( __( '%s version', 'pdf-generator-for-wp' ), $language )
					/* translators: 1: language name, 2: date */
					: sprintf( __( 'Translated into %1$s by AI on %2$s. The original article is the reference.', 'pdf-generator-for-wp' ), $language, $date )
			);
			?>
		</div>
	</div>
	<div class="content"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitised with wp_kses_post. ?></div>
</body>
</html>
