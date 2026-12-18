<?php
/**
 * AI usage dashboard view.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_aiu_month   = PGFW_AI_Log::totals( gmdate( 'Y-m-01 00:00:00' ) );
$pgfw_aiu_cap     = PGFW_AI_Client::settings()['monthly_cap'];
$pgfw_aiu_counter = PGFW_AI_Client::usage();
$pgfw_aiu_left    = PGFW_AI_Client::remaining();
$pgfw_aiu_feature = PGFW_AI_Log::by_feature( gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) );
$pgfw_aiu_days    = PGFW_AI_Log::by_day( 30 );
$pgfw_aiu_max     = max( 1, max( $pgfw_aiu_days ) );
$pgfw_aiu_recent  = PGFW_AI_Log::recent( 50 );
$pgfw_aiu_notice  = get_transient( 'pgfw_ai_notice_' . get_current_user_id() );
delete_transient( 'pgfw_ai_notice_' . get_current_user_id() );
$pgfw_aiu_money   = function ( $value ) {
	return '$' . number_format_i18n( (float) $value, (float) $value < 1 && (float) $value > 0 ? 4 : 2 );
};
$pgfw_aiu_cards   = array(
	array( __( 'Requests this month', 'pdf-generator-for-wp' ), number_format_i18n( $pgfw_aiu_month['requests'] ) ),
	array( __( 'Tokens this month', 'pdf-generator-for-wp' ), number_format_i18n( $pgfw_aiu_counter['input'] + $pgfw_aiu_counter['output'] ) . ( $pgfw_aiu_cap ? ' / ' . number_format_i18n( $pgfw_aiu_cap ) : '' ) ),
	array( __( 'Estimated cost', 'pdf-generator-for-wp' ), $pgfw_aiu_money( $pgfw_aiu_month['cost'] ) ),
	array( __( 'Served from cache', 'pdf-generator-for-wp' ), number_format_i18n( $pgfw_aiu_month['cached'] ) ),
	array( __( 'Errors', 'pdf-generator-for-wp' ), number_format_i18n( $pgfw_aiu_month['errors'] ) ),
);
?>
<div class="pgfw-ai-usage-dash">
	<?php if ( is_array( $pgfw_aiu_notice ) ) : ?>
		<div class="notice <?php echo $pgfw_aiu_notice[0] ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html( $pgfw_aiu_notice[1] ); ?></p></div>
	<?php endif; ?>
	<h2><?php esc_html_e( 'AI usage', 'pdf-generator-for-wp' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Every AI request made by the plugin. Costs are estimates from public list prices; your provider bill is the reference.', 'pdf-generator-for-wp' ); ?>
		<a href="<?php echo esc_url( PGFW_AI_Admin::url() ); ?>"><?php esc_html_e( 'AI settings', 'pdf-generator-for-wp' ); ?></a>
	</p>

	<div class="pgfw-aiu-cards" style="display:flex;flex-wrap:wrap;gap:12px;margin:16px 0;">
		<?php foreach ( $pgfw_aiu_cards as $pgfw_aiu_card ) : ?>
			<div style="background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:12px 16px;min-width:160px;">
				<div style="color:#646970;font-size:12px;"><?php echo esc_html( $pgfw_aiu_card[0] ); ?></div>
				<div class="pgfw-aiu-value" style="font-size:20px;font-weight:600;margin-top:4px;"><?php echo esc_html( $pgfw_aiu_card[1] ); ?></div>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( null !== $pgfw_aiu_left ) : ?>
		<p>
			<?php
			/* translators: %s: tokens */
			echo esc_html( sprintf( __( '%s tokens left this month.', 'pdf-generator-for-wp' ), number_format_i18n( $pgfw_aiu_left ) ) );
			?>
		</p>
	<?php endif; ?>

	<h3><?php esc_html_e( 'Tokens per day (last 30 days)', 'pdf-generator-for-wp' ); ?></h3>
	<div class="pgfw-aiu-chart" role="img" aria-label="<?php esc_attr_e( 'Tokens per day', 'pdf-generator-for-wp' ); ?>" style="display:flex;align-items:flex-end;gap:3px;height:120px;background:#fff;border:1px solid #dcdcde;padding:8px;">
		<?php foreach ( $pgfw_aiu_days as $pgfw_aiu_day => $pgfw_aiu_tokens ) : ?>
			<div title="<?php echo esc_attr( $pgfw_aiu_day . ': ' . number_format_i18n( $pgfw_aiu_tokens ) ); ?>" style="flex:1;background:<?php echo $pgfw_aiu_tokens ? '#2271b1' : '#f0f0f1'; ?>;height:<?php echo esc_attr( max( 2, (int) round( 100 * $pgfw_aiu_tokens / $pgfw_aiu_max ) ) ); ?>%;"></div>
		<?php endforeach; ?>
	</div>

	<h3><?php esc_html_e( 'By feature (last 30 days)', 'pdf-generator-for-wp' ); ?></h3>
	<table class="widefat striped pgfw-aiu-features">
		<thead><tr>
			<th><?php esc_html_e( 'Feature', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Requests', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'From cache', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Errors', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Tokens', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Est. cost', 'pdf-generator-for-wp' ); ?></th>
		</tr></thead>
		<tbody>
			<?php if ( ! $pgfw_aiu_feature ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No AI requests yet.', 'pdf-generator-for-wp' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $pgfw_aiu_feature as $pgfw_aiu_row ) : ?>
				<tr>
					<td><?php echo esc_html( $pgfw_aiu_row['feature'] ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $pgfw_aiu_row['requests'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $pgfw_aiu_row['cached'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $pgfw_aiu_row['errors'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $pgfw_aiu_row['tokens'] ) ); ?></td>
					<td><?php echo esc_html( $pgfw_aiu_money( $pgfw_aiu_row['cost'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<h3><?php esc_html_e( 'Recent requests', 'pdf-generator-for-wp' ); ?></h3>
	<table class="widefat striped pgfw-aiu-recent">
		<thead><tr>
			<th><?php esc_html_e( 'Time', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Feature', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Model', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Result', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Tokens (in / out)', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'Est. cost', 'pdf-generator-for-wp' ); ?></th>
			<th><?php esc_html_e( 'User', 'pdf-generator-for-wp' ); ?></th>
		</tr></thead>
		<tbody>
			<?php if ( ! $pgfw_aiu_recent ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'No AI requests yet.', 'pdf-generator-for-wp' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $pgfw_aiu_recent as $pgfw_aiu_row ) : ?>
				<?php $pgfw_aiu_user = $pgfw_aiu_row['user_id'] ? get_userdata( (int) $pgfw_aiu_row['user_id'] ) : false; ?>
				<tr>
					<td><?php echo esc_html( get_date_from_gmt( $pgfw_aiu_row['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
					<td><?php echo esc_html( $pgfw_aiu_row['feature'] ); ?></td>
					<td><?php echo esc_html( $pgfw_aiu_row['model'] ); ?></td>
					<td>
						<?php if ( 'error' === $pgfw_aiu_row['status'] ) : ?>
							<span style="color:#b32d2e;">✗ <?php echo esc_html( $pgfw_aiu_row['error'] ); ?></span>
						<?php elseif ( 'cached' === $pgfw_aiu_row['status'] ) : ?>
							<span style="color:#646970;"><?php esc_html_e( 'From cache', 'pdf-generator-for-wp' ); ?></span>
						<?php else : ?>
							<span style="color:#008a20;">✓</span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( number_format_i18n( (int) $pgfw_aiu_row['input_tokens'] ) . ' / ' . number_format_i18n( (int) $pgfw_aiu_row['output_tokens'] ) ); ?></td>
					<td><?php echo esc_html( $pgfw_aiu_money( $pgfw_aiu_row['cost'] ) ); ?></td>
					<td><?php echo esc_html( $pgfw_aiu_user ? $pgfw_aiu_user->display_name : '—' ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px;">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_AI_Admin::USAGE_ACTION ); ?>">
		<?php wp_nonce_field( PGFW_AI_Admin::USAGE_ACTION ); ?>
		<button type="submit" class="button" name="do" value="clear_cache"><?php esc_html_e( 'Clear AI cache', 'pdf-generator-for-wp' ); ?></button>
		<button type="submit" class="button" name="do" value="clear_log" onclick="return confirm('<?php echo esc_js( __( 'Delete the whole AI usage log?', 'pdf-generator-for-wp' ) ); ?>');"><?php esc_html_e( 'Delete log', 'pdf-generator-for-wp' ); ?></button>
		<span class="description" style="margin-left:8px;"><?php esc_html_e( 'Log entries are deleted automatically after 90 days.', 'pdf-generator-for-wp' ); ?></span>
	</form>
</div>
