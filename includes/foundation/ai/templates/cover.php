<?php
/**
 * AI cover page (first page of a post PDF). Layouts: classic, bold, minimal.
 *
 * Copy to {theme}/pdf-generator-for-wp/ai/cover.php to customise.
 * Available: $cover (title, subtitle, blurb), $layout, $post, $site, $date, $image (URL or '').
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai/templates
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$pgfw_styles = array(
	'classic' => 'background:#fff;color:#1d2327;border-top:14px solid #2271b1;padding:60px 50px;',
	'bold'    => 'background:#1d2327;color:#fff;padding:70px 50px;',
	'minimal' => 'background:#fff;color:#1d2327;padding:120px 60px;text-align:center;',
);
$pgfw_style  = isset( $pgfw_styles[ $layout ] ) ? $pgfw_styles[ $layout ] : $pgfw_styles['classic'];
$pgfw_accent = 'bold' === $layout ? '#72aee6' : '#2271b1';
?>
<div class="pgfw-ai-cover pgfw-ai-cover-<?php echo esc_attr( $layout ); ?>" style="<?php echo esc_attr( $pgfw_style ); ?>font-family:DejaVu Sans,sans-serif;padding-bottom:160px;page-break-after:always;">
	<div style="font-size:10pt;letter-spacing:2px;text-transform:uppercase;color:<?php echo esc_attr( $pgfw_accent ); ?>;"><?php echo esc_html( $site ); ?></div>
	<?php if ( '' !== $image && 'minimal' !== $layout ) : ?>
		<div style="margin:36px 0 0;"><img src="<?php echo esc_url( $image ); ?>" alt="" style="max-width:100%;max-height:320px;"></div>
	<?php endif; ?>
	<h1 style="font-size:<?php echo 'bold' === $layout ? '34pt' : '30pt'; ?>;line-height:1.15;margin:<?php echo 'minimal' === $layout ? '0' : '40px'; ?> 0 14px;"><?php echo esc_html( $cover['title'] ); ?></h1>
	<?php if ( '' !== $cover['subtitle'] ) : ?>
		<div style="font-size:15pt;line-height:1.35;color:<?php echo esc_attr( $pgfw_accent ); ?>;margin-bottom:28px;"><?php echo esc_html( $cover['subtitle'] ); ?></div>
	<?php endif; ?>
	<?php if ( '' !== $cover['blurb'] ) : ?>
		<div style="font-size:11.5pt;line-height:1.6;<?php echo 'minimal' === $layout ? 'margin:0 auto;max-width:440px;' : 'max-width:520px;'; ?>"><?php echo esc_html( $cover['blurb'] ); ?></div>
	<?php endif; ?>
	<div style="margin-top:60px;font-size:9pt;opacity:.75;"><?php echo esc_html( $date ); ?></div>
</div>
