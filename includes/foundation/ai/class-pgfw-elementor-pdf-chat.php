<?php
/**
 * Elementor widget: Chat with PDF.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor widget showing the question box of a flipbook or PDF.
 */
class PGFW_Elementor_PDF_Chat extends \Elementor\Widget_Base {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'pgfw_pdf_chat';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Chat with PDF', 'pdf-generator-for-wp' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-comments';
	}

	/**
	 * Categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'wps_pdf_widgets' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Document', 'pdf-generator-for-wp' ) ) );
		$this->add_control(
			'document',
			array(
				'label'       => __( 'Flipbook or PDF', 'pdf-generator-for-wp' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'options'     => array( '' => __( '— Select —', 'pdf-generator-for-wp' ) ) + PGFW_AI_Chat::documents(),
				'description' => __( 'Only documents with "Let visitors ask questions" turned on are listed.', 'pdf-generator-for-wp' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render() {
		$id = (int) $this->get_settings_for_display( 'document' );
		echo $id ? PGFW_AI_Chat::widget( $id ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in widget().
	}
}
