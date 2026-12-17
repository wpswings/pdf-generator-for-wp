<?php
/**
 * Lead form fields (modal and gate page). Data: $pgfw_gate (settings, posted).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_lead_set    = $pgfw_gate['settings'];
$pgfw_lead_posted = isset( $pgfw_gate['posted'] ) ? $pgfw_gate['posted'] : array(
	'email' => '',
	'name'  => '',
);
?>
<?php if ( $pgfw_lead_set['ask_name'] ) : ?>
	<p class="pgfw-lead-field">
		<label for="pgfw-lead-name"><?php esc_html_e( 'Name', 'pdf-generator-for-wp' ); ?><?php echo $pgfw_lead_set['require_name'] ? ' <span aria-hidden="true">*</span>' : ''; ?></label>
		<input type="text" id="pgfw-lead-name" name="name" autocomplete="name" value="<?php echo esc_attr( $pgfw_lead_posted['name'] ); ?>" <?php echo $pgfw_lead_set['require_name'] ? 'required' : ''; ?>>
	</p>
<?php endif; ?>
<p class="pgfw-lead-field">
	<label for="pgfw-lead-email"><?php esc_html_e( 'Email address', 'pdf-generator-for-wp' ); ?> <span aria-hidden="true">*</span></label>
	<input type="email" id="pgfw-lead-email" name="email" autocomplete="email" required value="<?php echo esc_attr( $pgfw_lead_posted['email'] ); ?>">
</p>
<p class="pgfw-lead-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
<?php if ( $pgfw_lead_set['consent_required'] ) : ?>
	<p class="pgfw-lead-consent">
		<label><input type="checkbox" name="consent" value="1" required> <?php echo wp_kses_post( PGFW_Lead_Settings::consent_html( $pgfw_lead_set ) ); ?></label>
	</p>
<?php endif; ?>
<?php wp_nonce_field( PGFW_Lead_Gate::ACTION, 'pgfw_lead_nonce', false ); ?>
<p><button type="submit" class="pgfw-lead-submit"><?php echo esc_html( $pgfw_lead_set['button'] ); ?></button></p>
