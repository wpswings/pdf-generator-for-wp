<?php
/**
 * Lead gate modal (printed in the footer). Data: $pgfw_gate.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="pgfw-lead-modal" id="pgfw-lead-modal" hidden>
	<div class="pgfw-lead-backdrop" data-pgfw-lead-close></div>
	<div class="pgfw-lead-dialog" role="dialog" aria-modal="true" aria-labelledby="pgfw-lead-title">
		<button type="button" class="pgfw-lead-close" data-pgfw-lead-close aria-label="<?php esc_attr_e( 'Close', 'pdf-generator-for-wp' ); ?>">&times;</button>
		<h2 id="pgfw-lead-title"><?php echo esc_html( $pgfw_gate['settings']['title'] ); ?></h2>
		<p class="pgfw-lead-desc"><?php echo esc_html( $pgfw_gate['settings']['description'] ); ?></p>
		<div class="pgfw-lead-errors" role="alert" hidden></div>
		<form class="pgfw-lead-form" method="post" novalidate>
			<?php include __DIR__ . '/form-fields.php'; ?>
		</form>
	</div>
</div>
