<?php
/**
 * Catalog tab view.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/catalog/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_cat_set   = PGFW_Catalog_Settings::get();
$pgfw_cat_state = PGFW_Catalog::get_state();
$pgfw_cat_file  = PGFW_Catalog::get_latest_file();
$pgfw_cat_fresh = '' !== $pgfw_cat_file && '' !== PGFW_Catalog::get_cached_file( $pgfw_cat_set );
$pgfw_cat_terms = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
	)
);
$pgfw_cat_terms = is_array( $pgfw_cat_terms ) ? $pgfw_cat_terms : array();
$pgfw_cat_name  = 'pgfw_catalog';
$pgfw_cat_flags = array(
	'show_image'       => __( 'Image', 'pdf-generator-for-wp' ),
	'show_price'       => __( 'Price', 'pdf-generator-for-wp' ),
	'show_stock'       => __( 'Stock status', 'pdf-generator-for-wp' ),
	'show_sku'         => __( 'SKU', 'pdf-generator-for-wp' ),
	'show_description' => __( 'Short description', 'pdf-generator-for-wp' ),
);
$pgfw_cat_status = array(
	'idle'    => __( 'Not generated yet', 'pdf-generator-for-wp' ),
	'queued'  => __( 'Queued — generating in the background', 'pdf-generator-for-wp' ),
	'running' => __( 'Generating…', 'pdf-generator-for-wp' ),
	'done'    => __( 'Ready', 'pdf-generator-for-wp' ),
	'failed'  => __( 'Failed', 'pdf-generator-for-wp' ),
);
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
$pgfw_cat_generated = isset( $_GET['generated'] ) ? sanitize_key( wp_unslash( $_GET['generated'] ) ) : '';
?>
<div class="pgfw-catalog-settings wps-pgfw-catalog">
	<?php if ( isset( $_GET['updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>
			<?php
			if ( 'queued' === $pgfw_cat_generated ) {
				esc_html_e( 'Settings saved. The catalog is being generated in the background; reload this page to see when it is ready.', 'pdf-generator-for-wp' );
			} elseif ( 'done' === $pgfw_cat_generated || 'cached' === $pgfw_cat_generated ) {
				esc_html_e( 'Settings saved. The catalog is ready.', 'pdf-generator-for-wp' );
			} elseif ( 'failed' === $pgfw_cat_generated ) {
				esc_html_e( 'Settings saved, but the catalog could not be generated.', 'pdf-generator-for-wp' );
			} else {
				esc_html_e( 'Catalog settings saved.', 'pdf-generator-for-wp' );
			}
			?>
		</p></div>
	<?php endif; ?>
	<?php // phpcs:enable WordPress.Security.NonceVerification.Recommended ?>

	<h2><?php esc_html_e( 'Product Catalog PDF', 'pdf-generator-for-wp' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Build a PDF catalog of your WooCommerce products. The catalog is generated in the background and kept until products or these settings change.', 'pdf-generator-for-wp' ); ?></p>

	<div class="pgfw-catalog-status" style="background:#fff;border:1px solid #dcdcde;border-left:4px solid <?php echo 'failed' === $pgfw_cat_state['status'] ? '#d63638' : '#2271b1'; ?>;padding:10px 14px;margin:12px 0;">
		<strong><?php esc_html_e( 'Status:', 'pdf-generator-for-wp' ); ?></strong>
		<span class="pgfw-catalog-state"><?php echo esc_html( isset( $pgfw_cat_status[ $pgfw_cat_state['status'] ] ) ? $pgfw_cat_status[ $pgfw_cat_state['status'] ] : $pgfw_cat_state['status'] ); ?></span>
		<?php if ( '' !== $pgfw_cat_file ) : ?>
			&middot;
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of products, 2: date */
					__( '%1$d products, generated %2$s', 'pdf-generator-for-wp' ),
					$pgfw_cat_state['count'],
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $pgfw_cat_state['generated_at'] )
				)
			);
			?>
			<?php if ( ! $pgfw_cat_fresh ) : ?>
				<em class="pgfw-catalog-stale">(<?php esc_html_e( 'out of date: products or settings changed', 'pdf-generator-for-wp' ); ?>)</em>
			<?php endif; ?>
			&middot; <a class="pgfw-catalog-download" href="<?php echo esc_url( PGFW_Catalog_Admin::download_url() ); ?>"><?php esc_html_e( 'Download', 'pdf-generator-for-wp' ); ?></a>
			| <a href="<?php echo esc_url( add_query_arg( 'inline', 1, PGFW_Catalog_Admin::download_url() ) ); ?>" target="_blank"><?php esc_html_e( 'Preview', 'pdf-generator-for-wp' ); ?></a>
		<?php endif; ?>
		<?php if ( 'failed' === $pgfw_cat_state['status'] && '' !== $pgfw_cat_state['error'] ) : ?>
			<div class="pgfw-catalog-error" style="color:#d63638;margin-top:4px;"><?php echo esc_html( $pgfw_cat_state['error'] ); ?></div>
		<?php endif; ?>
	</div>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( PGFW_Catalog_Admin::ACTION ); ?>">
		<?php wp_nonce_field( PGFW_Catalog_Admin::ACTION ); ?>

		<h3><?php esc_html_e( 'Products', 'pdf-generator-for-wp' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Source', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<fieldset class="pgfw-catalog-source">
						<label><input type="radio" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[source]" value="shop" <?php checked( 'shop', $pgfw_cat_set['source'] ); ?>> <?php esc_html_e( 'Whole shop (products visible in the shop)', 'pdf-generator-for-wp' ); ?></label><br>
						<label><input type="radio" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[source]" value="category" <?php checked( 'category', $pgfw_cat_set['source'] ); ?>> <?php esc_html_e( 'Categories', 'pdf-generator-for-wp' ); ?></label><br>
						<label><input type="radio" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[source]" value="selected" <?php checked( 'selected', $pgfw_cat_set['source'] ); ?>> <?php esc_html_e( 'Selected products', 'pdf-generator-for-wp' ); ?></label>
					</fieldset>
				</td>
			</tr>
			<tr class="pgfw-catalog-when-category">
				<th scope="row"><label for="pgfw-catalog-categories"><?php esc_html_e( 'Categories', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<select id="pgfw-catalog-categories" class="wc-enhanced-select" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[categories][]" multiple style="min-width:360px;" data-placeholder="<?php esc_attr_e( 'Choose categories…', 'pdf-generator-for-wp' ); ?>">
						<?php foreach ( $pgfw_cat_terms as $pgfw_cat_term ) : ?>
							<option value="<?php echo esc_attr( $pgfw_cat_term->term_id ); ?>" <?php selected( in_array( (int) $pgfw_cat_term->term_id, $pgfw_cat_set['categories'], true ) ); ?>><?php echo esc_html( $pgfw_cat_term->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Products of these categories (and their sub-categories). Sections follow this order.', 'pdf-generator-for-wp' ); ?></p>
				</td>
			</tr>
			<tr class="pgfw-catalog-when-selected">
				<th scope="row"><label for="pgfw-catalog-products"><?php esc_html_e( 'Products', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<select id="pgfw-catalog-products" class="wc-product-search" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[products][]" multiple style="min-width:360px;" data-action="woocommerce_json_search_products" data-placeholder="<?php esc_attr_e( 'Search for a product…', 'pdf-generator-for-wp' ); ?>">
						<?php foreach ( $pgfw_cat_set['products'] as $pgfw_cat_pid ) : ?>
							<?php $pgfw_cat_product = function_exists( 'wc_get_product' ) ? wc_get_product( $pgfw_cat_pid ) : null; ?>
							<?php if ( $pgfw_cat_product ) : ?>
								<option value="<?php echo esc_attr( $pgfw_cat_pid ); ?>" selected><?php echo esc_html( wp_strip_all_tags( $pgfw_cat_product->get_formatted_name() ) ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-catalog-orderby"><?php esc_html_e( 'Sort by', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<select id="pgfw-catalog-orderby" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[orderby]">
						<?php
						foreach ( array(
							'menu_order' => __( 'Default (custom order, or the order picked)', 'pdf-generator-for-wp' ),
							'title'      => __( 'Name', 'pdf-generator-for-wp' ),
							'price'      => __( 'Price: low to high', 'pdf-generator-for-wp' ),
							'price-desc' => __( 'Price: high to low', 'pdf-generator-for-wp' ),
							'date'       => __( 'Newest first', 'pdf-generator-for-wp' ),
							'sku'        => __( 'SKU', 'pdf-generator-for-wp' ),
						) as $pgfw_cat_key => $pgfw_cat_label ) :
							?>
							<option value="<?php echo esc_attr( $pgfw_cat_key ); ?>" <?php selected( $pgfw_cat_key, $pgfw_cat_set['orderby'] ); ?>><?php echo esc_html( $pgfw_cat_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Out of stock', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[include_out_of_stock]" value="1" <?php checked( $pgfw_cat_set['include_out_of_stock'] ); ?>> <?php esc_html_e( 'Include out-of-stock products', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'Layout', 'pdf-generator-for-wp' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Layout', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label><input type="radio" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[layout]" value="grid" <?php checked( 'grid', $pgfw_cat_set['layout'] ); ?>> <?php esc_html_e( 'Grid', 'pdf-generator-for-wp' ); ?></label>
					<select name="<?php echo esc_attr( $pgfw_cat_name ); ?>[columns]" aria-label="<?php esc_attr_e( 'Columns', 'pdf-generator-for-wp' ); ?>">
						<?php for ( $pgfw_cat_i = 2; $pgfw_cat_i <= 4; $pgfw_cat_i++ ) : ?>
							<?php /* translators: %d: number of columns */ ?>
							<option value="<?php echo esc_attr( $pgfw_cat_i ); ?>" <?php selected( $pgfw_cat_i, $pgfw_cat_set['columns'] ); ?>><?php echo esc_html( sprintf( __( '%d columns', 'pdf-generator-for-wp' ), $pgfw_cat_i ) ); ?></option>
						<?php endfor; ?>
					</select>
					&nbsp;&nbsp;
					<label><input type="radio" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[layout]" value="list" <?php checked( 'list', $pgfw_cat_set['layout'] ); ?>> <?php esc_html_e( 'List', 'pdf-generator-for-wp' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Show', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<?php foreach ( $pgfw_cat_flags as $pgfw_cat_key => $pgfw_cat_label ) : ?>
						<label style="margin-right:14px;"><input type="checkbox" name="<?php echo esc_attr( $pgfw_cat_name . '[' . $pgfw_cat_key . ']' ); ?>" value="1" <?php checked( $pgfw_cat_set[ $pgfw_cat_key ] ); ?>> <?php echo esc_html( $pgfw_cat_label ); ?></label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Table of contents', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[toc]" value="1" <?php checked( $pgfw_cat_set['toc'] ); ?>> <?php esc_html_e( 'Group products by category and add a linked table of contents', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-catalog-paper"><?php esc_html_e( 'Paper', 'pdf-generator-for-wp' ); ?></label></th>
				<td>
					<select id="pgfw-catalog-paper" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[paper]">
						<?php foreach ( array( 'A4', 'A3', 'A5', 'Letter', 'Legal' ) as $pgfw_cat_paper ) : ?>
							<option value="<?php echo esc_attr( $pgfw_cat_paper ); ?>" <?php selected( $pgfw_cat_paper, $pgfw_cat_set['paper'] ); ?>><?php echo esc_html( $pgfw_cat_paper ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="<?php echo esc_attr( $pgfw_cat_name ); ?>[orientation]" aria-label="<?php esc_attr_e( 'Orientation', 'pdf-generator-for-wp' ); ?>">
						<option value="portrait" <?php selected( 'portrait', $pgfw_cat_set['orientation'] ); ?>><?php esc_html_e( 'Portrait', 'pdf-generator-for-wp' ); ?></option>
						<option value="landscape" <?php selected( 'landscape', $pgfw_cat_set['orientation'] ); ?>><?php esc_html_e( 'Landscape', 'pdf-generator-for-wp' ); ?></option>
					</select>
				</td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'Cover page', 'pdf-generator-for-wp' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Cover page', 'pdf-generator-for-wp' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[cover]" value="1" <?php checked( $pgfw_cat_set['cover'] ); ?>> <?php esc_html_e( 'Add a cover page', 'pdf-generator-for-wp' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-catalog-title"><?php esc_html_e( 'Title', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="regular-text" id="pgfw-catalog-title" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[cover_title]" value="<?php echo esc_attr( $pgfw_cat_set['cover_title'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="pgfw-catalog-subtitle"><?php esc_html_e( 'Subtitle', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="regular-text" id="pgfw-catalog-subtitle" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[cover_subtitle]" value="<?php echo esc_attr( $pgfw_cat_set['cover_subtitle'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Cover image', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<input type="hidden" id="pgfw-catalog-cover-image" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[cover_image]" value="<?php echo esc_attr( $pgfw_cat_set['cover_image'] ? $pgfw_cat_set['cover_image'] : '' ); ?>">
					<span id="pgfw-catalog-cover-preview"><?php echo $pgfw_cat_set['cover_image'] ? wp_get_attachment_image( $pgfw_cat_set['cover_image'], array( 120, 120 ) ) : ''; ?></span>
					<button type="button" class="button" id="pgfw-catalog-cover-pick"><?php esc_html_e( 'Choose image', 'pdf-generator-for-wp' ); ?></button>
					<button type="button" class="button-link" id="pgfw-catalog-cover-clear"><?php esc_html_e( 'Remove', 'pdf-generator-for-wp' ); ?></button>
				</td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'File and sharing', 'pdf-generator-for-wp' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="pgfw-catalog-filename"><?php esc_html_e( 'File name', 'pdf-generator-for-wp' ); ?></label></th>
				<td><input type="text" class="regular-text" id="pgfw-catalog-filename" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[filename]" value="<?php echo esc_attr( $pgfw_cat_set['filename'] ); ?>"> .pdf</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Public download link', 'pdf-generator-for-wp' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( $pgfw_cat_name ); ?>[public_link]" value="1" <?php checked( $pgfw_cat_set['public_link'] ); ?>> <?php esc_html_e( 'Let visitors download the catalog', 'pdf-generator-for-wp' ); ?></label>
					<p class="description">
						<?php
						/* translators: %s: shortcode */
						echo wp_kses( sprintf( __( 'Add %s to any page or post to show the download link.', 'pdf-generator-for-wp' ), '<code>[pgfw_catalog_link label="Download our catalog"]</code>' ), array( 'code' => array() ) );
						?>
					</p>
				</td>
			</tr>
		</table>

		<p class="submit">
			<?php submit_button( __( 'Save settings', 'pdf-generator-for-wp' ), 'secondary', 'pgfw_catalog_save', false ); ?>
			&nbsp;
			<?php submit_button( __( 'Save and generate catalog', 'pdf-generator-for-wp' ), 'primary', 'pgfw_catalog_generate', false ); ?>
		</p>
	</form>
</div>
<script>
( function ( $ ) {
	function pgfwCatalogSource() {
		var source = $( '.pgfw-catalog-source input:checked' ).val();
		$( '.pgfw-catalog-when-category' ).toggle( 'category' === source );
		$( '.pgfw-catalog-when-selected' ).toggle( 'selected' === source );
	}
	$( document ).on( 'change', '.pgfw-catalog-source input', pgfwCatalogSource );
	$( pgfwCatalogSource );
	$( document.body ).trigger( 'wc-enhanced-select-init' );

	var frame;
	$( '#pgfw-catalog-cover-pick' ).on( 'click', function ( e ) {
		e.preventDefault();
		if ( ! window.wp || ! wp.media ) {
			return;
		}
		frame = frame || wp.media( { library: { type: 'image' }, multiple: false } );
		frame.off( 'select' ).on( 'select', function () {
			var image = frame.state().get( 'selection' ).first().toJSON();
			var src = image.sizes && image.sizes.thumbnail ? image.sizes.thumbnail.url : image.url;
			$( '#pgfw-catalog-cover-image' ).val( image.id );
			$( '#pgfw-catalog-cover-preview' ).html( $( '<img>', { src: src, width: 120 } ) );
		} );
		frame.open();
	} );
	$( '#pgfw-catalog-cover-clear' ).on( 'click', function ( e ) {
		e.preventDefault();
		$( '#pgfw-catalog-cover-image' ).val( '' );
		$( '#pgfw-catalog-cover-preview' ).empty();
	} );
} )( jQuery );
</script>
