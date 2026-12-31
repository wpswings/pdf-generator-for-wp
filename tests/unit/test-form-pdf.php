<?php
/**
 * Per-form PDF settings, form smart tags, generation, attachments and the Forms tab.
 *
 * @package Pdf_Generator_For_Wp
 */

/**
 * Form PDF tests.
 */
class Test_PGFW_Form_PDF extends WP_UnitTestCase {

	/**
	 * Dummy adapter.
	 *
	 * @var PGFW_Test_Form_Adapter
	 */
	private $adapter;

	/**
	 * HTML passed to the engine.
	 *
	 * @var string
	 */
	private $html = '';

	/**
	 * Register the dummy adapter; capture the final HTML.
	 */
	public function set_up() {
		parent::set_up();
		$this->adapter = new PGFW_Test_Form_Adapter();
		$adapter       = $this->adapter;
		add_filter(
			'pgfw_form_adapters',
			function ( $adapters ) use ( $adapter ) {
				$adapters['test'] = $adapter;
				return $adapters;
			}
		);
		PGFW_Forms::reset();
		PGFW_Form_PDF::reset();
		PGFW_Smart_Tags::reset();
		delete_option( PGFW_Form_Settings::OPTION );
		add_filter(
			'pgfw_form_pdf_html',
			function ( $html ) {
				$this->html = $html;
				return $html;
			}
		);
	}

	/**
	 * Remove generated files.
	 */
	public function tear_down() {
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'pgfw-forms/test';
		foreach ( (array) glob( $dir . '/*/*.pdf' ) as $file ) {
			wp_delete_file( $file );
		}
		PGFW_Forms::reset();
		PGFW_Form_PDF::reset();
		parent::tear_down();
	}

	/**
	 * Normalised entry from the dummy adapter.
	 *
	 * @return array
	 */
	private function entry() {
		return $this->adapter->normalise_entry(
			7,
			array(
				'entry_id' => 12,
				'date'     => '2026-12-17 08:30:00',
				'fields'   => array(
					'your-name'  => 'Jane <b>Doe</b>',
					'your-email' => 'jane@example.com',
					'topics'     => array( 'PDF', 'Forms' ),
					'empty'      => '',
				),
				'meta'     => array(
					'remote_ip'  => '127.0.0.1',
					'form_title' => 'Contact',
				),
			)
		);
	}

	/**
	 * CF7 keeps one submission per request; clear it so each test can submit.
	 */
	private function reset_cf7_submission() {
		$property = new ReflectionProperty( 'WPCF7_Submission', 'instance' );
		$property->setAccessible( true );
		$property->setValue( null, null );
	}

	public function test_form_smart_tags() {
		$context = array( 'form_entry' => $this->entry() );

		$this->assertSame( 'Jane &lt;b&gt;Doe&lt;/b&gt;', PGFW_Smart_Tags::parse( '{{form.field.your-name}}', $context ) );
		$this->assertSame( 'Email', PGFW_Smart_Tags::parse( '{{form.label.your-email}}', $context ) );
		$this->assertSame( 'PDF, Forms', PGFW_Smart_Tags::parse( '{{form.field.TOPICS}}', $context ) );
		$this->assertSame( '7|12|test|Contact|127.0.0.1', PGFW_Smart_Tags::parse( '{{form.id}}|{{form.entry_id}}|{{form.source}}|{{form.title}}|{{form.meta.remote_ip}}', $context ) );
		$this->assertSame( '', PGFW_Smart_Tags::parse( '{{form.field.missing}}', $context ) );
		$this->assertSame( 'JANE@EXAMPLE.COM', PGFW_Smart_Tags::parse( '{{form.field.your-email|upper}}', $context ) );
		$this->assertNotSame( '', PGFW_Smart_Tags::parse( '{{form.date}}', $context ) );

		$table = PGFW_Smart_Tags::parse( '{{form.all_fields}}', $context );
		$this->assertStringContainsString( '<table class="pgfw-form-fields"', $table );
		$this->assertStringContainsString( 'Jane &lt;b&gt;Doe&lt;/b&gt;', $table );
		$this->assertStringContainsString( '>Topics</th>', $table );
		$this->assertStringNotContainsString( '>empty</th>', $table );

		// Without an entry the tag stays as typed.
		$this->assertSame( '{{form.title}}', PGFW_Smart_Tags::parse( '{{form.title}}', array() ) );
		$this->assertArrayHasKey( '{{form.all_fields}}', PGFW_Smart_Tags::get_available_tags() );
	}

	public function test_settings_defaults_sanitize_and_storage() {
		$this->assertSame( PGFW_Form_Settings::defaults(), PGFW_Form_Settings::get( 'test', 7 ) );

		$saved = PGFW_Form_Settings::set(
			'test',
			7,
			array(
				'enabled'        => '1',
				'template'       => 'not-valid',
				'custom_html'    => '<p>Hi</p><script>alert(1)</script>',
				'filename'       => '  ',
				'retention_days' => '99999',
			)
		);
		$this->assertTrue( $saved['enabled'] );
		$this->assertFalse( $saved['attach'] );
		$this->assertSame( 'default', $saved['template'] );
		$this->assertSame( '<p>Hi</p>', $saved['custom_html'] );
		$this->assertSame( PGFW_Form_Settings::defaults()['filename'], $saved['filename'] );
		$this->assertSame( 3650, $saved['retention_days'] );
		$this->assertSame( $saved, PGFW_Form_Settings::get( 'test', 7 ) );
		$this->assertArrayHasKey( 'test:7', PGFW_Form_Settings::get_all() );

		$this->assertSame( '42', PGFW_Form_Settings::sanitize( array( 'template' => '42' ) )['template'] );
		$this->assertSame( 'cf7:a-b_1', PGFW_Form_Settings::key( 'CF7', 'a-b_1/../' ) );
	}

	public function test_disabled_form_makes_no_pdf() {
		$this->adapter->submit( 7, array( 'your-name' => 'Jane' ), 12 );
		$this->assertSame( array(), $this->adapter->get_attachments( 7 ) );
		$this->assertSame( '', $this->html );
	}

	public function test_enabled_form_generates_pdf_attaches_and_records_retention() {
		PGFW_Form_Settings::set(
			'test',
			7,
			array(
				'enabled'        => 1,
				'attach'         => 1,
				'filename'       => 'Entry {{form.field.your-name}} {{form.entry_id}}',
				'retention_days' => 7,
			)
		);
		$entry = $this->adapter->submit(
			7,
			array(
				'your-name'  => 'Jane Doe',
				'your-email' => 'jane@example.com',
			),
			12
		);

		$path = PGFW_Form_PDF::get_generated( $entry );
		$this->assertFileExists( $path );
		$this->assertSame( '%PDF', file_get_contents( $path, false, null, 0, 4 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( 'Entry-Jane-Doe-12.pdf', basename( $path ) );
		$this->assertMatchesRegularExpression( '#/pgfw-forms/test/[a-z0-9]{32}/#', $path, 'secret folder' );
		$this->assertFileExists( dirname( $path, 3 ) . '/.htaccess' );

		// Default template: form title from the adapter, all fields.
		$this->assertStringContainsString( '<h1>Contact</h1>', $this->html );
		$this->assertStringContainsString( 'jane@example.com', $this->html );

		$this->assertSame( array( $path ), $this->adapter->get_attachments( 7 ) );
		$this->assertSame( array( $path ), $this->adapter->get_attachments( 7, array( 'entry_id' => '12' ) ) );

		$rows = PGFW_Generated_Files::get_for_object( 'form_test', 12 );
		$this->assertCount( 1, $rows );
		$this->assertSame( $path, $rows[0]['path'] );
		$this->assertEqualsWithDelta( time() + 7 * DAY_IN_SECONDS, strtotime( $rows[0]['expires_at'] . ' UTC' ), 120 );

		// Retention: once expired, the purge deletes the file.
		global $wpdb;
		$wpdb->update( PGFW_Generated_Files::table(), array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $rows[0]['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		PGFW_Generated_Files::purge_expired();
		$this->assertFileDoesNotExist( $path );
	}

	public function test_attach_off_keeps_pdf_out_of_email_and_zero_retention_keeps_forever() {
		PGFW_Form_Settings::set(
			'test',
			7,
			array(
				'enabled'        => 1,
				'attach'         => 0,
				'retention_days' => 0,
			)
		);
		$entry = $this->adapter->submit( 7, array( 'your-name' => 'Jane' ), 13 );
		$this->assertFileExists( PGFW_Form_PDF::get_generated( $entry ) );
		$this->assertSame( array(), $this->adapter->get_attachments( 7 ) );
		$rows = PGFW_Generated_Files::get_for_object( 'form_test', 13 );
		$this->assertNull( $rows[0]['expires_at'] );
	}

	public function test_custom_html_and_document_templates() {
		PGFW_Form_Settings::set(
			'test',
			7,
			array(
				'enabled'     => 1,
				'template'    => 'custom',
				'custom_html' => '<h2>Custom for {{form.field.your-name}}</h2>',
			)
		);
		$this->adapter->submit( 7, array( 'your-name' => 'Jane' ) );
		$this->assertStringContainsString( '<h2>Custom for Jane</h2>', $this->html );

		$doc = PGFW_Document_CPT::create( 'Form doc', 'form' );
		wp_update_post(
			array(
				'ID'           => $doc,
				'post_content' => '<p>Doc {{form.label.your-email}}: {{form.field.your-email}}</p>',
			)
		);
		PGFW_Form_Settings::set(
			'test',
			7,
			array(
				'enabled'  => 1,
				'template' => (string) $doc,
			)
		);
		$this->adapter->submit( 7, array( 'your-email' => 'doc@example.com' ) );
		$this->assertStringContainsString( '<p>Doc Email: doc@example.com</p>', $this->html );
		$this->assertArrayHasKey( (string) $doc, PGFW_Form_Admin::get_template_choices() );
	}

	public function test_file_names_are_safe_and_never_empty() {
		$entry   = $this->entry();
		$context = array( 'form_entry' => $entry );
		$this->assertSame( 'ab.pdf', PGFW_Form_PDF::file_name( '../a/b.pdf', $context, $entry ) );
		$this->assertSame( 'Jane-Doe.pdf', PGFW_Form_PDF::file_name( '{{form.field.your-name}}', $context, $entry ) );
		$entry['fields']['your-name']['value'] = "Zoë O'Brien & Co";
		$this->assertSame( 'Zoe-OBrien-Co.pdf', PGFW_Form_PDF::file_name( '{{form.field.your-name}}', array( 'form_entry' => $entry ), $entry ) );
		$this->assertMatchesRegularExpression( '/^form-7-\d{8}-\d{6}\.pdf$/', PGFW_Form_PDF::file_name( '{{form.field.missing}}', $context, $entry ) );
	}

	public function test_forms_tab_registered_and_view_renders() {
		$this->assertArrayHasKey( PGFW_Form_Admin::TAB, apply_filters( 'wps_pgfw_plugin_standard_admin_settings_tabs', array() ) );
		$this->assertSame(
			PDF_GENERATOR_FOR_WP_DIR_PATH . 'includes/foundation/forms/views/form-settings.php',
			apply_filters( 'wps_pgfw_setting_page_loading_filter_hook', 'x', 'admin/partials/' . PGFW_Form_Admin::TAB . '.php' )
		);
		$this->assertSame( 'x', apply_filters( 'wps_pgfw_setting_page_loading_filter_hook', 'x', 'admin/partials/other.php' ) );

		PGFW_Form_Settings::set( 'test', 7, array( 'enabled' => 1 ) );
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true ); // Other real form plugins may lack their tables in the test DB.
		ob_start();
		include PDF_GENERATOR_FOR_WP_DIR_PATH . 'includes/foundation/forms/views/form-settings.php';
		$html = ob_get_clean();
		$wpdb->suppress_errors( $suppress );
		$this->assertStringContainsString( 'Test Forms', $html );
		$this->assertStringContainsString( 'name="pgfw_forms[test][7][enabled]" value="1"  checked', $html );
		$this->assertStringContainsString( '{{form.field.your-email}}', $html );
		$this->assertStringContainsString( 'name="action" value="pgfw_save_form_settings"', $html );
	}

	public function test_save_posted_only_for_registered_adapters() {
		$saved = PGFW_Form_Admin::save_posted(
			array(
				'test'    => array(
					'7' => array(
						'enabled'  => '1',
						'filename' => 'x',
					),
				),
				'unknown' => array( '1' => array( 'enabled' => '1' ) ),
			)
		);
		$this->assertSame( 1, $saved );
		$this->assertTrue( PGFW_Form_Settings::get( 'test', 7 )['enabled'] );
		$this->assertArrayNotHasKey( 'unknown:1', PGFW_Form_Settings::get_all() );
	}

	public function test_save_handler_requires_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( 'WPDieException' );
		PGFW_Form_Admin::save();
	}

	public function test_cf7_end_to_end_mail_has_generated_pdf() {
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			$this->markTestSkipped( 'Contact Form 7 not loaded (PGFW_TESTS_FORM_PLUGINS).' );
		}
		$form = WPCF7_ContactForm::get_template( array( 'title' => 'Quote' ) );
		$form->set_properties(
			array(
				'form' => '[text* your-name] [email* your-email] [submit]',
				'mail' => array(
					'active'             => true,
					'subject'            => 'New quote',
					'sender'             => 'Site <wordpress@example.org>',
					'recipient'          => 'admin@example.org',
					'body'               => 'x',
					'additional_headers' => '',
					'attachments'        => '',
					'use_html'           => false,
					'exclude_blank'      => false,
				),
			)
		);
		$form->save();
		PGFW_Form_Settings::set(
			'cf7',
			$form->id(),
			array(
				'enabled'  => 1,
				'attach'   => 1,
				'filename' => '{{form.title}}-{{form.field.your-name}}',
			)
		);
		$mails = array();
		add_filter(
			'wp_mail',
			function ( $atts ) use ( &$mails ) {
				$mails[] = $atts;
				return $atts;
			}
		);
		add_filter( 'wpcf7_skip_spam_check', '__return_true' );
		$_POST = array(
			'_wpcf7'     => $form->id(),
			'your-name'  => 'Jane',
			'your-email' => 'jane@example.com',
		);
		$this->reset_cf7_submission();
		$submission = WPCF7_Submission::get_instance( WPCF7_ContactForm::get_instance( $form->id() ) );
		$_POST      = array();

		$this->assertSame( 'mail_sent', $submission->get_status() );
		$this->assertCount( 1, $mails );
		$attached = array_values( (array) $mails[0]['attachments'] );
		$this->assertCount( 1, $attached );
		$this->assertSame( 'Quote-Jane.pdf', basename( $attached[0] ) );
		$this->assertStringContainsString( '/pgfw-forms/cf7/', $attached[0] );
		$this->assertSame( '%PDF', file_get_contents( $attached[0], false, null, 0, 4 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $attached[0] );
	}

	/**
	 * A Builder form document chosen as the template is used for the PDF (#235).
	 */
	public function test_builder_document_as_template() {
		$block  = array(
			'type'   => 'text',
			'x'      => 10,
			'y'      => 10,
			'width'  => 400,
			'height' => 40,
			'source' => 'static',
		);
		$layout = array(
			'pages' => array(
				array(
					'blocks' => array(
						array( 'content' => '<b class="x">MY "TEMPLATE"</b>' ) + $block,
						array( 'content' => 'From {{form.field.your-name}}' ) + $block,
						array(
							'content'    => 'SECRET',
							'conditions' => array(
								'action' => 'show',
								'rules'  => array(
									array(
										'field'    => 'form.field.your-name',
										'operator' => 'is',
										'value'    => 'Nobody',
									),
								),
							),
						) + $block,
					),
				),
			),
		);

		// Saved from the Builder.
		if ( ! class_exists( 'Pdf_Generator_For_Wp_Admin' ) ) {
			require_once PDF_GENERATOR_FOR_WP_DIR_PATH . 'admin/class-pdf-generator-for-wp-admin.php';
		}
		$admin = new Pdf_Generator_For_Wp_Admin( 'pdf-generator-for-wp', PDF_GENERATOR_FOR_WP_VERSION );
		$save  = new ReflectionMethod( $admin, 'pgfw_save_form_document' );
		$save->setAccessible( true );
		$id = $save->invoke( $admin, 0, 'Contact form', $layout );
		$this->assertIsInt( $id );
		$this->assertArrayHasKey( (string) $id, PGFW_Form_Admin::get_template_choices() );
		$this->assertSame( $id, $save->invoke( $admin, $id, '', $layout ), 'update' );
		$this->assertWPError( $save->invoke( $admin, self::factory()->post->create(), '', $layout ) );
		$data = $admin->pgfw_admin_pdf_builder_data();
		$this->assertSame( 'Contact form', $data['form_documents'][ 'form_' . $id ] );
		$this->assertCount( 3, $data['layouts'][ 'form_' . $id ]['pages'][0]['blocks'] );

		$entry = $this->entry();
		$entry['fields']['your-name']['value'] = 'Jane {{site.admin_email}}';
		$path = PGFW_Form_PDF::generate(
			$entry,
			$this->adapter,
			array(
				'template'       => (string) $id,
				'custom_html'    => '',
				'filename'       => 'doc',
				'retention_days' => 0,
			)
		);
		$this->assertFileExists( $path );
		$this->assertStringContainsString( '<b class="x">MY "TEMPLATE"</b>', $this->html );
		$this->assertStringContainsString( 'From Jane {{site.admin_email}}', $this->html, 'visitor text is not parsed' );
		$this->assertStringNotContainsString( 'SECRET', $this->html );
		$this->assertStringNotContainsString( '<h1>Contact</h1>', $this->html, 'not the default design' );

		$keys = PGFW_Form_Settings::template_keys( PGFW_AI_Form_Mapper::template_html( (string) $id, '' ) );
		$this->assertArrayHasKey( 'your-name', $keys );

		// A document without a template falls back to the default design.
		$this->assertSame( array(), PGFW_Form_PDF::get_document( (string) PGFW_Document_CPT::create( 'Empty', 'form' ) ) );
	}

	/**
	 * Deleting a stored PDF removes its secret folder; Site Health reports open folders (#224).
	 */
	public function test_storage_folder_cleanup_and_health() {
		$upload = trailingslashit( wp_upload_dir()['basedir'] );
		$dir    = $upload . 'pgfw-forms/test/' . str_repeat( 'a', 32 );
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/x.pdf', '%PDF' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$id = PGFW_Generated_Files::add( array( 'path' => $dir . '/x.pdf' ) );
		$this->assertTrue( PGFW_Generated_Files::delete( $id ) );
		$this->assertDirectoryDoesNotExist( $dir );
		$this->assertDirectoryExists( dirname( $dir ) );

		$code = 200;
		$http = function () use ( &$code ) {
			return array(
				'headers'  => array(),
				'body'     => 200 === $code ? 'pgfw' : '',
				'response' => array(
					'code'    => $code,
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $http );
		$open = PGFW_Storage_Health::test();
		$this->assertSame( 'recommended', $open['status'] );
		$this->assertStringContainsString( 'deny all', $open['description'] );
		$code = 403;
		$this->assertSame( 'good', PGFW_Storage_Health::test()['status'] );
		remove_filter( 'pre_http_request', $http );
		$this->assertSame( array(), (array) glob( $upload . 'pgfw-forms/pgfw-check-*' ), 'test file removed' );
	}
}
