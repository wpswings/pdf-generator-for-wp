<?php
/**
 * Forminator adapter.
 *
 * Entries come from forminator_custom_form_submit_before_set_fields (entry saved, mails
 * not sent yet). PDFs are attached through forminator_custom_form_mail_attachment.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms/adapters
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Forminator adapter.
 */
class PGFW_Form_Adapter_Forminator extends PGFW_Form_Adapter {

	/**
	 * Field types that hold no user input.
	 *
	 * @var string[]
	 */
	const SKIP_TYPES = array( 'html', 'section', 'page-break', 'captcha', 'gdprcheckbox' );

	/**
	 * Adapter ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'forminator';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return 'Forminator';
	}

	/**
	 * Whether Forminator is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return class_exists( 'Forminator_API' );
	}

	/**
	 * Forms.
	 *
	 * @return array
	 */
	public function get_forms() {
		$forms = array();
		foreach ( (array) Forminator_API::get_forms( null, 1, 500 ) as $model ) {
			if ( is_object( $model ) && ! empty( $model->id ) ) {
				$forms[ (string) $model->id ] = $this->form_title( $model );
			}
		}
		return $forms;
	}

	/**
	 * Fields.
	 *
	 * @param int|string $form_id Form ID.
	 * @return array
	 */
	public function get_fields( $form_id ) {
		$fields = Forminator_API::get_form_fields( (int) $form_id );
		if ( ! is_array( $fields ) ) {
			return array();
		}
		$out = array();
		foreach ( $fields as $field ) {
			$type = (string) $field->__get( 'type' );
			if ( empty( $field->slug ) || in_array( $type, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$out[ (string) $field->slug ] = array(
				'label' => (string) $field->get_label_for_entry(),
				'type'  => $type,
			);
		}
		return $out;
	}

	/**
	 * Stored entry.
	 *
	 * @param mixed $entry_ref Entry ID.
	 * @return array|null
	 */
	public function get_entry( $entry_ref ) {
		if ( ! class_exists( 'Forminator_Form_Entry_Model' ) ) {
			return null;
		}
		$entry = new Forminator_Form_Entry_Model( absint( $entry_ref ) );
		if ( empty( $entry->entry_id ) || empty( $entry->form_id ) ) {
			return null;
		}
		$data = array();
		foreach ( (array) $entry->meta_data as $slug => $meta ) {
			$data[] = array(
				'name'  => $slug,
				'value' => isset( $meta['value'] ) ? $meta['value'] : '',
			);
		}
		return $this->normalise_entry( $entry->form_id, $this->entry_data( $entry, $data ) );
	}

	/**
	 * Hook the submission.
	 */
	public function hook_submission() {
		add_action( 'forminator_custom_form_submit_before_set_fields', array( $this, 'on_before_set_fields' ), 10, 3 );
	}

	/**
	 * Hook the mails.
	 */
	public function hook_notifications() {
		add_filter( 'forminator_custom_form_mail_attachment', array( $this, 'add_attachments' ), 10, 3 );
	}

	/**
	 * Entry about to be stored.
	 *
	 * @param Forminator_Form_Entry_Model $entry      Entry.
	 * @param int                         $form_id    Form ID.
	 * @param array                       $field_data Field data (list of name/value).
	 * @return void
	 */
	public function on_before_set_fields( $entry, $form_id, $field_data ) {
		if ( ! $form_id ) {
			return;
		}
		$this->handle_submission( $form_id, $this->entry_data( $entry, (array) $field_data ) );
	}

	/**
	 * Entry data.
	 *
	 * @param object $entry      Entry model.
	 * @param array  $field_data List of array( name, value ).
	 * @return array
	 */
	private function entry_data( $entry, array $field_data ) {
		$fields = array();
		foreach ( $field_data as $item ) {
			if ( empty( $item['name'] ) || 0 === strpos( (string) $item['name'], '_' ) ) {
				continue;
			}
			$fields[ $item['name'] ] = array(
				'value' => $this->flatten( isset( $item['value'] ) ? $item['value'] : '' ),
			);
		}
		return array(
			'entry_id' => ( is_object( $entry ) && ! empty( $entry->entry_id ) ) ? (string) $entry->entry_id : '',
			'date'     => ( is_object( $entry ) && ! empty( $entry->date_created_sql ) ) ? get_gmt_from_date( $entry->date_created_sql ) : '',
			'fields'   => $fields,
		);
	}

	/**
	 * Name and address values are arrays of parts: join them with spaces / commas.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private function flatten( $value ) {
		if ( ! is_array( $value ) || array_values( $value ) === $value ) {
			return $value;
		}
		$parts = array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' );
		$keys  = array_keys( $value );
		$glue  = ( array_intersect( $keys, array( 'first-name', 'last-name', 'middle-name', 'prefix' ) ) ) ? ' ' : ', ';
		return implode( $glue, $parts );
	}

	/**
	 * Attach PDFs.
	 *
	 * @param array  $attachment  Attachments.
	 * @param object $custom_form Form model.
	 * @param object $entry       Entry model.
	 * @return array
	 */
	public function add_attachments( $attachment, $custom_form = null, $entry = null ) {
		if ( ! is_object( $custom_form ) || empty( $custom_form->id ) ) {
			return $attachment;
		}
		$context = array(
			'entry_id' => ( is_object( $entry ) && ! empty( $entry->entry_id ) ) ? (string) $entry->entry_id : '',
		);
		return $this->merge_attachments( $attachment, $custom_form->id, $context );
	}

	/**
	 * Form title from the model.
	 *
	 * @param object $model Form model.
	 * @return string
	 */
	private function form_title( $model ) {
		if ( ! empty( $model->settings['formName'] ) ) {
			return (string) $model->settings['formName'];
		}
		return ! empty( $model->name ) ? (string) $model->name : '#' . $model->id;
	}
}
