<?php
/**
 * Fluent Forms, Forminator and Elementor Forms adapters.
 *
 * Fluent Forms and Forminator run against the real plugins when PGFW_TESTS_FORM_PLUGINS
 * loads them. Elementor Pro (commercial) uses a stub form record.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Elementor Pro Form_Record stub.
 */
class PGFW_Test_Elementor_Record { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound

	/**
	 * Settings.
	 *
	 * @var array
	 */
	public $settings;

	/**
	 * Data (fields, meta).
	 *
	 * @var array
	 */
	public $data;

	/**
	 * Constructor.
	 *
	 * @param array $settings Form settings.
	 * @param array $data     Record data.
	 */
	public function __construct( array $settings, array $data ) {
		$this->settings = $settings;
		$this->data     = $data;
	}

	/**
	 * Form setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get_form_settings( $key ) {
		return isset( $this->settings[ $key ] ) ? $this->settings[ $key ] : null;
	}

	/**
	 * Record data.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get( $key ) {
		return isset( $this->data[ $key ] ) ? $this->data[ $key ] : null;
	}
}

/**
 * More form adapter tests.
 */
class Test_PGFW_Form_Adapters_More extends WP_UnitTestCase {

	/**
	 * Test PDF in uploads.
	 *
	 * @var string
	 */
	private $pdf;

	/**
	 * Captured wp_mail calls.
	 *
	 * @var array
	 */
	private $mails = array();

	/**
	 * Attach a test file to every form notification; capture mail.
	 */
	public function set_up() {
		parent::set_up();
		$this->pdf = trailingslashit( wp_upload_dir()['basedir'] ) . 'pgfw-form-test-' . wp_generate_password( 6, false ) . '.pdf';
		file_put_contents( $this->pdf, '%PDF-1.4 test' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$pdf = $this->pdf;
		add_filter(
			'pgfw_form_attachments',
			function ( $files ) use ( $pdf ) {
				$files[] = $pdf;
				return $files;
			}
		);
		$this->mails = array();
		add_filter(
			'wp_mail',
			function ( $atts ) {
				$this->mails[] = $atts;
				return $atts;
			},
			99
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Clean up.
	 */
	public function tear_down() {
		wp_delete_file( $this->pdf );
		parent::tear_down();
	}

	public function test_adapters_are_registered() {
		foreach ( array(
			'fluentforms' => 'PGFW_Form_Adapter_Fluent',
			'forminator'  => 'PGFW_Form_Adapter_Forminator',
			'elementor'   => 'PGFW_Form_Adapter_Elementor',
		) as $id => $class ) {
			$this->assertInstanceOf( $class, PGFW_Forms::get( $id ) );
		}
		$this->assertSame( defined( 'FLUENTFORM' ), PGFW_Forms::get( 'fluentforms' )->is_active() );
		$this->assertSame( class_exists( 'Forminator_API' ), PGFW_Forms::get( 'forminator' )->is_active() );
	}

	/*
	 * Fluent Forms.
	 */

	/**
	 * Fluent form with names, email and checkbox fields and one admin notification.
	 *
	 * @return int Form ID.
	 */
	private function fluent_form() {
		\FluentForm\Database\DBMigrator::run();
		$fields  = array(
			'fields'       => array(
				array(
					'element'    => 'input_name',
					'attributes' => array( 'name' => 'names' ),
					'settings'   => array( 'admin_field_label' => 'Name', 'label' => 'Name' ),
					'fields'     => array(
						'first_name' => array(
							'element'    => 'input_text',
							'attributes' => array( 'name' => 'first_name', 'type' => 'text' ),
							'settings'   => array( 'label' => 'First', 'visible' => true ),
						),
						'last_name'  => array(
							'element'    => 'input_text',
							'attributes' => array( 'name' => 'last_name', 'type' => 'text' ),
							'settings'   => array( 'label' => 'Last', 'visible' => true ),
						),
					),
				),
				array(
					'element'    => 'input_email',
					'attributes' => array( 'name' => 'email', 'type' => 'email' ),
					'settings'   => array( 'admin_field_label' => 'Email', 'label' => 'Email' ),
				),
				array(
					'element'    => 'input_checkbox',
					'attributes' => array( 'name' => 'topics', 'type' => 'checkbox' ),
					'settings'   => array( 'admin_field_label' => 'Topics', 'label' => 'Topics' ),
					'options'    => array(
						'PDF'   => 'PDF',
						'Forms' => 'Forms',
					),
				),
				array(
					'element'    => 'custom_html',
					'attributes' => array(),
					'settings'   => array( 'html_codes' => '<p>Hi</p>' ),
				),
			),
			'submitButton' => array(),
		);
		$form_id = wpFluent()->table( 'fluentform_forms' )->insertGetId(
			array(
				'title'       => 'PGFW Fluent',
				'status'      => 'published',
				'type'        => 'form',
				'form_fields' => wp_json_encode( $fields ),
				'created_at'  => current_time( 'mysql' ),
				'updated_at'  => current_time( 'mysql' ),
			)
		);
		wpFluent()->table( 'fluentform_form_meta' )->insert(
			array(
				'form_id'  => $form_id,
				'meta_key' => 'notifications', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'value'    => wp_json_encode(
					array(
						'name'         => 'Admin Notification',
						'sendTo'       => array(
							'type'    => 'email',
							'email'   => 'admin@example.org',
							'field'   => '',
							'routing' => array(),
						),
						'fromName'     => '',
						'fromEmail'    => '',
						'replyTo'      => '',
						'bcc'          => '',
						'subject'      => 'New Fluent entry',
						'message'      => '<p>{all_data}</p>',
						'conditionals' => array(
							'status'     => false,
							'type'       => 'all',
							'conditions' => array(),
						),
						'enabled'      => true,
					)
				),
			)
		);
		return (int) $form_id;
	}

	public function test_fluent_forms_and_fields() {
		if ( ! defined( 'FLUENTFORM' ) ) {
			$this->markTestSkipped( 'Fluent Forms not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		$form_id = $this->fluent_form();
		$adapter = PGFW_Forms::get( 'fluentforms' );
		$this->assertSame( 'PGFW Fluent', $adapter->get_forms()[ (string) $form_id ] );
		$fields = $adapter->get_fields( $form_id );
		$this->assertSame( array( 'names', 'email', 'topics' ), array_keys( $fields ) );
		$this->assertSame( 'Topics', $fields['topics']['label'] );
		$this->assertSame( 'input_checkbox', $fields['topics']['type'] );
	}

	public function test_fluent_submission_and_notification_attachment() {
		if ( ! defined( 'FLUENTFORM' ) ) {
			$this->markTestSkipped( 'Fluent Forms not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		$form_id   = $this->fluent_form();
		$form      = wpFluent()->table( 'fluentform_forms' )->find( $form_id );
		$form_data = array(
			'_fluentform_1_fluentformnonce' => 'x',
			'names'                         => array(
				'first_name' => 'Jane',
				'last_name'  => 'Doe',
			),
			'email'                         => 'jane@example.com',
			'topics'                        => array( 'PDF', 'Forms' ),
		);
		$insert_id = wpFluent()->table( 'fluentform_submissions' )->insertGetId(
			array(
				'form_id'    => $form_id,
				'serial_number' => 1,
				'response'   => wp_json_encode( $form_data ),
				'source_url' => 'https://example.org/contact',
				'user_id'    => get_current_user_id(),
				'status'     => 'unread',
				'is_favourite' => 0,
				'ip'         => '127.0.0.1',
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			)
		);
		$entries = array();
		add_action(
			'pgfw_form_submitted_fluentforms',
			function ( $entry ) use ( &$entries ) {
				$entries[] = $entry;
			}
		);

		// Real Fluent Forms hook: our adapter (priority 5), then Fluent's notifications (priority 10).
		do_action( 'fluentform/submission_inserted', $insert_id, $form_data, $form );

		$this->assertCount( 1, $entries );
		$this->assertSame( (string) $insert_id, $entries[0]['entry_id'] );
		$this->assertSame( 'Jane Doe', $entries[0]['fields']['names']['value'] );
		$this->assertSame( 'PDF, Forms', $entries[0]['fields']['topics']['value'] );
		$this->assertSame( 'Topics', $entries[0]['fields']['topics']['label'] );
		$this->assertArrayNotHasKey( '_fluentform_1_fluentformnonce', $entries[0]['fields'] );

		$this->assertNotEmpty( $this->mails, 'Fluent Forms sent no notification.' );
		$this->assertContains( $this->pdf, (array) $this->mails[0]['attachments'] );

		$stored = PGFW_Forms::get( 'fluentforms' )->get_entry( $insert_id );
		$this->assertSame( 'jane@example.com', $stored['fields']['email']['value'] );
		$this->assertSame( '127.0.0.1', $stored['meta']['remote_ip'] );
		$this->assertNull( PGFW_Forms::get( 'fluentforms' )->get_entry( 999999 ) );
	}

	/*
	 * Forminator.
	 */

	/**
	 * Forminator form with name, email, checkbox and html fields.
	 *
	 * @return int Form ID.
	 */
	private function forminator_form() {
		$id = Forminator_API::add_form(
			'PGFW Forminator',
			array(
				array(
					'wrapper_id' => 'wrapper-1',
					'fields'     => array(
						array(
							'element_id'  => 'name-1',
							'type'        => 'name',
							'field_label' => 'Name',
						),
						array(
							'element_id'  => 'email-1',
							'type'        => 'email',
							'field_label' => 'Email',
						),
						array(
							'element_id'  => 'checkbox-1',
							'type'        => 'checkbox',
							'field_label' => 'Topics',
						),
						array(
							'element_id' => 'html-1',
							'type'       => 'html',
						),
					),
				),
			),
			array( 'formName' => 'PGFW Forminator' )
		);
		$this->assertIsInt( $id );
		return $id;
	}

	public function test_forminator_forms_fields_and_attachment_filter() {
		if ( ! class_exists( 'Forminator_API' ) ) {
			$this->markTestSkipped( 'Forminator not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		$form_id = $this->forminator_form();
		$adapter = PGFW_Forms::get( 'forminator' );

		$this->assertSame( 'PGFW Forminator', $adapter->get_forms()[ (string) $form_id ] );
		$fields = $adapter->get_fields( $form_id );
		$this->assertSame( array( 'name-1', 'email-1', 'checkbox-1' ), array_keys( $fields ) );
		$this->assertSame( 'Email', $fields['email-1']['label'] );

		$entry           = new Forminator_Form_Entry_Model();
		$entry->entry_id = 55;
		$entries         = array();
		add_action(
			'pgfw_form_submitted_forminator',
			function ( $e ) use ( &$entries ) {
				$entries[] = $e;
			}
		);
		do_action(
			'forminator_custom_form_submit_before_set_fields',
			$entry,
			$form_id,
			array(
				array(
					'name'  => 'name-1',
					'value' => array(
						'first-name' => 'Jane',
						'last-name'  => 'Doe',
					),
				),
				array(
					'name'  => 'email-1',
					'value' => 'jane@example.com',
				),
				array(
					'name'  => 'checkbox-1',
					'value' => array( 'PDF', 'Forms' ),
				),
				array(
					'name'  => '_forminator_user_ip',
					'value' => '127.0.0.1',
				),
			)
		);
		$this->assertCount( 1, $entries );
		$this->assertSame( 'Jane Doe', $entries[0]['fields']['name-1']['value'] );
		$this->assertSame( 'PDF, Forms', $entries[0]['fields']['checkbox-1']['value'] );
		$this->assertSame( 'Email', $entries[0]['fields']['email-1']['label'] );
		$this->assertSame( '55', $entries[0]['entry_id'] );
		$this->assertArrayNotHasKey( '_forminator_user_ip', $entries[0]['fields'] );

		$model = Forminator_API::get_form( $form_id );
		$this->assertSame( array( 'upload.png', $this->pdf ), apply_filters( 'forminator_custom_form_mail_attachment', array( 'upload.png' ), $model, $entry, array() ) );
	}

	/*
	 * Elementor Forms (stub record).
	 */

	public function test_elementor_forms_found_in_page_data() {
		$post_id = self::factory()->post->create( array( 'post_title' => 'Contact page' ) );
		$data    = array(
			array(
				'id'       => 'sec1',
				'elType'   => 'section',
				'elements' => array(
					array(
						'id'         => 'abc123',
						'elType'     => 'widget',
						'widgetType' => 'form',
						'settings'   => array(
							'form_name'   => 'Quote',
							'form_fields' => array(
								array(
									'custom_id'   => 'name',
									'field_type'  => 'text',
									'field_label' => 'Your name',
								),
								array(
									'custom_id'  => 'email',
									'field_type' => 'email',
								),
								array(
									'custom_id'  => 'step1',
									'field_type' => 'step',
								),
							),
						),
					),
				),
			),
		);
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );

		$adapter = new PGFW_Form_Adapter_Elementor();
		$this->assertSame( 'Quote (Contact page)', $adapter->get_forms()['abc123'] );
		$this->assertSame(
			array(
				'name'  => array(
					'label' => 'Your name',
					'type'  => 'text',
				),
				'email' => array(
					'label' => 'email',
					'type'  => 'email',
				),
			),
			$adapter->get_fields( 'abc123' )
		);
		$this->assertSame( array(), $adapter->get_fields( 'nope' ) );
	}

	public function test_elementor_attaches_only_to_mails_sent_by_form_actions() {
		$adapter = new PGFW_Form_Adapter_Elementor();
		$adapter->hook_submission();
		$adapter->hook_notifications();

		$record = new PGFW_Test_Elementor_Record(
			array(
				'id'        => 'abc123',
				'form_name' => 'Quote',
			),
			array(
				'fields' => array(
					'name'  => array(
						'id'    => 'name',
						'type'  => 'text',
						'title' => 'Your name',
						'value' => 'Jane',
					),
					'step1' => array(
						'id'   => 'step1',
						'type' => 'step',
					),
				),
				'meta'   => array(
					'remote_ip' => array( 'value' => '127.0.0.1' ),
					'page_url'  => array( 'value' => 'https://example.org/contact' ),
				),
			)
		);

		wp_mail( 'before@example.org', 'Before', 'x' );
		do_action( 'elementor_pro/forms/process', $record, null );
		wp_mail( 'admin@example.org', 'Form email', 'x' );
		do_action( 'elementor_pro/forms/new_record', $record, null );
		wp_mail( 'after@example.org', 'After', 'x' );

		$this->assertCount( 3, $this->mails );
		$this->assertSame( array(), (array) $this->mails[0]['attachments'] );
		$this->assertSame( array( $this->pdf ), $this->mails[1]['attachments'] );
		$this->assertSame( array(), (array) $this->mails[2]['attachments'] );

		$entry = $adapter->get_last_entry( 'abc123' );
		$this->assertSame( 'Jane', $entry['fields']['name']['value'] );
		$this->assertSame( 'Your name', $entry['fields']['name']['label'] );
		$this->assertArrayNotHasKey( 'step1', $entry['fields'] );
		$this->assertSame( 'Quote', $entry['meta']['form_name'] );
		$this->assertSame( 'https://example.org/contact', $entry['meta']['source_url'] );
	}
}
