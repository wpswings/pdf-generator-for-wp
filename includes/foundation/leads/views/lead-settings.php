<?php
/**
 * Lead gate tab view.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_ls      = PGFW_Lead_Settings::get();
$pgfw_ls_name = 'pgfw_leads';
$pgfw_ls_test = null;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
if ( isset( $_GET['tested'] ) ) {
	$pgfw_ls_test = get_transient( 'pgfw_lead_test_' . get_current_user_id() );
	delete_transient( 'pgfw_lead_test_' . get_current_user_id() );
}
$pgfw_ls_check  = function ( $name, $checked, $label ) {
	printf( '<label><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>', esc_attr( $name ), checked( $checked, true, false ), esc_html( $label ) );
};
$pgfw_ls_labels = PGFW_Lead_CRM::labels();
$pgfw_ls_leads  = PGFW_Leads::latest( 50 );
$pgfw_ls_total  = PGFW_Leads::count();
$pgfw_ls_fields = array(
	'hubspot'   => array(
		'token' => array( __( 'Private app access token', 'pdf-generator-for-wp' ), __( 'HubSpot → Settings → Integrations → Private apps; scope crm.objects.contacts.write.', 'pdf-generator-for-wp' ) ),
	),
	'mailchimp' => array(
		'api_key' => array( __( 'API key', 'pdf-generator-for-wp' ), __( 'Account → Extras → API keys (ends with your data center, e.g. -us21).', 'pdf-generator-for-wp' ) ),
		'list_id' => array( __( 'Audience ID', 'pdf-generator-for-wp' ), __( 'Audience → Settings → Audience name and defaults.', 'pdf-generator-for-wp' ) ),
		'tags'    => array( __( 'Tags', 'pdf-generator-for-wp' ), __( 'Optional, comma separated.', 'pdf-generator-for-wp' ) ),
	),
	'brevo'     => array(
		'api_key' => array( __( 'API key', 'pdf-generator-for-wp' ), __( 'SMTP & API → API keys.', 'pdf-generator-for-wp' ) ),
		'list_id' => array( __( 'List ID', 'pdf-generator-for-wp' ), __( 'Optional: number of the contact list.', 'pdf-generator-for-wp' ) ),
	),
	'webhook'   => array(
		'url'    => array( __( 'URL', 'pdf-generator-for-wp' ), __( 'Receives a JSON POST for every lead (Zapier, Make, n8n, your CRM).', 'pdf-generator-for-wp' ) ),
		'secret' => array( __( 'Signing secret', 'pdf-generator-for-wp' ), __( 'Optional: adds an X-PGFW-Signature: sha256=HMAC header.', 'pdf-generator-for-wp' ) ),
	),
);
?>
<div class="pgfw-lead-settings wps-pgfw-leads">
	<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Lead gate settings saved.', 'pdf-generator-for-wp' ); ?></p></div>
	<?php endif; ?>
	<?php if ( is_array( $pgfw_ls_test ) ) : ?>
		<div class="notice <?php echo $pgfw_ls_test['ok'] ? 'notice-success' : 'notice-error'; ?> is-dismissible pgfw-lead-test-result"><p>
			<?php
			$pgfw_ls_label = isset( $pgfw_ls_labels[ $pgfw_ls_test['provider'] ] ) ? $pgfw_ls_labels[ $pgfw_ls_test['provider'] ] : $pgfw_ls_test['provider'];
			/* translators: %s: provider */
			echo esc_html( $pgfw_ls_test['ok'] ? sprintf( __( '%s: test contact sent.', 'pdf-generator-for-wp' ), $pgfw_ls_label ) : $pgfw_ls_label . ': ' . $pgfw_ls_test['message'] );
			?>
		</p></div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Lead gate', 'pdf-generator-for-wp' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Ask visitors for their email address (with GDPR consent) before they download a PDF, and send the leads to your CRM or mailing list.', 'pdf-generator-for-wp' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_Lead_Admin::ACTION ); ?>">
		<?php wp_nonce_field( PGFW_Lead_Admin::ACTION ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Lead gate', 'pdf-generator-for-wp' ); ?></th>
				<td><?php $pgfw_ls_check( $pgfw_ls_name . '[enabled]', $pgfw_ls['enabled'], __( 'Ask for an email address before gated downloads', 'pdf-generator-for-wp' ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Gate these downloads', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<?php $pgfw_ls_check( $pgfw_ls_name . '[gate_download_button]', $pgfw_ls['gate_download_button'], __( '"Download PDF" button on posts and pages', 'pdf-generator-for-wp' ) ); ?><br>
					<?php $pgfw_ls_check( $pgfw_ls_name . '[gate_catalog]', $pgfw_ls['gate_catalog'], __( 'Public product catalog link', 'pdf-generator-for-wp' ) ); ?><br>
					<?php $pgfw_ls_check( $pgfw_ls_name . '[gate_flipbook]', $pgfw_ls['gate_flipbook'], __( 'Flipbooks (ask before the flipbook is shown)', 'pdf-generator-for-wp' ) ); ?><br>
					<?php $pgfw_ls_check( $pgfw_ls_name . '[skip_logged_in]', $pgfw_ls['skip_logged_in'], __( 'Do not ask logged-in users', 'pdf-generator-for-wp' ) ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Form', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<?php $pgfw_ls_check( $pgfw_ls_name . '[ask_name]', $pgfw_ls['ask_name'], __( 'Ask for the name', 'pdf-generator-for-wp' ) ); ?>
					&nbsp; <?php $pgfw_ls_check( $pgfw_ls_name . '[require_name]', $pgfw_ls['require_name'], __( 'Name is required', 'pdf-generator-for-wp' ) ); ?><br>
					<?php $pgfw_ls_check( $pgfw_ls_name . '[consent_required]', $pgfw_ls['consent_required'], __( 'Require GDPR consent (checkbox)', 'pdf-generator-for-wp' ) ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ls-consent"><?php esc_html_e( 'Consent text', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<input type="text" class="large-text" id="pgfw-ls-consent" name="<?php echo esc_attr( $pgfw_ls_name ); ?>[consent_text]" value="<?php echo esc_attr( $pgfw_ls['consent_text'] ); ?>">
					<p class="description"><?php esc_html_e( '{privacy_policy} becomes a link to your privacy policy page (Settings → Privacy). The text is saved with every lead as proof of consent.', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ls-title"><?php esc_html_e( 'Popup texts', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="pgfw-ls-title" name="<?php echo esc_attr( $pgfw_ls_name ); ?>[title]" value="<?php echo esc_attr( $pgfw_ls['title'] ); ?>" aria-label="<?php esc_attr_e( 'Title', 'pdf-generator-for-wp' ); ?>"><br>
					<input type="text" class="large-text" name="<?php echo esc_attr( $pgfw_ls_name ); ?>[description]" value="<?php echo esc_attr( $pgfw_ls['description'] ); ?>" aria-label="<?php esc_attr_e( 'Description', 'pdf-generator-for-wp' ); ?>" style="margin-top:4px;"><br>
					<input type="text" class="regular-text" name="<?php echo esc_attr( $pgfw_ls_name ); ?>[button]" value="<?php echo esc_attr( $pgfw_ls['button'] ); ?>" aria-label="<?php esc_attr_e( 'Button', 'pdf-generator-for-wp' ); ?>" style="margin-top:4px;">
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ls-days"><?php esc_html_e( 'Remember visitors for', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="0" max="365" class="small-text" id="pgfw-ls-days" name="<?php echo esc_attr( $pgfw_ls_name ); ?>[remember_days]" value="<?php echo esc_attr( $pgfw_ls['remember_days'] ); ?>"> <?php esc_html_e( 'days (0 = until the browser is closed)', 'pdf-generator-for-wp' ); ?></td>
			</tr>
		</table>

		<h3 id="pgfw-lead-crm"><?php esc_html_e( 'Send leads to', 'pdf-generator-for-wp' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Leads are sent in the background. HubSpot, Mailchimp and Brevo only receive leads who gave consent (or every lead when consent is not asked). Saved keys are not shown again; leave a key field empty to keep it.', 'pdf-generator-for-wp' ); ?></p>
		<?php foreach ( $pgfw_ls_fields as $pgfw_ls_provider => $pgfw_ls_inputs ) : ?>
			<?php $pgfw_ls_conf = $pgfw_ls['providers'][ $pgfw_ls_provider ]; ?>
			<details class="pgfw-lead-provider" style="background:#fff;border:1px solid #dcdcde;margin:0 0 8px;padding:8px 12px;" <?php echo $pgfw_ls_conf['enabled'] ? 'open' : ''; ?>>
				<summary style="cursor:pointer;"><strong><?php echo esc_html( $pgfw_ls_labels[ $pgfw_ls_provider ] ); ?></strong>
					<?php if ( in_array( $pgfw_ls_provider, PGFW_Lead_CRM::active_providers( $pgfw_ls ), true ) ) : ?>
						<span style="color:#008a20;">&#9679; <?php esc_html_e( 'Connected', 'pdf-generator-for-wp' ); ?></span>
					<?php endif; ?>
				</summary>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable', 'pdf-generator-for-wp' ); ?></th>
						<td>
							<?php /* translators: %s: provider */ ?>
							<?php $pgfw_ls_check( $pgfw_ls_name . '[providers][' . $pgfw_ls_provider . '][enabled]', $pgfw_ls_conf['enabled'], sprintf( __( 'Send leads to %s', 'pdf-generator-for-wp' ), $pgfw_ls_labels[ $pgfw_ls_provider ] ) ); ?>
							<?php if ( 'mailchimp' === $pgfw_ls_provider ) : ?>
								<br><?php $pgfw_ls_check( $pgfw_ls_name . '[providers][mailchimp][double_optin]', $pgfw_ls_conf['double_optin'], __( 'Double opt-in (Mailchimp sends a confirmation email)', 'pdf-generator-for-wp' ) ); ?>
							<?php endif; ?>
						</td>
					</tr>
					<?php foreach ( $pgfw_ls_inputs as $pgfw_ls_field => $pgfw_ls_meta ) : ?>
						<?php
						$pgfw_ls_type   = PGFW_Lead_Settings::PROVIDERS[ $pgfw_ls_provider ][ $pgfw_ls_field ];
						$pgfw_ls_secret = 'secret' === $pgfw_ls_type;
						$pgfw_ls_input  = $pgfw_ls_name . '[providers][' . $pgfw_ls_provider . '][' . $pgfw_ls_field . ']';
						?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( 'pgfw-ls-' . $pgfw_ls_provider . '-' . $pgfw_ls_field ); ?>"><?php echo esc_html( $pgfw_ls_meta[0] ); ?></label></th>
							<td>
								<input type="<?php echo $pgfw_ls_secret ? 'password' : ( 'url' === $pgfw_ls_type ? 'url' : 'text' ); ?>" class="regular-text" autocomplete="off" id="<?php echo esc_attr( 'pgfw-ls-' . $pgfw_ls_provider . '-' . $pgfw_ls_field ); ?>" name="<?php echo esc_attr( $pgfw_ls_input ); ?>" value="<?php echo $pgfw_ls_secret ? '' : esc_attr( $pgfw_ls_conf[ $pgfw_ls_field ] ? $pgfw_ls_conf[ $pgfw_ls_field ] : '' ); ?>" placeholder="<?php echo $pgfw_ls_secret && '' !== $pgfw_ls_conf[ $pgfw_ls_field ] ? esc_attr__( 'Saved — enter a new value to replace', 'pdf-generator-for-wp' ) : ''; ?>">
								<?php if ( $pgfw_ls_secret && '' !== $pgfw_ls_conf[ $pgfw_ls_field ] ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $pgfw_ls_name . '[providers][' . $pgfw_ls_provider . '][clear_' . $pgfw_ls_field . ']' ); ?>" value="1"> <?php esc_html_e( 'Remove', 'pdf-generator-for-wp' ); ?></label>
								<?php endif; ?>
								<p class="description"><?php echo esc_html( $pgfw_ls_meta[1] ); ?></p>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			</details>
		<?php endforeach; ?>
		<?php submit_button( __( 'Save settings', 'pdf-generator-for-wp' ) ); ?>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:-10px 0 20px;">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_Lead_Admin::TEST ); ?>">
		<?php wp_nonce_field( PGFW_Lead_Admin::TEST ); ?>
		<label for="pgfw-ls-test"><?php esc_html_e( 'Test a connection:', 'pdf-generator-for-wp' ); ?></label>
		<select id="pgfw-ls-test" name="provider">
			<?php foreach ( $pgfw_ls_labels as $pgfw_ls_key => $pgfw_ls_label ) : ?>
				<option value="<?php echo esc_attr( $pgfw_ls_key ); ?>"><?php echo esc_html( $pgfw_ls_label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Send test contact', 'pdf-generator-for-wp' ), 'secondary', 'pgfw_lead_test', false ); ?>
		<span class="description"><?php esc_html_e( '(uses your own email address)', 'pdf-generator-for-wp' ); ?></span>
	</form>

	<h3>
		<?php
		/* translators: %d: number of leads */
		echo esc_html( sprintf( __( 'Leads (%d)', 'pdf-generator-for-wp' ), $pgfw_ls_total ) );
		?>
		<?php if ( $pgfw_ls_total ) : ?>
			<a class="page-title-action pgfw-lead-export" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', PGFW_Lead_Admin::EXPORT, admin_url( 'admin-post.php' ) ), PGFW_Lead_Admin::EXPORT ) ); ?>"><?php esc_html_e( 'Export CSV', 'pdf-generator-for-wp' ); ?></a>
		<?php endif; ?>
	</h3>
	<p class="description"><?php esc_html_e( 'To export or erase one person\'s leads, use Tools → Export Personal Data / Erase Personal Data.', 'pdf-generator-for-wp' ); ?></p>
	<table class="widefat striped pgfw-leads-table">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Date', 'pdf-generator-for-wp' ); ?></th>
				<th><?php esc_html_e( 'Email', 'pdf-generator-for-wp' ); ?></th>
				<th><?php esc_html_e( 'Name', 'pdf-generator-for-wp' ); ?></th>
				<th><?php esc_html_e( 'Consent', 'pdf-generator-for-wp' ); ?></th>
				<th><?php esc_html_e( 'Download', 'pdf-generator-for-wp' ); ?></th>
				<th><?php esc_html_e( 'CRM', 'pdf-generator-for-wp' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $pgfw_ls_leads ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No leads yet.', 'pdf-generator-for-wp' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $pgfw_ls_leads as $pgfw_ls_lead ) : ?>
				<tr>
					<td><?php echo esc_html( get_date_from_gmt( $pgfw_ls_lead['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
					<td><?php echo esc_html( $pgfw_ls_lead['email'] ); ?></td>
					<td><?php echo esc_html( $pgfw_ls_lead['name'] ); ?></td>
					<td><?php echo $pgfw_ls_lead['consent'] ? '&#10003;' : '&ndash;'; ?></td>
					<td>
						<?php
						if ( 'download_button' === $pgfw_ls_lead['source'] && $pgfw_ls_lead['object_id'] ) {
							echo esc_html( get_the_title( (int) $pgfw_ls_lead['object_id'] ) );
						} elseif ( 'flipbook' === $pgfw_ls_lead['source'] && $pgfw_ls_lead['object_id'] ) {
							/* translators: %s: flipbook title */
							echo esc_html( sprintf( __( 'Flipbook: %s', 'pdf-generator-for-wp' ), get_the_title( (int) $pgfw_ls_lead['object_id'] ) ) );
						} elseif ( 'catalog' === $pgfw_ls_lead['source'] ) {
							esc_html_e( 'Product catalog', 'pdf-generator-for-wp' );
						} else {
							echo esc_html( $pgfw_ls_lead['source'] );
						}
						?>
					</td>
					<td>
						<?php foreach ( $pgfw_ls_lead['crm'] as $pgfw_ls_key => $pgfw_ls_res ) : ?>
							<?php $pgfw_ls_color = ! empty( $pgfw_ls_res['ok'] ) ? '#008a20' : ( ! empty( $pgfw_ls_res['skipped'] ) ? '#787c82' : '#d63638' ); ?>
							<span title="<?php echo esc_attr( $pgfw_ls_res['message'] ); ?>" style="color:<?php echo esc_attr( $pgfw_ls_color ); ?>;margin-right:6px;"><?php echo esc_html( isset( $pgfw_ls_labels[ $pgfw_ls_key ] ) ? $pgfw_ls_labels[ $pgfw_ls_key ] : $pgfw_ls_key ); ?> <?php echo ! empty( $pgfw_ls_res['ok'] ) ? '&#10003;' : '&#10007;'; ?></span>
						<?php endforeach; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
