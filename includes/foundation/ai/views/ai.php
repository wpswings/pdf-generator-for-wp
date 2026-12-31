<?php
/**
 * AI tab view.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_ai        = PGFW_AI_Client::settings();
$pgfw_ai_models = PGFW_AI_Client::models();
$pgfw_ai_usage  = PGFW_AI_Client::usage();
$pgfw_ai_left   = PGFW_AI_Client::remaining();
$pgfw_ai_shared = (bool) PGFW_AI_Client::shared_layer();
$pgfw_ai_notice = get_transient( 'pgfw_ai_notice_' . get_current_user_id() );
delete_transient( 'pgfw_ai_notice_' . get_current_user_id() );
$pgfw_ai_states = array();
foreach ( array_keys( PGFW_AI_Client::providers() ) as $pgfw_ai_p ) {
	$pgfw_ai_states[ $pgfw_ai_p ] = PGFW_AI_Key_Store::status( $pgfw_ai_p );
}
$pgfw_ai_used = $pgfw_ai_usage['input'] + $pgfw_ai_usage['output'];
?>
<div class="pgfw-ai-settings">
	<?php if ( is_array( $pgfw_ai_notice ) ) : ?>
		<div class="notice <?php echo $pgfw_ai_notice[0] ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html( $pgfw_ai_notice[1] ); ?></p></div>
	<?php endif; ?>
	<h2><?php esc_html_e( 'AI', 'pdf-generator-for-wp' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Connect your own AI provider account (bring your own key). AI features such as summaries, translation and template generation use it. Your key is stored encrypted and only sent to the provider you choose.', 'pdf-generator-for-wp' ); ?></p>
	<?php if ( $pgfw_ai_shared ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'A shared WP Swings AI layer is active and handles AI requests. The key below is not used.', 'pdf-generator-for-wp' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="pgfw-ai-form">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_AI_Admin::ACTION ); ?>">
		<?php wp_nonce_field( PGFW_AI_Admin::ACTION ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'AI features', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="pgfw_ai[enabled]" value="1" <?php checked( $pgfw_ai['enabled'] ); ?>> <?php esc_html_e( 'Turn on AI features', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-provider"><?php esc_html_e( 'Provider', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<select id="pgfw-ai-provider" name="pgfw_ai[provider]">
						<?php foreach ( PGFW_AI_Client::providers() as $pgfw_ai_id => $pgfw_ai_label ) : ?>
							<option value="<?php echo esc_attr( $pgfw_ai_id ); ?>" <?php selected( $pgfw_ai['provider'], $pgfw_ai_id ); ?>><?php echo esc_html( $pgfw_ai_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr class="pgfw-ai-base-url">
				<th scope="row"><label for="pgfw-ai-base-url"><?php esc_html_e( 'API base URL', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="url" class="regular-text" id="pgfw-ai-base-url" name="pgfw_ai[base_url]" value="<?php echo esc_attr( $pgfw_ai['base_url'] ); ?>" placeholder="https://openrouter.ai/api/v1">
					<p class="description"><?php esc_html_e( 'For OpenAI-compatible services; /chat/completions is added.', 'pdf-generator-for-wp' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-key"><?php esc_html_e( 'API key', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<input type="password" class="regular-text" id="pgfw-ai-key" name="pgfw_ai[api_key]" value="" autocomplete="new-password">
					<?php foreach ( $pgfw_ai_states as $pgfw_ai_p => $pgfw_ai_state ) : ?>
						<p class="description pgfw-ai-key-state" data-provider="<?php echo esc_attr( $pgfw_ai_p ); ?>">
							<?php
							if ( 'constant' === $pgfw_ai_state['state'] ) {
								/* translators: %s: masked key */
								echo esc_html( sprintf( __( 'Set by PGFW_AI_API_KEY in wp-config.php (%s).', 'pdf-generator-for-wp' ), $pgfw_ai_state['hint'] ) );
							} elseif ( 'saved' === $pgfw_ai_state['state'] ) {
								/* translators: %s: masked key */
								echo esc_html( sprintf( __( 'Saved, encrypted (%s). Leave empty to keep it.', 'pdf-generator-for-wp' ), $pgfw_ai_state['hint'] ) );
							} elseif ( 'unreadable' === $pgfw_ai_state['state'] ) {
								esc_html_e( 'The saved key can no longer be read (the site security keys changed). Enter it again.', 'pdf-generator-for-wp' );
							} else {
								esc_html_e( 'No key saved for this provider.', 'pdf-generator-for-wp' );
							}
							?>
							<?php if ( 'saved' === $pgfw_ai_state['state'] || 'unreadable' === $pgfw_ai_state['state'] ) : ?>
								<label style="margin-left:8px;"><input type="checkbox" name="pgfw_ai[clear_key]" value="1" class="pgfw-ai-clear"> <?php esc_html_e( 'Remove key', 'pdf-generator-for-wp' ); ?></label>
							<?php endif; ?>
						</p>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-model"><?php esc_html_e( 'Model', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<select id="pgfw-ai-model" name="pgfw_ai[model]">
						<?php foreach ( $pgfw_ai_models as $pgfw_ai_p => $pgfw_ai_list ) : ?>
							<?php foreach ( $pgfw_ai_list as $pgfw_ai_id => $pgfw_ai_label ) : ?>
								<option value="<?php echo esc_attr( $pgfw_ai_id ); ?>" data-provider="<?php echo esc_attr( $pgfw_ai_p ); ?>" <?php selected( $pgfw_ai['provider'] === $pgfw_ai_p && $pgfw_ai['model'] === $pgfw_ai_id ); ?>><?php echo esc_html( $pgfw_ai_label ); ?></option>
							<?php endforeach; ?>
						<?php endforeach; ?>
						<option value="__custom" <?php selected( $pgfw_ai['model'], '__custom' ); ?>><?php esc_html_e( 'Custom model ID…', 'pdf-generator-for-wp' ); ?></option>
					</select>
					<input type="text" class="regular-text pgfw-ai-custom-model" name="pgfw_ai[custom_model]" value="<?php echo esc_attr( $pgfw_ai['custom_model'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. meta-llama/llama-3.3-70b-instruct', 'pdf-generator-for-wp' ); ?>">
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-cap"><?php esc_html_e( 'Monthly token limit', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<input type="number" min="0" step="1000" id="pgfw-ai-cap" name="pgfw_ai[monthly_cap]" value="<?php echo esc_attr( $pgfw_ai['monthly_cap'] ); ?>"> <?php esc_html_e( 'tokens (0 = no limit)', 'pdf-generator-for-wp' ); ?>
					<p class="description pgfw-ai-usage">
						<?php
						/* translators: 1: month, 2: tokens used, 3: requests */
						echo esc_html( sprintf( __( '%1$s: %2$s tokens used in %3$d requests.', 'pdf-generator-for-wp' ), $pgfw_ai_usage['month'], number_format_i18n( $pgfw_ai_used ), $pgfw_ai_usage['requests'] ) );
						if ( null !== $pgfw_ai_left ) {
							/* translators: %s: tokens */
							echo ' ' . esc_html( sprintf( __( '%s left.', 'pdf-generator-for-wp' ), number_format_i18n( $pgfw_ai_left ) ) );
						}
						?>
						<?php esc_html_e( 'AI requests stop when the limit is reached and start again next month.', 'pdf-generator-for-wp' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-max"><?php esc_html_e( 'Max output tokens', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="256" max="64000" id="pgfw-ai-max" name="pgfw_ai[max_tokens]" value="<?php echo esc_attr( $pgfw_ai['max_tokens'] ); ?>">
					<p class="description"><?php esc_html_e( 'Longest answer per request. Reasoning models count their thinking here too.', 'pdf-generator-for-wp' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-timeout"><?php esc_html_e( 'Timeout', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="10" max="300" id="pgfw-ai-timeout" name="pgfw_ai[timeout]" value="<?php echo esc_attr( $pgfw_ai['timeout'] ); ?>"> <?php esc_html_e( 'seconds', 'pdf-generator-for-wp' ); ?></td>
			</tr>
		</table>
		<?php
		$pgfw_ai_sum   = PGFW_AI_Summary::settings();
		$pgfw_ai_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $pgfw_ai_types['attachment'] );
		?>
		<h3><?php esc_html_e( 'AI Summary PDF', 'pdf-generator-for-wp' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Adds a button that gives visitors a one-page PDF: a short TL;DR, the key points and one takeaway. Each summary is made once and reused until the post changes.', 'pdf-generator-for-wp' ); ?></p>
		<table class="form-table pgfw-ai-summary-settings" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Summary button', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="pgfw_ai_summary[enabled]" value="1" <?php checked( $pgfw_ai_sum['enabled'] ); ?>> <?php esc_html_e( 'Show the AI summary button', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Show on', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<input type="hidden" name="pgfw_ai_summary[post_types][]" value="">
					<?php foreach ( $pgfw_ai_types as $pgfw_ai_type ) : ?>
						<label style="margin-right:12px;"><input type="checkbox" name="pgfw_ai_summary[post_types][]" value="<?php echo esc_attr( $pgfw_ai_type->name ); ?>" <?php checked( in_array( $pgfw_ai_type->name, $pgfw_ai_sum['post_types'], true ) ); ?>> <?php echo esc_html( $pgfw_ai_type->labels->name ); ?></label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-sum-position"><?php esc_html_e( 'Position', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<select id="pgfw-ai-sum-position" name="pgfw_ai_summary[position]">
						<option value="after_content" <?php selected( $pgfw_ai_sum['position'], 'after_content' ); ?>><?php esc_html_e( 'After the content', 'pdf-generator-for-wp' ); ?></option>
						<option value="before_content" <?php selected( $pgfw_ai_sum['position'], 'before_content' ); ?>><?php esc_html_e( 'Before the content', 'pdf-generator-for-wp' ); ?></option>
						<option value="shortcode" <?php selected( $pgfw_ai_sum['position'], 'shortcode' ); ?>><?php esc_html_e( 'Only where the shortcode is placed', 'pdf-generator-for-wp' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Shortcode: [pgfw_ai_summary] or [pgfw_ai_summary id="123" label="Quick read"].', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-sum-label"><?php esc_html_e( 'Button text', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="regular-text" id="pgfw-ai-sum-label" name="pgfw_ai_summary[label]" value="<?php echo esc_attr( $pgfw_ai_sum['label'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Who can use it', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label style="margin-right:12px;"><input type="radio" name="pgfw_ai_summary[audience]" value="everyone" <?php checked( $pgfw_ai_sum['audience'], 'everyone' ); ?>> <?php esc_html_e( 'Everyone', 'pdf-generator-for-wp' ); ?></label>
					<label><input type="radio" name="pgfw_ai_summary[audience]" value="logged_in" <?php checked( $pgfw_ai_sum['audience'], 'logged_in' ); ?>> <?php esc_html_e( 'Logged-in users only', 'pdf-generator-for-wp' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-sum-limit"><?php esc_html_e( 'Visitor limit', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="0" id="pgfw-ai-sum-limit" name="pgfw_ai_summary[visitor_limit]" value="<?php echo esc_attr( $pgfw_ai_sum['visitor_limit'] ); ?>" style="width:80px;"> <?php esc_html_e( 'new summaries per visitor per hour (0 = no limit). Summaries that already exist do not count.', 'pdf-generator-for-wp' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-sum-chars"><?php esc_html_e( 'Longest article', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="1000" step="1000" id="pgfw-ai-sum-chars" name="pgfw_ai_summary[max_chars]" value="<?php echo esc_attr( $pgfw_ai_sum['max_chars'] ); ?>"> <?php esc_html_e( 'characters sent to the AI; longer articles are cut at this length.', 'pdf-generator-for-wp' ); ?></td>
			</tr>
		</table>
		<?php $pgfw_ai_tr = PGFW_AI_Translate::settings(); ?>
		<h3><?php esc_html_e( 'AI Translate PDF', 'pdf-generator-for-wp' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Adds a language picker so visitors can download the article as a PDF in their language. Each translation is made once and reused until the post changes. With WPML or Polylang, existing human translations are used instead of AI.', 'pdf-generator-for-wp' ); ?></p>
		<table class="form-table pgfw-ai-translate-settings" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Language picker', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label><input type="checkbox" name="pgfw_ai_translate[enabled]" value="1" <?php checked( $pgfw_ai_tr['enabled'] ); ?>> <?php esc_html_e( 'Show the translated PDF picker', 'pdf-generator-for-wp' ); ?></label><br>
					<input type="hidden" name="pgfw_ai_translate[human]" value="0">
					<label><input type="checkbox" name="pgfw_ai_translate[human]" value="1" <?php checked( $pgfw_ai_tr['human'] ); ?>> <?php esc_html_e( 'Use WPML / Polylang translations when they exist', 'pdf-generator-for-wp' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Languages', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<input type="hidden" name="pgfw_ai_translate[languages][]" value="">
					<div style="columns:4 140px;max-width:720px;">
					<?php foreach ( PGFW_AI_Translate::languages() as $pgfw_ai_code => $pgfw_ai_name ) : ?>
						<label style="display:block;"><input type="checkbox" name="pgfw_ai_translate[languages][]" value="<?php echo esc_attr( $pgfw_ai_code ); ?>" <?php checked( in_array( $pgfw_ai_code, $pgfw_ai_tr['languages'], true ) ); ?>> <?php echo esc_html( $pgfw_ai_name ); ?></label>
					<?php endforeach; ?>
					</div>
					<p class="description"><?php esc_html_e( 'The article\'s own language is not offered. Hindi, Japanese, Korean and Chinese are not listed because the PDF font cannot show them; Arabic and Hebrew need the mPDF engine (Pro).', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Show on', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<input type="hidden" name="pgfw_ai_translate[post_types][]" value="">
					<?php foreach ( $pgfw_ai_types as $pgfw_ai_type ) : ?>
						<label style="margin-right:12px;"><input type="checkbox" name="pgfw_ai_translate[post_types][]" value="<?php echo esc_attr( $pgfw_ai_type->name ); ?>" <?php checked( in_array( $pgfw_ai_type->name, $pgfw_ai_tr['post_types'], true ) ); ?>> <?php echo esc_html( $pgfw_ai_type->labels->name ); ?></label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-tr-position"><?php esc_html_e( 'Position', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<select id="pgfw-ai-tr-position" name="pgfw_ai_translate[position]">
						<option value="after_content" <?php selected( $pgfw_ai_tr['position'], 'after_content' ); ?>><?php esc_html_e( 'After the content', 'pdf-generator-for-wp' ); ?></option>
						<option value="before_content" <?php selected( $pgfw_ai_tr['position'], 'before_content' ); ?>><?php esc_html_e( 'Before the content', 'pdf-generator-for-wp' ); ?></option>
						<option value="shortcode" <?php selected( $pgfw_ai_tr['position'], 'shortcode' ); ?>><?php esc_html_e( 'Only where the shortcode is placed', 'pdf-generator-for-wp' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Shortcode: [pgfw_ai_translate] or [pgfw_ai_translate id="123" label="PDF in"].', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-tr-label"><?php esc_html_e( 'Picker text', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="regular-text" id="pgfw-ai-tr-label" name="pgfw_ai_translate[label]" value="<?php echo esc_attr( $pgfw_ai_tr['label'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Who can use it', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label style="margin-right:12px;"><input type="radio" name="pgfw_ai_translate[audience]" value="everyone" <?php checked( $pgfw_ai_tr['audience'], 'everyone' ); ?>> <?php esc_html_e( 'Everyone', 'pdf-generator-for-wp' ); ?></label>
					<label><input type="radio" name="pgfw_ai_translate[audience]" value="logged_in" <?php checked( $pgfw_ai_tr['audience'], 'logged_in' ); ?>> <?php esc_html_e( 'Logged-in users only', 'pdf-generator-for-wp' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-tr-limit"><?php esc_html_e( 'Visitor limit', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="0" id="pgfw-ai-tr-limit" name="pgfw_ai_translate[visitor_limit]" value="<?php echo esc_attr( $pgfw_ai_tr['visitor_limit'] ); ?>" style="width:80px;"> <?php esc_html_e( 'new translations per visitor per hour (0 = no limit). Translations that already exist do not count.', 'pdf-generator-for-wp' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-tr-chars"><?php esc_html_e( 'Longest article', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="1000" step="1000" id="pgfw-ai-tr-chars" name="pgfw_ai_translate[max_chars]" value="<?php echo esc_attr( $pgfw_ai_tr['max_chars'] ); ?>"> <?php esc_html_e( 'characters of HTML translated; longer articles are cut at this length.', 'pdf-generator-for-wp' ); ?></td>
			</tr>
		</table>
		<?php
		$pgfw_ai_cov  = PGFW_AI_Cover::settings();
		$pgfw_ai_copy = PGFW_AI_Catalog_Copy::settings();
		$pgfw_ai_run  = PGFW_AI_Catalog_Copy::run_state();
		$pgfw_ai_cvg  = PGFW_AI_Catalog_Copy::coverage();
		?>
		<h3><?php esc_html_e( 'AI Cover Page', 'pdf-generator-for-wp' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Adds a cover page with an AI-written title, subtitle and intro as the first page of a post\'s PDF. Write or generate it in the "PDF cover page (AI)" box on the post edit screen. For those posts it replaces the classic cover page.', 'pdf-generator-for-wp' ); ?></p>
		<table class="form-table pgfw-ai-cover-settings" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'AI cover page', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="pgfw_ai_cover_settings[enabled]" value="1" <?php checked( $pgfw_ai_cov['enabled'] ); ?>> <?php esc_html_e( 'Add the AI cover page to post PDFs', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Use on', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<input type="hidden" name="pgfw_ai_cover_settings[post_types][]" value="">
					<?php foreach ( $pgfw_ai_types as $pgfw_ai_type ) : ?>
						<label style="margin-right:12px;"><input type="checkbox" name="pgfw_ai_cover_settings[post_types][]" value="<?php echo esc_attr( $pgfw_ai_type->name ); ?>" <?php checked( in_array( $pgfw_ai_type->name, $pgfw_ai_cov['post_types'], true ) ); ?>> <?php echo esc_html( $pgfw_ai_type->labels->name ); ?></label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Layout', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<?php foreach ( PGFW_AI_Cover::layouts() as $pgfw_ai_id => $pgfw_ai_label ) : ?>
						<label style="margin-right:12px;"><input type="radio" name="pgfw_ai_cover_settings[layout]" value="<?php echo esc_attr( $pgfw_ai_id ); ?>" <?php checked( $pgfw_ai_cov['layout'], $pgfw_ai_id ); ?>> <?php echo esc_html( $pgfw_ai_label ); ?></label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Options', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<input type="hidden" name="pgfw_ai_cover_settings[image]" value="0">
					<label><input type="checkbox" name="pgfw_ai_cover_settings[image]" value="1" <?php checked( $pgfw_ai_cov['image'] ); ?>> <?php esc_html_e( 'Show the featured image', 'pdf-generator-for-wp' ); ?></label><br>
					<label><input type="checkbox" name="pgfw_ai_cover_settings[auto]" value="1" <?php checked( $pgfw_ai_cov['auto'] ); ?>> <?php esc_html_e( 'Write a cover automatically when a post is published (in the background)', 'pdf-generator-for-wp' ); ?></label>
				</td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'AI Catalog Copy', 'pdf-generator-for-wp' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Short, catchy product descriptions written by AI for the product catalog PDF only. Your product pages are not changed. Edit any of them in the "Catalog copy (AI)" box on the product screen.', 'pdf-generator-for-wp' ); ?></p>
		<table class="form-table pgfw-ai-copy-settings" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Catalog copy', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="pgfw_ai_catalog_copy[enabled]" value="1" <?php checked( $pgfw_ai_copy['enabled'] ); ?>> <?php esc_html_e( 'Use AI copy as the product description in the catalog PDF', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-copy-words"><?php esc_html_e( 'Length', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="8" max="80" id="pgfw-ai-copy-words" name="pgfw_ai_catalog_copy[words]" value="<?php echo esc_attr( $pgfw_ai_copy['words'] ); ?>" style="width:80px;"> <?php esc_html_e( 'words at most', 'pdf-generator-for-wp' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-copy-tone"><?php esc_html_e( 'Tone', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="regular-text" id="pgfw-ai-copy-tone" name="pgfw_ai_catalog_copy[tone]" value="<?php echo esc_attr( $pgfw_ai_copy['tone'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. friendly, premium, technical', 'pdf-generator-for-wp' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'All products', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<button type="submit" class="button" name="do" value="catalog_copy_all" <?php disabled( 'running' === $pgfw_ai_run['status'] ); ?>><?php esc_html_e( 'Save and generate for all products', 'pdf-generator-for-wp' ); ?></button>
					<p class="description pgfw-ai-copy-status">
						<?php
						/* translators: 1: products with copy, 2: all products */
						echo esc_html( sprintf( __( '%1$d of %2$d published products have catalog copy.', 'pdf-generator-for-wp' ), $pgfw_ai_cvg['with'], $pgfw_ai_cvg['total'] ) );
						if ( 'running' === $pgfw_ai_run['status'] ) {
							echo ' ' . esc_html__( 'Writing in the background…', 'pdf-generator-for-wp' );
						} elseif ( 'done' === $pgfw_ai_run['status'] ) {
							/* translators: 1: written, 2: failed, 3: skipped */
							echo ' ' . esc_html( sprintf( __( 'Last run: %1$d written, %2$d failed, %3$d already up to date or edited by hand.', 'pdf-generator-for-wp' ), $pgfw_ai_run['done'], $pgfw_ai_run['failed'], $pgfw_ai_run['skipped'] ) );
							if ( '' !== $pgfw_ai_run['error'] ) {
								echo ' ' . esc_html( $pgfw_ai_run['error'] );
							}
						}
						?>
						<?php esc_html_e( 'Only products without copy, or whose details changed, are written. Copy edited by hand is kept.', 'pdf-generator-for-wp' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
		$pgfw_ai_cln     = PGFW_AI_Cleanup::settings();
		$pgfw_ai_alt     = PGFW_AI_Alt_Text::settings();
		$pgfw_ai_alt_run = PGFW_AI_Alt_Text::run_state();
		?>
		<h3><?php esc_html_e( 'Content clean-up', 'pdf-generator-for-wp' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Makes post PDFs print-ready: removes leftover shortcodes, ads, share buttons, related posts, newsletter boxes, forms and embeds. With AI, each post is also checked for blocks that are not part of the article, and for good places to start a new page. Your posts are not changed.', 'pdf-generator-for-wp' ); ?></p>
		<table class="form-table pgfw-ai-cleanup-settings" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Clean-up', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label><input type="checkbox" name="pgfw_ai_cleanup[enabled]" value="1" <?php checked( $pgfw_ai_cln['enabled'] ); ?>> <?php esc_html_e( 'Clean up post PDFs', 'pdf-generator-for-wp' ); ?></label><br>
					<label><input type="checkbox" name="pgfw_ai_cleanup[ai]" value="1" <?php checked( $pgfw_ai_cln['ai'] ); ?>> <?php esc_html_e( 'Use AI to find more clutter and suggest page breaks ("PDF clean-up" box on each post)', 'pdf-generator-for-wp' ); ?></label><br>
					<label><input type="checkbox" name="pgfw_ai_cleanup[auto]" value="1" <?php checked( $pgfw_ai_cln['auto'] ); ?>> <?php esc_html_e( 'Analyse posts with AI automatically when they are published or changed (in the background)', 'pdf-generator-for-wp' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Use on', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<input type="hidden" name="pgfw_ai_cleanup[post_types][]" value="">
					<?php foreach ( $pgfw_ai_types as $pgfw_ai_type ) : ?>
						<label style="margin-right:12px;"><input type="checkbox" name="pgfw_ai_cleanup[post_types][]" value="<?php echo esc_attr( $pgfw_ai_type->name ); ?>" <?php checked( in_array( $pgfw_ai_type->name, $pgfw_ai_cln['post_types'], true ) ); ?>> <?php echo esc_html( $pgfw_ai_type->labels->name ); ?></label>
					<?php endforeach; ?>
				</td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'AI alt text', 'pdf-generator-for-wp' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Describes images with AI and saves the text as their "Alternative Text" in the Media Library, so screen readers can describe them on your site and in PDFs. Existing alt text is kept. Needs a model that can read images.', 'pdf-generator-for-wp' ); ?></p>
		<table class="form-table pgfw-ai-alt-settings" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Alt text', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label><input type="checkbox" name="pgfw_ai_alt_text[enabled]" value="1" <?php checked( $pgfw_ai_alt['enabled'] ); ?>> <?php esc_html_e( 'Enable AI alt text ("Alt text (AI)" box on each image)', 'pdf-generator-for-wp' ); ?></label><br>
					<label><input type="checkbox" name="pgfw_ai_alt_text[auto]" value="1" <?php checked( $pgfw_ai_alt['auto'] ); ?>> <?php esc_html_e( 'Describe new images automatically when they are uploaded (in the background)', 'pdf-generator-for-wp' ); ?></label><br>
					<input type="hidden" name="pgfw_ai_alt_text[pdf]" value="0">
					<label><input type="checkbox" name="pgfw_ai_alt_text[pdf]" value="1" <?php checked( $pgfw_ai_alt['pdf'] ); ?>> <?php esc_html_e( 'In post PDFs, add the Media Library alt text to images that have none', 'pdf-generator-for-wp' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-alt-lang"><?php esc_html_e( 'Language', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="regular-text" id="pgfw-ai-alt-lang" name="pgfw_ai_alt_text[language]" value="<?php echo esc_attr( $pgfw_ai_alt['language'] ); ?>" placeholder="<?php echo esc_attr( get_locale() ); ?>"> <p class="description"><?php esc_html_e( 'Leave empty to use the site language.', 'pdf-generator-for-wp' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Existing images', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<button type="submit" class="button" name="do" value="alt_text_all" <?php disabled( 'running' === $pgfw_ai_alt_run['status'] ); ?>><?php esc_html_e( 'Save and describe images without alt text', 'pdf-generator-for-wp' ); ?></button>
					<p class="description pgfw-ai-alt-status">
						<?php
						/* translators: %d: number of images */
						echo esc_html( sprintf( _n( '%d image has no alt text.', '%d images have no alt text.', PGFW_AI_Alt_Text::missing_count(), 'pdf-generator-for-wp' ), PGFW_AI_Alt_Text::missing_count() ) );
						if ( 'running' === $pgfw_ai_alt_run['status'] ) {
							echo ' ' . esc_html__( 'Writing in the background…', 'pdf-generator-for-wp' );
						} elseif ( 'done' === $pgfw_ai_alt_run['status'] ) {
							/* translators: 1: written, 2: failed */
							echo ' ' . esc_html( sprintf( __( 'Last run: %1$d written, %2$d failed.', 'pdf-generator-for-wp' ), $pgfw_ai_alt_run['done'], $pgfw_ai_alt_run['failed'] ) );
							if ( '' !== $pgfw_ai_alt_run['error'] ) {
								echo ' ' . esc_html( $pgfw_ai_alt_run['error'] );
							}
						}
						?>
					</p>
				</td>
			</tr>
		</table>
		<?php $pgfw_ai_chat = PGFW_AI_Chat::settings(); ?>
		<h3><?php esc_html_e( 'Chat with PDF', 'pdf-generator-for-wp' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Visitors can ask questions about a flipbook or a PDF and get short answers with page numbers. Turn it on per document in its "Chat with this PDF" box. The PDF is read once; each question sends only the best matching passages to the AI. Without AI, the matching passages are shown.', 'pdf-generator-for-wp' ); ?></p>
		<table class="form-table pgfw-ai-chat-settings" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Chat', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label><input type="checkbox" name="pgfw_ai_chat[enabled]" value="1" <?php checked( $pgfw_ai_chat['enabled'] ); ?>> <?php esc_html_e( 'Enable Chat with PDF', 'pdf-generator-for-wp' ); ?></label><br>
					<input type="hidden" name="pgfw_ai_chat[auto]" value="0">
					<label><input type="checkbox" name="pgfw_ai_chat[auto]" value="1" <?php checked( $pgfw_ai_chat['auto'] ); ?>> <?php esc_html_e( 'Show the question box under flipbooks automatically', 'pdf-generator-for-wp' ); ?></label>
					<p class="description"><?php esc_html_e( 'Elsewhere: shortcode [pgfw_pdf_chat id="123"], the "Chat with PDF" block, or the Elementor widget.', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-chat-title"><?php esc_html_e( 'Box title', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="regular-text" id="pgfw-ai-chat-title" name="pgfw_ai_chat[title]" value="<?php echo esc_attr( $pgfw_ai_chat['title'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-chat-welcome"><?php esc_html_e( 'Welcome text', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="large-text" id="pgfw-ai-chat-welcome" name="pgfw_ai_chat[welcome]" value="<?php echo esc_attr( $pgfw_ai_chat['welcome'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Who can use it', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label style="margin-right:12px;"><input type="radio" name="pgfw_ai_chat[audience]" value="everyone" <?php checked( $pgfw_ai_chat['audience'], 'everyone' ); ?>> <?php esc_html_e( 'Everyone', 'pdf-generator-for-wp' ); ?></label>
					<label><input type="radio" name="pgfw_ai_chat[audience]" value="logged_in" <?php checked( $pgfw_ai_chat['audience'], 'logged_in' ); ?>> <?php esc_html_e( 'Logged-in users only', 'pdf-generator-for-wp' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-chat-limit"><?php esc_html_e( 'Visitor limit', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="0" id="pgfw-ai-chat-limit" name="pgfw_ai_chat[visitor_limit]" value="<?php echo esc_attr( $pgfw_ai_chat['visitor_limit'] ); ?>" style="width:80px;"> <?php esc_html_e( 'questions per visitor per hour (0 = no limit)', 'pdf-generator-for-wp' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-chat-sources"><?php esc_html_e( 'Passages per answer', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="number" min="1" max="8" id="pgfw-ai-chat-sources" name="pgfw_ai_chat[sources]" value="<?php echo esc_attr( $pgfw_ai_chat['sources'] ); ?>" style="width:80px;"> <?php esc_html_e( 'More passages give fuller answers but use more tokens.', 'pdf-generator-for-wp' ); ?></td>
			</tr>
		</table>
		<h3><?php esc_html_e( 'Privacy and cache', 'pdf-generator-for-wp' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Remove personal data', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="pgfw_ai[redact_pii]" value="1" <?php checked( $pgfw_ai['redact_pii'] ); ?>> <?php esc_html_e( 'Replace email addresses, phone numbers, card and bank numbers and IP addresses with placeholders before text is sent to the AI provider', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Cache answers', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<input type="hidden" name="pgfw_ai[cache]" value="0">
					<label><input type="checkbox" name="pgfw_ai[cache]" value="1" <?php checked( $pgfw_ai['cache'] ); ?>> <?php esc_html_e( 'Reuse the answer when exactly the same content is sent again (saves tokens)', 'pdf-generator-for-wp' ); ?></label><br>
					<?php esc_html_e( 'Keep answers for', 'pdf-generator-for-wp' ); ?> <input type="number" min="1" max="365" name="pgfw_ai[cache_days]" value="<?php echo esc_attr( $pgfw_ai['cache_days'] ); ?>" style="width:80px;"> <?php esc_html_e( 'days', 'pdf-generator-for-wp' ); ?>
					<button type="submit" class="button-link" name="do" value="clear_cache" style="margin-left:12px;"><?php esc_html_e( 'Clear cache', 'pdf-generator-for-wp' ); ?></button>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-ai-privacy-text"><?php esc_html_e( 'Privacy notice', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<textarea id="pgfw-ai-privacy-text" class="large-text" rows="4" readonly><?php echo esc_textarea( PGFW_AI_Privacy::notice_text() ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Suggested text for your privacy policy. It is also added to Settings → Privacy → Policy guide while AI features are on.', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
		</table>
		<p class="submit">
			<button type="submit" class="button button-primary" name="do" value="save"><?php esc_html_e( 'Save settings', 'pdf-generator-for-wp' ); ?></button>
			<button type="submit" class="button" name="do" value="test"><?php esc_html_e( 'Save and test connection', 'pdf-generator-for-wp' ); ?></button>
		</p>
	</form>
</div>
<script>
( function () {
	var provider = document.getElementById( 'pgfw-ai-provider' ), model = document.getElementById( 'pgfw-ai-model' );
	if ( ! provider || ! model ) { return; }
	function sync( changed ) {
		var p = provider.value, first = null;
		Array.prototype.forEach.call( model.options, function ( o ) {
			var show = ! o.dataset.provider || o.dataset.provider === p;
			o.hidden = ! show; o.disabled = ! show;
			if ( show && ! first && o.dataset.provider ) { first = o; }
		} );
		if ( changed || model.selectedOptions[0].disabled ) { model.value = first ? first.value : '__custom'; }
		document.querySelector( '.pgfw-ai-custom-model' ).style.display = '__custom' === model.value ? '' : 'none';
		document.querySelector( '.pgfw-ai-base-url' ).style.display = 'compatible' === p ? '' : 'none';
		document.querySelectorAll( '.pgfw-ai-key-state' ).forEach( function ( el ) {
			var on = el.dataset.provider === p; el.style.display = on ? '' : 'none';
			el.querySelectorAll( 'input' ).forEach( function ( i ) { i.disabled = ! on; } );
		} );
	}
	provider.addEventListener( 'change', function () { sync( true ); } );
	model.addEventListener( 'change', function () { sync( false ); } );
	sync( false );
} )();
</script>
