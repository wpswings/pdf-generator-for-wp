<?php
/**
 * E2E fixtures for form plugins (WPS-8635). CLI only; run by tests/e2e/wp.js.
 *
 *   php forms-helper.php setup        create a test form + page per active form plugin, turn on Form PDFs
 *   php forms-helper.php files SOURCE generated PDFs of the test forms (generated files table)
 *   php forms-helper.php teardown     delete the forms, pages and PDFs; restore the settings
 *
 * Every form has Name, Email and Message fields and one admin notification to PGFW_E2E_FORM_EMAIL
 * with the subject "PGFW E2E {source}". Form PDFs are on, attached to the notification, with the
 * file name "pgfw-e2e-{source}-{Name}".
 *
 * @package Pdf_Generator_For_Wp
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB.DirectDatabaseQuery

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$pgfw_wp_load = getenv( 'PGFW_E2E_WP_LOAD' ) ? getenv( 'PGFW_E2E_WP_LOAD' ) : dirname( __DIR__, 5 ) . '/wp-load.php';
if ( ! file_exists( $pgfw_wp_load ) ) {
	fwrite( STDERR, "wp-load.php not found: $pgfw_wp_load\n" );
	exit( 1 );
}
require $pgfw_wp_load;

const PGFW_E2E_FORM_EMAIL = 'pgfw-e2e-forms@example.com';
const PGFW_E2E_FORM_STATE = 'pgfw_e2e_forms_state';

/**
 * Print JSON and exit.
 *
 * @param mixed $data Data.
 */
function pgfw_e2e_forms_out( $data ) {
	echo wp_json_encode( $data ) . "\n";
	exit( 0 );
}

/**
 * Notification subject for a source.
 *
 * @param string $source Adapter ID.
 * @return string
 */
function pgfw_e2e_subject( $source ) {
	return 'PGFW E2E ' . $source;
}

/**
 * Contact Form 7 form.
 *
 * @return array
 */
function pgfw_e2e_form_cf7() {
	$form = WPCF7_ContactForm::get_template( array( 'title' => 'PGFW E2E cf7' ) );
	$form->set_properties(
		array(
			'form' => "<p>[text* your-name]</p>\n<p>[email* your-email]</p>\n<p>[textarea your-message]</p>\n[submit \"Send\"]",
			'mail' => array(
				'active'             => true,
				'subject'            => pgfw_e2e_subject( 'cf7' ),
				'sender'             => get_bloginfo( 'name' ) . ' <' . get_option( 'admin_email' ) . '>',
				'recipient'          => PGFW_E2E_FORM_EMAIL,
				'body'               => "[your-name]\n[your-message]",
				'additional_headers' => '',
				'attachments'        => '',
				'use_html'           => false,
				'exclude_blank'      => false,
			),
		)
	);
	$form->save();
	return array(
		'form_id'   => $form->id(),
		'shortcode' => '[contact-form-7 id="' . $form->id() . '"]',
		'fields'    => array(
			'name'    => '[name="your-name"]',
			'email'   => '[name="your-email"]',
			'message' => '[name="your-message"]',
		),
		'submit'    => '.wpcf7-submit',
		'success'   => 'form.sent',
	);
}

/**
 * WPForms form.
 *
 * @return array
 */
function pgfw_e2e_form_wpforms() {
	$form_id = wpforms()->obj( 'form' )->add( 'PGFW E2E wpforms' );
	wpforms()->obj( 'form' )->update(
		$form_id,
		array(
			'id'       => $form_id,
			'field_id' => 4,
			'fields'   => array(
				'1' => array(
					'id'       => '1',
					'type'     => 'name',
					'label'    => 'Name',
					'format'   => 'simple',
					'required' => '1',
				),
				'2' => array(
					'id'       => '2',
					'type'     => 'email',
					'label'    => 'Email',
					'required' => '1',
				),
				'3' => array(
					'id'    => '3',
					'type'  => 'textarea',
					'label' => 'Message',
				),
			),
			'settings' => array(
				'form_title'             => 'PGFW E2E wpforms',
				'submit_text'            => 'Send',
				'ajax_submit'            => '1',
				'notification_enable'    => '1',
				'notifications'          => array(
					1 => array(
						'email'          => PGFW_E2E_FORM_EMAIL,
						'subject'        => pgfw_e2e_subject( 'wpforms' ),
						'sender_name'    => get_bloginfo( 'name' ),
						'sender_address' => get_option( 'admin_email' ),
						'message'        => '{all_fields}',
					),
				),
				'confirmations'          => array(
					1 => array(
						'type'    => 'message',
						'message' => 'Thanks PGFW',
					),
				),
			),
		)
	);
	return array(
		'form_id'   => $form_id,
		'shortcode' => '[wpforms id="' . $form_id . '"]',
		'fields'    => array(
			'name'    => '[name="wpforms[fields][1]"]',
			'email'   => '[name="wpforms[fields][2]"]',
			'message' => '[name="wpforms[fields][3]"]',
		),
		'submit'    => '.wpforms-submit',
		'success'   => '.wpforms-confirmation-container-full, .wpforms-confirmation-container',
	);
}

/**
 * Fluent Forms form.
 *
 * @return array
 */
function pgfw_e2e_form_fluentforms() {
	$required = array(
		'required' => array(
			'value'   => true,
			'message' => 'Required',
		),
	);
	$input    = function ( $element, $type, $name, $label, array $rules ) {
		return array(
			'index'          => 1,
			'element'        => $element,
			'attributes'     => array(
				'type'        => $type,
				'name'        => $name,
				'value'       => '',
				'class'       => '',
				'placeholder' => '',
			),
			'settings'       => array(
				'container_class'    => '',
				'label'              => $label,
				'admin_field_label'  => $label,
				'label_placement'    => '',
				'help_message'       => '',
				'validation_rules'   => $rules,
				'conditional_logics' => array(),
			),
			'editor_options' => array( 'title' => $label ),
			'uniqElKey'      => 'el_' . $name,
		);
	};
	$fields   = array(
		'fields'       => array(
			$input( 'input_text', 'text', 'full_name', 'Name', $required ),
			$input(
				'input_email',
				'email',
				'email',
				'Email',
				$required + array(
					'email' => array(
						'value'   => true,
						'message' => 'Invalid email',
					),
				)
			),
			$input( 'textarea', '', 'message', 'Message', array() ),
		),
		'submitButton' => array(
			'uniqElKey'  => 'el_submit',
			'element'    => 'button',
			'attributes' => array(
				'type'  => 'submit',
				'class' => '',
			),
			'settings'   => array(
				'align'            => 'left',
				'button_style'     => 'default',
				'container_class'  => '',
				'help_message'     => '',
				'background_color' => '#1a7efb',
				'button_size'      => 'md',
				'color'            => '#ffffff',
				'button_ui'        => array(
					'type'    => 'default',
					'text'    => 'Send',
					'img_url' => '',
				),
			),
		),
	);
	$form_id  = wpFluent()->table( 'fluentform_forms' )->insertGetId(
		array(
			'title'       => 'PGFW E2E fluentforms',
			'status'      => 'published',
			'type'        => 'form',
			'form_fields' => wp_json_encode( $fields ),
			'created_at'  => current_time( 'mysql' ),
			'updated_at'  => current_time( 'mysql' ),
		)
	);
	$meta     = array(
		'formSettings'  => array(
			'confirmation' => array(
				'redirectTo'           => 'samePage',
				'messageToShow'        => 'Thanks PGFW',
				'samePageFormBehavior' => 'hide_form',
			),
			'restrictions' => array(),
			'layout'       => array(
				'labelPlacement'       => 'top',
				'helpMessagePlacement' => 'with_label',
				'errorMessagePlacement' => 'inline',
			),
		),
		'notifications' => array(
			'name'         => 'Admin Notification',
			'sendTo'       => array(
				'type'    => 'email',
				'email'   => PGFW_E2E_FORM_EMAIL,
				'field'   => '',
				'routing' => array(),
			),
			'fromName'     => '',
			'fromEmail'    => '',
			'replyTo'      => '',
			'bcc'          => '',
			'subject'      => pgfw_e2e_subject( 'fluentforms' ),
			'message'      => '<p>{all_data}</p>',
			'conditionals' => array(
				'status'     => false,
				'type'       => 'all',
				'conditions' => array(),
			),
			'enabled'      => true,
		),
	);
	foreach ( $meta as $key => $value ) {
		wpFluent()->table( 'fluentform_form_meta' )->insert(
			array(
				'form_id'  => $form_id,
				'meta_key' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'value'    => wp_json_encode( $value ),
			)
		);
	}
	return array(
		'form_id'   => (int) $form_id,
		'shortcode' => '[fluentform id="' . (int) $form_id . '"]',
		'fields'    => array(
			'name'    => '[name="full_name"]',
			'email'   => '[name="email"]',
			'message' => '[name="message"]',
		),
		'submit'    => 'form.frm-fluent-form button[type="submit"]',
		'success'   => '.ff-message-success',
	);
}

/**
 * Forminator form.
 *
 * @return array
 */
function pgfw_e2e_form_forminator() {
	$wrappers = array(
		array(
			'wrapper_id' => 'wrapper-1',
			'fields'     => array(
				array(
					'element_id'  => 'name-1',
					'type'        => 'name',
					'field_label' => 'Name',
					'required'    => 'true',
				),
				array(
					'element_id'  => 'email-1',
					'type'        => 'email',
					'field_label' => 'Email',
					'required'    => 'true',
				),
				array(
					'element_id'  => 'textarea-1',
					'type'        => 'textarea',
					'field_label' => 'Message',
				),
			),
		),
	);
	$settings = array(
		'formName'          => 'PGFW E2E forminator',
		'submission-behaviour' => 'behaviour-thankyou',
		'thankyou-message'  => 'Thanks PGFW',
		'enable-ajax'       => 'true',
	);
	$form_id  = Forminator_API::add_form( 'PGFW E2E forminator', $wrappers, $settings );
	Forminator_API::update_form(
		$form_id,
		$wrappers,
		$settings,
		'publish',
		array(
			array(
				'slug'             => 'notification-pgfw-e2e',
				'label'            => 'Admin Email',
				'email-recipients' => 'default',
				'recipients'       => PGFW_E2E_FORM_EMAIL,
				'email-subject'    => pgfw_e2e_subject( 'forminator' ),
				'email-editor'     => '{all_fields}',
				'type'             => 'default',
			),
		)
	);
	return array(
		'form_id'   => (int) $form_id,
		'shortcode' => '[forminator_form id="' . (int) $form_id . '"]',
		'fields'    => array(
			'name'    => '[name="name-1"]',
			'email'   => '[name="email-1"]',
			'message' => '[name="textarea-1"]',
		),
		'submit'    => '.forminator-button-submit',
		'success'   => '.forminator-response-message.forminator-success, .forminator-success',
	);
}

/**
 * Gravity Forms form (licensed plugin; runs when it is active).
 *
 * @return array
 */
function pgfw_e2e_form_gravityforms() {
	$form_id = GFAPI::add_form(
		array(
			'title'         => 'PGFW E2E gravityforms',
			'button'        => array(
				'type' => 'text',
				'text' => 'Send',
			),
			'fields'        => array(
				array(
					'id'         => 1,
					'type'       => 'text',
					'label'      => 'Name',
					'isRequired' => true,
				),
				array(
					'id'         => 2,
					'type'       => 'email',
					'label'      => 'Email',
					'isRequired' => true,
				),
				array(
					'id'    => 3,
					'type'  => 'textarea',
					'label' => 'Message',
				),
			),
			'notifications' => array(
				'pgfwe2e00001' => array(
					'id'       => 'pgfwe2e00001',
					'name'     => 'Admin Notification',
					'isActive' => true,
					'event'    => 'form_submission',
					'toType'   => 'email',
					'to'       => PGFW_E2E_FORM_EMAIL,
					'subject'  => pgfw_e2e_subject( 'gravityforms' ),
					'message'  => '{all_fields}',
				),
			),
			'confirmations' => array(
				'pgfwe2e00002' => array(
					'id'        => 'pgfwe2e00002',
					'name'      => 'Default Confirmation',
					'isDefault' => true,
					'type'      => 'message',
					'message'   => 'Thanks PGFW',
				),
			),
		)
	);
	return array(
		'form_id'   => (int) $form_id,
		'shortcode' => '[gravityform id="' . (int) $form_id . '" ajax="false"]',
		'fields'    => array(
			'name'    => '#input_' . (int) $form_id . '_1',
			'email'   => '#input_' . (int) $form_id . '_2',
			'message' => '#input_' . (int) $form_id . '_3',
		),
		'submit'    => '#gform_submit_button_' . (int) $form_id,
		'success'   => '.gform_confirmation_message',
	);
}

/**
 * Delete one fixture form.
 *
 * @param string $source  Adapter ID.
 * @param int    $form_id Form ID.
 */
function pgfw_e2e_delete_form( $source, $form_id ) {
	switch ( $source ) {
		case 'cf7':
		case 'wpforms':
		case 'forminator':
			wp_delete_post( $form_id, true );
			break;
		case 'fluentforms':
			wpFluent()->table( 'fluentform_form_meta' )->where( 'form_id', $form_id )->delete();
			wpFluent()->table( 'fluentform_forms' )->where( 'id', $form_id )->delete();
			break;
		case 'gravityforms':
			if ( class_exists( 'GFAPI' ) ) {
				GFAPI::delete_form( $form_id );
			}
			break;
	}
}

/**
 * Generated-file rows of the fixture PDFs.
 *
 * @param string $source Adapter ID ('' for all).
 * @return array
 */
function pgfw_e2e_form_files( $source = '' ) {
	global $wpdb;
	if ( ! class_exists( 'PGFW_Generated_Files' ) ) {
		return array();
	}
	$table = PGFW_Generated_Files::table();
	$like  = '%' . $wpdb->esc_like( '/pgfw-forms/' . ( $source ? $source . '/' : '' ) ) . '%' . $wpdb->esc_like( 'pgfw-e2e-' ) . '%';
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, path, object_type, expires_at FROM {$table} WHERE path LIKE %s ORDER BY id", $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

$pgfw_command = isset( $argv[1] ) ? $argv[1] : '';

if ( ! class_exists( 'PGFW_Forms' ) ) {
	pgfw_e2e_forms_out( array( 'error' => 'PDF Generator for WP 1.7.0+ is not active' ) );
}

switch ( $pgfw_command ) {
	case 'setup':
		$pgfw_admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		wp_set_current_user( $pgfw_admins ? (int) $pgfw_admins[0] : 0 );

		$pgfw_state = get_option( PGFW_E2E_FORM_STATE );
		if ( ! is_array( $pgfw_state ) ) {
			$pgfw_state = array(
				'settings' => get_option( PGFW_Form_Settings::OPTION, null ),
				'forms'    => array(),
			);
		}
		$pgfw_out = array();
		foreach ( array( 'cf7', 'wpforms', 'fluentforms', 'forminator', 'gravityforms' ) as $pgfw_source ) {
			$pgfw_adapter = PGFW_Forms::get( $pgfw_source );
			if ( ! $pgfw_adapter || ! $pgfw_adapter->is_active() ) {
				continue;
			}
			if ( isset( $pgfw_state['forms'][ $pgfw_source ] ) ) {
				$pgfw_form = $pgfw_state['forms'][ $pgfw_source ];
			} else {
				try {
					$pgfw_form = call_user_func( 'pgfw_e2e_form_' . $pgfw_source );
				} catch ( Throwable $e ) {
					$pgfw_out[ $pgfw_source ] = array( 'error' => $e->getMessage() );
					continue;
				}
				$pgfw_form['page_id']                    = wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => 'PGFW E2E ' . $pgfw_source,
						'post_content' => $pgfw_form['shortcode'],
					)
				);
				$pgfw_state['forms'][ $pgfw_source ] = $pgfw_form;
			}

			// Name field key as the adapter reports it, for the file name pattern.
			$pgfw_name_key = '';
			foreach ( (array) $pgfw_adapter->get_fields( $pgfw_form['form_id'] ) as $pgfw_key => $pgfw_field ) {
				if ( preg_match( '/name/i', $pgfw_field['label'] ) ) {
					$pgfw_name_key = $pgfw_key;
					break;
				}
			}
			PGFW_Form_Settings::set(
				$pgfw_source,
				$pgfw_form['form_id'],
				array(
					'enabled'        => 1,
					'attach'         => 1,
					'filename'       => 'pgfw-e2e-{{form.source}}' . ( $pgfw_name_key ? '-{{form.field.' . $pgfw_name_key . '}}' : '' ),
					'retention_days' => 1,
				)
			);
			$pgfw_out[ $pgfw_source ] = array(
				'label'    => $pgfw_adapter->get_label(),
				'form_id'  => $pgfw_form['form_id'],
				'page_url' => get_permalink( $pgfw_form['page_id'] ),
				'fields'   => $pgfw_form['fields'],
				'submit'   => $pgfw_form['submit'],
				'success'  => $pgfw_form['success'],
				'subject'  => pgfw_e2e_subject( $pgfw_source ),
				'name_key' => $pgfw_name_key,
			);
		}
		update_option( PGFW_E2E_FORM_STATE, $pgfw_state, false );
		pgfw_e2e_forms_out(
			array(
				'email' => PGFW_E2E_FORM_EMAIL,
				'forms' => $pgfw_out,
			)
		);
		break;

	case 'files':
		pgfw_e2e_forms_out( pgfw_e2e_form_files( isset( $argv[2] ) ? sanitize_key( $argv[2] ) : '' ) );
		break;

	case 'teardown':
		$pgfw_state = get_option( PGFW_E2E_FORM_STATE );
		$pgfw_files = 0;
		foreach ( pgfw_e2e_form_files() as $pgfw_row ) {
			PGFW_Generated_Files::delete( (int) $pgfw_row['id'], true );
			++$pgfw_files;
		}
		if ( is_array( $pgfw_state ) ) {
			foreach ( $pgfw_state['forms'] as $pgfw_source => $pgfw_form ) {
				pgfw_e2e_delete_form( $pgfw_source, (int) $pgfw_form['form_id'] );
				wp_delete_post( (int) $pgfw_form['page_id'], true );
			}
			if ( null === $pgfw_state['settings'] ) {
				delete_option( PGFW_Form_Settings::OPTION );
			} else {
				update_option( PGFW_Form_Settings::OPTION, $pgfw_state['settings'], false );
			}
			delete_option( PGFW_E2E_FORM_STATE );
		}
		pgfw_e2e_forms_out(
			array(
				'forms' => is_array( $pgfw_state ) ? count( $pgfw_state['forms'] ) : 0,
				'files' => $pgfw_files,
			)
		);
		break;

	default:
		fwrite( STDERR, "Usage: php forms-helper.php setup|files <source>|teardown\n" );
		exit( 1 );
}
