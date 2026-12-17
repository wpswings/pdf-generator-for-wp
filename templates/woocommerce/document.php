<?php
/**
 * WooCommerce document layout (packing slip, credit note, proforma invoice).
 *
 * Output HTML with smart tags; they are replaced after this file runs.
 * Override in a theme: {theme}/pdf-generator-for-wp/woocommerce/{type}.php or document.php.
 *
 * Available: $pgfw_document = array(
 *   'type'         => 'packing_slip' | 'credit_note' | 'proforma' | ...,
 *   'title'        => Document title,
 *   'number_label' => Label for the document number,
 *   'number'       => Smart tag or text for the document number,
 *   'date'         => Smart tag or text for the document date,
 *   'items'        => Smart tag for the items table,
 *   'totals'       => Smart tag for the totals block ('' to hide),
 *   'note'         => Extra HTML below the totals,
 *   'company'      => array( name, address lines, phone, email, logo URL ),
 *   'color'        => Accent color,
 * )
 *
 * @package Pdf_Generator_For_Wp
 * @since   1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pgfw_company = $pgfw_document['company'];
$pgfw_color   = $pgfw_document['color'];
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
	body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
	h1 { font-size: 22px; margin: 0 0 4px; color: <?php echo esc_attr( $pgfw_color ); ?>; text-transform: uppercase; }
	.pgfw-head, .pgfw-addresses { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
	.pgfw-head td, .pgfw-addresses td { vertical-align: top; padding: 0; }
	.pgfw-meta td { padding: 2px 0 2px 12px; }
	.pgfw-label { color: #666; }
	h3 { font-size: 12px; margin: 0 0 4px; color: <?php echo esc_attr( $pgfw_color ); ?>; }
	.pgfw-items th { background: <?php echo esc_attr( $pgfw_color ); ?>; color: #fff; }
	.pgfw-totals-wrap { width: 45%; margin-left: 55%; margin-top: 12px; }
	.pgfw-note { margin-top: 20px; color: #444; }
</style>
</head>
<body class="pgfw-document pgfw-document-<?php echo esc_attr( $pgfw_document['type'] ); ?>">
<table class="pgfw-head">
	<tr>
		<td>
			<?php if ( $pgfw_company['logo'] ) : ?>
				<img src="<?php echo esc_url( $pgfw_company['logo'] ); ?>" style="max-height:60px;max-width:200px;" alt=""><br>
			<?php endif; ?>
			<strong><?php echo esc_html( $pgfw_company['name'] ); ?></strong><br>
			<?php echo wp_kses_post( implode( '<br>', array_map( 'esc_html', array_filter( $pgfw_company['address'] ) ) ) ); ?>
			<?php if ( $pgfw_company['phone'] ) : ?>
				<br><?php echo esc_html( $pgfw_company['phone'] ); ?>
			<?php endif; ?>
			<?php if ( $pgfw_company['email'] ) : ?>
				<br><?php echo esc_html( $pgfw_company['email'] ); ?>
			<?php endif; ?>
		</td>
		<td style="text-align:right;">
			<h1><?php echo esc_html( $pgfw_document['title'] ); ?></h1>
			<table class="pgfw-meta" style="margin-left:auto;">
				<?php if ( '' !== $pgfw_document['number'] ) : ?>
					<tr><td class="pgfw-label"><?php echo esc_html( $pgfw_document['number_label'] ); ?></td><td><?php echo esc_html( $pgfw_document['number'] ); ?></td></tr>
				<?php endif; ?>
				<tr><td class="pgfw-label"><?php esc_html_e( 'Date', 'pdf-generator-for-wp' ); ?></td><td><?php echo esc_html( $pgfw_document['date'] ); ?></td></tr>
				<tr><td class="pgfw-label"><?php esc_html_e( 'Order number', 'pdf-generator-for-wp' ); ?></td><td>{{order.number}}</td></tr>
				<tr><td class="pgfw-label"><?php esc_html_e( 'Order date', 'pdf-generator-for-wp' ); ?></td><td>{{order.date}}</td></tr>
				<?php if ( 'packing_slip' === $pgfw_document['type'] ) : ?>
					<tr><td class="pgfw-label"><?php esc_html_e( 'Shipping method', 'pdf-generator-for-wp' ); ?></td><td>{{order.shipping_method}}</td></tr>
				<?php else : ?>
					<tr><td class="pgfw-label"><?php esc_html_e( 'Payment method', 'pdf-generator-for-wp' ); ?></td><td>{{order.payment_method}}</td></tr>
				<?php endif; ?>
			</table>
		</td>
	</tr>
</table>

<table class="pgfw-addresses">
	<tr>
		<td style="width:50%;">
			<h3><?php esc_html_e( 'Billing address', 'pdf-generator-for-wp' ); ?></h3>
			{{customer.billing_address}}<br>{{customer.email}}<br>{{customer.phone}}
		</td>
		<td style="width:50%;">
			<h3><?php esc_html_e( 'Shipping address', 'pdf-generator-for-wp' ); ?></h3>
			{{customer.shipping_address|default:-}}
		</td>
	</tr>
</table>

<?php echo $pgfw_document['items']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- smart tag. ?>

<?php if ( '' !== $pgfw_document['totals'] ) : ?>
	<div class="pgfw-totals-wrap"><?php echo $pgfw_document['totals']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- smart tag. ?></div>
<?php endif; ?>

<?php if ( '' !== $pgfw_document['note'] ) : ?>
	<div class="pgfw-note"><?php echo wp_kses_post( $pgfw_document['note'] ); ?></div>
<?php endif; ?>
</body>
</html>
