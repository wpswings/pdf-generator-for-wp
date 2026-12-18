<?php
/**
 * Shared helpers for AI meta boxes (generate button + editable fields).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta box helpers.
 */
class PGFW_AI_Meta_Box {

	/**
	 * Enqueue the admin script.
	 *
	 * @return void
	 */
	public static function enqueue() {
		wp_enqueue_script( 'pgfw-ai-admin', plugins_url( 'assets/ai-admin.js', __FILE__ ), array(), PDF_GENERATOR_FOR_WP_VERSION, true );
	}

	/**
	 * "Generate with AI" button.
	 *
	 * @param string $action  AJAX action.
	 * @param int    $post_id Post ID.
	 * @param string $label   Label.
	 * @return void
	 */
	public static function button( $action, $post_id, $label ) {
		self::enqueue();
		$ready = PGFW_AI_Client::is_ready();
		printf(
			'<p><button type="button" class="button pgfw-ai-generate" data-action="%1$s" data-post="%2$d" data-nonce="%3$s" data-working="%4$s" data-done="%5$s" data-failed="%6$s" %7$s>%8$s</button> <span class="pgfw-ai-box-status" aria-live="polite"></span></p>',
			esc_attr( $action ),
			(int) $post_id,
			esc_attr( wp_create_nonce( $action . '_' . (int) $post_id ) ),
			esc_attr__( 'Generating…', 'pdf-generator-for-wp' ),
			esc_attr__( 'Done and saved. You can edit the text and update the post.', 'pdf-generator-for-wp' ),
			esc_attr__( 'Could not generate. Please try again.', 'pdf-generator-for-wp' ),
			$ready ? '' : 'disabled',
			esc_html( $label )
		);
		if ( ! $ready ) {
			echo '<p class="description">' . esc_html__( 'Set up AI in PDF Generator → AI to generate this.', 'pdf-generator-for-wp' ) . '</p>';
		}
	}

	/**
	 * Check an AJAX request: nonce and edit rights.
	 *
	 * @param string $action AJAX action.
	 * @return int Post ID (sends a JSON error and exits when not allowed).
	 */
	public static function check_ajax( $action ) {
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below.
		if ( ! $post_id || ! check_ajax_referer( $action . '_' . $post_id, false, false ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'pdf-generator-for-wp' ) ), 403 );
		}
		return $post_id;
	}
}
