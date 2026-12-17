<?php
/**
 * Base class for form plugin integrations (CF7, WPForms, Gravity Forms, ...).
 *
 * An adapter turns one form plugin's forms and submissions into a common shape:
 *
 *   get_forms()            array( form_id => title )
 *   get_fields( $form_id ) array( field_key => array( 'label' => ..., 'type' => ... ) )
 *   get_entry( $ref )      normalised entry (see normalise_entry())
 *   hook_submission()      hooks the plugin's "form submitted" action and calls handle_submission()
 *
 * handle_submission() fires `pgfw_form_submitted` with the normalised entry, which the
 * PDF generation (per-form settings) listens to.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form adapter base class.
 */
abstract class PGFW_Form_Adapter {

	/**
	 * Entries handled during this request, keyed by "form_id:entry_id".
	 *
	 * @var array
	 */
	protected $entries = array();

	/**
	 * Unique adapter ID, e.g. "cf7". Used in option names and smart tags.
	 *
	 * @return string
	 */
	abstract public function get_id();

	/**
	 * Human readable name of the form plugin.
	 *
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * Whether the form plugin is installed and active.
	 *
	 * @return bool
	 */
	abstract public function is_active();

	/**
	 * Forms of this plugin.
	 *
	 * @return array Form ID => title.
	 */
	abstract public function get_forms();

	/**
	 * Fields of a form.
	 *
	 * @param int|string $form_id Form ID.
	 * @return array Field key => array( 'label' => string, 'type' => string ).
	 */
	abstract public function get_fields( $form_id );

	/**
	 * Load a stored entry. Plugins that do not store entries (CF7) return null.
	 *
	 * @param mixed $entry_ref Entry ID or plugin entry object/array.
	 * @return array|null Normalised entry.
	 */
	abstract public function get_entry( $entry_ref );

	/**
	 * Hook into the plugin's submission action. Called once, only when is_active().
	 *
	 * @return void
	 */
	abstract public function hook_submission();

	/**
	 * Hook the plugin's notification email so PDFs can be attached. Optional.
	 *
	 * @return void
	 */
	public function hook_notifications() {}

	/**
	 * Called by adapters when a form is submitted.
	 *
	 * @param int|string $form_id Form ID.
	 * @param array      $entry   Normalised entry.
	 * @return array The entry, as filtered.
	 */
	public function handle_submission( $form_id, array $entry ) {
		$entry = $this->normalise_entry( $form_id, $entry );

		/**
		 * Filter a submitted form entry before PDFs are generated.
		 *
		 * @param array             $entry   Normalised entry.
		 * @param PGFW_Form_Adapter $adapter Adapter.
		 */
		$entry = (array) apply_filters( 'pgfw_form_entry', $entry, $this );

		$this->entries[ $this->entry_key( $entry['form_id'], $entry['entry_id'] ) ] = $entry;

		/**
		 * Fires after a supported form was submitted.
		 *
		 * @param array             $entry   Normalised entry.
		 * @param PGFW_Form_Adapter $adapter Adapter.
		 */
		do_action( 'pgfw_form_submitted', $entry, $this );
		do_action( 'pgfw_form_submitted_' . $this->get_id(), $entry, $this );

		return $entry;
	}

	/**
	 * Entries handled during this request.
	 *
	 * @param int|string|null $form_id Only for this form.
	 * @return array
	 */
	public function get_handled_entries( $form_id = null ) {
		if ( null === $form_id ) {
			return array_values( $this->entries );
		}
		$out = array();
		foreach ( $this->entries as $entry ) {
			if ( (string) $entry['form_id'] === (string) $form_id ) {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Last entry handled for a form during this request.
	 *
	 * @param int|string $form_id Form ID.
	 * @return array|null
	 */
	public function get_last_entry( $form_id ) {
		$entries = $this->get_handled_entries( $form_id );
		return $entries ? end( $entries ) : null;
	}

	/**
	 * PDF files to attach to a notification email of a form.
	 *
	 * Uses the last entry handled for the form in this request. PDF generation
	 * (per-form settings) adds files with the `pgfw_form_attachments` filter.
	 *
	 * @param int|string $form_id Form ID.
	 * @param array      $context Notification details from the adapter (e.g. notification ID);
	 *                            'entry_id' picks that entry instead of the last one.
	 * @return string[] Absolute file paths.
	 */
	public function get_attachments( $form_id, array $context = array() ) {
		$entry = null;
		if ( ! empty( $context['entry_id'] ) ) {
			foreach ( $this->get_handled_entries( $form_id ) as $handled ) {
				if ( (string) $handled['entry_id'] === (string) $context['entry_id'] ) {
					$entry = $handled;
				}
			}
		} else {
			$entry = $this->get_last_entry( $form_id );
		}
		if ( ! $entry ) {
			return array();
		}

		/**
		 * Files to attach to a form notification email.
		 *
		 * @param string[]          $files   Absolute paths.
		 * @param array             $entry   Normalised entry.
		 * @param PGFW_Form_Adapter $adapter Adapter.
		 * @param array             $context Notification details.
		 */
		$files = (array) apply_filters( 'pgfw_form_attachments', array(), $entry, $this, $context );

		$out = array();
		foreach ( $files as $file ) {
			if ( is_string( $file ) && '' !== $file && is_readable( $file ) ) {
				$out[] = $file;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Add attachments to a list, keeping what is already there.
	 *
	 * @param mixed      $existing Existing attachments (array or newline separated string).
	 * @param int|string $form_id  Form ID.
	 * @param array      $context  Notification details.
	 * @return array
	 */
	protected function merge_attachments( $existing, $form_id, array $context = array() ) {
		if ( is_string( $existing ) ) {
			$existing = '' === trim( $existing ) ? array() : preg_split( '/[\r\n]+/', $existing );
		}
		return array_values( array_unique( array_merge( (array) $existing, $this->get_attachments( $form_id, $context ) ) ) );
	}

	/**
	 * Bring an entry into the common shape.
	 *
	 * Keys: source (adapter ID), form_id, entry_id ('' when the plugin does not store
	 * entries), date (MySQL GMT), user_id, fields (key => label, type, value as text,
	 * raw original value) and meta (extra adapter data).
	 *
	 * @param int|string $form_id Form ID.
	 * @param array      $entry   Entry data; 'fields' may be key => value or key => array( value, label, type ).
	 * @return array
	 */
	public function normalise_entry( $form_id, array $entry ) {
		$known  = $this->safe_get_fields( $form_id );
		$fields = array();

		foreach ( isset( $entry['fields'] ) ? (array) $entry['fields'] : array() as $key => $field ) {
			$key = $this->sanitize_field_key( $key );
			if ( '' === $key ) {
				continue;
			}
			if ( ! is_array( $field ) || ! array_key_exists( 'value', $field ) ) {
				$field = array( 'value' => $field );
			}
			$type           = isset( $field['type'] ) ? $field['type'] : ( isset( $known[ $key ]['type'] ) ? $known[ $key ]['type'] : 'text' );
			$fields[ $key ] = array(
				'label' => isset( $field['label'] ) ? (string) $field['label'] : ( isset( $known[ $key ]['label'] ) ? (string) $known[ $key ]['label'] : $key ),
				'type'  => (string) $type,
				'value' => $this->format_value( $field['value'], $type ),
				'raw'   => $field['value'],
			);
		}

		return array(
			'source'   => $this->get_id(),
			'form_id'  => (string) $form_id,
			'entry_id' => isset( $entry['entry_id'] ) ? (string) $entry['entry_id'] : '',
			'date'     => isset( $entry['date'] ) ? (string) $entry['date'] : current_time( 'mysql', true ),
			'user_id'  => isset( $entry['user_id'] ) ? (int) $entry['user_id'] : get_current_user_id(),
			'fields'   => $fields,
			'meta'     => isset( $entry['meta'] ) ? (array) $entry['meta'] : array(),
		);
	}

	/**
	 * Turn a raw field value into display text.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  Field type.
	 * @return string
	 */
	public function format_value( $value, $type = 'text' ) {
		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( $value as $item ) {
				$item = $this->format_value( $item, $type );
				if ( '' !== $item ) {
					$parts[] = $item;
				}
			}
			$value = implode( ', ', $parts );
		} elseif ( is_bool( $value ) ) {
			$value = $value ? __( 'Yes', 'pdf-generator-for-wp' ) : __( 'No', 'pdf-generator-for-wp' );
		} elseif ( is_object( $value ) ) {
			$value = method_exists( $value, '__toString' ) ? (string) $value : '';
		} else {
			$value = trim( (string) $value );
		}

		/**
		 * Filter a formatted form field value.
		 *
		 * @param string            $value   Value.
		 * @param string            $type    Field type.
		 * @param PGFW_Form_Adapter $adapter Adapter.
		 */
		return (string) apply_filters( 'pgfw_form_field_value', $value, $type, $this );
	}

	/**
	 * Field keys are used inside smart tags: {form.field.KEY}.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public function sanitize_field_key( $key ) {
		return trim( preg_replace( '/[^A-Za-z0-9_\-]+/', '_', (string) $key ), '_' );
	}

	/**
	 * Fields without letting a broken form plugin stop the submission.
	 *
	 * @param int|string $form_id Form ID.
	 * @return array
	 */
	protected function safe_get_fields( $form_id ) {
		try {
			$fields = $this->get_fields( $form_id );
		} catch ( Throwable $e ) {
			$fields = array();
		}
		$out = array();
		foreach ( (array) $fields as $key => $field ) {
			$out[ $this->sanitize_field_key( $key ) ] = (array) $field;
		}
		return $out;
	}

	/**
	 * Key for the handled entries list.
	 *
	 * @param string $form_id  Form ID.
	 * @param string $entry_id Entry ID.
	 * @return string
	 */
	protected function entry_key( $form_id, $entry_id ) {
		return $form_id . ':' . ( '' === $entry_id ? count( $this->entries ) : $entry_id );
	}
}
