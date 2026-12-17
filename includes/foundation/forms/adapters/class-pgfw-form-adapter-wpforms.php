<?php
/**
 * WPForms (Lite and Pro) adapter.
 *
 * Entries are taken from wpforms_process_entry_saved, which runs right before the
 * notification emails. PDFs are attached through wpforms_emails_send_email_data
 * (current emails) and wpforms_email_attachments (legacy emails).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms/adapters
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPForms adapter.
 */
class PGFW_Form_Adapter_WPForms extends PGFW_Form_Adapter {

	/**
	 * Field types that hold no user input.
	 *
	 * @var string[]
	 */
	const SKIP_TYPES = array( 'divider', 'html', 'pagebreak', 'captcha', 'content', 'layout', 'repeater', 'internal-information', 'entry-preview' );

	/**
	 * Adapter ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'wpforms';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return 'WPForms';
	}

	/**
	 * Whether WPForms is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return function_exists( 'wpforms' );
	}

	/**
	 * Forms.
	 *
	 * @return array
	 */
	public function get_forms() {
		$forms = array();
		$posts = wpforms()->obj( 'form' )->get(
			'',
			array(
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		foreach ( (array) $posts as $post ) {
			$forms[ (string) $post->ID ] = $post->post_title;
		}
		return $forms;
	}

	/**
	 * Fields from the form data.
	 *
	 * @param int|string $form_id Form ID.
	 * @return array
	 */
	public function get_fields( $form_id ) {
		$form_data = wpforms()->obj( 'form' )->get( (int) $form_id, array( 'content_only' => true ) );
		$fields    = array();
		foreach ( isset( $form_data['fields'] ) ? (array) $form_data['fields'] : array() as $field ) {
			$type = isset( $field['type'] ) ? (string) $field['type'] : 'text';
			if ( ! isset( $field['id'] ) || in_array( $type, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$fields[ (string) $field['id'] ] = array(
				'label' => isset( $field['label'] ) && '' !== $field['label'] ? (string) $field['label'] : (string) $field['id'],
				'type'  => $type,
			);
		}
		return $fields;
	}

	/**
	 * Stored entry (WPForms Pro saves entries; Lite returns null).
	 *
	 * @param mixed $entry_ref Entry ID.
	 * @return array|null
	 */
	public function get_entry( $entry_ref ) {
		$handler = wpforms()->obj( 'entry' );
		if ( ! $handler || ! method_exists( $handler, 'get' ) ) {
			return null;
		}
		$entry = $handler->get( absint( $entry_ref ) );
		if ( empty( $entry ) || empty( $entry->form_id ) ) {
			return null;
		}
		$fields = json_decode( (string) $entry->fields, true );
		return $this->normalise_entry(
			$entry->form_id,
			array(
				'entry_id' => $entry->entry_id,
				'date'     => isset( $entry->date ) ? $entry->date : '',
				'user_id'  => isset( $entry->user_id ) ? $entry->user_id : 0,
				'fields'   => $this->fields_from_wpforms( is_array( $fields ) ? $fields : array() ),
			)
		);
	}

	/**
	 * Hook the submission.
	 */
	public function hook_submission() {
		add_action( 'wpforms_process_entry_saved', array( $this, 'on_entry_saved' ), 10, 4 );
	}

	/**
	 * Hook the emails.
	 */
	public function hook_notifications() {
		add_filter( 'wpforms_emails_send_email_data', array( $this, 'add_attachments' ), 10, 2 );
		add_filter( 'wpforms_email_attachments', array( $this, 'add_legacy_attachments' ), 10, 2 );
	}

	/**
	 * Entry saved (runs before notifications).
	 *
	 * @param array $fields    Processed fields.
	 * @param array $entry     Raw submission.
	 * @param array $form_data Form data.
	 * @param int   $entry_id  Entry ID (0 in Lite).
	 * @return void
	 */
	public function on_entry_saved( $fields, $entry, $form_data, $entry_id = 0 ) {
		if ( empty( $form_data['id'] ) ) {
			return;
		}
		$this->handle_submission(
			$form_data['id'],
			array(
				'entry_id' => $entry_id ? (string) $entry_id : '',
				'fields'   => $this->fields_from_wpforms( (array) $fields ),
			)
		);
	}

	/**
	 * Processed WPForms fields to entry fields.
	 *
	 * @param array $fields WPForms fields (id => name, value, type).
	 * @return array
	 */
	public function fields_from_wpforms( array $fields ) {
		$out = array();
		foreach ( $fields as $id => $field ) {
			$field = (array) $field;
			$type  = isset( $field['type'] ) ? (string) $field['type'] : 'text';
			if ( in_array( $type, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$key         = isset( $field['id'] ) ? (string) $field['id'] : (string) $id;
			$out[ $key ] = array(
				'value' => isset( $field['value'] ) ? $field['value'] : '',
				'label' => isset( $field['name'] ) && '' !== $field['name'] ? (string) $field['name'] : $key,
				'type'  => $type,
			);
		}
		return $out;
	}

	/**
	 * Attach PDFs to current WPForms notifications.
	 *
	 * @param array  $data          Email data (to, subject, message, headers, attachments).
	 * @param object $notifications WPForms\Emails\Notifications.
	 * @return array
	 */
	public function add_attachments( $data, $notifications = null ) {
		$form_id = $this->form_id_from( $notifications );
		if ( ! $form_id ) {
			return $data;
		}
		$data['attachments'] = $this->merge_attachments(
			isset( $data['attachments'] ) ? $data['attachments'] : array(),
			$form_id,
			$this->context_from( $notifications )
		);
		return $data;
	}

	/**
	 * Attach PDFs to legacy WPForms emails.
	 *
	 * @param array  $attachments Attachments.
	 * @param object $emails      WPForms_WP_Emails.
	 * @return array
	 */
	public function add_legacy_attachments( $attachments, $emails = null ) {
		$form_id = $this->form_id_from( $emails );
		return $form_id ? $this->merge_attachments( $attachments, $form_id, $this->context_from( $emails ) ) : $attachments;
	}

	/**
	 * Form ID from a WPForms email object.
	 *
	 * @param object|null $email Email object.
	 * @return int
	 */
	private function form_id_from( $email ) {
		return ( is_object( $email ) && isset( $email->form_data['id'] ) ) ? absint( $email->form_data['id'] ) : 0;
	}

	/**
	 * Notification context from a WPForms email object.
	 *
	 * @param object|null $email Email object.
	 * @return array
	 */
	private function context_from( $email ) {
		$context = array();
		if ( is_object( $email ) && ! empty( $email->entry_id ) ) {
			$context['entry_id'] = (string) $email->entry_id;
		}
		if ( is_object( $email ) && isset( $email->notification_id ) ) {
			$context['notification'] = (string) $email->notification_id;
		}
		return $context;
	}
}
