<?php
/**
 * Access by plan tab view.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/access/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_as = PGFW_Access::settings();
?>
<div class="pgfw-access-settings">
	<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Access settings saved.', 'pdf-generator-for-wp' ); ?></p></div>
	<?php endif; ?>
	<h2><?php esc_html_e( 'Access by plan', 'pdf-generator-for-wp' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Decide who can download PDFs of your posts and pages: everyone, logged-in users, or only certain roles, membership plans or subscribers. Set a default here and override it on any post in its "PDF access" box.', 'pdf-generator-for-wp' ); ?></p>

	<table class="widefat" style="max-width:640px;margin:12px 0;">
		<tbody>
			<tr>
				<td><strong>Membership For WooCommerce</strong></td>
				<td><?php echo PGFW_Access_Providers::has_membership() ? '<span style="color:#008a20;">&#10003; ' . esc_html__( 'Active', 'pdf-generator-for-wp' ) . '</span> — ' . esc_html( sprintf( /* translators: %d: count */ _n( '%d plan', '%d plans', count( PGFW_Access_Providers::membership_plans() ), 'pdf-generator-for-wp' ), count( PGFW_Access_Providers::membership_plans() ) ) ) : esc_html__( 'Not active', 'pdf-generator-for-wp' ); ?></td>
			</tr>
			<tr>
				<td><strong>Subscriptions For WooCommerce</strong></td>
				<td><?php echo PGFW_Access_Providers::has_subscriptions() ? '<span style="color:#008a20;">&#10003; ' . esc_html__( 'Active', 'pdf-generator-for-wp' ) . '</span> — ' . esc_html( sprintf( /* translators: %d: count */ _n( '%d subscription product', '%d subscription products', count( PGFW_Access_Providers::subscription_products() ), 'pdf-generator-for-wp' ), count( PGFW_Access_Providers::subscription_products() ) ) ) : esc_html__( 'Not active', 'pdf-generator-for-wp' ); ?></td>
			</tr>
		</tbody>
	</table>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_Access_Admin::ACTION ); ?>">
		<?php wp_nonce_field( PGFW_Access_Admin::ACTION ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Restrict PDF access', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="pgfw_access[enabled]" value="1" <?php checked( $pgfw_as['enabled'] ); ?>> <?php esc_html_e( 'Check who may download post PDFs', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Default: who can download', 'pdf-generator-for-wp' ); ?></th>
				<td><?php PGFW_Access_Admin::rule_fields( 'pgfw_access[default]', $pgfw_as['default'], false ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Visitors without access', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="pgfw_access[hide_button]" value="1" <?php checked( $pgfw_as['hide_button'] ); ?>> <?php esc_html_e( 'Hide the Download PDF button (otherwise the message below replaces it)', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-as-message"><?php esc_html_e( 'Message', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<input type="text" class="large-text" id="pgfw-as-message" name="pgfw_access[message]" value="<?php echo esc_attr( $pgfw_as['message'] ); ?>">
					<p class="description"><?php esc_html_e( '{login} becomes a login link, {plans} a link to the page below. The accepted roles, plans and subscriptions are listed under it.', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-as-plans"><?php esc_html_e( 'Plans page URL', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="url" class="regular-text" id="pgfw-as-plans" name="pgfw_access[plans_url]" value="<?php echo esc_attr( $pgfw_as['plans_url'] ); ?>" placeholder="https://"></td>
			</tr>
		</table>
		<?php submit_button( __( 'Save settings', 'pdf-generator-for-wp' ) ); ?>
	</form>
</div>
