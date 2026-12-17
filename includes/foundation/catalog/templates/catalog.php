<?php
/**
 * Product catalog template.
 *
 * Override with the pgfw_catalog_template filter. Data: $pgfw_catalog (see PGFW_Catalog::get_data()).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/catalog/templates
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_set     = $pgfw_catalog['settings'];
$pgfw_columns = (int) $pgfw_set['columns'];
$pgfw_width   = floor( 1000 / $pgfw_columns ) / 10;
?>
<!DOCTYPE html>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<title><?php echo esc_html( $pgfw_catalog['title'] ); ?></title>
<style>
	@page { margin: 18mm 14mm 20mm; }
	body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1d2327; }
	h1, h2, h3 { margin: 0; }
	a { color: inherit; text-decoration: none; }
	.pgfw-cover { text-align: center; page-break-after: always; padding-top: 140px; }
	.pgfw-cover h1 { font-size: 30px; margin-bottom: 10px; }
	.pgfw-cover .pgfw-subtitle { font-size: 14px; color: #50575e; margin-bottom: 30px; }
	.pgfw-cover img { max-width: 70%; max-height: 360px; margin: 20px auto; }
	.pgfw-cover .pgfw-meta { color: #787c82; margin-top: 30px; }
	.pgfw-toc { page-break-after: always; }
	.pgfw-toc h2 { font-size: 20px; margin-bottom: 14px; }
	.pgfw-toc table { width: 100%; border-collapse: collapse; }
	.pgfw-toc td { padding: 6px 0; border-bottom: 1px dotted #c3c4c7; font-size: 12px; }
	.pgfw-toc td.pgfw-count { text-align: right; color: #787c82; }
	.pgfw-section { page-break-before: auto; }
	.pgfw-section + .pgfw-section { page-break-before: always; }
	.pgfw-section h2 { font-size: 16px; border-bottom: 2px solid #2271b1; padding-bottom: 4px; margin-bottom: 10px; }
	table.pgfw-grid { width: 100%; border-collapse: separate; border-spacing: 6px; table-layout: fixed; }
	table.pgfw-grid td { vertical-align: top; border: 1px solid #dcdcde; padding: 8px; }
	table.pgfw-grid td.pgfw-empty { border: 0; }
	.pgfw-grid .pgfw-img { text-align: center; height: 120px; margin-bottom: 6px; }
	.pgfw-grid .pgfw-img img { max-width: 100%; max-height: 120px; }
	table.pgfw-list { width: 100%; border-collapse: collapse; }
	table.pgfw-list td { vertical-align: top; padding: 8px 6px; border-bottom: 1px solid #dcdcde; }
	table.pgfw-list td.pgfw-img { width: 90px; text-align: center; }
	table.pgfw-list td.pgfw-img img { max-width: 80px; max-height: 80px; }
	table.pgfw-list td.pgfw-side { width: 110px; text-align: right; }
	.pgfw-name { font-size: 12px; font-weight: bold; margin-bottom: 3px; }
	.pgfw-sku { color: #787c82; font-size: 9px; margin-bottom: 3px; }
	.pgfw-price { font-size: 12px; font-weight: bold; color: #2271b1; margin: 3px 0; }
	.pgfw-price del { color: #a7aaad; font-weight: normal; }
	.pgfw-price ins { text-decoration: none; }
	.pgfw-stock { font-size: 9px; color: #008a20; }
	.pgfw-stock.pgfw-out { color: #d63638; }
	.pgfw-desc { color: #50575e; margin-top: 4px; }
	tr { page-break-inside: avoid; }
</style>
</head>
<body>
<?php if ( $pgfw_set['cover'] ) : ?>
	<div class="pgfw-cover">
		<h1><?php echo esc_html( $pgfw_catalog['title'] ); ?></h1>
		<?php if ( '' !== $pgfw_catalog['subtitle'] ) : ?>
			<div class="pgfw-subtitle"><?php echo esc_html( $pgfw_catalog['subtitle'] ); ?></div>
		<?php endif; ?>
		<?php if ( '' !== $pgfw_catalog['cover_image'] ) : ?>
			<img src="<?php echo esc_attr( $pgfw_catalog['cover_image'] ); ?>" alt="">
		<?php endif; ?>
		<div class="pgfw-meta">
			<?php
			/* translators: %d: number of products */
			echo esc_html( sprintf( _n( '%d product', '%d products', $pgfw_catalog['count'], 'pdf-generator-for-wp' ), $pgfw_catalog['count'] ) );
			?>
			&middot; <?php echo esc_html( $pgfw_catalog['date'] ); ?>
		</div>
	</div>
<?php endif; ?>

<?php if ( $pgfw_set['toc'] && count( $pgfw_catalog['sections'] ) > 0 ) : ?>
	<div class="pgfw-toc">
		<h2><?php esc_html_e( 'Contents', 'pdf-generator-for-wp' ); ?></h2>
		<table>
			<?php foreach ( $pgfw_catalog['sections'] as $pgfw_section ) : ?>
				<tr>
					<td><a href="#<?php echo esc_attr( $pgfw_section['anchor'] ); ?>"><?php echo esc_html( $pgfw_section['name'] ); ?></a></td>
					<td class="pgfw-count"><?php echo esc_html( count( $pgfw_section['products'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	</div>
<?php endif; ?>

<?php foreach ( $pgfw_catalog['sections'] as $pgfw_section ) : ?>
	<div class="pgfw-section">
		<?php if ( '' !== $pgfw_section['name'] ) : ?>
			<h2><a name="<?php echo esc_attr( $pgfw_section['anchor'] ); ?>" id="<?php echo esc_attr( $pgfw_section['anchor'] ); ?>"><?php echo esc_html( $pgfw_section['name'] ); ?></a></h2>
		<?php endif; ?>

		<?php if ( 'list' === $pgfw_set['layout'] ) : ?>
			<table class="pgfw-list">
				<?php foreach ( $pgfw_section['products'] as $pgfw_product ) : ?>
					<tr class="pgfw-product">
						<?php if ( $pgfw_set['show_image'] ) : ?>
							<td class="pgfw-img">
								<?php if ( '' !== $pgfw_product['image'] ) : ?>
									<img src="<?php echo esc_attr( $pgfw_product['image'] ); ?>" alt="">
								<?php endif; ?>
							</td>
						<?php endif; ?>
						<td>
							<div class="pgfw-name"><a href="<?php echo esc_url( $pgfw_product['url'] ); ?>"><?php echo esc_html( $pgfw_product['name'] ); ?></a></div>
							<?php if ( '' !== $pgfw_product['sku'] ) : ?>
								<div class="pgfw-sku"><?php esc_html_e( 'SKU:', 'pdf-generator-for-wp' ); ?> <?php echo esc_html( $pgfw_product['sku'] ); ?></div>
							<?php endif; ?>
							<?php if ( '' !== $pgfw_product['description'] ) : ?>
								<div class="pgfw-desc"><?php echo esc_html( $pgfw_product['description'] ); ?></div>
							<?php endif; ?>
						</td>
						<td class="pgfw-side">
							<?php if ( '' !== $pgfw_product['price'] ) : ?>
								<div class="pgfw-price"><?php echo wp_kses_post( $pgfw_product['price'] ); ?></div>
							<?php endif; ?>
							<?php if ( '' !== $pgfw_product['stock'] ) : ?>
								<div class="pgfw-stock<?php echo $pgfw_product['in_stock'] ? '' : ' pgfw-out'; ?>"><?php echo esc_html( $pgfw_product['stock'] ); ?></div>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
		<?php else : ?>
			<table class="pgfw-grid">
				<?php foreach ( array_chunk( $pgfw_section['products'], $pgfw_columns ) as $pgfw_row ) : ?>
					<tr>
						<?php foreach ( $pgfw_row as $pgfw_product ) : ?>
							<td class="pgfw-product" style="width: <?php echo esc_attr( $pgfw_width ); ?>%;">
								<?php if ( '' !== $pgfw_product['image'] ) : ?>
									<div class="pgfw-img"><img src="<?php echo esc_attr( $pgfw_product['image'] ); ?>" alt=""></div>
								<?php endif; ?>
								<div class="pgfw-name"><a href="<?php echo esc_url( $pgfw_product['url'] ); ?>"><?php echo esc_html( $pgfw_product['name'] ); ?></a></div>
								<?php if ( '' !== $pgfw_product['sku'] ) : ?>
									<div class="pgfw-sku"><?php esc_html_e( 'SKU:', 'pdf-generator-for-wp' ); ?> <?php echo esc_html( $pgfw_product['sku'] ); ?></div>
								<?php endif; ?>
								<?php if ( '' !== $pgfw_product['price'] ) : ?>
									<div class="pgfw-price"><?php echo wp_kses_post( $pgfw_product['price'] ); ?></div>
								<?php endif; ?>
								<?php if ( '' !== $pgfw_product['stock'] ) : ?>
									<div class="pgfw-stock<?php echo $pgfw_product['in_stock'] ? '' : ' pgfw-out'; ?>"><?php echo esc_html( $pgfw_product['stock'] ); ?></div>
								<?php endif; ?>
								<?php if ( '' !== $pgfw_product['description'] ) : ?>
									<div class="pgfw-desc"><?php echo esc_html( $pgfw_product['description'] ); ?></div>
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
						<?php for ( $pgfw_i = count( $pgfw_row ); $pgfw_i < $pgfw_columns; $pgfw_i++ ) : ?>
							<td class="pgfw-empty" style="width: <?php echo esc_attr( $pgfw_width ); ?>%;"></td>
						<?php endfor; ?>
					</tr>
				<?php endforeach; ?>
			</table>
		<?php endif; ?>
	</div>
<?php endforeach; ?>
</body>
</html>
