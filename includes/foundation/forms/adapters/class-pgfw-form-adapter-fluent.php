<?php
/**
 * Fluent Forms adapter.
 *
 * Entries come from fluentform/submission_inserted at priority 5 (Fluent Forms sends its
 * notifications on the same hook at priority 10). PDFs are attached through
 * fluentform/email_attachments.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms/adapters
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fluent Forms adapter.
 */
class PGFW_Form_Adapter_Fluent extends PGFW_Form_Adapter {

	/**
	 * Elements that hold no user input.
	 *
	 * @var string[]
	 */
	const SKIP_TYPES = array( 'custom_html', 'section_break', 'form_step', 'recaptcha', 'hcaptcha', 'turnstile', 'shortcode', 'action_hook', 'custom_submit_button' );

	/**
	 * Adapter ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'fluentforms';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return 'Fluent Forms';
	}

	/**
	 * Whether Fluent Forms is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return defined( 'FLUENTFORM' ) && function_exists( 'wpFluent' );
	}

	/**
	 * Forms.
	 *
	 * @return array
	 */
	public function get_forms() {
		$forms = array();
		$rows  = wpFluent()->table( 'fluentform_forms' )->select( array( 'id', 'title' ) )->orderBy( 'title' )->get();
		foreach ( is_iterable( $rows ) ? $rows : array() as $form ) {
			$form = (object) $form;
			if ( isset( $form->id ) ) {
				$forms[ (string) $form->id ] = isset( $form->title ) ? (string) $form->title : '#' . $form->id;
			}
		}
		return $forms;
	}

	/**
	 * Fields of a form (top-level input names).
	 *
	 * @param int|string $form_id Form ID.
	 * @return array
	 */
	public function get_fields( $form_id ) {
		$form = wpFluent()->table( 'fluentform_forms' )->find( (int) $form_id );
		if ( ! $form || ! class_exists( '\FluentForm\App\Modules\Form\FormFieldsParser' ) ) {
			return array();
		}
		$fields = array();
		foreach ( (array) \FluentForm\App\Modules\Form\FormFieldsParser::getEntryInputs( $form, array( 'admin_label', 'element' ) ) as $name => $input ) {
			$type = isset( $input['element'] ) ? (string) $input['element'] : 'text';
			if ( in_array( $type, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$fields[ (string) $name ] = array(
				'label' => ! empty( $input['admin_label'] ) ? (string) $input['admin_label'] : (string) $name,
				'type'  => $type,
			);
		}
		return $fields;
	}

	/**
	 * Stored entry.
	 *
	 * @param mixed $entry_ref Submission ID.
	 * @return array|null
	 */
	public function get_entry( $entry_ref ) {
		$submission = wpFluent()->table( 'fluentform_submissions' )->find( absint( $entry_ref ) );
		if ( ! $submission || empty( $submission->form_id ) ) {
			return null;
		}
		$data = json_decode( (string) $submission->response, true );
		return $this->normalise_entry(
			$submission->form_id,
			$this->entry_data( $submission->id, $submission->form_id, is_array( $data ) ? $data : array(), $submission )
		);
	}

	/**
	 * Hook the submission (before notifications).
	 */
	public function hook_submission() {
		add_action( 'fluentform/submission_inserted', array( $this, 'on_submission_inserted' ), 5, 3 );
	}

	/**
	 * Hook the notification emails.
	 */
	public function hook_notifications() {
		add_filter( 'fluentform/email_attachments', array( $this, 'add_attachments' ), 10, 5 );
	}

	/**
	 * Submission inserted.
	 *
	 * @param int    $insert_id Submission ID.
	 * @param array  $form_data Posted data.
	 * @param object $form      Form.
	 * @return void
	 */
	public function on_submission_inserted( $insert_id, $form_data, $form ) {
		if ( ! is_object( $form ) || empty( $form->id ) ) {
			return;
		}
		$this->handle_submission( $form->id, $this->entry_data( $insert_id, $form->id, (array) $form_data ) );
	}

	/**
	 * Entry data from posted data.
	 *
	 * @param int         $entry_id   Submission ID.
	 * @param int         $form_id    Form ID.
	 * @param array       $data       Posted data (name => value).
	 * @param object|null $submission Stored submission row.
	 * @return array
	 */
	private function entry_data( $entry_id, $form_id, array $data, $submission = null ) {
		$fields = array();
		foreach ( $data as $name => $value ) {
			if ( 0 === strpos( (string) $name, '_' ) ) {
				continue;
			}
			$fields[ $name ] = array(
				'value' => $this->flatten( $value, $name ),
			);
		}
		return array(
			'entry_id' => $entry_id ? (string) $entry_id : '',
			'date'     => ( $submission && ! empty( $submission->created_at ) ) ? get_gmt_from_date( $submission->created_at ) : '',
			'user_id'  => ( $submission && isset( $submission->user_id ) ) ? (int) $submission->user_id : get_current_user_id(),
			'fields'   => $fields,
			'meta'     => array(
				'remote_ip'  => ( $submission && isset( $submission->ip ) ) ? (string) $submission->ip : '',
				'source_url' => ( $submission && isset( $submission->source_url ) ) ? (string) $submission->source_url : '',
			),
		);
	}

	/**
	 * Name fields (first/middle/last) are joined with spaces; other arrays stay lists.
	 *
	 * @param mixed  $value Value.
	 * @param string $name  Input name.
	 * @return mixed
	 */
	private function flatten( $value, $name ) {
		if ( is_array( $value ) && ( 'names' === $name || 0 === strpos( (string) $name, 'names_' ) ) ) {
			return implode( ' ', array_filter( array_map( 'strval', $value ), 'strlen' ) );
		}
		return $value;
	}

	/**
	 * Attach PDFs to a Fluent Forms notification.
	 *
	 * @param array  $attachments Attachments.
	 * @param array  $email_data  Notification settings.
	 * @param array  $form_data   Posted data.
	 * @param object $entry       Submission.
	 * @param object $form        Form.
	 * @return array
	 */
	public function add_attachments( $attachments, $email_data = array(), $form_data = array(), $entry = null, $form = null ) {
		if ( ! is_object( $form ) || empty( $form->id ) ) {
			return $attachments;
		}
		$context = array(
			'notification' => isset( $email_data['name'] ) ? (string) $email_data['name'] : '',
			'entry_id'     => ( is_object( $entry ) && ! empty( $entry->id ) ) ? (string) $entry->id : '',
		);
		return $this->merge_attachments( $attachments, $form->id, $context );
	}
}
