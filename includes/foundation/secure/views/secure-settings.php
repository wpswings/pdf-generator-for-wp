<?php
/**
 * Secure PDF tab view.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/secure/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_sec      = PGFW_Secure_Settings::get();
$pgfw_sec_name = 'pgfw_secure';
$pgfw_sec_link = null;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
if ( isset( $_GET['link'] ) ) {
	$pgfw_sec_link = get_transient( 'pgfw_secure_link_' . get_current_user_id() );
	delete_transient( 'pgfw_secure_link_' . get_current_user_id() );
}
$pgfw_sec_check = function ( $key, $label ) use ( $pgfw_sec, $pgfw_sec_name ) {
	printf(
		'<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s> %4$s</label>',
		esc_attr( $pgfw_sec_name ),
		esc_attr( $key ),
		checked( $pgfw_sec[ $key ], true, false ),
		esc_html( $label )
	);
};
?>
<div class="pgfw-secure-settings wps-pgfw-secure">
	<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Secure PDF settings saved.', 'pdf-generator-for-wp' ); ?></p></div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Secure PDF', 'pdf-generator-for-wp' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Share PDFs through signed links that expire, show them in a secure viewer without download or print buttons, and stamp each copy with the reader\'s email, IP address and the date.', 'pdf-generator-for-wp' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_Secure_Admin::ACTION ); ?>">
		<?php wp_nonce_field( PGFW_Secure_Admin::ACTION ); ?>

		<h3><?php esc_html_e( 'Signed links', 'pdf-generator-for-wp' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="pgfw-sec-ttl"><?php esc_html_e( 'Links expire after', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="1" max="43200" id="pgfw-sec-ttl" name="<?php echo esc_attr( $pgfw_sec_name ); ?>[link_ttl]" value="<?php echo esc_attr( $pgfw_sec['link_ttl'] ); ?>" class="small-text"> <?php esc_html_e( 'minutes', 'pdf-generator-for-wp' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Restrict links', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<?php $pgfw_sec_check( 'bind_user', __( 'Only the logged-in user a link was created for can open it', 'pdf-generator-for-wp' ) ); ?><br>
					<?php $pgfw_sec_check( 'bind_ip', __( 'Only from the IP address the link was created from', 'pdf-generator-for-wp' ) ); ?>
				</td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'Secure viewer', 'pdf-generator-for-wp' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Viewer restrictions', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<?php $pgfw_sec_check( 'viewer_no_download', __( 'Disable download (no Download button, Ctrl+S and right-click blocked)', 'pdf-generator-for-wp' ) ); ?><br>
					<?php $pgfw_sec_check( 'viewer_no_print', __( 'Disable printing', 'pdf-generator-for-wp' ) ); ?>
					<p class="description">
						<?php
						/* translators: %s: shortcode */
						echo wp_kses( sprintf( __( 'Embed with %s (add post="ID" or file="ID"; mode="download" shows a signed download link instead).', 'pdf-generator-for-wp' ), '<code>[pgfw_secure_pdf]</code>' ), array( 'code' => array() ) );
						?>
					</p>
				</td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'Dynamic watermark', 'pdf-generator-for-wp' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Watermark', 'pdf-generator-for-wp' ); ?></th>
				<td><?php $pgfw_sec_check( 'watermark_enabled', __( 'Stamp every page with the reader\'s details', 'pdf-generator-for-wp' ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-sec-wm-text"><?php esc_html_e( 'Text', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="pgfw-sec-wm-text" name="<?php echo esc_attr( $pgfw_sec_name ); ?>[watermark_text]" value="<?php echo esc_attr( $pgfw_sec['watermark_text'] ); ?>">
					<p class="description"><?php esc_html_e( 'Placeholders: {user_email} {user_name} {user_login} {user_id} {ip} {date} {time} {site}', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Style', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label><?php esc_html_e( 'Size', 'pdf-generator-for-wp' ); ?> <input type="number" min="6" max="96" class="small-text" name="<?php echo esc_attr( $pgfw_sec_name ); ?>[watermark_size]" value="<?php echo esc_attr( $pgfw_sec['watermark_size'] ); ?>">px</label>
					&nbsp; <label><?php esc_html_e( 'Color', 'pdf-generator-for-wp' ); ?> <input type="color" name="<?php echo esc_attr( $pgfw_sec_name ); ?>[watermark_color]" value="<?php echo esc_attr( $pgfw_sec['watermark_color'] ); ?>"></label>
					&nbsp; <label><?php esc_html_e( 'Opacity', 'pdf-generator-for-wp' ); ?> <input type="number" min="0.03" max="1" step="0.01" class="small-text" name="<?php echo esc_attr( $pgfw_sec_name ); ?>[watermark_opacity]" value="<?php echo esc_attr( $pgfw_sec['watermark_opacity'] ); ?>"></label>
					&nbsp; <label><?php esc_html_e( 'Angle', 'pdf-generator-for-wp' ); ?> <input type="number" min="-90" max="90" class="small-text" name="<?php echo esc_attr( $pgfw_sec_name ); ?>[watermark_angle]" value="<?php echo esc_attr( $pgfw_sec['watermark_angle'] ); ?>">&deg;</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Apply to', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<?php $pgfw_sec_check( 'watermark_download_button', __( 'PDFs from the "Download PDF" button on posts and pages', 'pdf-generator-for-wp' ) ); ?><br>
					<?php $pgfw_sec_check( 'watermark_secure', __( 'PDFs opened through signed links and the secure viewer', 'pdf-generator-for-wp' ) ); ?>
					<p class="description"><?php esc_html_e( 'Stored files (invoices, catalogs, form PDFs) are shared, so the viewer draws the watermark over them instead of changing the file.', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save settings', 'pdf-generator-for-wp' ) ); ?>
	</form>

	<h3><?php esc_html_e( 'Create a signed link', 'pdf-generator-for-wp' ); ?></h3>
	<?php if ( is_array( $pgfw_sec_link ) ) : ?>
		<?php if ( isset( $pgfw_sec_link['error'] ) ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $pgfw_sec_link['error'] ); ?></p></div>
		<?php else : ?>
			<div class="notice notice-success inline pgfw-secure-link-result"><p>
				<input type="text" class="large-text code" readonly onfocus="this.select()" value="<?php echo esc_attr( $pgfw_sec_link['url'] ); ?>">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: date and time */
						__( 'Valid until %s.', 'pdf-generator-for-wp' ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $pgfw_sec_link['expires'] )
					)
				);
				echo ' ';
				echo $pgfw_sec_link['anyone'] ? esc_html__( 'Anyone with the link can open it.', 'pdf-generator-for-wp' ) : esc_html__( 'Only your account can open it.', 'pdf-generator-for-wp' );
				?>
			</p></div>
		<?php endif; ?>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_Secure_Admin::LINK ); ?>">
		<?php wp_nonce_field( PGFW_Secure_Admin::LINK ); ?>
		<p>
			<select name="pgfw_link_type" aria-label="<?php esc_attr_e( 'Link to', 'pdf-generator-for-wp' ); ?>">
				<option value="post"><?php esc_html_e( 'Post / page ID', 'pdf-generator-for-wp' ); ?></option>
				<option value="file"><?php esc_html_e( 'Generated file ID', 'pdf-generator-for-wp' ); ?></option>
			</select>
			<input type="number" min="1" name="pgfw_link_id" class="small-text" required aria-label="<?php esc_attr_e( 'ID', 'pdf-generator-for-wp' ); ?>">
			<select name="pgfw_link_mode" aria-label="<?php esc_attr_e( 'Open as', 'pdf-generator-for-wp' ); ?>">
				<option value="viewer"><?php esc_html_e( 'Secure viewer', 'pdf-generator-for-wp' ); ?></option>
				<option value="download"><?php esc_html_e( 'Download', 'pdf-generator-for-wp' ); ?></option>
				<option value="inline"><?php esc_html_e( 'Open in browser', 'pdf-generator-for-wp' ); ?></option>
			</select>
			<label><?php esc_html_e( 'Expires after', 'pdf-generator-for-wp' ); ?> <input type="number" min="1" max="43200" name="pgfw_link_minutes" class="small-text" value="<?php echo esc_attr( $pgfw_sec['link_ttl'] ); ?>"> <?php esc_html_e( 'minutes', 'pdf-generator-for-wp' ); ?></label>
			<label><input type="checkbox" name="pgfw_link_anyone" value="1" checked> <?php esc_html_e( 'Anyone with the link', 'pdf-generator-for-wp' ); ?></label>
			<?php submit_button( __( 'Create link', 'pdf-generator-for-wp' ), 'secondary', 'pgfw_link_submit', false ); ?>
		</p>
	</form>
</div>
