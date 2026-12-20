<?php
/**
 * Analytics dashboard.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/analytics/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( PGFW_Analytics_Admin::capability() ) ) {
	echo '<p>' . esc_html__( 'You are not allowed to see analytics.', 'pdf-generator-for-wp' ) . '</p>';
	return;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only report filters.
$pgfw_an_range   = PGFW_Analytics_Admin::request_range( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in request_range().
$pgfw_an_metrics = array(
	'generate' => __( 'PDFs generated', 'pdf-generator-for-wp' ),
	'download' => __( 'Downloads', 'pdf-generator-for-wp' ),
	'email'    => __( 'Emails sent', 'pdf-generator-for-wp' ),
	'ai'       => __( 'AI requests', 'pdf-generator-for-wp' ),
	'view'     => __( 'Flipbook views', 'pdf-generator-for-wp' ),
	'lead'     => __( 'Leads', 'pdf-generator-for-wp' ),
);
$pgfw_an_metric  = isset( $_GET['metric'] ) && isset( $pgfw_an_metrics[ sanitize_key( $_GET['metric'] ) ] ) ? sanitize_key( $_GET['metric'] ) : 'generate';
// phpcs:enable
$pgfw_an_totals = PGFW_Analytics::totals( $pgfw_an_range );
$pgfw_an_daily  = PGFW_Analytics::daily( $pgfw_an_range, $pgfw_an_metric );
$pgfw_an_posts  = PGFW_Analytics::breakdown( $pgfw_an_range, 'object_id', 20 );
$pgfw_an_users  = PGFW_Analytics::breakdown( $pgfw_an_range, 'user_id', 20 );
$pgfw_an_tiles  = array(
	/* translators: %s: file size */
	'generate' => array( $pgfw_an_totals['generate'], $pgfw_an_totals['bytes'] ? sprintf( __( '%s in total', 'pdf-generator-for-wp' ), size_format( $pgfw_an_totals['bytes'] ) ) : '' ),
	'download' => array( $pgfw_an_totals['download'], '' ),
	'email'    => array( $pgfw_an_totals['email'], '' ),
	/* translators: 1: tokens, 2: cost in USD */
	'ai'       => array( $pgfw_an_totals['ai_requests'], sprintf( __( '%1$s tokens · $%2$s', 'pdf-generator-for-wp' ), number_format_i18n( $pgfw_an_totals['ai_tokens'] ), number_format_i18n( $pgfw_an_totals['ai_cost'], 2 ) ) ),
	'view'     => array( $pgfw_an_totals['view'], '' ),
	'lead'     => array( $pgfw_an_totals['lead'], '' ),
);
$pgfw_an_cols   = array(
	'generate' => __( 'Generated', 'pdf-generator-for-wp' ),
	'download' => __( 'Downloads', 'pdf-generator-for-wp' ),
	'email'    => __( 'Emails', 'pdf-generator-for-wp' ),
	'ai'       => __( 'AI requests', 'pdf-generator-for-wp' ),
	'view'     => __( 'Flipbook views', 'pdf-generator-for-wp' ),
	'lead'     => __( 'Leads', 'pdf-generator-for-wp' ),
);
$pgfw_an_table  = function ( array $rows, $title, $report ) use ( $pgfw_an_cols, $pgfw_an_range ) {
	?>
	<div class="pgfw-an-card">
		<div class="pgfw-an-card-head">
			<h3><?php echo esc_html( $title ); ?></h3>
			<a class="button" href="<?php echo esc_url( PGFW_Analytics_Admin::export_url( $report, $pgfw_an_range ) ); ?>"><?php esc_html_e( 'Export CSV', 'pdf-generator-for-wp' ); ?></a>
		</div>
		<?php if ( ! $rows ) : ?>
			<p class="pgfw-an-empty"><?php esc_html_e( 'No activity in this period.', 'pdf-generator-for-wp' ); ?></p>
		<?php else : ?>
			<table class="widefat striped pgfw-an-table">
				<thead><tr><th><?php echo 'users' === $report ? esc_html__( 'User', 'pdf-generator-for-wp' ) : esc_html__( 'Post', 'pdf-generator-for-wp' ); ?></th>
				<?php foreach ( $pgfw_an_cols as $pgfw_an_label ) : ?>
					<th class="num"><?php echo esc_html( $pgfw_an_label ); ?></th>
				<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $pgfw_an_row ) : ?>
					<tr>
						<td>
							<?php
							$pgfw_an_link = 'users' === $report ? ( $pgfw_an_row['id'] ? get_edit_user_link( $pgfw_an_row['id'] ) : '' ) : ( $pgfw_an_row['id'] ? get_edit_post_link( $pgfw_an_row['id'] ) : '' );
							echo $pgfw_an_link ? '<a href="' . esc_url( $pgfw_an_link ) . '">' . esc_html( $pgfw_an_row['label'] ) . '</a>' : esc_html( $pgfw_an_row['label'] );
							?>
						</td>
						<?php foreach ( array_keys( $pgfw_an_cols ) as $pgfw_an_key ) : ?>
							<td class="num"><?php echo esc_html( number_format_i18n( $pgfw_an_row[ $pgfw_an_key ] ) ); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
};
?>
<style>
.pgfw-an{max-width:1200px}
.pgfw-an-filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0 16px}
.pgfw-an-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px;margin-bottom:16px}
.pgfw-an-tile{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 14px;text-decoration:none;color:#1d2327;display:block}
.pgfw-an-tile.is-active{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1}
.pgfw-an-tile span{display:block;font-size:12px;color:#50575e}
.pgfw-an-tile strong{display:block;font-size:26px;line-height:1.3;font-weight:600}
.pgfw-an-tile small{color:#50575e}
.pgfw-an-card{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 16px;margin-bottom:16px}
.pgfw-an-card-head{display:flex;justify-content:space-between;align-items:center;gap:8px}
.pgfw-an .pgfw-an-card h3{margin:4px 0 10px;font-size:16px;line-height:1.4}
.pgfw-an-chart{width:100%;height:220px;display:block}
.pgfw-an-grid{stroke:#f0f0f1;stroke-width:1}
.pgfw-an-axis{stroke:#c3c4c7;stroke-width:1}
.pgfw-an-tick{font-size:11px;fill:#646970}
.pgfw-an-mark{fill:#2271b1}
.pgfw-an-hit{fill:transparent}
.pgfw-an-bar:hover .pgfw-an-mark{fill:#135e96}
.pgfw-an-table th.num,.pgfw-an-table td.num{text-align:right}
.pgfw-an-empty{color:#646970}
</style>
<div class="pgfw-an">
	<form method="get" class="pgfw-an-filters">
		<input type="hidden" name="page" value="pdf_generator_for_wp_menu">
		<input type="hidden" name="pgfw_tab" value="<?php echo esc_attr( PGFW_Analytics_Admin::TAB ); ?>">
		<input type="hidden" name="metric" value="<?php echo esc_attr( $pgfw_an_metric ); ?>">
		<label for="pgfw-an-range"><?php esc_html_e( 'Period', 'pdf-generator-for-wp' ); ?></label>
		<select id="pgfw-an-range" name="range" onchange="this.form.querySelector('.pgfw-an-custom').hidden = 'custom' !== this.value;">
			<?php
			foreach ( array(
				'7'      => __( 'Last 7 days', 'pdf-generator-for-wp' ),
				'30'     => __( 'Last 30 days', 'pdf-generator-for-wp' ),
				'90'     => __( 'Last 90 days', 'pdf-generator-for-wp' ),
				'365'    => __( 'Last 12 months', 'pdf-generator-for-wp' ),
				'custom' => __( 'Custom dates', 'pdf-generator-for-wp' ),
			) as $pgfw_an_value => $pgfw_an_text ) :
				?>
				<option value="<?php echo esc_attr( $pgfw_an_value ); ?>" <?php selected( $pgfw_an_range['preset'], (string) $pgfw_an_value ); ?>><?php echo esc_html( $pgfw_an_text ); ?></option>
			<?php endforeach; ?>
		</select>
		<span class="pgfw-an-custom" <?php echo 'custom' === $pgfw_an_range['preset'] ? '' : 'hidden'; ?>>
			<input type="date" name="from" value="<?php echo esc_attr( $pgfw_an_range['from'] ); ?>" aria-label="<?php esc_attr_e( 'From', 'pdf-generator-for-wp' ); ?>">
			&ndash;
			<input type="date" name="to" value="<?php echo esc_attr( $pgfw_an_range['to'] ); ?>" aria-label="<?php esc_attr_e( 'To', 'pdf-generator-for-wp' ); ?>">
		</span>
		<button type="submit" class="button"><?php esc_html_e( 'Apply', 'pdf-generator-for-wp' ); ?></button>
		<span class="description">
			<?php
			/* translators: 1: start date, 2: end date */
			echo esc_html( sprintf( __( '%1$s to %2$s (UTC)', 'pdf-generator-for-wp' ), wp_date( get_option( 'date_format' ), strtotime( $pgfw_an_range['from'] . ' 12:00:00 UTC' ) ), wp_date( get_option( 'date_format' ), strtotime( $pgfw_an_range['to'] . ' 12:00:00 UTC' ) ) ) );
			?>
		</span>
		<a class="button" style="margin-left:auto" href="<?php echo esc_url( PGFW_Analytics_Admin::export_url( 'activity', $pgfw_an_range ) ); ?>"><?php esc_html_e( 'Export all activity (CSV)', 'pdf-generator-for-wp' ); ?></a>
	</form>

	<div class="pgfw-an-tiles">
		<?php foreach ( $pgfw_an_tiles as $pgfw_an_key => $pgfw_an_tile ) : ?>
			<a class="pgfw-an-tile <?php echo $pgfw_an_key === $pgfw_an_metric ? 'is-active' : ''; ?>" href="
			<?php
			echo esc_url(
				PGFW_Analytics_Admin::tab_url(
					array(
						'metric' => $pgfw_an_key,
						'range' => $pgfw_an_range['preset'],
						'from' => $pgfw_an_range['from'],
						'to' => $pgfw_an_range['to'],
					)
				)
			);
			?>
									" <?php echo $pgfw_an_key === $pgfw_an_metric ? 'aria-current="true"' : ''; ?>>
				<span><?php echo esc_html( $pgfw_an_metrics[ $pgfw_an_key ] ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $pgfw_an_tile[0] ) ); ?></strong>
				<small><?php echo esc_html( $pgfw_an_tile[1] ); ?></small>
			</a>
		<?php endforeach; ?>
	</div>

	<div class="pgfw-an-card">
		<h3>
			<?php
			/* translators: %s: metric */
			echo esc_html( sprintf( __( '%s per day', 'pdf-generator-for-wp' ), $pgfw_an_metrics[ $pgfw_an_metric ] ) );
			?>
		</h3>
		<?php echo PGFW_Analytics_Admin::chart( $pgfw_an_daily, $pgfw_an_metrics[ $pgfw_an_metric ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?>
		<details>
			<summary><?php esc_html_e( 'Show as table', 'pdf-generator-for-wp' ); ?></summary>
			<table class="widefat striped pgfw-an-table" style="max-width:360px">
				<thead><tr><th><?php esc_html_e( 'Day', 'pdf-generator-for-wp' ); ?></th><th class="num"><?php echo esc_html( $pgfw_an_metrics[ $pgfw_an_metric ] ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( array_reverse( $pgfw_an_daily, true ) as $pgfw_an_day => $pgfw_an_n ) : ?>
					<tr><td><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $pgfw_an_day . ' 12:00:00 UTC' ) ) ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( $pgfw_an_n ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</details>
	</div>

	<?php
	$pgfw_an_table( $pgfw_an_posts, __( 'Top posts', 'pdf-generator-for-wp' ), 'posts' );
	$pgfw_an_table( $pgfw_an_users, __( 'Top users', 'pdf-generator-for-wp' ), 'users' );
	?>
	<p class="description"><?php esc_html_e( 'Counts start when this version was installed. AI requests come from the AI usage log; flipbook views and leads from their own features. Activity older than 12 months is removed automatically.', 'pdf-generator-for-wp' ); ?></p>
</div>
