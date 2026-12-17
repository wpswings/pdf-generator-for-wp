<?php
/**
 * CF7, WPForms and Gravity Forms adapters.
 *
 * CF7 and WPForms run against the real plugins when PGFW_TESTS_FORM_PLUGINS loads them.
 * Gravity Forms (commercial) runs against a GFAPI stub.
 *
 * @package Pdf_Generator_For_Wp
 */

if ( ! class_exists( 'GFAPI' ) ) {
	/**
	 * Minimal GFAPI stub (forms and entries in memory).
	 */
	class GFAPI { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound

		/**
		 * Forms.
		 *
		 * @var array
		 */
		public static $forms = array();

		/**
		 * Entries.
		 *
		 * @var array
		 */
		public static $entries = array();

		/**
		 * Forms.
		 *
		 * @return array
		 */
		public static function get_forms() {
			return array_values( self::$forms );
		}

		/**
		 * Form.
		 *
		 * @param int $id ID.
		 * @return array|false
		 */
		public static function get_form( $id ) {
			return isset( self::$forms[ $id ] ) ? self::$forms[ $id ] : false;
		}

		/**
		 * Entry.
		 *
		 * @param int $id ID.
		 * @return array|WP_Error
		 */
		public static function get_entry( $id ) {
			return isset( self::$entries[ $id ] ) ? self::$entries[ $id ] : new WP_Error( 'not_found', 'Entry not found' );
		}
	}
}

/**
 * Form adapter integration tests.
 */
class Test_PGFW_Form_Adapters extends WP_UnitTestCase {

	/**
	 * Temp PDF used as attachment.
	 *
	 * @var string
	 */
	private $pdf;

	/**
	 * Mails captured from wp_mail.
	 *
	 * @var array
	 */
	private $mails = array();

	/**
	 * Attach a temp file to every form notification; capture wp_mail.
	 */
	public function set_up() {
		parent::set_up();
		// CF7 only attaches files inside wp-content, like the real generated PDFs in uploads.
		$this->pdf = trailingslashit( wp_upload_dir()['basedir'] ) . 'pgfw-form-test-' . wp_generate_password( 6, false ) . '.pdf';
		file_put_contents( $this->pdf, '%PDF-1.4 test' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$pdf = $this->pdf;
		add_filter(
			'pgfw_form_attachments',
			function ( $files, $entry ) use ( $pdf ) {
				$files[] = $pdf;
				$files[] = '/no/such/file.pdf';
				return $files;
			},
			10,
			2
		);
		$this->mails = array();
		add_filter(
			'wp_mail',
			function ( $atts ) {
				$this->mails[] = $atts;
				return $atts;
			}
		);
		// Adapters were hooked on init when WordPress booted; tests use those instances.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Clean up.
	 */
	public function tear_down() {
		wp_delete_file( $this->pdf );
		GFAPI::$forms   = array();
		GFAPI::$entries = array();
		$_POST          = array();
		parent::tear_down();
	}

	/**
	 * CF7 keeps one submission per request; clear it so each test can submit.
	 */
	private function reset_cf7_submission() {
		$property = new ReflectionProperty( 'WPCF7_Submission', 'instance' );
		$property->setAccessible( true );
		$property->setValue( null, null );
	}

	public function test_adapters_are_registered() {
		$adapters = PGFW_Forms::get_adapters();
		$this->assertInstanceOf( 'PGFW_Form_Adapter_CF7', $adapters['cf7'] );
		$this->assertInstanceOf( 'PGFW_Form_Adapter_WPForms', $adapters['wpforms'] );
		$this->assertInstanceOf( 'PGFW_Form_Adapter_Gravity', $adapters['gravityforms'] );
		$this->assertSame( class_exists( 'WPCF7_ContactForm' ), $adapters['cf7']->is_active() );
		$this->assertSame( function_exists( 'wpforms' ), $adapters['wpforms']->is_active() );
	}

	/*
	 * Contact Form 7.
	 */

	/**
	 * CF7 form with text, email, checkbox and acceptance fields.
	 *
	 * @return WPCF7_ContactForm
	 */
	private function cf7_form() {
		$form = WPCF7_ContactForm::get_template( array( 'title' => 'PGFW CF7' ) );
		$form->set_properties(
			array(
				'form' => '[text* your-name] [email* your-email] [checkbox topics "PDF" "Forms" "Other"] [submit "Send"]',
				'mail' => array(
					'active'             => true,
					'subject'            => 'New message [your-name]',
					'sender'             => 'Site <wordpress@example.org>',
					'recipient'          => 'admin@example.org',
					'body'               => 'From [your-name]',
					'additional_headers' => '',
					'attachments'        => '',
					'use_html'           => false,
					'exclude_blank'      => false,
				),
			)
		);
		$form->save();
		return WPCF7_ContactForm::get_instance( $form->id() );
	}

	public function test_cf7_forms_and_fields() {
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			$this->markTestSkipped( 'Contact Form 7 not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		$form    = $this->cf7_form();
		$adapter = PGFW_Forms::get( 'cf7' );

		$this->assertSame( 'PGFW CF7', $adapter->get_forms()[ (string) $form->id() ] );
		$this->assertSame(
			array(
				'your-name'  => array(
					'label' => 'Name',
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
			),
			$adapter->get_fields( $form->id() )
		);
		$this->assertNull( $adapter->get_entry( 1 ) );
	}

	public function test_cf7_submission_fires_entry_and_attaches_pdf_to_mail() {
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			$this->markTestSkipped( 'Contact Form 7 not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		$form    = $this->cf7_form();
		$entries = array();
		add_action(
			'pgfw_form_submitted_cf7',
			function ( $entry ) use ( &$entries ) {
				$entries[] = $entry;
			}
		);

		$_POST = array(
			'_wpcf7'     => $form->id(),
			'your-name'  => 'Jane Doe',
			'your-email' => 'jane@example.com',
			'topics'     => array( 'PDF', 'Forms' ),
		);
		add_filter( 'wpcf7_skip_spam_check', '__return_true' );
		$this->reset_cf7_submission();
		$submission = WPCF7_Submission::get_instance( $form );

		$this->assertSame( 'mail_sent', $submission->get_status(), wp_json_encode( $submission->get_invalid_fields() ) );
		$this->assertCount( 1, $entries );
		$this->assertSame( (string) $form->id(), $entries[0]['form_id'] );
		$this->assertSame( 'Jane Doe', $entries[0]['fields']['your-name']['value'] );
		$this->assertSame( 'PDF, Forms', $entries[0]['fields']['topics']['value'] );
		$this->assertSame( 'Topics', $entries[0]['fields']['topics']['label'] );

		$this->assertCount( 1, $this->mails );
		$this->assertSame( array( $this->pdf ), array_values( (array) $this->mails[0]['attachments'] ) );
	}

	/*
	 * WPForms.
	 */

	/**
	 * WPForms form with name, email and checkbox fields and one notification.
	 *
	 * @return array Form data.
	 */
	private function wpforms_form() {
		$form_id   = wpforms()->obj( 'form' )->add( 'PGFW WPForms' );
		$form_data = array(
			'id'       => $form_id,
			'field_id' => 4,
			'fields'   => array(
				'1' => array(
					'id'    => '1',
					'type'  => 'name',
					'label' => 'Name',
					'format' => 'simple',
				),
				'2' => array(
					'id'    => '2',
					'type'  => 'email',
					'label' => 'Email',
				),
				'3' => array(
					'id'      => '3',
					'type'    => 'checkbox',
					'label'   => 'Topics',
					'choices' => array(
						1 => array( 'label' => 'PDF' ),
						2 => array( 'label' => 'Forms' ),
					),
				),
				'4' => array(
					'id'   => '4',
					'type' => 'divider',
				),
			),
			'settings' => array(
				'form_title'    => 'PGFW WPForms',
				'notification_enable' => '1',
				'notifications' => array(
					1 => array(
						'email'          => 'admin@example.org',
						'subject'        => 'New entry',
						'sender_name'    => 'Site',
						'sender_address' => 'wordpress@example.org',
						'message'        => '{all_fields}',
					),
				),
			),
		);
		wpforms()->obj( 'form' )->update( $form_id, $form_data );
		return wpforms()->obj( 'form' )->get( $form_id, array( 'content_only' => true ) );
	}

	public function test_wpforms_forms_and_fields() {
		if ( ! function_exists( 'wpforms' ) ) {
			$this->markTestSkipped( 'WPForms not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		$form_data = $this->wpforms_form();
		$adapter   = PGFW_Forms::get( 'wpforms' );

		$this->assertSame( 'PGFW WPForms', $adapter->get_forms()[ (string) $form_data['id'] ] );
		$fields = $adapter->get_fields( $form_data['id'] );
		$this->assertSame( array( '1', '2', '3' ), array_map( 'strval', array_keys( $fields ) ) );
		$this->assertSame( 'Topics', $fields['3']['label'] );
		$this->assertSame( 'checkbox', $fields['3']['type'] );
	}

	public function test_wpforms_entry_saved_and_notification_gets_pdf() {
		if ( ! function_exists( 'wpforms' ) ) {
			$this->markTestSkipped( 'WPForms not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		$form_data = $this->wpforms_form();
		$fields    = array(
			1 => array(
				'name'  => 'Name',
				'value' => 'Jane Doe',
				'id'    => 1,
				'type'  => 'name',
			),
			2 => array(
				'name'  => 'Email',
				'value' => 'jane@example.com',
				'id'    => 2,
				'type'  => 'email',
			),
			3 => array(
				'name'  => 'Topics',
				'value' => "PDF\nForms",
				'id'    => 3,
				'type'  => 'checkbox',
			),
		);
		$entries = array();
		add_action(
			'pgfw_form_submitted_wpforms',
			function ( $entry ) use ( &$entries ) {
				$entries[] = $entry;
			}
		);

		do_action( 'wpforms_process_entry_saved', $fields, array(), $form_data, 0, 0 );
		wpforms()->obj( 'process' )->entry_email( $fields, array(), $form_data, 0, 'entry' );

		$this->assertCount( 1, $entries );
		$this->assertSame( 'Jane Doe', $entries[0]['fields']['1']['value'] );
		$this->assertSame( 'Email', $entries[0]['fields']['2']['label'] );
		$this->assertSame( '', $entries[0]['entry_id'] );

		$this->assertNotEmpty( $this->mails, 'WPForms sent no notification.' );
		$this->assertContains( $this->pdf, (array) $this->mails[0]['attachments'] );
		$this->assertNotContains( '/no/such/file.pdf', (array) $this->mails[0]['attachments'] );
	}

	public function test_wpforms_legacy_attachments_filter() {
		$adapter = new PGFW_Form_Adapter_WPForms();
		$adapter->handle_submission( 9, array( 'fields' => array( 'a' => 'b' ) ) );
		$emails  = (object) array( 'form_data' => array( 'id' => 9 ) );
		$this->assertSame( array( 'existing.pdf', $this->pdf ), $adapter->add_legacy_attachments( array( 'existing.pdf' ), $emails ) );
		$this->assertSame( array( 'x' ), $adapter->add_legacy_attachments( array( 'x' ), (object) array() ) );
	}

	/*
	 * Gravity Forms (stub).
	 */

	/**
	 * Stub form 5: name (multi input), email, checkbox, section.
	 */
	private function gravity_form() {
		GFAPI::$forms[5] = array(
			'id'     => 5,
			'title'  => 'PGFW Gravity',
			'fields' => array(
				(object) array(
					'id'     => 1,
					'type'   => 'name',
					'label'  => 'Name',
					'inputs' => array(
						array( 'id' => '1.3' ),
						array( 'id' => '1.6' ),
					),
				),
				(object) array(
					'id'    => 2,
					'type'  => 'email',
					'label' => 'Email',
				),
				(object) array(
					'id'     => 3,
					'type'   => 'checkbox',
					'label'  => 'Topics',
					'inputs' => array(
						array( 'id' => '3.1' ),
						array( 'id' => '3.2' ),
						array( 'id' => '3.3' ),
					),
				),
				(object) array(
					'id'    => 4,
					'type'  => 'section',
					'label' => 'Section',
				),
			),
		);
		return array(
			'id'           => 77,
			'form_id'      => 5,
			'date_created' => '2026-12-17 10:00:00',
			'created_by'   => 0,
			'ip'           => '127.0.0.1',
			'1.3'          => 'Jane',
			'1.6'          => 'Doe',
			'2'            => 'jane@example.com',
			'3.1'          => 'PDF',
			'3.2'          => '',
			'3.3'          => 'Other',
		);
	}

	public function test_gravity_forms_fields_and_entry() {
		$entry   = $this->gravity_form();
		$adapter = new PGFW_Form_Adapter_Gravity();
		$this->assertTrue( $adapter->is_active() );
		$this->assertSame( array( '5' => 'PGFW Gravity' ), $adapter->get_forms() );
		$this->assertSame( array( '1', '2', '3' ), array_map( 'strval', array_keys( $adapter->get_fields( 5 ) ) ) );

		GFAPI::$entries[77] = $entry;
		$loaded             = $adapter->get_entry( 77 );
		$this->assertSame( 'Jane Doe', $loaded['fields']['1']['value'] );
		$this->assertSame( 'PDF, Other', $loaded['fields']['3']['value'] );
		$this->assertSame( '77', $loaded['entry_id'] );
		$this->assertSame( '2026-12-17 10:00:00', $loaded['date'] );
		$this->assertNull( $adapter->get_entry( 78 ) );
	}

	public function test_gravity_entry_created_and_notification_attachment() {
		$entry   = $this->gravity_form();
		$entries = array();
		add_action(
			'pgfw_form_submitted_gravityforms',
			function ( $e ) use ( &$entries ) {
				$entries[] = $e;
			}
		);

		// The GFAPI stub is defined after init, so hook a fresh adapter like PGFW_Forms::init() does.
		$adapter = new PGFW_Form_Adapter_Gravity();
		$adapter->hook_submission();
		$adapter->hook_notifications();
		$this->assertSame( 10, has_action( 'gform_entry_created', array( $adapter, 'on_entry_created' ) ) );

		do_action( 'gform_entry_created', $entry, GFAPI::$forms[5] );
		$notification = apply_filters(
			'gform_notification',
			array(
				'id'          => 'n1',
				'attachments' => array( 'upload.png' ),
			),
			GFAPI::$forms[5],
			$entry
		);

		$this->assertCount( 1, $entries );
		$this->assertSame( 'jane@example.com', $entries[0]['fields']['2']['value'] );
		$this->assertSame( array( 'upload.png', $this->pdf ), $notification['attachments'] );

		// A notification for an entry not submitted in this request (resend) gets nothing.
		$other = apply_filters( 'gform_notification', array( 'id' => 'n1' ), GFAPI::$forms[5], array( 'id' => 999 ) );
		$this->assertSame( array(), $other['attachments'] );
	}
}
