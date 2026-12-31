<?php
/**
 * AI Form Mapper: connects the field placeholders of a form PDF template to the fields of a form.
 *
 * @package    Pdf_Generator_For_Wp
 * @subpackage Pdf_Generator_For_Wp/includes/foundation/ai
 * @since      1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A template written for one form (or a generic one using {{form.field.email}}, {{form.field.name}}…) can be
 * used with any form: placeholders whose key is not a field of the form are mapped to a field. The map is
 * stored in the form's PDF settings ("field_map") and can be edited by hand; AI only suggests it.
 */
class PGFW_AI_Form_Mapper {

	/**
	 * AJAX action.
	 */
	const AJAX = 'pgfw_ai_form_map';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax' ) );
	}

	/**
	 * Template HTML for a template choice.
	 *
	 * @param string $template    default, custom or document ID.
	 * @param string $custom_html Custom HTML.
	 * @return string
	 */
	public static function template_html( $template, $custom_html ) {
		if ( 'custom' === $template ) {
			return (string) $custom_html;
		}
		if ( ctype_digit( (string) $template ) ) {
			$document = PGFW_Form_PDF::get_document( $template );
			if ( $document ) {
				return PGFW_Form_PDF::document_text( $document );
			}
			$post = get_post( (int) $template );
			return $post && class_exists( 'PGFW_Document_CPT' ) && PGFW_Document_CPT::POST_TYPE === $post->post_type ? (string) $post->post_content : '';
		}
		return '';
	}

	/**
	 * Mapping rows of a template and form.
	 *
	 * @param array $keys   Template keys => context.
	 * @param array $fields Form fields.
	 * @param array $map    Current map.
	 * @return array key, context, matched, value.
	 */
	public static function rows( array $keys, array $fields, array $map ) {
		$lower = array_change_key_case( array_fill_keys( array_map( 'strval', array_keys( $fields ) ), true ) );
		$rows  = array();
		foreach ( $keys as $key => $context ) {
			$key    = (string) $key;
			$rows[] = array(
				'key'     => $key,
				'context' => $context,
				'matched' => isset( $lower[ strtolower( $key ) ] ),
				'value'   => isset( $map[ $key ] ) && isset( $fields[ $map[ $key ] ] ) ? (string) $map[ $key ] : '',
			);
		}
		return $rows;
	}

	/**
	 * Ask the AI for a map.
	 *
	 * @param string $form_title Form title.
	 * @param array  $keys       Unmatched template keys => context.
	 * @param array  $fields     Form fields (key => label, type).
	 * @return array|WP_Error template key => form field key.
	 */
	public static function suggest( $form_title, array $keys, array $fields ) {
		if ( ! $keys ) {
			return array();
		}
		$placeholders = '';
		foreach ( $keys as $key => $context ) {
			$placeholders .= '- ' . $key . ': ' . ( '' !== $context ? $context : '-' ) . "\n";
		}
		$list = '';
		foreach ( $fields as $key => $field ) {
			$list .= '- ' . $key . ' | ' . ( isset( $field['label'] ) ? $field['label'] : '' ) . ' | ' . ( isset( $field['type'] ) ? $field['type'] : 'text' ) . "\n";
		}
		$prompt = PGFW_AI_Prompts::get(
			'form_map',
			array(
				'form'         => $form_title,
				'placeholders' => $placeholders,
				'fields'       => $list,
			)
		);
		if ( is_wp_error( $prompt ) ) {
			return $prompt;
		}
		$data = PGFW_AI_Client::complete_json(
			array_merge(
				$prompt,
				array(
					'feature'    => 'form_map',
					'max_tokens' => 3000,
				)
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$map = array();
		foreach ( isset( $data['map'] ) && is_array( $data['map'] ) ? $data['map'] : array() as $from => $to ) {
			if ( isset( $keys[ $from ] ) && is_string( $to ) && isset( $fields[ $to ] ) ) {
				$map[ (string) $from ] = $to;
			}
		}
		return $map;
	}

	/**
	 * AJAX: suggest the map of one form for the chosen template.
	 *
	 * @return void
	 */
	public static function ajax() {
		check_ajax_referer( self::AJAX );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'pdf-generator-for-wp' ) ), 403 );
		}
		$source   = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$form_id  = isset( $_POST['form_id'] ) ? sanitize_text_field( wp_unslash( $_POST['form_id'] ) ) : '';
		$template = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
		$custom   = isset( $_POST['custom_html'] ) ? wp_kses_post( wp_unslash( $_POST['custom_html'] ) ) : '';
		$adapter  = PGFW_Forms::get( $source );
		if ( ! $adapter ) {
			wp_send_json_error( array( 'message' => __( 'Form not found.', 'pdf-generator-for-wp' ) ) );
		}
		$fields = $adapter->get_fields( $form_id );
		$keys   = PGFW_Form_Settings::template_keys( self::template_html( $template, $custom ) );
		$rows   = self::rows( $keys, $fields, PGFW_Form_Settings::get( $source, $form_id )['field_map'] );
		$open   = array();
		foreach ( $rows as $row ) {
			if ( ! $row['matched'] ) {
				$open[ $row['key'] ] = $row['context'];
			}
		}
		$message = __( 'Every placeholder matches a form field. Nothing to map.', 'pdf-generator-for-wp' );
		if ( ! $keys ) {
			$message = __( 'This template has no field placeholders. Choose a document or custom HTML template that uses {{form.field.…}}.', 'pdf-generator-for-wp' );
		} elseif ( $open ) {
			$forms = $adapter->get_forms();
			$map   = self::suggest( isset( $forms[ $form_id ] ) ? (string) $forms[ $form_id ] : (string) $form_id, $open, $fields );
			if ( is_wp_error( $map ) ) {
				wp_send_json_error( array( 'message' => $map->get_error_message() ) );
			}
			foreach ( $rows as $i => $row ) {
				if ( isset( $map[ $row['key'] ] ) ) {
					$rows[ $i ]['value'] = $map[ $row['key'] ];
					$rows[ $i ]['ai']    = true;
				}
			}
			/* translators: 1: mapped placeholders, 2: placeholders to map */
			$message = sprintf( __( 'AI mapped %1$d of %2$d placeholders. Check the choices, then save the form settings.', 'pdf-generator-for-wp' ), count( $map ), count( $open ) );
		}
		$options = array();
		foreach ( $fields as $key => $field ) {
			$options[] = array(
				'key'   => (string) $key,
				'label' => isset( $field['label'] ) ? (string) $field['label'] : (string) $key,
			);
		}
		wp_send_json_success(
			array(
				'rows'    => $rows,
				'fields'  => $options,
				'message' => $message,
			)
		);
	}

	/**
	 * Mapping box for one form in the Forms tab.
	 *
	 * @param string $source  Adapter ID.
	 * @param array  $form    id, title, fields, settings.
	 * @param string $name    Input name prefix.
	 * @return void
	 */
	public static function box( $source, array $form, $name ) {
		$settings = $form['settings'];
		$keys     = PGFW_Form_Settings::template_keys( self::template_html( (string) $settings['template'], (string) $settings['custom_html'] ) );
		$rows     = self::rows( $keys, (array) $form['fields'], (array) $settings['field_map'] );
		$ready    = class_exists( 'PGFW_AI_Client' ) && PGFW_AI_Client::is_ready();
		if ( ! wp_script_is( 'pgfw-ai-form-mapper', 'enqueued' ) ) {
			wp_enqueue_script( 'pgfw-ai-form-mapper', plugins_url( 'assets/form-mapper.js', __FILE__ ), array(), PDF_GENERATOR_FOR_WP_VERSION, true );
		}
		echo '<div class="pgfw-form-map">';
		echo '<table class="widefat striped" style="max-width:760px;"><thead><tr><th>' . esc_html__( 'Template placeholder', 'pdf-generator-for-wp' ) . '</th><th>' . esc_html__( 'Form field', 'pdf-generator-for-wp' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="2">' . esc_html__( 'The selected template has no field placeholders.', 'pdf-generator-for-wp' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr><td><code>{{form.field.' . esc_html( $row['key'] ) . '}}</code>' . ( '' !== $row['context'] ? '<br><span class="description">' . esc_html( $row['context'] ) . '</span>' : '' ) . '</td><td>';
			if ( $row['matched'] ) {
				echo '&#10003; ' . esc_html__( 'Same key as a form field', 'pdf-generator-for-wp' );
			} else {
				printf( '<select name="%s"><option value="">%s</option>', esc_attr( $name . '[field_map][' . $row['key'] . ']' ), esc_html__( '— not mapped —', 'pdf-generator-for-wp' ) );
				foreach ( (array) $form['fields'] as $key => $field ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $key ), selected( $row['value'], (string) $key, false ), esc_html( ( isset( $field['label'] ) ? $field['label'] : $key ) . ' (' . $key . ')' ) );
				}
				echo '</select>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		printf(
			'<p><button type="button" class="button pgfw-ai-form-map" data-source="%1$s" data-form="%2$s" data-name="%3$s" data-nonce="%4$s" data-working="%5$s" data-failed="%6$s" data-none="%7$s" data-matched="%8$s" data-empty="%9$s" %10$s>%11$s</button> <span class="pgfw-form-map-status" aria-live="polite"></span></p>',
			esc_attr( $source ),
			esc_attr( $form['id'] ),
			esc_attr( $name ),
			esc_attr( wp_create_nonce( self::AJAX ) ),
			esc_attr__( 'Mapping…', 'pdf-generator-for-wp' ),
			esc_attr__( 'Could not map the fields. Please try again.', 'pdf-generator-for-wp' ),
			esc_attr__( '— not mapped —', 'pdf-generator-for-wp' ),
			esc_attr__( 'Same key as a form field', 'pdf-generator-for-wp' ),
			esc_attr__( 'The selected template has no field placeholders.', 'pdf-generator-for-wp' ),
			$ready ? '' : 'disabled',
			esc_html__( 'Map fields with AI', 'pdf-generator-for-wp' )
		);
		if ( ! $ready ) {
			echo '<p class="description">' . esc_html__( 'Set up AI in PDF Generator → AI to map fields automatically. You can still choose the fields by hand.', 'pdf-generator-for-wp' ) . '</p>';
		}
		echo '</div>';
	}
}
