<?php
/**
 * Smart tags for form entries: {{form.field.KEY}}, {{form.all_fields}}, ...
 *
 * Context: 'form_entry' => normalised entry (see PGFW_Form_Adapter::normalise_entry()).
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/forms
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form smart tag resolver.
 */
class PGFW_Smart_Tag_Resolver_Form implements PGFW_Smart_Tag_Resolver {

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'form';
	}

	/**
	 * Tags.
	 *
	 * @return array
	 */
	public function get_tags() {
		return array(
			'id'         => __( 'Form ID', 'pdf-generator-for-wp' ),
			'title'      => __( 'Form title', 'pdf-generator-for-wp' ),
			'source'     => __( 'Form plugin (cf7, wpforms, gravityforms, ...)', 'pdf-generator-for-wp' ),
			'entry_id'   => __( 'Entry ID (empty when the plugin stores no entries)', 'pdf-generator-for-wp' ),
			'date'       => __( 'Submission date', 'pdf-generator-for-wp' ),
			'all_fields' => __( 'Table of all fields (HTML)', 'pdf-generator-for-wp' ),
			'field.KEY'  => __( 'Value of a field, e.g. {{form.field.your-email}}', 'pdf-generator-for-wp' ),
			'label.KEY'  => __( 'Label of a field', 'pdf-generator-for-wp' ),
			'image.KEY'  => __( 'Image / signature field as an image (HTML)', 'pdf-generator-for-wp' ),
			'meta.KEY'   => __( 'Submission meta: remote_ip, source_url, ...', 'pdf-generator-for-wp' ),
		);
	}

	/**
	 * Resolve.
	 *
	 * @param string $key     Key.
	 * @param array  $context Context.
	 * @return string|null
	 */
	public function resolve( $key, array $context ) {
		$entry = isset( $context['form_entry'] ) && is_array( $context['form_entry'] ) ? $context['form_entry'] : null;
		if ( ! $entry ) {
			return null;
		}
		$fields = isset( $entry['fields'] ) ? (array) $entry['fields'] : array();

		if ( 0 === strpos( $key, 'field.' ) ) {
			$field = $this->find_field( $fields, substr( $key, 6 ) );
			return $field ? (string) $field['value'] : '';
		}
		if ( 0 === strpos( $key, 'image.' ) ) {
			$field = $this->find_field( $fields, substr( $key, 6 ) );
			return $field ? $this->images( (string) $field['value'] ) : '';
		}
		if ( 0 === strpos( $key, 'label.' ) ) {
			$field = $this->find_field( $fields, substr( $key, 6 ) );
			return $field ? (string) $field['label'] : '';
		}
		if ( 0 === strpos( $key, 'meta.' ) ) {
			$meta_key = substr( $key, 5 );
			return isset( $entry['meta'][ $meta_key ] ) && is_scalar( $entry['meta'][ $meta_key ] ) ? (string) $entry['meta'][ $meta_key ] : '';
		}

		switch ( $key ) {
			case 'id':
				return (string) $entry['form_id'];
			case 'title':
				return isset( $entry['meta']['form_title'] ) ? (string) $entry['meta']['form_title'] : '';
			case 'source':
				return (string) $entry['source'];
			case 'entry_id':
				return (string) $entry['entry_id'];
			case 'date':
				$timestamp = strtotime( $entry['date'] . ' UTC' );
				return $timestamp ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) : '';
			case 'all_fields':
				return $this->all_fields( $fields );
		}
		return null;
	}

	/**
	 * HTML keys.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is_html( $key ) {
		return 'all_fields' === $key || 0 === strpos( $key, 'image.' );
	}

	/**
	 * <img> tags for image/signature URLs or data URLs in a field value.
	 *
	 * @param string $value Field value (one or more, comma or newline separated).
	 * @return string
	 */
	private function images( $value ) {
		$html = '';
		foreach ( preg_split( '/[\r\n,]+(?=\s*(?:https?:|data:|\/\/))/', $value ) as $src ) {
			$src = class_exists( 'PGFW_Builder_Fields' ) ? PGFW_Builder_Fields::sanitize_image_source( $src ) : esc_url_raw( trim( $src ) );
			if ( '' !== $src ) {
				$html .= '<img src="' . esc_attr( $src ) . '" alt="" style="max-width:100%;max-height:120px;" />';
			}
		}
		return $html;
	}

	/**
	 * Field by key; smart tag keys are case-insensitive.
	 *
	 * @param array  $fields Fields.
	 * @param string $key    Key.
	 * @return array|null
	 */
	private function find_field( array $fields, $key ) {
		if ( isset( $fields[ $key ] ) ) {
			return $fields[ $key ];
		}
		foreach ( $fields as $field_key => $field ) {
			if ( 0 === strcasecmp( (string) $field_key, $key ) ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * All fields as a two-column table (empty values skipped).
	 *
	 * @param array $fields Fields.
	 * @return string
	 */
	private function all_fields( array $fields ) {
		$rows = '';
		foreach ( $fields as $field ) {
			if ( '' === (string) $field['value'] || ! empty( $field['alias'] ) ) {
				continue;
			}
			$rows .= '<tr><th style="text-align:left;vertical-align:top;width:35%;padding:6px;border-bottom:1px solid #eee;">' . esc_html( $field['label'] ) . '</th>'
				. '<td style="padding:6px;border-bottom:1px solid #eee;">' . nl2br( esc_html( $field['value'] ) ) . '</td></tr>';
		}

		/**
		 * Filter the {{form.all_fields}} table.
		 *
		 * @param string $html   Table HTML.
		 * @param array  $fields Entry fields.
		 */
		return (string) apply_filters( 'pgfw_form_all_fields_html', '<table class="pgfw-form-fields" style="width:100%;border-collapse:collapse;">' . $rows . '</table>', $fields );
	}
}
