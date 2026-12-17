<?php
/**
 * Gravity Forms adapter.
 *
 * Entries come from gform_entry_created, which runs before notifications are sent.
 * PDFs are attached through gform_notification.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms/adapters
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gravity Forms adapter.
 */
class PGFW_Form_Adapter_Gravity extends PGFW_Form_Adapter {

	/**
	 * Field types that hold no user input.
	 *
	 * @var string[]
	 */
	const SKIP_TYPES = array( 'page', 'section', 'html', 'captcha', 'honeypot' );

	/**
	 * Field types whose inputs are a list of choices (joined with commas).
	 *
	 * @var string[]
	 */
	const LIST_TYPES = array( 'checkbox', 'multiselect', 'consent' );

	/**
	 * Adapter ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'gravityforms';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return 'Gravity Forms';
	}

	/**
	 * Whether Gravity Forms is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return class_exists( 'GFAPI' );
	}

	/**
	 * Forms.
	 *
	 * @return array
	 */
	public function get_forms() {
		$forms = array();
		foreach ( (array) GFAPI::get_forms() as $form ) {
			$forms[ (string) $form['id'] ] = (string) $form['title'];
		}
		return $forms;
	}

	/**
	 * Fields of a form.
	 *
	 * @param int|string $form_id Form ID.
	 * @return array
	 */
	public function get_fields( $form_id ) {
		$form = GFAPI::get_form( (int) $form_id );
		return is_array( $form ) ? $this->fields_from_form( $form ) : array();
	}

	/**
	 * Stored entry.
	 *
	 * @param mixed $entry_ref Entry ID.
	 * @return array|null
	 */
	public function get_entry( $entry_ref ) {
		$entry = GFAPI::get_entry( absint( $entry_ref ) );
		if ( ! is_array( $entry ) || empty( $entry['form_id'] ) ) {
			return null;
		}
		$form = GFAPI::get_form( (int) $entry['form_id'] );
		return is_array( $form ) ? $this->normalise_entry( $form['id'], $this->entry_from_gravity( $entry, $form ) ) : null;
	}

	/**
	 * Hook the submission.
	 */
	public function hook_submission() {
		add_action( 'gform_entry_created', array( $this, 'on_entry_created' ), 10, 2 );
	}

	/**
	 * Hook notifications.
	 */
	public function hook_notifications() {
		add_filter( 'gform_notification', array( $this, 'add_attachments' ), 10, 3 );
	}

	/**
	 * Entry created.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 * @return void
	 */
	public function on_entry_created( $entry, $form ) {
		if ( ! is_array( $entry ) || ! is_array( $form ) || empty( $form['id'] ) ) {
			return;
		}
		$this->handle_submission( $form['id'], $this->entry_from_gravity( $entry, $form ) );
	}

	/**
	 * Gravity entry to entry data.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 * @return array
	 */
	public function entry_from_gravity( array $entry, array $form ) {
		$fields = array();
		foreach ( isset( $form['fields'] ) ? (array) $form['fields'] : array() as $field ) {
			$id   = (string) $this->prop( $field, 'id' );
			$type = (string) $this->prop( $field, 'type' );
			if ( '' === $id || in_array( $type, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$fields[ $id ] = array(
				'value' => $this->field_value( $field, $entry ),
				'label' => $this->field_label( $field ),
				'type'  => $type,
			);
		}

		return array(
			'entry_id' => isset( $entry['id'] ) ? (string) $entry['id'] : '',
			'date'     => isset( $entry['date_created'] ) ? (string) $entry['date_created'] : '',
			'user_id'  => isset( $entry['created_by'] ) ? (int) $entry['created_by'] : 0,
			'fields'   => $fields,
			'meta'     => array(
				'remote_ip'  => isset( $entry['ip'] ) ? (string) $entry['ip'] : '',
				'source_url' => isset( $entry['source_url'] ) ? (string) $entry['source_url'] : '',
			),
		);
	}

	/**
	 * Attach PDFs to a notification.
	 *
	 * @param array $notification Notification.
	 * @param array $form         Form.
	 * @param array $entry        Entry.
	 * @return array
	 */
	public function add_attachments( $notification, $form = array(), $entry = array() ) {
		if ( empty( $form['id'] ) ) {
			return $notification;
		}
		$context = array(
			'notification' => isset( $notification['id'] ) ? (string) $notification['id'] : '',
			'entry_id'     => isset( $entry['id'] ) ? (string) $entry['id'] : '',
		);
		$notification['attachments'] = $this->merge_attachments(
			isset( $notification['attachments'] ) ? $notification['attachments'] : array(),
			$form['id'],
			$context
		);
		return $notification;
	}

	/**
	 * Fields of a form array.
	 *
	 * @param array $form Form.
	 * @return array
	 */
	private function fields_from_form( array $form ) {
		$fields = array();
		foreach ( isset( $form['fields'] ) ? (array) $form['fields'] : array() as $field ) {
			$id   = (string) $this->prop( $field, 'id' );
			$type = (string) $this->prop( $field, 'type' );
			if ( '' === $id || in_array( $type, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$fields[ $id ] = array(
				'label' => $this->field_label( $field ),
				'type'  => $type,
			);
		}
		return $fields;
	}

	/**
	 * Value of a field in an entry; multi-input fields (name, address, checkbox) are combined.
	 *
	 * @param object|array $field Field.
	 * @param array        $entry Entry.
	 * @return string|array
	 */
	private function field_value( $field, array $entry ) {
		$inputs = $this->prop( $field, 'inputs' );
		if ( ! is_array( $inputs ) || empty( $inputs ) ) {
			$id = (string) $this->prop( $field, 'id' );
			return isset( $entry[ $id ] ) ? $entry[ $id ] : '';
		}
		$values = array();
		foreach ( $inputs as $input ) {
			$input_id = isset( $input['id'] ) ? (string) $input['id'] : '';
			if ( '' !== $input_id && isset( $entry[ $input_id ] ) && '' !== (string) $entry[ $input_id ] ) {
				$values[] = (string) $entry[ $input_id ];
			}
		}
		return in_array( (string) $this->prop( $field, 'type' ), self::LIST_TYPES, true ) ? $values : implode( ' ', $values );
	}

	/**
	 * Admin label if set, otherwise the label.
	 *
	 * @param object|array $field Field.
	 * @return string
	 */
	private function field_label( $field ) {
		$label = (string) $this->prop( $field, 'label' );
		return '' !== $label ? $label : (string) $this->prop( $field, 'adminLabel' );
	}

	/**
	 * Read a property of a GF_Field object or array.
	 *
	 * @param object|array $field Field.
	 * @param string       $key   Property.
	 * @return mixed
	 */
	private function prop( $field, $key ) {
		if ( is_array( $field ) ) {
			return isset( $field[ $key ] ) ? $field[ $key ] : null;
		}
		return isset( $field->$key ) ? $field->$key : null;
	}
}
