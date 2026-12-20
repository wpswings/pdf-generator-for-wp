<?php
/**
 * Webhooks tab view.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/events/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_wh_all    = PGFW_Webhooks::all();
$pgfw_wh_edit   = isset( $_GET['edit'] ) ? PGFW_Webhooks::get( sanitize_key( wp_unslash( $_GET['edit'] ) ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$pgfw_wh_form   = $pgfw_wh_edit ? $pgfw_wh_edit : PGFW_Webhooks::sanitize(
	array(
		'events'   => array( 'document.generated' ),
		'link_ttl' => 1440,
	)
);
$pgfw_wh_notice = get_transient( 'pgfw_webhook_notice_' . get_current_user_id() );
delete_transient( 'pgfw_webhook_notice_' . get_current_user_id() );
$pgfw_wh_events  = PGFW_Webhooks::event_labels();
$pgfw_wh_sources = PGFW_Webhooks::source_labels();
$pgfw_wh_action  = function ( $do, $id, $label, $class = 'button-link' ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_Webhooks_Admin::ACTION ); ?>">
		<input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
		<input type="hidden" name="webhook_id" value="<?php echo esc_attr( $id ); ?>">
		<?php wp_nonce_field( PGFW_Webhooks_Admin::ACTION ); ?>
		<button type="submit" class="<?php echo esc_attr( $class ); ?>" <?php echo 'delete' === $do ? 'onclick="return confirm(\'' . esc_js( __( 'Delete this webhook?', 'pdf-generator-for-wp' ) ) . '\');"' : ''; ?>><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
};
?>
<div class="pgfw-webhooks">
	<?php if ( is_array( $pgfw_wh_notice ) ) : ?>
		<div class="notice <?php echo $pgfw_wh_notice[0] ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html( $pgfw_wh_notice[1] ); ?></p></div>
	<?php endif; ?>
	<h2><?php esc_html_e( 'Webhooks', 'pdf-generator-for-wp' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Send a JSON message to Zapier, Make, n8n or your own app whenever a PDF is generated, downloaded or emailed. Each request carries X-PGFW-Event and, with a secret, an X-PGFW-Signature: sha256=HMAC header. Failed deliveries are retried up to 3 times.', 'pdf-generator-for-wp' ); ?></p>

	<table class="widefat striped pgfw-webhooks-table" style="margin:12px 0 20px;">
		<thead><tr>
			<th><?php esc_html_e( 'Name / URL', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Events', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Sources', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Status', 'pdf-generator-for-wp' ); ?></th>
			<th></th>
		</tr></thead>
		<tbody>
			<?php if ( ! $pgfw_wh_all ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No webhooks yet. Add one below.', 'pdf-generator-for-wp' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $pgfw_wh_all as $pgfw_wh ) : ?>
				<tr>
					<td><strong><?php echo esc_html( '' !== $pgfw_wh['name'] ? $pgfw_wh['name'] : __( '(no name)', 'pdf-generator-for-wp' ) ); ?></strong><br><code><?php echo esc_html( $pgfw_wh['url'] ); ?></code></td>
					<td><?php echo esc_html( implode( ', ', array_intersect_key( $pgfw_wh_events, array_flip( $pgfw_wh['events'] ) ) ) ); ?></td>
					<td><?php echo $pgfw_wh['sources'] ? esc_html( implode( ', ', $pgfw_wh['sources'] ) ) : esc_html__( 'All', 'pdf-generator-for-wp' ); ?></td>
					<td><?php echo $pgfw_wh['active'] ? '<span style="color:#008a20;">' . esc_html__( 'Active', 'pdf-generator-for-wp' ) . '</span>' : esc_html__( 'Paused', 'pdf-generator-for-wp' ); ?></td>
					<td style="white-space:nowrap;">
						<a href="<?php echo esc_url( PGFW_Webhooks_Admin::url( array( 'edit' => $pgfw_wh['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'pdf-generator-for-wp' ); ?></a> |
						<?php $pgfw_wh_action( 'test', $pgfw_wh['id'], __( 'Send test', 'pdf-generator-for-wp' ) ); ?> |
						<?php $pgfw_wh_action( 'delete', $pgfw_wh['id'], __( 'Delete', 'pdf-generator-for-wp' ), 'button-link button-link-delete' ); ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<h3 id="pgfw-webhook-form"><?php echo $pgfw_wh_edit ? esc_html__( 'Edit webhook', 'pdf-generator-for-wp' ) : esc_html__( 'Add webhook', 'pdf-generator-for-wp' ); ?></h3>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_Webhooks_Admin::ACTION ); ?>">
		<input type="hidden" name="do" value="save">
		<input type="hidden" name="webhook_id" value="<?php echo esc_attr( $pgfw_wh_edit ? $pgfw_wh_edit['id'] : '' ); ?>">
		<?php wp_nonce_field( PGFW_Webhooks_Admin::ACTION ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="pgfw-wh-name"><?php esc_html_e( 'Name', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="regular-text" id="pgfw-wh-name" name="webhook[name]" value="<?php echo esc_attr( $pgfw_wh_form['name'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Zapier – new invoices', 'pdf-generator-for-wp' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-wh-url"><?php esc_html_e( 'URL', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="url" class="large-text" id="pgfw-wh-url" name="webhook[url]" required value="<?php echo esc_attr( $pgfw_wh_form['url'] ); ?>" placeholder="https://hooks.zapier.com/hooks/catch/…"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Events', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<?php foreach ( $pgfw_wh_events as $pgfw_wh_key => $pgfw_wh_label ) : ?>
						<label style="display:block;"><input type="checkbox" name="webhook[events][]" value="<?php echo esc_attr( $pgfw_wh_key ); ?>" <?php checked( in_array( $pgfw_wh_key, $pgfw_wh_form['events'], true ) ); ?>> <?php echo esc_html( $pgfw_wh_label ); ?> <code><?php echo esc_html( $pgfw_wh_key ); ?></code></label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Only from', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<?php foreach ( $pgfw_wh_sources as $pgfw_wh_key => $pgfw_wh_label ) : ?>
						<label style="display:block;"><input type="checkbox" name="webhook[sources][]" value="<?php echo esc_attr( $pgfw_wh_key ); ?>" <?php checked( in_array( $pgfw_wh_key, $pgfw_wh_form['sources'], true ) ); ?>> <?php echo esc_html( $pgfw_wh_label ); ?></label>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Leave all unticked for every source.', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-wh-secret"><?php esc_html_e( 'Signing secret', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<input type="password" class="regular-text" id="pgfw-wh-secret" name="webhook[secret]" autocomplete="off" placeholder="<?php echo $pgfw_wh_edit && '' !== $pgfw_wh_edit['secret'] ? esc_attr__( 'Saved — enter a new value to replace', 'pdf-generator-for-wp' ) : ''; ?>">
					<?php if ( $pgfw_wh_edit && '' !== $pgfw_wh_edit['secret'] ) : ?>
						<label><input type="checkbox" name="webhook[clear_secret]" value="1"> <?php esc_html_e( 'Remove', 'pdf-generator-for-wp' ); ?></label>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'Optional. Your endpoint can check X-PGFW-Signature = "sha256=" + HMAC-SHA256(raw body, secret).', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Download link', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label><input type="checkbox" name="webhook[include_link]" value="1" <?php checked( $pgfw_wh_form['include_link'] ); ?>> <?php esc_html_e( 'Include a signed download link (works without login)', 'pdf-generator-for-wp' ); ?></label>,
					<?php esc_html_e( 'valid for', 'pdf-generator-for-wp' ); ?> <input type="number" min="1" max="10080" class="small-text" name="webhook[link_ttl]" value="<?php echo esc_attr( $pgfw_wh_form['link_ttl'] ); ?>"> <?php esc_html_e( 'minutes', 'pdf-generator-for-wp' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Status', 'pdf-generator-for-wp' ); ?></th>
				<td><input type="hidden" name="webhook[active]" value="0"><label><input type="checkbox" name="webhook[active]" value="1" <?php checked( $pgfw_wh_form['active'] ); ?>> <?php esc_html_e( 'Active', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
		</table>
		<?php submit_button( $pgfw_wh_edit ? __( 'Update webhook', 'pdf-generator-for-wp' ) : __( 'Add webhook', 'pdf-generator-for-wp' ), 'primary', 'submit', false ); ?>
		<?php if ( $pgfw_wh_edit ) : ?>
			<a class="button" href="<?php echo esc_url( PGFW_Webhooks_Admin::url() ); ?>"><?php esc_html_e( 'Cancel', 'pdf-generator-for-wp' ); ?></a>
		<?php endif; ?>
	</form>

	<h3 style="margin-top:28px;"><?php esc_html_e( 'Recent deliveries', 'pdf-generator-for-wp' ); ?></h3>
	<table class="widefat striped pgfw-webhook-log">
		<thead><tr>
			<th><?php esc_html_e( 'Time', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Webhook', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Event', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Result', 'pdf-generator-for-wp' ); ?></th>
		</tr></thead>
		<tbody>
			<?php $pgfw_wh_log = PGFW_Webhooks::get_log(); ?>
			<?php if ( ! $pgfw_wh_log ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'Nothing sent yet.', 'pdf-generator-for-wp' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( array_slice( $pgfw_wh_log, 0, 20 ) as $pgfw_wh_entry ) : ?>
				<tr>
					<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $pgfw_wh_entry['time'] ) ); ?></td>
					<td><?php echo esc_html( $pgfw_wh_entry['name'] ); ?></td>
					<td><code><?php echo esc_html( $pgfw_wh_entry['event'] ); ?></code></td>
					<td>
						<span style="color:<?php echo $pgfw_wh_entry['ok'] ? '#008a20' : '#d63638'; ?>;"><?php echo $pgfw_wh_entry['ok'] ? '&#10003;' : '&#10007;'; ?> <?php echo esc_html( $pgfw_wh_entry['code'] ? 'HTTP ' . $pgfw_wh_entry['code'] : $pgfw_wh_entry['message'] ); ?></span>
						<?php if ( $pgfw_wh_entry['attempt'] > 1 ) : ?>
							<?php /* translators: %d: attempt */ ?>
							<span class="description"><?php echo esc_html( sprintf( __( '(attempt %d)', 'pdf-generator-for-wp' ), $pgfw_wh_entry['attempt'] ) ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description" style="margin-top:12px;">
		<?php esc_html_e( 'Developers: the hooks, REST API and WP-CLI commands are described in', 'pdf-generator-for-wp' ); ?>
		<a href="<?php echo esc_url( PDF_GENERATOR_FOR_WP_DIR_URL . 'docs/developer-hooks.md' ); ?>" target="_blank" rel="noopener">docs/developer-hooks.md</a>.
	</p>
</div>
