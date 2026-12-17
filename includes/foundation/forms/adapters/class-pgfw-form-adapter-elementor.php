<?php
/**
 * Elementor Pro Forms adapter.
 *
 * Elementor forms live inside page content, so the form ID is the widget element ID.
 * Entries come from elementor_pro/forms/process (before the form actions run). Elementor
 * has no attachment filter, so between that hook and elementor_pro/forms/new_record
 * (after the actions) a wp_mail filter adds the PDFs to the form's emails.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms/adapters
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor Pro Forms adapter.
 */
class PGFW_Form_Adapter_Elementor extends PGFW_Form_Adapter {

	/**
	 * Field types that hold no user input.
	 *
	 * @var string[]
	 */
	const SKIP_TYPES = array( 'html', 'step', 'recaptcha', 'recaptcha_v3', 'honeypot' );

	/**
	 * Form being processed in this request (for the wp_mail filter).
	 *
	 * @var string
	 */
	private $current_form = '';

	/**
	 * Adapter ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'elementor';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return 'Elementor Forms';
	}

	/**
	 * Whether Elementor Pro (forms module) is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return defined( 'ELEMENTOR_PRO_VERSION' ) || class_exists( '\ElementorPro\Plugin' );
	}

	/**
	 * Form widgets found in Elementor content.
	 *
	 * @return array Widget ID => form name (page title).
	 */
	public function get_forms() {
		$forms = array();
		foreach ( $this->find_form_widgets() as $id => $widget ) {
			$forms[ $id ] = $widget['name'];
		}
		return $forms;
	}

	/**
	 * Fields of a form widget.
	 *
	 * @param int|string $form_id Widget element ID.
	 * @return array
	 */
	public function get_fields( $form_id ) {
		$widgets = $this->find_form_widgets( (string) $form_id );
		if ( empty( $widgets[ (string) $form_id ] ) ) {
			return array();
		}
		$fields = array();
		foreach ( $widgets[ (string) $form_id ]['fields'] as $field ) {
			$type = isset( $field['field_type'] ) ? (string) $field['field_type'] : 'text';
			$id   = isset( $field['custom_id'] ) ? (string) $field['custom_id'] : '';
			if ( '' === $id || in_array( $type, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$fields[ $id ] = array(
				'label' => ! empty( $field['field_label'] ) ? (string) $field['field_label'] : $id,
				'type'  => $type,
			);
		}
		return $fields;
	}

	/**
	 * Elementor submissions are not read back here.
	 *
	 * @param mixed $entry_ref Entry reference.
	 * @return null
	 */
	public function get_entry( $entry_ref ) {
		return null;
	}

	/**
	 * Hook the submission.
	 */
	public function hook_submission() {
		add_action( 'elementor_pro/forms/process', array( $this, 'on_process' ), 10, 2 );
	}

	/**
	 * Hook the emails sent by form actions.
	 */
	public function hook_notifications() {
		add_action( 'elementor_pro/forms/new_record', array( $this, 'end_form_mail' ), 1 );
	}

	/**
	 * Form submitted; actions (email, email 2, ...) run next.
	 *
	 * @param object $record       ElementorPro Form_Record.
	 * @param object $ajax_handler Ajax handler.
	 * @return void
	 */
	public function on_process( $record, $ajax_handler = null ) {
		if ( ! is_object( $record ) || ! method_exists( $record, 'get_form_settings' ) ) {
			return;
		}
		$form_id = (string) $record->get_form_settings( 'id' );
		if ( '' === $form_id ) {
			return;
		}
		$this->handle_submission( $form_id, $this->entry_from_record( $record ) );

		$this->current_form = $form_id;
		add_filter( 'wp_mail', array( $this, 'add_attachments' ) );
	}

	/**
	 * Form actions are done: stop adding attachments.
	 *
	 * @return void
	 */
	public function end_form_mail() {
		$this->current_form = '';
		remove_filter( 'wp_mail', array( $this, 'add_attachments' ) );
	}

	/**
	 * Entry from an Elementor form record.
	 *
	 * @param object $record Form record.
	 * @return array
	 */
	public function entry_from_record( $record ) {
		$fields = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $field ) {
			$type = isset( $field['type'] ) ? (string) $field['type'] : 'text';
			if ( in_array( $type, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$fields[ isset( $field['id'] ) ? $field['id'] : $id ] = array(
				'value' => isset( $field['value'] ) ? $field['value'] : '',
				'label' => ! empty( $field['title'] ) ? (string) $field['title'] : (string) $id,
				'type'  => $type,
			);
		}
		$meta = (array) $record->get( 'meta' );
		return array(
			'entry_id' => '',
			'fields'   => $fields,
			'meta'     => array(
				'form_name'  => (string) $record->get_form_settings( 'form_name' ),
				'remote_ip'  => isset( $meta['remote_ip']['value'] ) ? (string) $meta['remote_ip']['value'] : '',
				'source_url' => isset( $meta['page_url']['value'] ) ? (string) $meta['page_url']['value'] : '',
			),
		);
	}

	/**
	 * Add PDFs to emails sent while the form actions run.
	 *
	 * @param array $atts wp_mail arguments.
	 * @return array
	 */
	public function add_attachments( $atts ) {
		if ( '' === $this->current_form ) {
			return $atts;
		}
		$atts['attachments'] = $this->merge_attachments(
			isset( $atts['attachments'] ) ? $atts['attachments'] : array(),
			$this->current_form
		);
		return $atts;
	}

	/**
	 * Find form widgets in Elementor data.
	 *
	 * @param string $only_id Stop when this widget is found.
	 * @return array Widget ID => array( name, fields ).
	 */
	private function find_form_widgets( $only_id = '' ) {
		$posts = get_posts(
			array(
				'post_type'        => 'any',
				'post_status'      => array( 'publish', 'private', 'draft' ),
				'posts_per_page'   => 200,
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin only, limited.
					array(
						'key'     => '_elementor_data',
						'value'   => '"widgetType":"form"',
						'compare' => 'LIKE',
					),
				),
			)
		);
		$found = array();
		foreach ( $posts as $post_id ) {
			$data = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );
			$this->collect_forms( is_array( $data ) ? $data : array(), get_the_title( $post_id ), $found );
			if ( '' !== $only_id && isset( $found[ $only_id ] ) ) {
				break;
			}
		}
		return $found;
	}

	/**
	 * Walk Elementor elements and collect form widgets.
	 *
	 * @param array  $elements Elements.
	 * @param string $title    Page title.
	 * @param array  $found    Collected forms (by reference).
	 * @return void
	 */
	private function collect_forms( array $elements, $title, array &$found ) {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( isset( $element['widgetType'] ) && 'form' === $element['widgetType'] && ! empty( $element['id'] ) ) {
				$settings                         = isset( $element['settings'] ) ? (array) $element['settings'] : array();
				$found[ (string) $element['id'] ] = array(
					'name'   => trim( ( ! empty( $settings['form_name'] ) ? $settings['form_name'] : __( 'Form', 'pdf-generator-for-wp' ) ) . ' (' . $title . ')' ),
					'fields' => isset( $settings['form_fields'] ) ? (array) $settings['form_fields'] : array(),
				);
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$this->collect_forms( $element['elements'], $title, $found );
			}
		}
	}
}
