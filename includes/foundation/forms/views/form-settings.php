<?php
/**
 * Forms tab view.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_form_groups    = PGFW_Form_Admin::get_view_data();
$pgfw_form_templates = PGFW_Form_Admin::get_template_choices();
?>
<div class="pgfw-forms-settings wps-pgfw-forms">
	<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Form PDF settings saved.', 'pdf-generator-for-wp' ); ?></p></div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Form PDFs', 'pdf-generator-for-wp' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Create a PDF of every submission and attach it to the form\'s notification emails. Supported: Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Forminator and Elementor Pro Forms.', 'pdf-generator-for-wp' ); ?>
	</p>

	<?php if ( empty( $pgfw_form_groups ) ) : ?>
		<p><strong><?php esc_html_e( 'No supported form plugin is active.', 'pdf-generator-for-wp' ); ?></strong></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_Form_Admin::ACTION ); ?>">
			<?php wp_nonce_field( PGFW_Form_Admin::ACTION ); ?>

			<?php foreach ( $pgfw_form_groups as $pgfw_source => $pgfw_group ) : ?>
				<h3><?php echo esc_html( $pgfw_group['label'] ); ?></h3>
				<?php if ( empty( $pgfw_group['forms'] ) ) : ?>
					<p><?php esc_html_e( 'No forms found.', 'pdf-generator-for-wp' ); ?></p>
				<?php endif; ?>

				<?php foreach ( $pgfw_group['forms'] as $pgfw_form ) : ?>
					<?php
					$pgfw_name = 'pgfw_forms[' . $pgfw_source . '][' . $pgfw_form['id'] . ']';
					$pgfw_set  = $pgfw_form['settings'];
					$pgfw_uid  = 'pgfw-form-' . sanitize_html_class( $pgfw_source . '-' . $pgfw_form['id'] );
					?>
					<details class="pgfw-form-row" id="<?php echo esc_attr( $pgfw_uid ); ?>" style="background:#fff;border:1px solid #dcdcde;margin:0 0 8px;padding:8px 12px;" <?php echo $pgfw_set['enabled'] ? 'open' : ''; ?>>
						<summary style="cursor:pointer;">
							<strong><?php echo esc_html( $pgfw_form['title'] ); ?></strong>
							<code>#<?php echo esc_html( $pgfw_form['id'] ); ?></code>
							<?php if ( $pgfw_set['enabled'] ) : ?>
								<span class="pgfw-form-on" style="color:#008a20;">&#9679; <?php esc_html_e( 'PDF on', 'pdf-generator-for-wp' ); ?></span>
							<?php endif; ?>
						</summary>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Generate PDF', 'pdf-generator-for-wp' ); ?></th>
								<td><label><input type="checkbox" name="<?php echo esc_attr( $pgfw_name ); ?>[enabled]" value="1" <?php checked( $pgfw_set['enabled'] ); ?>> <?php esc_html_e( 'Create a PDF for each submission', 'pdf-generator-for-wp' ); ?></label></td>
							</tr>
							<tr>
								<th scope="row"><label for="<?php echo esc_attr( $pgfw_uid ); ?>-template"><?php esc_html_e( 'Template', 'pdf-generator-for-wp' ); ?></label></th>
								<td>
									<select id="<?php echo esc_attr( $pgfw_uid ); ?>-template" name="<?php echo esc_attr( $pgfw_name ); ?>[template]">
										<?php foreach ( $pgfw_form_templates as $pgfw_value => $pgfw_label ) : ?>
											<option value="<?php echo esc_attr( $pgfw_value ); ?>" <?php selected( (string) $pgfw_set['template'], (string) $pgfw_value ); ?>><?php echo esc_html( $pgfw_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<p><textarea name="<?php echo esc_attr( $pgfw_name ); ?>[custom_html]" rows="5" class="large-text code" placeholder="<h1>{{form.title}}</h1>{{form.all_fields}}"><?php echo esc_textarea( $pgfw_set['custom_html'] ); ?></textarea></p>
									<p class="description"><?php esc_html_e( 'Custom HTML is used when "Custom HTML" is selected. Smart tags are allowed.', 'pdf-generator-for-wp' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="<?php echo esc_attr( $pgfw_uid ); ?>-filename"><?php esc_html_e( 'File name', 'pdf-generator-for-wp' ); ?></label></th>
								<td>
									<input type="text" id="<?php echo esc_attr( $pgfw_uid ); ?>-filename" class="regular-text" name="<?php echo esc_attr( $pgfw_name ); ?>[filename]" value="<?php echo esc_attr( $pgfw_set['filename'] ); ?>">
									<p class="description"><?php esc_html_e( 'Smart tags allowed, e.g. {{form.title}}-{{form.field.your-name}}-{{date.today}}. ".pdf" is added.', 'pdf-generator-for-wp' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Notification email', 'pdf-generator-for-wp' ); ?></th>
								<td><label><input type="checkbox" name="<?php echo esc_attr( $pgfw_name ); ?>[attach]" value="1" <?php checked( $pgfw_set['attach'] ); ?>> <?php esc_html_e( 'Attach the PDF to the form\'s notification emails', 'pdf-generator-for-wp' ); ?></label></td>
							</tr>
							<tr>
								<th scope="row"><label for="<?php echo esc_attr( $pgfw_uid ); ?>-retention"><?php esc_html_e( 'Keep PDF files for', 'pdf-generator-for-wp' ); ?></label></th>
								<td>
									<input type="number" min="0" max="3650" id="<?php echo esc_attr( $pgfw_uid ); ?>-retention" class="small-text" name="<?php echo esc_attr( $pgfw_name ); ?>[retention_days]" value="<?php echo esc_attr( $pgfw_set['retention_days'] ); ?>"> <?php esc_html_e( 'days', 'pdf-generator-for-wp' ); ?>
									<p class="description"><?php esc_html_e( 'Files are deleted automatically after this many days. 0 = keep forever.', 'pdf-generator-for-wp' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Field mapping', 'pdf-generator-for-wp' ); ?></th>
								<td>
									<p class="description" style="margin-bottom:6px;"><?php esc_html_e( 'Connect the template\'s field placeholders to this form\'s fields, so one template works with any form.', 'pdf-generator-for-wp' ); ?></p>
									<?php
									if ( class_exists( 'PGFW_AI_Form_Mapper' ) ) {
										PGFW_AI_Form_Mapper::box( $pgfw_source, $pgfw_form, $pgfw_name );
									}
									?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Smart tags', 'pdf-generator-for-wp' ); ?></th>
								<td>
									<code>{{form.title}}</code> <code>{{form.date}}</code> <code>{{form.entry_id}}</code> <code>{{form.all_fields}}</code>
									<?php foreach ( $pgfw_form['fields'] as $pgfw_field_key => $pgfw_field ) : ?>
										<code title="<?php echo esc_attr( $pgfw_field['label'] ); ?>">{{form.field.<?php echo esc_html( $pgfw_field_key ); ?>}}</code>
									<?php endforeach; ?>
								</td>
							</tr>
						</table>
					</details>
				<?php endforeach; ?>
			<?php endforeach; ?>

			<?php submit_button( __( 'Save form settings', 'pdf-generator-for-wp' ) ); ?>
		</form>
	<?php endif; ?>
</div>
