<?php
/**
 * In-memory form adapter for tests.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Dummy adapter: forms and entries live in properties; submit() simulates a plugin hook.
 */
class PGFW_Test_Form_Adapter extends PGFW_Form_Adapter {

	/**
	 * Active flag.
	 *
	 * @var bool
	 */
	public $active = true;

	/**
	 * Number of hook_submission() calls.
	 *
	 * @var int
	 */
	public $hooked = 0;

	/**
	 * Stored entries by ID.
	 *
	 * @var array
	 */
	public $stored = array();

	/**
	 * Adapter ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'test';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return 'Test Forms';
	}

	/**
	 * Active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return $this->active;
	}

	/**
	 * Forms.
	 *
	 * @return array
	 */
	public function get_forms() {
		return array( 7 => 'Contact' );
	}

	/**
	 * Fields.
	 *
	 * @param int|string $form_id Form ID.
	 * @return array
	 */
	public function get_fields( $form_id ) {
		if ( 7 !== (int) $form_id ) {
			return array();
		}
		return array(
			'your-name'  => array(
				'label' => 'Your name',
				'type'  => 'text',
			),
			'your-email' => array(
				'label' => 'Email',
				'type'  => 'email',
			),
			'topics'     => array(
				'label' => 'Topics',
				'type'  => 'checkbox',
			),
		);
	}

	/**
	 * Entry.
	 *
	 * @param mixed $entry_ref Entry ID.
	 * @return array|null
	 */
	public function get_entry( $entry_ref ) {
		return isset( $this->stored[ $entry_ref ] ) ? $this->normalise_entry( $this->stored[ $entry_ref ]['form_id'], $this->stored[ $entry_ref ] ) : null;
	}

	/**
	 * Hook.
	 */
	public function hook_submission() {
		++$this->hooked;
	}

	/**
	 * Simulate a submission.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $fields  Values.
	 * @param int   $entry_id Entry ID.
	 * @return array
	 */
	public function submit( $form_id, array $fields, $entry_id = 0 ) {
		$entry = array(
			'form_id'  => $form_id,
			'entry_id' => $entry_id ? $entry_id : '',
			'fields'   => $fields,
		);
		if ( $entry_id ) {
			$this->stored[ $entry_id ] = $entry;
		}
		return $this->handle_submission( $form_id, $entry );
	}
}
