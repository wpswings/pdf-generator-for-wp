<?php
/**
 * Lead gate page (shown at the download URL when the modal did not run, e.g. without JavaScript).
 * Data: $pgfw_gate (settings, errors, title, back, posted).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/leads/views
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $pgfw_gate['settings']['title'] ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( PDF_GENERATOR_FOR_WP_DIR_URL . 'includes/foundation/leads/assets/lead-gate.css?ver=' . PDF_GENERATOR_FOR_WP_VERSION ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- standalone page without wp_head(). ?>
</head>
<body class="pgfw-lead-page">
	<div class="pgfw-lead-dialog">
		<h1><?php echo esc_html( $pgfw_gate['settings']['title'] ); ?></h1>
		<?php if ( '' !== (string) $pgfw_gate['title'] ) : ?>
			<p class="pgfw-lead-doc"><?php echo esc_html( $pgfw_gate['title'] ); ?></p>
		<?php endif; ?>
		<p class="pgfw-lead-desc"><?php echo esc_html( $pgfw_gate['settings']['description'] ); ?></p>
		<?php if ( $pgfw_gate['errors'] ) : ?>
			<div class="pgfw-lead-errors" role="alert">
				<?php foreach ( $pgfw_gate['errors'] as $pgfw_error ) : ?>
					<p><?php echo esc_html( $pgfw_error ); ?></p>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<form class="pgfw-lead-form" method="post">
			<?php include __DIR__ . '/form-fields.php'; ?>
		</form>
		<?php if ( $pgfw_gate['back'] ) : ?>
			<p class="pgfw-lead-back"><a href="<?php echo esc_url( $pgfw_gate['back'] ); ?>">&larr; <?php esc_html_e( 'Back', 'pdf-generator-for-wp' ); ?></a></p>
		<?php endif; ?>
	</div>
</body>
</html>
