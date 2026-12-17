<?php
/**
 * Contact Form 7 adapter.
 *
 * CF7 does not store entries, so the entry comes from the current WPCF7_Submission
 * (hook: wpcf7_before_send_mail, which runs before the mails are built). PDFs are
 * attached through wpcf7_mail_components.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms/adapters
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CF7 adapter.
 */
class PGFW_Form_Adapter_CF7 extends PGFW_Form_Adapter {

	/**
	 * Form tag types that hold no user input.
	 *
	 * @var string[]
	 */
	const SKIP_TYPES = array( 'submit', 'response', 'recaptcha', 'quiz', 'hidden_honeypot', 'honeypot', 'stripe', '' );

	/**
	 * Adapter ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'cf7';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return 'Contact Form 7';
	}

	/**
	 * Whether CF7 is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return class_exists( 'WPCF7_ContactForm' ) && class_exists( 'WPCF7_Submission' );
	}

	/**
	 * Forms.
	 *
	 * @return array
	 */
	public function get_forms() {
		$forms = array();
		foreach ( WPCF7_ContactForm::find( array( 'posts_per_page' => -1 ) ) as $form ) {
			$forms[ (string) $form->id() ] = $form->title();
		}
		return $forms;
	}

	/**
	 * Fields from the form tags.
	 *
	 * @param int|string $form_id Form ID.
	 * @return array
	 */
	public function get_fields( $form_id ) {
		$form = WPCF7_ContactForm::get_instance( (int) $form_id );
		if ( ! $form ) {
			return array();
		}
		$fields = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			if ( '' === (string) $tag->name || in_array( (string) $tag->basetype, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$fields[ $tag->name ] = array(
				'label' => $this->humanize( $tag->name ),
				'type'  => (string) $tag->basetype,
			);
		}
		return $fields;
	}

	/**
	 * CF7 does not store entries.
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
		add_action( 'wpcf7_before_send_mail', array( $this, 'on_before_send_mail' ), 10, 3 );
	}

	/**
	 * Hook the mail.
	 */
	public function hook_notifications() {
		add_filter( 'wpcf7_mail_components', array( $this, 'add_attachments' ), 10, 3 );
	}

	/**
	 * Build the entry from the submission.
	 *
	 * @param WPCF7_ContactForm     $contact_form Form.
	 * @param bool                  $abort        Abort flag (unused).
	 * @param WPCF7_Submission|null $submission   Submission.
	 * @return void
	 */
	public function on_before_send_mail( $contact_form, $abort = false, $submission = null ) {
		if ( ! $submission instanceof WPCF7_Submission ) {
			$submission = WPCF7_Submission::get_instance();
		}
		if ( ! $submission || ! $contact_form ) {
			return;
		}
		$this->handle_submission( $contact_form->id(), $this->entry_from_submission( $contact_form, $submission ) );
	}

	/**
	 * Entry data from a CF7 submission.
	 *
	 * @param WPCF7_ContactForm $contact_form Form.
	 * @param WPCF7_Submission  $submission   Submission.
	 * @return array
	 */
	public function entry_from_submission( $contact_form, $submission ) {
		$known  = $this->get_fields( $contact_form->id() );
		$posted = (array) $submission->get_posted_data();
		$fields = array();

		foreach ( $posted as $name => $value ) {
			if ( 0 === strpos( (string) $name, '_' ) ) {
				continue;
			}
			$fields[ $name ] = array(
				'value' => $value,
				'label' => isset( $known[ $name ] ) ? $known[ $name ]['label'] : $this->humanize( $name ),
				'type'  => isset( $known[ $name ] ) ? $known[ $name ]['type'] : 'text',
			);
		}

		foreach ( (array) $submission->uploaded_files() as $name => $paths ) {
			$fields[ $name ] = array(
				'value' => array_map( 'wp_basename', (array) $paths ),
				'label' => isset( $known[ $name ] ) ? $known[ $name ]['label'] : $this->humanize( $name ),
				'type'  => 'file',
			);
		}

		return array(
			'entry_id' => '',
			'fields'   => $fields,
			'meta'     => array(
				'remote_ip' => (string) $submission->get_meta( 'remote_ip' ),
				'url'       => (string) $submission->get_meta( 'url' ),
			),
		);
	}

	/**
	 * Attach PDFs to CF7 mail (Mail and Mail (2)).
	 *
	 * @param array             $components   Mail components.
	 * @param WPCF7_ContactForm $contact_form Form.
	 * @param WPCF7_Mail|null   $mail         Mail template.
	 * @return array
	 */
	public function add_attachments( $components, $contact_form = null, $mail = null ) {
		if ( ! $contact_form ) {
			return $components;
		}
		$context = array( 'notification' => ( $mail && method_exists( $mail, 'name' ) ) ? $mail->name() : 'mail' );

		$components['attachments'] = $this->merge_attachments(
			isset( $components['attachments'] ) ? $components['attachments'] : array(),
			$contact_form->id(),
			$context
		);
		return $components;
	}

	/**
	 * Turn "your-name" into "Your name".
	 *
	 * @param string $name Tag name.
	 * @return string
	 */
	private function humanize( $name ) {
		return ucfirst( trim( str_replace( array( '-', '_' ), ' ', preg_replace( '/^your[-_]/', '', (string) $name ) ) ) );
	}
}
